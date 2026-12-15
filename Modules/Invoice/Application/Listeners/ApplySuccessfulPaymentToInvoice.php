<?php

declare(strict_types=1);

namespace Modules\Invoice\Application\Listeners;

use Illuminate\Support\Facades\DB;
use Modules\Invoice\Domain\Events\InvoicePaid;
use Modules\Invoice\Domain\Models\Invoice;
use Modules\Payment\Domain\Events\PaymentSucceeded;

/**
 * Records a successful payment on its invoice, and marks the invoice paid
 * once nothing is left to pay.
 */
class ApplySuccessfulPaymentToInvoice
{
    private const PAYABLE_STATUSES = ['open', 'payment_failed'];

    public function handle(PaymentSucceeded $event): void
    {
        if ($event->invoiceId === null) {
            return;
        }

        DB::transaction(function () use ($event) {
            /** @var Invoice|null $invoice */
            $invoice = Invoice::whereKey($event->invoiceId)->lockForUpdate()->first();

            if (! $invoice || ! in_array($invoice->status, self::PAYABLE_STATUSES, true)) {
                return;
            }

            $amountPaid = (int) $invoice->amount_paid + $event->amount;
            $amountDue = max(0, (int) $invoice->total - $amountPaid);

            $invoice->amount_paid = $amountPaid;
            $invoice->amount_due = $amountDue;

            if ($amountDue === 0) {
                $invoice->status = 'paid';
                $invoice->paid_at = now();
            }

            $invoice->save();

            if ($amountDue === 0) {
                DB::afterCommit(fn () => event(new InvoicePaid(...$invoice->eventIds())));
            }
        });
    }
}
