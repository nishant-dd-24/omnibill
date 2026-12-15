<?php

declare(strict_types=1);

namespace Modules\Invoice\Application\Listeners;

use Modules\Invoice\Application\Services\FinalizeInvoiceService;
use Modules\Invoice\Application\Services\GenerateDraftInvoiceService;
use Modules\Invoice\Domain\Models\Invoice;
use Modules\Subscription\Application\Services\SubscriptionDirectory;
use Modules\Subscription\Domain\Events\SubscriptionActivated;
use Modules\Subscription\Domain\Events\SubscriptionRenewed;

/**
 * Bills a subscription's current period: one invoice line per item,
 * finalized straight away so that payment is requested. A period that
 * already has an invoice is not billed again.
 */
class BillSubscriptionPeriod
{
    public function __construct(
        private readonly GenerateDraftInvoiceService $generateDraft,
        private readonly FinalizeInvoiceService $finalize,
        private readonly SubscriptionDirectory $subscriptions,
    ) {}

    public function handle(SubscriptionActivated|SubscriptionRenewed $event): void
    {
        $subscription = $this->subscriptions->get($event->subscriptionId);
        $periodStart = $subscription->currentPeriodStart;
        $periodEnd = $subscription->currentPeriodEnd;

        if ($periodStart === null || $periodEnd === null) {
            return;
        }

        $alreadyBilled = Invoice::where('subscription_id', $subscription->id)
            ->whereHas('lineItems', fn ($query) => $query->where('period_start', $periodStart))
            ->exists();

        if ($alreadyBilled) {
            return;
        }

        $lines = [];
        $currency = null;

        foreach ($subscription->items as $item) {
            $currency ??= $item->currency;
            $lines[] = [
                'description' => sprintf('%s (%s to %s)', $subscription->planName, $periodStart->toDateString(), $periodEnd->toDateString()),
                'quantity' => $item->quantity,
                'unit_amount' => $item->unitAmount,
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
            ];
        }

        $total = array_sum(array_map(fn ($line) => $line['quantity'] * $line['unit_amount'], $lines));

        // Nothing to collect for a free period.
        if ($lines === [] || $total <= 0) {
            return;
        }

        $invoice = $this->generateDraft->execute(
            $subscription->tenantId,
            $subscription->customerId,
            $subscription->id,
            $lines,
            $currency,
        );

        $this->finalize->execute($invoice);
    }
}
