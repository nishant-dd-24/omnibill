<?php

declare(strict_types=1);

namespace Modules\Webhook\Application\Listeners;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Modules\Invoice\Application\Data\InvoiceData;
use Modules\Invoice\Application\Services\InvoiceDirectory;
use Modules\Invoice\Domain\Events\InvoiceFinalized;
use Modules\Invoice\Domain\Events\InvoicePaid;
use Modules\Invoice\Domain\Events\InvoicePaymentFailed;
use Modules\Shared\Domain\Constants\QueueName;
use Modules\Shared\Domain\Contracts\GetTenantSettings;
use Modules\Shared\Domain\Models\OutboxEvent;
use Modules\Subscription\Application\Data\SubscriptionData;
use Modules\Subscription\Application\Services\SubscriptionDirectory;
use Modules\Subscription\Domain\Events\SubscriptionActivated;
use Modules\Subscription\Domain\Events\SubscriptionCancelled;
use Modules\Subscription\Domain\Events\SubscriptionPastDue;

/**
 * Writes a billing event the company should hear about to the outbox, when
 * the company has a webhook URL. omnibill:dispatch-outbox then delivers it.
 */
class RecordOutboundWebhook
{
    public function __construct(
        private readonly GetTenantSettings $tenantSettings,
        private readonly InvoiceDirectory $invoices,
        private readonly SubscriptionDirectory $subscriptions,
    ) {}

    public function handle(
        InvoiceFinalized|InvoicePaid|InvoicePaymentFailed|SubscriptionActivated|SubscriptionPastDue|SubscriptionCancelled $event
    ): void {
        $tenantId = $event->tenantId;
        $type = match (true) {
            $event instanceof InvoiceFinalized => 'invoice.finalized.v1',
            $event instanceof InvoicePaid => 'invoice.paid.v1',
            $event instanceof InvoicePaymentFailed => 'invoice.payment_failed.v1',
            $event instanceof SubscriptionActivated => 'subscription.activated.v1',
            $event instanceof SubscriptionPastDue => 'subscription.past_due.v1',
            $event instanceof SubscriptionCancelled => 'subscription.canceled.v1',
        };

        if (empty($this->tenantSettings->execute($tenantId)['webhook_url'])) {
            return;
        }

        $data = $this->data($event);

        if ($data === null) {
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
     * The invoice or subscription as it stands now, or null if it is gone.
     *
     * @return array<string, array<string, mixed>>|null
     */
    private function data(
        InvoiceFinalized|InvoicePaid|InvoicePaymentFailed|SubscriptionActivated|SubscriptionPastDue|SubscriptionCancelled $event
    ): ?array {
        if ($event instanceof InvoiceFinalized || $event instanceof InvoicePaid || $event instanceof InvoicePaymentFailed) {
            $invoice = $this->invoices->find($event->invoiceId);

            return $invoice === null ? null : ['invoice' => $this->invoice($invoice)];
        }

        $subscription = $this->subscriptions->find($event->subscriptionId);

        return $subscription === null ? null : ['subscription' => $this->subscription($subscription)];
    }

    /**
     * @return array<string, mixed>
     */
    private function invoice(InvoiceData $invoice): array
    {
        return [
            'id' => $invoice->id,
            'number' => $invoice->number,
            'status' => $invoice->status,
            'customer_id' => $invoice->customerId,
            'subscription_id' => $invoice->subscriptionId,
            'currency' => $invoice->currency,
            'total' => $invoice->total,
            'amount_paid' => $invoice->amountPaid,
            'amount_due' => $invoice->amountDue,
            'finalized_at' => $invoice->finalizedAt?->toIso8601String(),
            'paid_at' => $invoice->paidAt?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function subscription(SubscriptionData $subscription): array
    {
        return [
            'id' => $subscription->id,
            'status' => $subscription->status,
            'customer_id' => $subscription->customerId,
            'plan_id' => $subscription->planId,
            'current_period_start' => $subscription->currentPeriodStart?->toIso8601String(),
            'current_period_end' => $subscription->currentPeriodEnd?->toIso8601String(),
            'canceled_at' => $subscription->canceledAt?->toIso8601String(),
        ];
    }
}
