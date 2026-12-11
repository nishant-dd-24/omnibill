<?php

declare(strict_types=1);

namespace Modules\Payment\Application\Listeners;

use Modules\Invoice\Domain\Events\InvoiceFinalized;
use Modules\Payment\Infrastructure\Jobs\InitiateInvoicePaymentJob;

class RequestPaymentForFinalizedInvoice
{
    public function handle(InvoiceFinalized $event): void
    {
        InitiateInvoicePaymentJob::dispatch((string) $event->invoice->tenant_id, (string) $event->invoice->id);
    }
}
