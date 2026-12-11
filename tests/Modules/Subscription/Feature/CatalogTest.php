<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Modules\IdentityAccess\Domain\Enums\Role;
use Modules\IdentityAccess\Domain\Models\User;
use Modules\Subscription\Domain\Models\Plan;
use Modules\Subscription\Domain\Models\Price;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    Cache::clear();
});

it('can list active plans for tenants', function () {
    /** @var TestCase $this */
    $plan = Plan::factory()->create(['is_active' => true]);
    Price::factory()->create(['plan_id' => $plan->id, 'amount' => 1500]);

    $user = User::factory()->create(['tenant_id' => Str::uuid()->toString()]);

    $response = $this->actingAs($user)->getJson('/api/v1/plans');

    $response->assertStatus(200)
        ->assertJsonPath('data.0.id', $plan->id)
        ->assertJsonPath('data.0.prices.0.amount', 1500);
});

it('can create a plan as super admin', function () {
    /** @var TestCase $this */
    $user = User::factory()->create(['tenant_id' => Str::uuid()->toString()]);
    $user->roles()->create(['role' => Role::SUPER_ADMIN->value]);

    $response = $this->actingAs($user)->postJson('/api/v1/admin/plans', [
        'name' => 'Pro Plan',
        'description' => 'Pro features',
        'is_active' => true,
    ]);

    $response->assertStatus(201)
        ->assertJsonPath('data.name', 'Pro Plan');
});

it('forbids plan creation for users who are not super admins', function (?Role $role) {
    /** @var TestCase $this */
    $user = User::factory()->create(['tenant_id' => Str::uuid()->toString()]);
    if ($role !== null) {
        $user->roles()->create(['role' => $role->value]);
    }

    $this->actingAs($user)->postJson('/api/v1/admin/plans', [
        'name' => 'Sneaky Plan',
        'is_active' => true,
    ])->assertStatus(403);

    expect(Plan::where('name', 'Sneaky Plan')->exists())->toBeFalse();
})->with([
    'no role' => [null],
    'tenant admin' => [Role::TENANT_ADMIN],
    'tenant user' => [Role::TENANT_USER],
]);
