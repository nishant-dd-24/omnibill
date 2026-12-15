<?php

declare(strict_types=1);

namespace Modules\Invoice\Application\Services;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Modules\Invoice\Application\Data\InvoiceData;
use Modules\Invoice\Domain\Models\Invoice;

/**
 * What other modules may read about invoices, without the Invoice model.
 */
class InvoiceDirectory
{
    /**
     * @throws ModelNotFoundException when there is no such invoice
     */
    public function get(string $invoiceId): InvoiceData
    {
        return $this->data(Invoice::query()->findOrFail($invoiceId));
    }

    public function find(string $invoiceId): ?InvoiceData
    {
        $invoice = Invoice::query()->find($invoiceId);

        return $invoice instanceof Invoice ? $this->data($invoice) : null;
    }

    /**
     * Whether the subscription has an invoice, other than the one given,
     * whose payment failed and is still unpaid.
     */
    public function subscriptionHasOtherFailedInvoices(string $subscriptionId, string $exceptInvoiceId): bool
    {
        return Invoice::query()
            ->where('subscription_id', $subscriptionId)
            ->whereKeyNot($exceptInvoiceId)
            ->where('status', 'payment_failed')
            ->exists();
    }

    private function data(Invoice $invoice): InvoiceData
    {
        return new InvoiceData(
            id: (string) $invoice->id,
            tenantId: (string) $invoice->tenant_id,
            customerId: (string) $invoice->customer_id,
            subscriptionId: $invoice->subscription_id !== null ? (string) $invoice->subscription_id : null,
            number: (string) $invoice->number,
            status: (string) $invoice->status,
            currency: (string) $invoice->currency,
            total: (int) $invoice->total,
            amountPaid: (int) $invoice->amount_paid,
            amountDue: (int) $invoice->amount_due,
            finalizedAt: $this->date($invoice->finalized_at),
            paidAt: $this->date($invoice->paid_at),
        );
    }

    private function date(mixed $value): ?CarbonImmutable
    {
        return $value instanceof DateTimeInterface ? CarbonImmutable::instance($value) : null;
    }
}
