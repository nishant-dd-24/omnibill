<?php

declare(strict_types=1);

namespace Modules\Invoice\Application\Listeners;

use Illuminate\Support\Facades\DB;
use Modules\Invoice\Domain\Events\InvoicePaid;
use Modules\Invoice\Domain\Models\Invoice;
use Modules\Payment\Domain\Events\PaymentSucceeded;
use Modules\Payment\Domain\Models\Payment;

/**
 * Records a successful payment on its invoice, and marks the invoice paid
 * once nothing is left to pay.
 */
class ApplySuccessfulPaymentToInvoice
{
    private const PAYABLE_STATUSES = ['open', 'payment_failed'];

    public function handle(PaymentSucceeded $event): void
    {
        $payment = Payment::find($event->paymentId);

        if (! $payment || ! $payment->invoice_id) {
            return;
        }

        DB::transaction(function () use ($payment) {
            /** @var Invoice|null $invoice */
            $invoice = Invoice::whereKey($payment->invoice_id)->lockForUpdate()->first();

            if (! $invoice || ! in_array($invoice->status, self::PAYABLE_STATUSES, true)) {
                return;
            }

            $amountPaid = (int) $invoice->amount_paid + (int) $payment->amount;
            $amountDue = max(0, (int) $invoice->total - $amountPaid);

            $invoice->amount_paid = $amountPaid;
            $invoice->amount_due = $amountDue;

            if ($amountDue === 0) {
                $invoice->status = 'paid';
                $invoice->paid_at = now();
            }

            $invoice->save();

            if ($amountDue === 0) {
                DB::afterCommit(fn () => event(new InvoicePaid($invoice)));
            }
        });
    }
}
