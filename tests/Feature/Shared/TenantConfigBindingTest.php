<?php

use Illuminate\Support\Str;
use Modules\Shared\Domain\Context\CurrentTenant;
use Modules\Shared\Domain\Context\TenantConfig;
use Modules\Shared\Domain\Contracts\GetTenantSettings;
use Modules\Tenant\Infrastructure\Fake\InMemoryTenantSettings;

// A queue worker (or Octane) keeps one container for many jobs, and each
// job binds its own CurrentTenant. TenantConfig must read the settings of
// the tenant bound now, not of the first tenant it was built for.
it('reads the settings of the tenant that is current now', function () {
    $tenantA = (string) Str::uuid();
    $tenantB = (string) Str::uuid();

    $settings = new InMemoryTenantSettings;
    $settings->setForTenant($tenantA, ['rate_limit' => 100]);
    $settings->setForTenant($tenantB, ['rate_limit' => 5000]);
    app()->instance(GetTenantSettings::class, $settings);

    app()->instance(CurrentTenant::class, new CurrentTenant($tenantA));
    expect(app(TenantConfig::class)->get('rate_limit'))->toBe(100);

    app()->instance(CurrentTenant::class, new CurrentTenant($tenantB));
    expect(app(TenantConfig::class)->get('rate_limit'))->toBe(5000);
});
