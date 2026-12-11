<?php

declare(strict_types=1);

namespace Tests\Unit\Modules\Webhook\Infrastructure\Jobs;

use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Modules\Customer\Domain\Models\Customer;
use Modules\Payment\Application\Services\PaymentProcessor;
use Modules\Payment\Domain\Events\PaymentSucceeded;
use Modules\Payment\Domain\Models\Payment;
use Modules\Shared\Infrastructure\Database\PostgresRlsManager;
use Modules\Tenant\Domain\Models\Tenant;
use Modules\Webhook\Domain\Exceptions\PaymentNotFoundForWebhook;
use Modules\Webhook\Domain\Models\WebhookEvent;
use Modules\Webhook\Infrastructure\Jobs\ProcessInboundWebhookJob;
use Tests\TestCase;

class ProcessInboundWebhookJobTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Schema::disableForeignKeyConstraints();
    }

    public function test_it_processes_payment_intent_succeeded(): void
    {
        Event::fake([PaymentSucceeded::class]);

        $tenant = Tenant::create([
            'name' => 'Test Tenant',
            'status' => 'active',
        ]);

        $customer = Customer::create([
            'tenant_id' => $tenant->id,
            'name' => 'Test Customer',
            'email' => 'test@example.com',
            'status' => 'active',
        ]);

        // Create a Payment without global scopes since it uses TenantScoped
        $payment = Payment::withoutGlobalScopes()->create([
            'tenant_id' => $tenant->id,
            'invoice_id' => null,
            'customer_id' => $customer->id,
            'payment_method_id' => null,
            'stripe_payment_intent_id' => 'pi_test_123',
            'amount' => 1000,
            'currency' => 'usd',
            'status' => 'pending',
        ]);

        $webhookEvent = WebhookEvent::create([
            'provider' => 'stripe',
            'provider_event_id' => 'evt_test_123',
            'event_type' => 'payment_intent.succeeded',
            'payload' => [
                'data' => [
                    'object' => [
                        'id' => 'pi_test_123',
                    ],
                ],
            ],
        ]);

        $job = new ProcessInboundWebhookJob($webhookEvent->id);
        $job->handle(app(PostgresRlsManager::class), app(PaymentProcessor::class));

        $webhookEvent->refresh();
        $this->assertNotNull($webhookEvent->processed_at);

        Event::assertDispatched(PaymentSucceeded::class, function ($event) use ($payment, $tenant) {
            return $event->paymentId === $payment->id && $event->tenantId === $tenant->id;
        });
    }

    public function test_it_finds_the_payment_when_run_on_the_queue(): void
    {
        Event::fake([PaymentSucceeded::class]);
        $payment = $this->createPayment('pi_queued_123');
        $webhookEvent = $this->createPaymentSucceededEvent('evt_queued_123', 'pi_queued_123');

        // On the queue the job runs as the app's role, with no tenant set.
        dispatch_sync(new ProcessInboundWebhookJob($webhookEvent->id));

        $this->assertNotNull($webhookEvent->fresh()?->processed_at);
        Event::assertDispatched(PaymentSucceeded::class, fn ($event) => $event->paymentId === $payment->id
            && $event->tenantId === $payment->tenant_id);
    }

    public function test_it_does_not_mark_the_event_processed_when_no_payment_matches(): void
    {
        Event::fake([PaymentSucceeded::class]);
        $webhookEvent = $this->createPaymentSucceededEvent('evt_unknown_123', 'pi_unknown_123');

        try {
            (new ProcessInboundWebhookJob($webhookEvent->id))->handle(app(PostgresRlsManager::class), app(PaymentProcessor::class));
            $this->fail('Expected the job to fail so the queue retries it.');
        } catch (PaymentNotFoundForWebhook $e) {
            $this->assertStringContainsString('pi_unknown_123', $e->getMessage());
        }

        $this->assertNull($webhookEvent->fresh()?->processed_at);
        Event::assertNotDispatched(PaymentSucceeded::class);
    }

    private function createPayment(string $paymentIntentId): Payment
    {
        $tenant = Tenant::create(['name' => 'Queued Tenant', 'status' => 'active']);
        $customer = Customer::create([
            'tenant_id' => $tenant->id,
            'name' => 'Queued Customer',
            'email' => 'queued@example.com',
            'status' => 'active',
        ]);

        return Payment::withoutGlobalScopes()->create([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'stripe_payment_intent_id' => $paymentIntentId,
            'amount' => 1000,
            'currency' => 'usd',
            'status' => 'pending',
        ]);
    }

    private function createPaymentSucceededEvent(string $eventId, string $paymentIntentId): WebhookEvent
    {
        return WebhookEvent::create([
            'provider' => 'stripe',
            'provider_event_id' => $eventId,
            'event_type' => 'payment_intent.succeeded',
            'payload' => ['data' => ['object' => ['id' => $paymentIntentId]]],
        ]);
    }

    public function test_it_does_not_process_already_processed_event(): void
    {
        Event::fake([PaymentSucceeded::class]);

        $webhookEvent = WebhookEvent::create([
            'provider' => 'stripe',
            'provider_event_id' => 'evt_test_123',
            'event_type' => 'payment_intent.succeeded',
            'payload' => ['data' => ['object' => ['id' => 'pi_test_123']]],
            'processed_at' => Carbon::now(),
        ]);

        $job = new ProcessInboundWebhookJob($webhookEvent->id);
        $job->handle(app(PostgresRlsManager::class), app(PaymentProcessor::class));

        Event::assertNotDispatched(PaymentSucceeded::class);
    }
}
