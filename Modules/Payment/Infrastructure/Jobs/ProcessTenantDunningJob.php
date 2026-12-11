<?php

declare(strict_types=1);

namespace Modules\Payment\Infrastructure\Jobs;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Invoice\Domain\Events\InvoiceUncollectible;
use Modules\Invoice\Domain\Models\Invoice;
use Modules\Payment\Application\Services\InitiatePaymentService;
use Modules\Payment\Domain\Models\Payment;
use Modules\Shared\Infrastructure\Jobs\TenantAwareJob;

/**
 * Retries one tenant's unpaid invoices. An invoice whose payment failed is
 * reopened and a new payment is requested once enough days have passed
 * since the last failure; after the last allowed attempt fails it is marked
 * uncollectible. Limits are in config/billing.php.
 */
class ProcessTenantDunningJob extends TenantAwareJob
{
    public function handle(InitiatePaymentService $initiatePayment): void
    {
        $maxAttempts = max(1, config()->integer('billing.dunning.max_attempts', 3));
        $retryAfterDays = max(0, config()->integer('billing.dunning.retry_after_days', 3));

        Invoice::where('status', 'payment_failed')
            ->select('id')
            ->chunkById(100, function ($invoices) use ($initiatePayment, $maxAttempts, $retryAfterDays) {
                foreach ($invoices as $invoice) {
                    $this->processInvoice((string) $invoice->id, $initiatePayment, $maxAttempts, $retryAfterDays);
                }
            });
    }

    private function processInvoice(string $invoiceId, InitiatePaymentService $initiatePayment, int $maxAttempts, int $retryAfterDays): void
    {
        $failedPayments = Payment::where('invoice_id', $invoiceId)->where('status', 'failed');
        $failedCount = (clone $failedPayments)->count();
        $lastFailureAt = (clone $failedPayments)->latest('updated_at')->first(['updated_at'])?->updated_at;

        DB::transaction(function () use ($invoiceId, $initiatePayment, $maxAttempts, $retryAfterDays, $failedCount, $lastFailureAt) {
            /** @var Invoice|null $invoice */
            $invoice = Invoice::whereKey($invoiceId)->lockForUpdate()->first();

            if (! $invoice || $invoice->status !== 'payment_failed') {
                return;
            }

            if ($failedCount >= $maxAttempts) {
                $invoice->status = 'uncollectible';
                $invoice->save();
                DB::afterCommit(fn () => event(new InvoiceUncollectible($invoice)));

                return;
            }

            $retryFrom = $lastFailureAt ? Carbon::instance($lastFailureAt)->addDays($retryAfterDays) : Carbon::now();

            if ($retryFrom->isFuture()) {
                return;
            }

            // Reopen and request a new payment together: if Stripe cannot be
            // reached, both roll back and the next run tries again.
            $invoice->status = 'open';
            $invoice->save();

            $initiatePayment->execute((string) $invoice->id);
        });
    }
}
