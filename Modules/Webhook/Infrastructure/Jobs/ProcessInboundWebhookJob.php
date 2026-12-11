<?php

declare(strict_types=1);

namespace Modules\Webhook\Infrastructure\Jobs;

use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Modules\Payment\Domain\Events\PaymentSucceeded;
use Modules\Payment\Domain\Models\Payment;
use Modules\Shared\Domain\Constants\QueueName;
use Modules\Shared\Domain\Context\CurrentTenant;
use Modules\Tenant\Infrastructure\Database\PostgresRlsManager;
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

    public function handle(PostgresRlsManager $rlsManager): void
    {
        $webhookEvent = WebhookEvent::find($this->webhookEventId);

        if (! $webhookEvent) {
            return;
        }

        if ($webhookEvent->processed_at !== null) {
            return;
        }

        $eventType = $webhookEvent->event_type;

        switch ($eventType) {
            case 'payment_intent.succeeded':
                $this->handlePaymentIntentSucceeded($webhookEvent, $rlsManager);
                break;
            case 'invoice.payment_failed':
                // handle failure
                break;
                // Add more cases as needed
        }

        $webhookEvent->update([
            'processed_at' => Carbon::now(),
        ]);
    }

    private function handlePaymentIntentSucceeded(WebhookEvent $webhookEvent, PostgresRlsManager $rlsManager): void
    {
        /** @var array<string, mixed> $payload */
        $payload = $webhookEvent->payload;
        /** @var array<string, mixed>|null $data */
        $data = $payload['data'] ?? null;
        /** @var array<string, mixed>|null $object */
        $object = $data['object'] ?? null;

        $paymentIntentId = $object['id'] ?? null;

        if (! is_string($paymentIntentId)) {
            return;
        }

        // The job does not know the tenant yet, and the tenant rules hide
        // every payment from the app's login without one. Look the payment
        // up on the system connection, then act inside its tenant.
        $payment = $rlsManager->executeBypassed(
            fn () => Payment::withoutGlobalScopes()
                ->where('stripe_payment_intent_id', $paymentIntentId)
                ->first(['id', 'tenant_id'])
        );

        if (! $payment) {
            throw PaymentNotFoundForWebhook::forPaymentIntent($paymentIntentId, $webhookEvent->id);
        }

        $tenantId = (string) $payment->tenant_id;
        $previousTenant = app()->bound(CurrentTenant::class) ? app(CurrentTenant::class) : null;
        app()->instance(CurrentTenant::class, new CurrentTenant($tenantId));
        $rlsManager->setTenantContext($tenantId);

        try {
            event(new PaymentSucceeded(
                paymentId: $payment->id,
                tenantId: $tenantId
            ));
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
