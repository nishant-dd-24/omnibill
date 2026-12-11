<?php

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Modules\Customer\Domain\Models\Customer;
use Modules\IdentityAccess\Domain\Enums\Role;
use Modules\IdentityAccess\Domain\Models\User;
use Modules\Invoice\Domain\Models\Invoice;
use Modules\Payment\Domain\Models\Payment;
use Modules\Shared\Domain\Scopes\TenantScope;
use Modules\Subscription\Application\Adapters\BillingGatewayInterface;
use Modules\Subscription\Domain\Models\Plan;
use Modules\Subscription\Domain\Models\Price;
use Modules\Subscription\Domain\Models\Subscription;
use Modules\Subscription\Domain\Models\SubscriptionItem;
use Modules\Tenant\Domain\Models\Tenant;
use Modules\Webhook\Domain\Models\WebhookEvent;
use Modules\Webhook\Infrastructure\Jobs\ProcessInboundWebhookJob;

uses(RefreshDatabase::class);

beforeEach(function () {
    Mail::fake();
    Carbon::setTestNow('2026-03-15 10:00:00');

    $this->tenant = Tenant::create(['name' => 'Renewing Tenant', 'status' => 'Active']);
    $this->customer = Customer::create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Renewing Customer',
        'email' => 'renew@example.com',
    ]);
    $this->plan = Plan::factory()->create(['name' => 'Team', 'is_active' => true]);
    $this->price = Price::factory()->create([
        'plan_id' => $this->plan->id,
        'amount' => 2500,
        'currency' => 'USD',
        'interval' => 'month',
        'interval_count' => 1,
    ]);
    $this->gateway = app(BillingGatewayInterface::class);
});

afterEach(fn () => Carbon::setTestNow());

function subscriptionInvoices(string $subscriptionId)
{
    return Invoice::withoutGlobalScope(TenantScope::class)
        ->where('subscription_id', $subscriptionId)
        ->orderBy('created_at')
        ->get();
}

function makeDueSubscription(object $test, array $overrides = []): Subscription
{
    $subscription = Subscription::withoutGlobalScopes()->create(array_merge([
        'tenant_id' => $test->tenant->id,
        'customer_id' => $test->customer->id,
        'plan_id' => $test->plan->id,
        'status' => 'active',
        'current_period_start' => '2026-02-14 09:00:00',
        'current_period_end' => '2026-03-14 09:00:00',
    ], $overrides));
    SubscriptionItem::create([
        'subscription_id' => $subscription->id,
        'price_id' => $test->price->id,
        'quantity' => 2,
    ]);

    return $subscription;
}

function failPayment(Payment $payment): void
{
    $event = WebhookEvent::create([
        'provider' => 'stripe',
        'provider_event_id' => 'evt_'.Str::random(10),
        'event_type' => 'payment_intent.payment_failed',
        'payload' => ['data' => ['object' => ['id' => $payment->stripe_payment_intent_id]]],
    ]);
    dispatch_sync(new ProcessInboundWebhookJob($event->id));
}

it('bills the first period when a subscription starts', function () {
    $user = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $user->roles()->create(['role' => Role::TENANT_USER->value]);

    $response = $this->actingAs($user)
        ->withHeaders(['X-Tenant-ID' => $this->tenant->id, 'Idempotency-Key' => (string) Str::uuid()])
        ->postJson('/api/v1/subscriptions', [
            'customer_id' => $this->customer->id,
            'plan_id' => $this->plan->id,
            'items' => [['price_id' => $this->price->id, 'quantity' => 2]],
        ]);
    $response->assertStatus(201);

    $subscription = Subscription::withoutGlobalScopes()->find($response->json('data.id'));
    expect($subscription->current_period_start->toDateTimeString())->toBe('2026-03-15 10:00:00')
        ->and($subscription->current_period_end->toDateTimeString())->toBe('2026-04-15 10:00:00');

    $invoices = subscriptionInvoices($subscription->id);
    expect($invoices)->toHaveCount(1)
        ->and($invoices[0]->status)->toBe('open')
        ->and($invoices[0]->total)->toBe(5000)
        ->and($invoices[0]->amount_due)->toBe(5000)
        ->and($invoices[0]->pdf_url)->not->toBeNull();

    // A payment is requested from Stripe for the invoice (faked in tests).
    expect($this->gateway->paymentIntents)->toHaveCount(1)
        ->and($this->gateway->paymentIntents[0]['amount'])->toBe(5000)
        ->and(Payment::withoutGlobalScopes()->where('invoice_id', $invoices[0]->id)->value('status'))->toBe('pending');
});

it('renews a subscription whose period has ended, once', function () {
    $subscription = makeDueSubscription($this);

    $this->artisan('omnibill:renew-subscriptions')->assertSuccessful();
    $this->artisan('omnibill:renew-subscriptions')->assertSuccessful();

    $subscription = Subscription::withoutGlobalScopes()->find($subscription->id);
    expect($subscription->status)->toBe('active')
        ->and($subscription->current_period_start->toDateTimeString())->toBe('2026-03-14 09:00:00')
        ->and($subscription->current_period_end->toDateTimeString())->toBe('2026-04-14 09:00:00');

    $invoices = subscriptionInvoices($subscription->id);
    expect($invoices)->toHaveCount(1)
        ->and($invoices[0]->status)->toBe('open')
        ->and($invoices[0]->total)->toBe(5000);
    expect($this->gateway->paymentIntents)->toHaveCount(1);
});

it('leaves subscriptions that are not due alone', function () {
    $subscription = makeDueSubscription($this, ['current_period_end' => '2026-03-20 09:00:00']);

    $this->artisan('omnibill:renew-subscriptions')->assertSuccessful();

    expect(subscriptionInvoices($subscription->id))->toHaveCount(0);
});

it('ends a subscription set to cancel at the end of its period, without billing it', function () {
    $subscription = makeDueSubscription($this, ['cancel_at_period_end' => true]);

    $this->artisan('omnibill:renew-subscriptions')->assertSuccessful();

    expect(Subscription::withoutGlobalScopes()->find($subscription->id)->status)->toBe('canceled')
        ->and(subscriptionInvoices($subscription->id))->toHaveCount(0);
});

it('marks the subscription past due when its invoice is not paid, and active again once it is', function () {
    $subscription = makeDueSubscription($this);
    $this->artisan('omnibill:renew-subscriptions')->assertSuccessful();
    $invoice = subscriptionInvoices($subscription->id)->first();
    $payment = Payment::withoutGlobalScopes()->where('invoice_id', $invoice->id)->first();

    failPayment($payment);

    expect(Subscription::withoutGlobalScopes()->find($subscription->id)->status)->toBe('past_due');

    // A later payment for the invoice succeeds.
    $retry = Payment::withoutGlobalScopes()->create([
        'tenant_id' => $this->tenant->id,
        'invoice_id' => $invoice->id,
        'customer_id' => $this->customer->id,
        'stripe_payment_intent_id' => 'pi_retry_ok',
        'amount' => 5000,
        'currency' => 'USD',
        'status' => 'pending',
    ]);
    $event = WebhookEvent::create([
        'provider' => 'stripe',
        'provider_event_id' => 'evt_retry_ok',
        'event_type' => 'payment_intent.succeeded',
        'payload' => ['data' => ['object' => ['id' => $retry->stripe_payment_intent_id]]],
    ]);
    dispatch_sync(new ProcessInboundWebhookJob($event->id));

    expect(Invoice::withoutGlobalScope(TenantScope::class)->find($invoice->id)->status)->toBe('paid')
        ->and(Subscription::withoutGlobalScopes()->find($subscription->id)->status)->toBe('active');
});

it('asks for payment again a few days after a failure', function () {
    $subscription = makeDueSubscription($this);
    $this->artisan('omnibill:renew-subscriptions')->assertSuccessful();
    $invoice = subscriptionInvoices($subscription->id)->first();
    failPayment(Payment::withoutGlobalScopes()->where('invoice_id', $invoice->id)->first());

    // Too soon: nothing happens.
    Carbon::setTestNow('2026-03-16 10:00:00');
    $this->artisan('omnibill:orchestrate-dunning')->assertSuccessful();
    expect(Invoice::withoutGlobalScope(TenantScope::class)->find($invoice->id)->status)->toBe('payment_failed');

    Carbon::setTestNow('2026-03-19 10:00:00');
    $this->artisan('omnibill:orchestrate-dunning')->assertSuccessful();

    expect(Invoice::withoutGlobalScope(TenantScope::class)->find($invoice->id)->status)->toBe('open')
        ->and(Payment::withoutGlobalScopes()->where('invoice_id', $invoice->id)->where('status', 'pending')->count())->toBe(1)
        ->and($this->gateway->paymentIntents)->toHaveCount(2);
});

it('gives up after the last attempt fails: invoice uncollectible, subscription ended', function () {
    $subscription = makeDueSubscription($this);
    $this->artisan('omnibill:renew-subscriptions')->assertSuccessful();
    $invoice = subscriptionInvoices($subscription->id)->first();

    foreach (['2026-03-19 10:00:00', '2026-03-23 10:00:00', '2026-03-27 10:00:00'] as $day) {
        $pending = Payment::withoutGlobalScopes()->where('invoice_id', $invoice->id)->where('status', 'pending')->first();
        failPayment($pending);
        Carbon::setTestNow($day);
        $this->artisan('omnibill:orchestrate-dunning')->assertSuccessful();
    }

    expect(Payment::withoutGlobalScopes()->where('invoice_id', $invoice->id)->where('status', 'failed')->count())->toBe(3)
        ->and(Invoice::withoutGlobalScope(TenantScope::class)->find($invoice->id)->status)->toBe('uncollectible')
        ->and(Subscription::withoutGlobalScopes()->find($subscription->id)->status)->toBe('canceled');
});

it('schedules renewals and dunning', function () {
    $commands = collect(app(Schedule::class)->events())->map(fn ($event) => $event->command)->implode("\n");

    expect($commands)->toContain('omnibill:renew-subscriptions')
        ->and($commands)->toContain('omnibill:orchestrate-dunning');
});
