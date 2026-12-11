<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\IdentityAccess\Domain\Models\User;
use Modules\Tenant\Domain\Models\Tenant;
use Tests\TestCase;

uses(RefreshDatabase::class);

it('issues a token on login that authenticates later requests', function () {
    /** @var TestCase $this */
    $tenant = Tenant::create(['name' => 'Auth Tenant', 'status' => 'Active']);
    $user = User::factory()->create(['tenant_id' => $tenant->id, 'email' => 'login@example.com']);

    $login = $this->withHeader('X-Tenant-ID', $tenant->id)->postJson('/api/v1/login', [
        'email' => 'login@example.com',
        'password' => 'password',
        'device_name' => 'test',
    ]);

    $login->assertOk()->assertJsonStructure(['token']);
    $token = $login->json('token');

    $this->app['auth']->forgetGuards();

    $this->withHeaders(['X-Tenant-ID' => $tenant->id, 'Authorization' => 'Bearer '.$token])
        ->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonPath('data.id', $user->id);

    $this->app['auth']->forgetGuards();

    $this->withHeaders(['X-Tenant-ID' => $tenant->id, 'Authorization' => 'Bearer '.$token])
        ->postJson('/api/v1/logout')
        ->assertOk();

    expect($user->tokens()->count())->toBe(0);
});

it('rejects a login with the wrong password', function () {
    /** @var TestCase $this */
    $tenant = Tenant::create(['name' => 'Auth Tenant', 'status' => 'Active']);
    User::factory()->create(['tenant_id' => $tenant->id, 'email' => 'login@example.com']);

    $this->withHeader('X-Tenant-ID', $tenant->id)->postJson('/api/v1/login', [
        'email' => 'login@example.com',
        'password' => 'wrong',
    ])->assertStatus(401);
});

it('returns 401 when no token is sent', function () {
    /** @var TestCase $this */
    $this->getJson('/api/v1/me')
        ->assertStatus(401)
        ->assertJsonPath('error.code', 'unauthenticated');
});

it('returns 401 for an invalid token', function () {
    /** @var TestCase $this */
    $tenant = Tenant::create(['name' => 'Auth Tenant', 'status' => 'Active']);

    $this->withHeaders(['X-Tenant-ID' => $tenant->id, 'Authorization' => 'Bearer 1|not-a-real-token'])
        ->getJson('/api/v1/me')
        ->assertStatus(401);
});

it('throttles repeated failed logins', function () {
    /** @var TestCase $this */
    $tenant = Tenant::create(['name' => 'Auth Tenant', 'status' => 'Active']);
    User::factory()->create(['tenant_id' => $tenant->id, 'email' => 'login@example.com']);

    $statuses = [];
    for ($i = 0; $i < 6; $i++) {
        $statuses[] = $this->withHeader('X-Tenant-ID', $tenant->id)->postJson('/api/v1/login', [
            'email' => 'login@example.com',
            'password' => 'wrong',
        ])->status();
    }

    expect(array_slice($statuses, 0, 5))->each->toBe(401)
        ->and($statuses[5])->toBe(429);
});

it('applies the api rate limiter to authenticated routes', function () {
    /** @var TestCase $this */
    $tenant = Tenant::create(['name' => 'Auth Tenant', 'status' => 'Active']);
    $user = User::factory()->create(['tenant_id' => $tenant->id]);

    $this->actingAs($user)
        ->withHeader('X-Tenant-ID', $tenant->id)
        ->getJson('/api/v1/plans')
        ->assertOk()
        ->assertHeader('X-RateLimit-Limit');
});
