<?php

declare(strict_types=1);

namespace Modules\Invoice\Application\Listeners;

use Illuminate\Support\Facades\DB;
use Modules\Invoice\Domain\Events\InvoicePaymentFailed;
use Modules\Invoice\Domain\Models\Invoice;
use Modules\Payment\Domain\Events\PaymentFailed;
use Modules\Payment\Domain\Models\Payment;

/**
 * Moves an open invoice to payment_failed when a payment for it fails.
 */
class MarkInvoicePaymentFailed
{
    public function handle(PaymentFailed $event): void
    {
        $payment = Payment::find($event->paymentId);

        if (! $payment || ! $payment->invoice_id) {
            return;
        }

        DB::transaction(function () use ($payment) {
            /** @var Invoice|null $invoice */
            $invoice = Invoice::whereKey($payment->invoice_id)->lockForUpdate()->first();

            // A paid, void or already failed invoice stays as it is.
            if (! $invoice || $invoice->status !== 'open') {
                return;
            }

            $invoice->status = 'payment_failed';
            $invoice->save();

            DB::afterCommit(fn () => event(new InvoicePaymentFailed($invoice)));
        });
    }
}
