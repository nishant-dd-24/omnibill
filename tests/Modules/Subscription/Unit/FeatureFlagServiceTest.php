<?php

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Modules\Subscription\Application\Services\CatalogService;
use Modules\Subscription\Application\Services\FeatureFlagService;
use Modules\Subscription\Domain\Models\Plan;
use Modules\Tenant\Application\Services\TenantDirectory;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    Cache::clear();
});

it('checks if tenant has feature', function () {
    $plan = new Plan([
        'features' => ['advanced_reporting' => true, 'max_users' => 5],
        'is_active' => true,
    ]);
    $plan->id = 'plan-123';

    // The catalog lists that plan.
    $catalogService = Mockery::mock(CatalogService::class)->makePartial();
    $catalogService->shouldReceive('getActivePlans')->andReturn(Collection::make([$plan]));

    // The tenant is on plan-123.
    $tenants = Mockery::mock(TenantDirectory::class);
    $tenants->shouldReceive('planIdFor')->with('tenant-123')->andReturn('plan-123');

    $service = new FeatureFlagService($catalogService, $tenants);

    expect($service->hasFeature('tenant-123', 'advanced_reporting'))->toBeTrue();
    expect($service->hasFeature('tenant-123', 'missing_feature'))->toBeFalse();
    expect($service->getFeatureValue('tenant-123', 'max_users'))->toBe(5);
});
