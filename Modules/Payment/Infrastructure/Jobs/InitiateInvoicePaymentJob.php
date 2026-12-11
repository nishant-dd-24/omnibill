<?php

declare(strict_types=1);

namespace Modules\Payment\Infrastructure\Jobs;

use Modules\Invoice\Domain\Models\Invoice;
use Modules\Payment\Application\Services\InitiatePaymentService;
use Modules\Payment\Domain\Models\Payment;
use Modules\Shared\Infrastructure\Jobs\TenantAwareJob;

/**
 * Asks Stripe for a payment intent for an open invoice. This does not charge
 * anyone: the customer confirms the intent. An invoice that already has a
 * pending payment is skipped, so a repeated job does not ask twice.
 */
class InitiateInvoicePaymentJob extends TenantAwareJob
{
    public int $tries = 3;

    public function __construct(
        string $tenantId,
        public readonly string $invoiceId
    ) {
        parent::__construct($tenantId);
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [30, 300];
    }

    public function handle(InitiatePaymentService $initiatePayment): void
    {
        $invoice = Invoice::find($this->invoiceId);

        if (! $invoice || $invoice->status !== 'open' || (int) $invoice->amount_due <= 0) {
            return;
        }

        $alreadyRequested = Payment::where('invoice_id', $invoice->id)
            ->whereIn('status', ['pending', 'processing'])
            ->exists();

        if ($alreadyRequested) {
            return;
        }

        $initiatePayment->execute((string) $invoice->id);
    }
}
