<?php

declare(strict_types=1);

namespace Modules\Invoice\Infrastructure\Jobs;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Invoice\Application\Adapters\InvoiceRendererInterface;
use Modules\Invoice\Domain\Models\Invoice;
use Modules\Shared\Infrastructure\Jobs\TenantAwareJob;
use RuntimeException;

class GenerateInvoicePdfJob extends TenantAwareJob
{
    public int $tries = 3;

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [30, 300];
    }

    public function __construct(
        string $tenantId,
        public readonly string $invoiceId
    ) {
        parent::__construct($tenantId);
    }

    public function handle(InvoiceRendererInterface $renderer): void
    {
        $invoice = Invoice::findOrFail($this->invoiceId);

        $pdfBytes = $renderer->render($invoice);

        $path = sprintf('invoices/%s/%s-%s.pdf', $this->tenantId, $invoice->number, Str::random(8));

        // The s3 disk returns false on a failed write instead of throwing.
        // Fail the job so the queue retries it, rather than saving a link to
        // a file that is not there.
        if (! Storage::disk('s3')->put($path, $pdfBytes)) {
            throw new RuntimeException(sprintf('Could not save the PDF for invoice %s to the s3 disk.', $invoice->id));
        }

        $invoice->update([
            'pdf_url' => $path,
        ]);
    }
}
