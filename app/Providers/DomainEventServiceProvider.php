<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Modules\Invoice\Application\Listeners\ApplySuccessfulPaymentToInvoice;
use Modules\Invoice\Application\Listeners\BillSubscriptionPeriod;
use Modules\Invoice\Application\Listeners\GeneratePdfForFinalizedInvoice;
use Modules\Invoice\Application\Listeners\MarkInvoicePaymentFailed;
use Modules\Invoice\Application\Listeners\UpdateSubscriptionFromInvoice;
use Modules\Invoice\Domain\Events\InvoiceFinalized;
use Modules\Invoice\Domain\Events\InvoicePaid;
use Modules\Invoice\Domain\Events\InvoicePaymentFailed;
use Modules\Invoice\Domain\Events\InvoiceUncollectible;
use Modules\Notification\Application\Listeners\SendInvoicePaidEmail;
use Modules\Notification\Application\Listeners\SendPaymentFailedEmail;
use Modules\Payment\Application\Listeners\RequestPaymentForFinalizedInvoice;
use Modules\Payment\Domain\Events\PaymentFailed;
use Modules\Payment\Domain\Events\PaymentSucceeded;
use Modules\Subscription\Domain\Events\SubscriptionActivated;
use Modules\Subscription\Domain\Events\SubscriptionCancelled;
use Modules\Subscription\Domain\Events\SubscriptionPastDue;
use Modules\Subscription\Domain\Events\SubscriptionRenewed;
use Modules\Webhook\Application\Listeners\RecordOutboundWebhook;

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
        // Payment results
        PaymentSucceeded::class => [ApplySuccessfulPaymentToInvoice::class],
        PaymentFailed::class => [MarkInvoicePaymentFailed::class],
        InvoicePaid::class => [SendInvoicePaidEmail::class, UpdateSubscriptionFromInvoice::class, RecordOutboundWebhook::class],
        InvoicePaymentFailed::class => [SendPaymentFailedEmail::class, UpdateSubscriptionFromInvoice::class, RecordOutboundWebhook::class],
        InvoiceUncollectible::class => [UpdateSubscriptionFromInvoice::class],

        // Renewal cycle: bill each period, then request payment
        SubscriptionActivated::class => [BillSubscriptionPeriod::class, RecordOutboundWebhook::class],
        SubscriptionRenewed::class => [BillSubscriptionPeriod::class],
        InvoiceFinalized::class => [GeneratePdfForFinalizedInvoice::class, RequestPaymentForFinalizedInvoice::class, RecordOutboundWebhook::class],

        // Outbound webhooks to the company's own endpoint, sent through the outbox
        SubscriptionPastDue::class => [RecordOutboundWebhook::class],
        SubscriptionCancelled::class => [RecordOutboundWebhook::class],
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
