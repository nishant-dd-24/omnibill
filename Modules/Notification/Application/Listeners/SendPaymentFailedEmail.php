<?php

declare(strict_types=1);

namespace Modules\Notification\Application\Listeners;

use Modules\Invoice\Domain\Events\InvoicePaymentFailed;
use Modules\Notification\Infrastructure\Jobs\SendPaymentFailedEmailJob;

class SendPaymentFailedEmail
{
    public function handle(InvoicePaymentFailed $event): void
    {
        SendPaymentFailedEmailJob::dispatch((string) $event->invoice->tenant_id, (string) $event->invoice->id);
    }
}
