<?php

declare(strict_types=1);

namespace Modules\Payment\Application\Services;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Customer\Application\Services\CustomerDirectory;
use Modules\Invoice\Application\Services\InvoiceDirectory;
use Modules\Payment\Application\Adapters\BillingGatewayInterface;
use Modules\Payment\Domain\Models\Payment;
use Modules\Payment\Domain\Models\PaymentAttempt;

class InitiatePaymentService
{
    public function __construct(
        private readonly BillingGatewayInterface $gateway,
        private readonly CustomerDirectory $customers,
        private readonly InvoiceDirectory $invoices,
    ) {}

    public function execute(string $invoiceId): string
    {
        $invoice = $this->invoices->get($invoiceId);

        if (! $invoice->isOpen()) {
            throw new InvalidArgumentException('Invoice is not in open state.');
        }

        $customer = $this->customers->get($invoice->customerId);
        $stripeId = $customer->stripeId;

        if ($stripeId === null) {
            $stripeId = $this->gateway->createCustomer(
                $customer->email,
                $customer->name,
                ['tenant_id' => $customer->tenantId]
            );
            $this->customers->recordStripeId($customer->id, $stripeId);
        }

        $clientSecret = $this->gateway->createPaymentIntent(
            $invoice->amountDue,
            $invoice->currency,
            $stripeId,
            [
                'invoice_id' => $invoice->id,
                'tenant_id' => $invoice->tenantId,
            ]
        );

        $intentParts = explode('_secret_', $clientSecret);
        $intentId = $intentParts[0];

        DB::transaction(function () use ($invoice, $customer, $intentId) {
            $payment = Payment::create([
                'tenant_id' => $invoice->tenantId,
                'invoice_id' => $invoice->id,
                'customer_id' => $customer->id,
                'amount' => $invoice->amountDue,
                'currency' => $invoice->currency,
                'stripe_payment_intent_id' => $intentId,
                'status' => 'pending',
            ]);

            PaymentAttempt::create([
                'tenant_id' => $invoice->tenantId,
                'payment_id' => $payment->id,
                'attempt_number' => 1,
                'status' => 'pending',
                'attempted_at' => now(),
            ]);
        });

        return $clientSecret;
    }
}
