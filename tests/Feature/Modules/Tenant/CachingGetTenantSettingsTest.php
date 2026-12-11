<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Shared\Domain\Context\CurrentTenant;
use Modules\Tenant\Domain\Models\Tenant;
use Modules\Tenant\Infrastructure\CachingGetTenantSettings;

uses(RefreshDatabase::class);

it('returns the tenant\'s settings themselves, as the contract says', function () {
    $tenant = Tenant::create(['name' => 'Settings Tenant', 'status' => 'Active']);
    $tenant->settings()->create(['settings' => ['webhook_url' => 'https://hooks.example.com/x', 'rate_limit' => 50]]);

    // As in a tenant's job, which is where the settings are read.
    app()->instance(CurrentTenant::class, new CurrentTenant($tenant->id));
    $settings = (new CachingGetTenantSettings)->execute($tenant->id);

    // PostgreSQL's jsonb keeps keys in its own order, so compare without order.
    expect($settings)->toEqual(['webhook_url' => 'https://hooks.example.com/x', 'rate_limit' => 50]);
});

it('returns an empty array for a tenant with no settings', function () {
    $tenant = Tenant::create(['name' => 'Bare Tenant', 'status' => 'Active']);

    expect((new CachingGetTenantSettings)->execute($tenant->id))->toBe([]);
});
