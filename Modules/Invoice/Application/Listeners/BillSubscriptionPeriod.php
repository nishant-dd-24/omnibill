<?php

declare(strict_types=1);

namespace Modules\Invoice\Application\Listeners;

use Modules\Invoice\Application\Services\FinalizeInvoiceService;
use Modules\Invoice\Application\Services\GenerateDraftInvoiceService;
use Modules\Invoice\Domain\Models\Invoice;
use Modules\Subscription\Domain\Events\SubscriptionActivated;
use Modules\Subscription\Domain\Events\SubscriptionRenewed;
use Modules\Subscription\Domain\Models\Subscription;
use Modules\Subscription\Domain\Models\SubscriptionItem;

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
    ) {}

    public function handle(SubscriptionActivated|SubscriptionRenewed $event): void
    {
        /** @var Subscription|null $subscription */
        $subscription = Subscription::with(['items.price', 'plan'])->find($event->subscription->id);

        if (! $subscription || ! $subscription->current_period_start || ! $subscription->current_period_end) {
            return;
        }

        $periodStart = $subscription->current_period_start;
        $periodEnd = $subscription->current_period_end;

        $alreadyBilled = Invoice::where('subscription_id', $subscription->id)
            ->whereHas('lineItems', fn ($query) => $query->where('period_start', $periodStart))
            ->exists();

        if ($alreadyBilled) {
            return;
        }

        $planName = $subscription->plan->name ?? 'Subscription';
        $lines = [];
        $currency = null;

        /** @var SubscriptionItem $item */
        foreach ($subscription->items as $item) {
            $price = $item->price;

            if (! $price) {
                continue;
            }

            $currency ??= (string) $price->currency;
            $lines[] = [
                'description' => sprintf('%s (%s to %s)', $planName, $periodStart->toDateString(), $periodEnd->toDateString()),
                'quantity' => (int) $item->quantity,
                'unit_amount' => (int) $price->amount,
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
            ];
        }

        $total = array_sum(array_map(fn ($line) => $line['quantity'] * $line['unit_amount'], $lines));

        // Nothing to collect for a free period.
        if ($lines === [] || $currency === null || $total <= 0) {
            return;
        }

        $invoice = $this->generateDraft->execute(
            (string) $subscription->tenant_id,
            (string) $subscription->customer_id,
            (string) $subscription->id,
            $lines,
            $currency,
        );

        $this->finalize->execute($invoice);
    }
}
