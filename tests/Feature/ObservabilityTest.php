<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Modules\IdentityAccess\Domain\Enums\Role;
use Modules\IdentityAccess\Domain\Models\User;
use Modules\Tenant\Domain\Models\Tenant;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;

uses(RefreshDatabase::class);

it('allows super admins to view pulse dashboard', function () {
    $tenant = Tenant::create(['name' => 'Test Tenant', 'status' => 'Active']);
    $user = clone User::factory()->create(['tenant_id' => $tenant->id]);
    $user->roles()->create(['role' => Role::SUPER_ADMIN->value]);

    $response = actingAs($user)->get('/pulse');

    $response->assertStatus(200);
});

it('prevents regular users from viewing pulse dashboard', function () {
    $tenant = Tenant::create(['name' => 'Test Tenant', 'status' => 'Active']);
    $user = clone User::factory()->create(['tenant_id' => $tenant->id]);
    $user->roles()->create(['role' => Role::TENANT_USER->value]);

    $response = actingAs($user)->get('/pulse');

    $response->assertStatus(403);
});

it('prevents unauthenticated users from viewing pulse dashboard', function () {
    $response = get('/pulse');

    // Pulse usually returns 403 or redirects
    $response->assertStatus(403);
});

it('returns healthy status on health check json route', function () {
    // The Ping check calls api.stripe.com; keep the test off the network.
    Http::fake(['api.stripe.com*' => Http::response('', 200)]);

    $response = getJson('/api/v1/health');

    $response->assertStatus(200);
});

// The health check is public, for load balancers and uptime monitors, so
// it says only whether the app is healthy. Which checks ran and what they
// found (connection names, cache driver, queue state) is for operators:
// php artisan health:list shows it.
it('shows only the overall health status to the public', function () {
    Http::fake(['api.stripe.com*' => Http::response('', 200)]);

    $response = getJson('/api/v1/health');

    $response->assertOk()->assertExactJsonStructure(['status', 'checked_at']);
    expect($response->json('status'))->toBeIn(['ok', 'failing'])
        ->and($response->getContent())->not->toContain('checkResults');
});

// Horizon, Telescope and Pulse follow one rule outside local development:
// super admins may open them, nobody else.
it('lets only super admins open Horizon and Telescope', function (string $gate) {
    $tenant = Tenant::create(['name' => 'Test Tenant', 'status' => 'Active']);
    $admin = User::factory()->create(['tenant_id' => $tenant->id]);
    $admin->roles()->create(['role' => Role::SUPER_ADMIN->value]);
    $member = User::factory()->create(['tenant_id' => $tenant->id]);
    $member->roles()->create(['role' => Role::TENANT_ADMIN->value]);

    expect(Gate::forUser($admin)->allows($gate))->toBeTrue()
        ->and(Gate::forUser($member)->allows($gate))->toBeFalse()
        ->and(Gate::forUser(null)->allows($gate))->toBeFalse();
})->with(['viewHorizon', 'viewTelescope']);
