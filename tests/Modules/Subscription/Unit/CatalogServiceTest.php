<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Modules\Subscription\Application\Services\CatalogService;
use Modules\Subscription\Domain\Models\Plan;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    Cache::clear();
});

it('caches the active plans', function () {
    $service = new CatalogService;
    Plan::factory()->create(['is_active' => true, 'name' => 'Test Plan']);

    $plans = $service->getActivePlans();
    expect($plans)->toHaveCount(1);

    // Saving a Plan clears the cache (Plan::booted), so add this one without
    // model events to prove the second read is served from the cache.
    Plan::withoutEvents(fn () => Plan::factory()->create(['is_active' => true, 'name' => 'Test Plan 2']));

    $cachedPlans = $service->getActivePlans();
    expect($cachedPlans)->toHaveCount(1);

    $service->clearCache();
    $clearedPlans = $service->getActivePlans();
    expect($clearedPlans)->toHaveCount(2);
});

it('clears the cached plans when a plan is saved', function () {
    $service = new CatalogService;
    Plan::factory()->create(['is_active' => true, 'name' => 'Test Plan']);
    expect($service->getActivePlans())->toHaveCount(1);

    Plan::factory()->create(['is_active' => true, 'name' => 'Test Plan 2']);

    expect($service->getActivePlans())->toHaveCount(2);
});

it('gets plan by id', function () {
    $service = new CatalogService;
    $plan = Plan::factory()->create(['is_active' => true]);

    $found = $service->getPlanById($plan->id);

    expect($found)->not->toBeNull()
        ->and($found?->id)->toBe($plan->id);
});

it('reads the cached plans back from a cache that stores them as text', function () {
    // Redis, file and database caches serialize what they store; the array
    // cache used by the other tests does not.
    config(['cache.default' => 'file']);
    Cache::clear();
    Plan::factory()->create(['is_active' => true, 'name' => 'Test Plan']);
    $service = new CatalogService;

    $service->getActivePlans();
    $cachedPlans = $service->getActivePlans();

    expect($cachedPlans)->toHaveCount(1)
        ->and($cachedPlans->first())->toBeInstanceOf(Plan::class)
        ->and($cachedPlans->first()->prices)->toBeIterable();

    Cache::clear();
});
