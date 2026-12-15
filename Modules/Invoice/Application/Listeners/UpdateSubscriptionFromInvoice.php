<?php

declare(strict_types=1);

namespace Modules\Invoice\Application\Listeners;

use Modules\Invoice\Application\Services\InvoiceDirectory;
use Modules\Invoice\Domain\Events\InvoicePaid;
use Modules\Invoice\Domain\Events\InvoicePaymentFailed;
use Modules\Invoice\Domain\Events\InvoiceUncollectible;
use Modules\Subscription\Application\Services\SubscriptionPaymentStatus;

/**
 * Keeps a subscription's status in step with its invoices: past due while
 * an invoice is unpaid, active again once it is paid, and ended when the
 * invoice is given up on.
 */
class UpdateSubscriptionFromInvoice
{
    public function __construct(
        private readonly SubscriptionPaymentStatus $subscriptions,
        private readonly InvoiceDirectory $invoices,
    ) {}

    public function handle(InvoicePaid|InvoicePaymentFailed|InvoiceUncollectible $event): void
    {
        $subscriptionId = $event->subscriptionId;

        if ($subscriptionId === null) {
            return;
        }

        if ($event instanceof InvoicePaymentFailed) {
            $this->subscriptions->markPastDue($subscriptionId);
        } elseif ($event instanceof InvoicePaid) {
            // Stay past due while another invoice's payment is still failing.
            if (! $this->invoices->subscriptionHasOtherFailedInvoices($subscriptionId, $event->invoiceId)) {
                $this->subscriptions->reactivate($subscriptionId);
            }
        } else {
            $this->subscriptions->endForNonPayment($subscriptionId);
        }
    }
}
