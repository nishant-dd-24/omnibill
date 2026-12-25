<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Webhook\Http\Controllers;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Modules\Webhook\Domain\Models\WebhookEvent;
use Modules\Webhook\Infrastructure\Jobs\ProcessInboundWebhookJob;
use Tests\TestCase;

class StripeWebhookControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.stripe.webhook_secret' => 'whsec_test_secret']);
    }

    public function test_services_config_reads_the_webhook_secret_from_env(): void
    {
        // The controller reads services.stripe.webhook_secret; the shipped config
        // must fill that key from STRIPE_WEBHOOK_SECRET, not some other key.
        $_ENV['STRIPE_WEBHOOK_SECRET'] = $_SERVER['STRIPE_WEBHOOK_SECRET'] = 'whsec_from_env';

        try {
            /** @var array{stripe: array<string, mixed>} $services */
            $services = require base_path('config/services.php');
        } finally {
            unset($_ENV['STRIPE_WEBHOOK_SECRET'], $_SERVER['STRIPE_WEBHOOK_SECRET']);
        }

        $this->assertSame('whsec_from_env', $services['stripe']['webhook_secret'] ?? null);
    }

    public function test_it_handles_valid_webhook_and_dispatches_job(): void
    {
        Queue::fake();

        $payload = json_encode([
            'id' => 'evt_test_123',
            'type' => 'payment_intent.succeeded',
            'data' => [
                'object' => [
                    'id' => 'pi_test_123',
                ],
            ],
        ]);

        $timestamp = time();
        $secret = config('services.stripe.webhook_secret');
        // generate signature
        // The signature header format is: t=...,v1=...
        $signedPayload = $timestamp.'.'.$payload;
        $signature = hash_hmac('sha256', $signedPayload, $secret);
        $sigHeader = "t={$timestamp},v1={$signature}";

        $response = $this->call('POST', '/api/v1/webhooks/stripe', [], [], [], [
            'HTTP_Stripe-Signature' => $sigHeader,
            'CONTENT_TYPE' => 'application/json',
        ], $payload);

        $response->assertStatus(200);
        $response->assertJson(['status' => 'success']);

        $this->assertDatabaseHas('webhook_events', [
            'provider' => 'stripe',
            'provider_event_id' => 'evt_test_123',
            'event_type' => 'payment_intent.succeeded',
        ]);

        $event = WebhookEvent::where('provider_event_id', 'evt_test_123')->first();

        Queue::assertPushed(ProcessInboundWebhookJob::class, function ($job) use ($event) {
            return $job->webhookEventId === $event->id;
        });
    }

    public function test_it_rejects_invalid_signature(): void
    {
        Queue::fake();

        $payload = json_encode([
            'id' => 'evt_test_123',
            'type' => 'payment_intent.succeeded',
        ]);

        $response = $this->call('POST', '/api/v1/webhooks/stripe', [], [], [], [
            'HTTP_Stripe-Signature' => 'invalid_signature',
            'CONTENT_TYPE' => 'application/json',
        ], $payload);

        $response->assertStatus(400);
        $response->assertJson(['error' => 'Invalid signature']);

        $this->assertDatabaseMissing('webhook_events', [
            'provider_event_id' => 'evt_test_123',
        ]);

        Queue::assertNothingPushed();
    }

    public function test_it_fails_closed_when_webhook_secret_is_not_configured(): void
    {
        Queue::fake();
        config(['services.stripe.webhook_secret' => null]);

        $payload = json_encode([
            'id' => 'evt_unconfigured_secret',
            'type' => 'payment_intent.succeeded',
        ]);

        $response = $this->call('POST', '/api/v1/webhooks/stripe', [], [], [], [
            'HTTP_Stripe-Signature' => 'unused',
            'CONTENT_TYPE' => 'application/json',
        ], $payload);

        $response->assertStatus(500);
        $response->assertJson(['error' => 'Webhook secret not configured']);

        $this->assertDatabaseMissing('webhook_events', [
            'provider_event_id' => 'evt_unconfigured_secret',
        ]);

        Queue::assertNothingPushed();
    }

    public function test_it_handles_duplicate_events_idempotently(): void
    {
        Queue::fake();

        WebhookEvent::create([
            'provider' => 'stripe',
            'provider_event_id' => 'evt_test_123',
            'event_type' => 'payment_intent.succeeded',
            'payload' => ['id' => 'evt_test_123'],
        ]);

        $payload = json_encode([
            'id' => 'evt_test_123',
            'type' => 'payment_intent.succeeded',
        ]);

        $timestamp = time();
        $secret = config('services.stripe.webhook_secret');
        $signedPayload = $timestamp.'.'.$payload;
        $signature = hash_hmac('sha256', $signedPayload, $secret);
        $sigHeader = "t={$timestamp},v1={$signature}";

        $response = $this->call('POST', '/api/v1/webhooks/stripe', [], [], [], [
            'HTTP_Stripe-Signature' => $sigHeader,
            'CONTENT_TYPE' => 'application/json',
        ], $payload);

        $response->assertStatus(200);
        $response->assertJson(['status' => 'already processed']);

        // Should not push another job
        Queue::assertNothingPushed();
    }
}
