<?php

declare(strict_types=1);

use Modules\Payment\Infrastructure\Adapters\StripeAdapter;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Stripe\Webhook;

/**
 * Stands in for Stripe's HTTP client: records each request and answers with
 * a canned body, so nothing reaches Stripe.
 */
final class RecordingStripeClient implements ClientInterface
{
    /** @var list<array{method: string, url: string, headers: array<int, string>, params: array<string, mixed>}> */
    public array $requests = [];

    /** @param list<array<string, mixed>> $responses */
    public function __construct(private array $responses) {}

    public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
    {
        $this->requests[] = ['method' => $method, 'url' => $absUrl, 'headers' => $headers, 'params' => $params];

        return [json_encode(array_shift($this->responses)), 200, []];
    }
}

/** @param array<int, string> $headers */
function stripeHeader(array $headers, string $name): ?string
{
    foreach ($headers as $header) {
        [$key, $value] = array_map('trim', explode(':', $header, 2));
        if (strcasecmp($key, $name) === 0) {
            return $value;
        }
    }

    return null;
}

beforeEach(function () {
    config(['services.stripe.secret' => 'sk_test_not_a_real_key']);
});

afterEach(function () {
    ApiRequestor::setHttpClient(null);
});

it('creates a customer and a payment intent on Stripe API version 2026-11-18.endive', function () {
    $client = new RecordingStripeClient([
        ['id' => 'cus_123', 'object' => 'customer'],
        ['id' => 'pi_123', 'object' => 'payment_intent', 'client_secret' => 'pi_123_secret_abc'],
    ]);
    ApiRequestor::setHttpClient($client);

    $adapter = new StripeAdapter;

    expect($adapter->createCustomer('ana@example.com', 'Ana', ['tenant_id' => 't1']))->toBe('cus_123')
        ->and($adapter->createPaymentIntent(1250, 'usd', 'cus_123', ['invoice_id' => 'inv_1']))->toBe('pi_123_secret_abc');

    [$customer, $intent] = $client->requests;

    expect($customer['method'])->toBe('post')
        ->and($customer['url'])->toBe('https://api.stripe.com/v1/customers')
        ->and($customer['params'])->toMatchArray(['email' => 'ana@example.com', 'name' => 'Ana'])
        ->and($intent['url'])->toBe('https://api.stripe.com/v1/payment_intents')
        ->and($intent['params'])->toMatchArray(['amount' => 1250, 'currency' => 'usd', 'customer' => 'cus_123'])
        ->and(stripeHeader($customer['headers'], 'Stripe-Version'))->toBe('2026-11-18.endive')
        ->and(stripeHeader($intent['headers'], 'Stripe-Version'))->toBe('2026-11-18.endive');
});

it('verifies a signed Stripe webhook and reads the fields the app uses', function () {
    $payload = json_encode([
        'id' => 'evt_1',
        'object' => 'event',
        'type' => 'payment_intent.payment_failed',
        'data' => ['object' => ['id' => 'pi_1', 'object' => 'payment_intent', 'last_payment_error' => ['message' => 'Card declined']]],
    ], JSON_THROW_ON_ERROR);
    $timestamp = time();
    $signature = hash_hmac('sha256', "{$timestamp}.{$payload}", 'whsec_test');

    $event = Webhook::constructEvent($payload, "t={$timestamp},v1={$signature}", 'whsec_test');

    expect($event->id)->toBe('evt_1')
        ->and($event->type)->toBe('payment_intent.payment_failed')
        ->and($event->data->object->id)->toBe('pi_1')
        ->and($event->data->object->last_payment_error->message)->toBe('Card declined');
});
