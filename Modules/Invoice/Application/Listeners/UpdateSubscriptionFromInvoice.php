<?php

declare(strict_types=1);

namespace Modules\Invoice\Application\Listeners;

use Illuminate\Support\Facades\DB;
use Modules\Invoice\Domain\Events\InvoicePaid;
use Modules\Invoice\Domain\Events\InvoicePaymentFailed;
use Modules\Invoice\Domain\Events\InvoiceUncollectible;
use Modules\Invoice\Domain\Models\Invoice;
use Modules\Subscription\Domain\Events\SubscriptionCancelled;
use Modules\Subscription\Domain\Events\SubscriptionPastDue;
use Modules\Subscription\Domain\Models\Subscription;
use Modules\Subscription\Domain\Services\SubscriptionStateMachine;

/**
 * Keeps a subscription's status in step with its invoices: past due while
 * an invoice is unpaid, active again once it is paid, and ended when the
 * invoice is given up on.
 */
class UpdateSubscriptionFromInvoice
{
    public function __construct(
        private readonly SubscriptionStateMachine $stateMachine,
    ) {}

    public function handle(InvoicePaid|InvoicePaymentFailed|InvoiceUncollectible $event): void
    {
        $invoice = $event->invoice;

        if (! $invoice->subscription_id) {
            return;
        }

        DB::transaction(function () use ($event, $invoice) {
            /** @var Subscription|null $subscription */
            $subscription = Subscription::whereKey($invoice->subscription_id)->lockForUpdate()->first();

            if (! $subscription) {
                return;
            }

            $status = $subscription->status;

            if ($event instanceof InvoicePaymentFailed && $status === SubscriptionStateMachine::STATUS_ACTIVE) {
                $this->stateMachine->markPastDue($subscription);
                $subscription->save();
                DB::afterCommit(fn () => event(new SubscriptionPastDue($subscription)));
            } elseif ($event instanceof InvoicePaid && $status === SubscriptionStateMachine::STATUS_PAST_DUE
                && ! $this->hasOtherUnpaidInvoices($invoice)) {
                $this->stateMachine->activate($subscription);
                $subscription->save();
            } elseif ($event instanceof InvoiceUncollectible && $status !== SubscriptionStateMachine::STATUS_CANCELED) {
                $this->stateMachine->cancel($subscription);
                $subscription->save();
                DB::afterCommit(fn () => event(new SubscriptionCancelled($subscription)));
            }
        });
    }

    private function hasOtherUnpaidInvoices(Invoice $invoice): bool
    {
        return Invoice::where('subscription_id', $invoice->subscription_id)
            ->whereKeyNot($invoice->id)
            ->where('status', 'payment_failed')
            ->exists();
    }
}
