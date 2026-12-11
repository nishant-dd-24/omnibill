<?php

declare(strict_types=1);

namespace Modules\Invoice\Application\Listeners;

use Modules\Invoice\Domain\Events\InvoiceFinalized;
use Modules\Invoice\Infrastructure\Jobs\GenerateInvoicePdfJob;

class GeneratePdfForFinalizedInvoice
{
    public function handle(InvoiceFinalized $event): void
    {
        GenerateInvoicePdfJob::dispatch((string) $event->invoice->tenant_id, (string) $event->invoice->id);
    }
}
