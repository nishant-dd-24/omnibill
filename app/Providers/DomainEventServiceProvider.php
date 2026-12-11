<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Modules\Invoice\Application\Listeners\ApplySuccessfulPaymentToInvoice;
use Modules\Invoice\Application\Listeners\GeneratePdfForFinalizedInvoice;
use Modules\Invoice\Application\Listeners\MarkInvoicePaymentFailed;
use Modules\Invoice\Domain\Events\InvoiceFinalized;
use Modules\Invoice\Domain\Events\InvoicePaid;
use Modules\Invoice\Domain\Events\InvoicePaymentFailed;
use Modules\Notification\Application\Listeners\SendInvoicePaidEmail;
use Modules\Notification\Application\Listeners\SendPaymentFailedEmail;
use Modules\Payment\Domain\Events\PaymentFailed;
use Modules\Payment\Domain\Events\PaymentSucceeded;

/**
 * Connects the modules' domain events to the listeners that act on them.
 * Laravel only discovers listeners in app/Listeners, so the module
 * listeners are registered here.
 */
class DomainEventServiceProvider extends ServiceProvider
{
    /**
     * @var array<class-string, list<class-string>>
     */
    private const LISTENERS = [
        PaymentSucceeded::class => [ApplySuccessfulPaymentToInvoice::class],
        PaymentFailed::class => [MarkInvoicePaymentFailed::class],
        InvoiceFinalized::class => [GeneratePdfForFinalizedInvoice::class],
        InvoicePaid::class => [SendInvoicePaidEmail::class],
        InvoicePaymentFailed::class => [SendPaymentFailedEmail::class],
    ];

    public function boot(): void
    {
        foreach (self::LISTENERS as $event => $listeners) {
            foreach ($listeners as $listener) {
                Event::listen($event, $listener);
            }
        }
    }
}
