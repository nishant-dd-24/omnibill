<?php

declare(strict_types=1);

namespace Modules\Webhook\Infrastructure\Jobs;

use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Modules\Payment\Application\Services\PaymentProcessor;
use Modules\Payment\Domain\Models\Payment;
use Modules\Shared\Domain\Constants\QueueName;
use Modules\Shared\Domain\Context\CurrentTenant;
use Modules\Shared\Infrastructure\Database\PostgresRlsManager;
use Modules\Webhook\Domain\Exceptions\PaymentNotFoundForWebhook;
use Modules\Webhook\Domain\Models\WebhookEvent;

class ProcessInboundWebhookJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * A payment can be committed a moment after Stripe reports it, so a
     * missing payment is retried before the job counts as failed.
     */
    public int $tries = 5;

    /**
     * Stripe events that settle a payment, and the payment status each sets.
     *
     * @var array<string, string>
     */
    private const PAYMENT_STATUS_FOR_EVENT = [
        'payment_intent.succeeded' => 'succeeded',
        'payment_intent.payment_failed' => 'failed',
        'invoice.payment_failed' => 'failed',
    ];

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 60, 300, 900];
    }

    public function __construct(
        public readonly string $webhookEventId
    ) {
        $this->onQueue(QueueName::WEBHOOKS);
    }

    public function handle(PostgresRlsManager $rlsManager, PaymentProcessor $paymentProcessor): void
    {
        $webhookEvent = WebhookEvent::find($this->webhookEventId);

        if (! $webhookEvent) {
            return;
        }

        if ($webhookEvent->processed_at !== null) {
            return;
        }

        $paymentStatus = self::PAYMENT_STATUS_FOR_EVENT[$webhookEvent->event_type] ?? null;

        if ($paymentStatus !== null) {
            $this->recordPaymentResult($webhookEvent, $paymentStatus, $rlsManager, $paymentProcessor);
        }

        $webhookEvent->update([
            'processed_at' => Carbon::now(),
        ]);
    }

    private function recordPaymentResult(
        WebhookEvent $webhookEvent,
        string $paymentStatus,
        PostgresRlsManager $rlsManager,
        PaymentProcessor $paymentProcessor,
    ): void {
        /** @var array<string, mixed> $payload */
        $payload = $webhookEvent->payload;
        /** @var array<string, mixed>|null $data */
        $data = $payload['data'] ?? null;
        /** @var array<string, mixed>|null $object */
        $object = $data['object'] ?? null;

        // A payment_intent.* event carries the intent itself; an invoice.*
        // event carries the invoice, which names its intent.
        $paymentIntentId = str_starts_with($webhookEvent->event_type, 'invoice.')
            ? ($object['payment_intent'] ?? null)
            : ($object['id'] ?? null);

        if (! is_string($paymentIntentId)) {
            return;
        }

        // The job does not know the tenant yet, and the tenant rules hide
        // every payment from the app's login without one. Look the payment
        // up on the system connection, then act inside its tenant.
        $found = $rlsManager->executeBypassed(
            fn () => Payment::withoutGlobalScopes()
                ->where('stripe_payment_intent_id', $paymentIntentId)
                ->first(['id', 'tenant_id'])
        );

        if (! $found) {
            throw PaymentNotFoundForWebhook::forPaymentIntent($paymentIntentId, $webhookEvent->id);
        }

        $tenantId = (string) $found->tenant_id;
        $previousTenant = app()->bound(CurrentTenant::class) ? app(CurrentTenant::class) : null;
        app()->instance(CurrentTenant::class, new CurrentTenant($tenantId));
        $rlsManager->setTenantContext($tenantId);

        try {
            /** @var Payment $payment */
            $payment = Payment::findOrFail($found->id);

            // Stripe can send the same result more than once.
            if ($payment->status === $paymentStatus) {
                return;
            }

            /** @var array<string, mixed>|null $lastError */
            $lastError = $object['last_payment_error'] ?? null;

            // Keep only what the payment record needs, not the whole Stripe object.
            $paymentProcessor->processWebhook($payment, $paymentStatus, array_filter([
                'stripe_event_id' => $webhookEvent->provider_event_id,
                'payment_intent' => $paymentIntentId,
                'error' => is_array($lastError) ? ($lastError['message'] ?? null) : null,
            ], fn ($value) => $value !== null));
        } finally {
            $rlsManager->clearTenantContext();
            if ($previousTenant !== null) {
                app()->instance(CurrentTenant::class, $previousTenant);
            } else {
                app()->forgetInstance(CurrentTenant::class);
            }
        }
    }
}
