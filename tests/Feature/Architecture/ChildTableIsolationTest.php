<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Customer\Domain\Models\Customer;
use Modules\Invoice\Domain\Models\Invoice;
use Modules\Invoice\Domain\Models\InvoiceLineItem;
use Modules\Shared\Infrastructure\Database\PostgresRlsManager;
use Modules\Subscription\Domain\Models\Plan;
use Modules\Subscription\Domain\Models\Price;
use Modules\Subscription\Domain\Models\Subscription;
use Modules\Subscription\Domain\Models\SubscriptionItem;
use Modules\Tenant\Domain\Models\Tenant;
use Modules\Webhook\Domain\Models\WebhookEvent;

uses(RefreshDatabase::class);

// invoice_line_items and subscription_items hold a company's billing data, and
// webhook_events holds raw Stripe payloads for every company. The tenant
// rules in the database must cover them, not only their parent rows.

beforeEach(function () {
    $this->tenantA = Tenant::create(['name' => 'Tenant A', 'status' => 'Active']);
    $this->tenantB = Tenant::create(['name' => 'Tenant B', 'status' => 'Active']);

    $customer = Customer::create(['tenant_id' => $this->tenantA->id, 'name' => 'A', 'email' => 'a@example.com']);
    $this->invoice = Invoice::factory()->create(['tenant_id' => $this->tenantA->id, 'customer_id' => $customer->id]);
    $this->lineItem = InvoiceLineItem::factory()->create(['invoice_id' => $this->invoice->id]);

    $plan = Plan::factory()->create();
    $price = Price::factory()->create(['plan_id' => $plan->id]);
    $subscription = Subscription::withoutGlobalScopes()->create([
        'tenant_id' => $this->tenantA->id,
        'customer_id' => $customer->id,
        'plan_id' => $plan->id,
        'status' => 'active',
    ]);
    $this->subscriptionItem = SubscriptionItem::create([
        'subscription_id' => $subscription->id,
        'price_id' => $price->id,
        'quantity' => 1,
    ]);
});

it('gives line items and subscription items the company of their parent', function () {
    expect(DB::table('invoice_line_items')->where('id', $this->lineItem->id)->value('tenant_id'))->toBe($this->tenantA->id)
        ->and(DB::table('subscription_items')->where('id', $this->subscriptionItem->id)->value('tenant_id'))->toBe($this->tenantA->id);
});

it('shows the app role only its own company\'s line items and subscription items', function () {
    if (DB::getDriverName() !== 'pgsql') {
        $this->markTestSkipped('Row level security needs PostgreSQL: run composer test:pgsql.');
    }

    $rls = app(PostgresRlsManager::class);

    $this->asAppRole(function () use ($rls) {
        $rls->setTenantContext($this->tenantB->id);
        expect(DB::table('invoice_line_items')->count())->toBe(0)
            ->and(DB::table('subscription_items')->count())->toBe(0)
            ->and(DB::update('UPDATE invoice_line_items SET description = ?', ['Hacked']))->toBe(0);

        $rls->setTenantContext($this->tenantA->id);
        expect(DB::table('invoice_line_items')->count())->toBe(1)
            ->and(DB::table('subscription_items')->count())->toBe(1);

        $rls->clearTenantContext();
    });
});

it('keeps raw Stripe events away from the app role', function () {
    if (DB::getDriverName() !== 'pgsql') {
        $this->markTestSkipped('Row level security needs PostgreSQL: run composer test:pgsql.');
    }

    WebhookEvent::create([
        'provider' => 'stripe',
        'provider_event_id' => 'evt_'.Str::random(10),
        'event_type' => 'payment_intent.succeeded',
        'payload' => ['data' => ['object' => ['id' => 'pi_1']]],
    ]);

    $rls = app(PostgresRlsManager::class);

    $this->asAppRole(function () use ($rls) {
        $rls->setTenantContext($this->tenantA->id);
        expect(DB::table('webhook_events')->count())->toBe(0);
        $rls->clearTenantContext();

        expect(DB::table('webhook_events')->count())->toBe(0);

        $rls->executeBypassed(fn () => expect(DB::table('webhook_events')->count())->toBe(1));
    });
});

it('refuses a line item whose company differs from its invoice\'s', function () {
    if (DB::getDriverName() !== 'pgsql') {
        $this->markTestSkipped('The matching rule is a PostgreSQL constraint: run composer test:pgsql.');
    }

    $insert = fn () => DB::transaction(fn () => InvoiceLineItem::factory()->create([
        'invoice_id' => $this->invoice->id,
        'tenant_id' => $this->tenantB->id,
    ]));

    expect($insert)->toThrow(Exception::class, 'invoice_line_items_parent_tenant_foreign');
});
