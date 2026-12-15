<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Customer\Domain\Models\Customer;
use Modules\Invoice\Application\Services\GenerateDraftInvoiceService;
use Modules\Shared\Domain\Context\CurrentTenant;
use Modules\Subscription\Domain\Models\Plan;
use Modules\Subscription\Domain\Models\Subscription;
use Modules\Tenant\Domain\Models\Tenant;

uses(RefreshDatabase::class);

it('generates a draft invoice with line items', function () {
    $service = app(GenerateDraftInvoiceService::class);

    $tenant = Tenant::create(['name' => 'Test Tenant', 'status' => 'Active']);
    app()->instance(CurrentTenant::class, new CurrentTenant((string) $tenant->id));
    $customer = Customer::factory()->create(['tenant_id' => $tenant->id]);
    $plan = Plan::factory()->create();
    $subscription = Subscription::create([
        'tenant_id' => $tenant->id,
        'customer_id' => $customer->id,
        'plan_id' => $plan->id,
        'status' => 'active',
    ]);

    $tenantId = $tenant->id;
    $customerId = $customer->id;
    $subscriptionId = $subscription->id;

    $lineItemsData = [
        [
            'description' => 'Test Item 1',
            'quantity' => 2,
            'unit_amount' => 1000,
            'tax_amount' => 200,
        ],
        [
            'description' => 'Test Item 2',
            'quantity' => 1,
            'unit_amount' => 500,
            'tax_amount' => 50,
        ],
    ];

    $invoice = $service->execute($tenantId, $customerId, $subscriptionId, $lineItemsData, 'USD');

    expect($invoice->status)->toBe('draft')
        ->and($invoice->currency)->toBe('USD')
        ->and($invoice->subtotal)->toBe(2500)
        ->and($invoice->tax_total)->toBe(250)
        ->and($invoice->total)->toBe(2750)
        ->and($invoice->lineItems)->toHaveCount(2);
});
