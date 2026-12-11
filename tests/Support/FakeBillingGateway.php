<?php

declare(strict_types=1);

namespace Tests\Support;

use Modules\Subscription\Application\Adapters\BillingGatewayInterface;

/**
 * Stands in for Stripe in tests: nothing is sent and nobody is charged.
 * It records the payment intents it was asked to create.
 */
class FakeBillingGateway implements BillingGatewayInterface
{
    /** @var list<array{amount: int|float, currency: string, customer: string, metadata: array<string, string>}> */
    public array $paymentIntents = [];

    private int $customers = 0;

    public function createCustomer(string $email, string $name, array $metadata = []): string
    {
        $this->customers++;

        return 'cus_fake_'.$this->customers;
    }

    public function createPaymentIntent($amount, string $currency, string $customerId, array $metadata = []): string
    {
        $this->paymentIntents[] = [
            'amount' => $amount,
            'currency' => $currency,
            'customer' => $customerId,
            'metadata' => $metadata,
        ];

        return 'pi_fake_'.count($this->paymentIntents).'_secret_fake';
    }
}
