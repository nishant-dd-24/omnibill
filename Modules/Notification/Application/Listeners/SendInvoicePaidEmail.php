<?php

declare(strict_types=1);

namespace Modules\Notification\Application\Listeners;

use Modules\Invoice\Domain\Events\InvoicePaid;
use Modules\Notification\Infrastructure\Jobs\SendInvoicePaidEmailJob;

class SendInvoicePaidEmail
{
    public function handle(InvoicePaid $event): void
    {
        SendInvoicePaidEmailJob::dispatch((string) $event->invoice->tenant_id, (string) $event->invoice->id);
    }
}
