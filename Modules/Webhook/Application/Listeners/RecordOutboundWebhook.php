<?php

declare(strict_types=1);

namespace Modules\Webhook\Application\Listeners;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Modules\Invoice\Domain\Events\InvoiceFinalized;
use Modules\Invoice\Domain\Events\InvoicePaid;
use Modules\Invoice\Domain\Events\InvoicePaymentFailed;
use Modules\Invoice\Domain\Models\Invoice;
use Modules\Shared\Domain\Constants\QueueName;
use Modules\Shared\Domain\Contracts\GetTenantSettings;
use Modules\Shared\Domain\Models\OutboxEvent;
use Modules\Subscription\Domain\Events\SubscriptionActivated;
use Modules\Subscription\Domain\Events\SubscriptionCancelled;
use Modules\Subscription\Domain\Events\SubscriptionPastDue;
use Modules\Subscription\Domain\Models\Subscription;

/**
 * Writes a billing event the company should hear about to the outbox, when
 * the company has a webhook URL. omnibill:dispatch-outbox then delivers it.
 */
class RecordOutboundWebhook
{
    public function __construct(
        private readonly GetTenantSettings $tenantSettings,
    ) {}

    public function handle(
        InvoiceFinalized|InvoicePaid|InvoicePaymentFailed|SubscriptionActivated|SubscriptionPastDue|SubscriptionCancelled $event
    ): void {
        [$type, $tenantId, $data] = match (true) {
            $event instanceof InvoiceFinalized => ['invoice.finalized.v1', $event->invoice->tenant_id, ['invoice' => $this->invoice($event->invoice)]],
            $event instanceof InvoicePaid => ['invoice.paid.v1', $event->invoice->tenant_id, ['invoice' => $this->invoice($event->invoice)]],
            $event instanceof InvoicePaymentFailed => ['invoice.payment_failed.v1', $event->invoice->tenant_id, ['invoice' => $this->invoice($event->invoice)]],
            $event instanceof SubscriptionActivated => ['subscription.activated.v1', $event->subscription->tenant_id, ['subscription' => $this->subscription($event->subscription)]],
            $event instanceof SubscriptionPastDue => ['subscription.past_due.v1', $event->subscription->tenant_id, ['subscription' => $this->subscription($event->subscription)]],
            $event instanceof SubscriptionCancelled => ['subscription.canceled.v1', $event->subscription->tenant_id, ['subscription' => $this->subscription($event->subscription)]],
        };

        $tenantId = (string) $tenantId;

        if (empty($this->tenantSettings->execute($tenantId)['webhook_url'])) {
            return;
        }

        $id = (string) Str::uuid7();

        $outboxEvent = new OutboxEvent;
        $outboxEvent->forceFill([
            'id' => $id,
            'tenant_id' => $tenantId,
            'event_name' => $type,
            'queue' => QueueName::WEBHOOKS_OUTBOUND,
            'correlation_id' => Context::get('correlation_id'),
            'payload' => [
                'id' => $id,
                'type' => $type,
                'created_at' => Carbon::now()->toIso8601String(),
                'data' => $data,
            ],
        ])->save();
    }

    /**
     * @return array<string, mixed>
     */
    private function invoice(Invoice $invoice): array
    {
        return [
            'id' => $invoice->id,
            'number' => $invoice->number,
            'status' => $invoice->status,
            'customer_id' => $invoice->customer_id,
            'subscription_id' => $invoice->subscription_id,
            'currency' => $invoice->currency,
            'total' => (int) $invoice->total,
            'amount_paid' => (int) $invoice->amount_paid,
            'amount_due' => (int) $invoice->amount_due,
            'finalized_at' => $invoice->finalized_at?->toIso8601String(),
            'paid_at' => $invoice->paid_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function subscription(Subscription $subscription): array
    {
        return [
            'id' => $subscription->id,
            'status' => $subscription->status,
            'customer_id' => $subscription->customer_id,
            'plan_id' => $subscription->plan_id,
            'current_period_start' => $subscription->current_period_start?->toIso8601String(),
            'current_period_end' => $subscription->current_period_end?->toIso8601String(),
            'canceled_at' => $subscription->canceled_at?->toIso8601String(),
        ];
    }
}
