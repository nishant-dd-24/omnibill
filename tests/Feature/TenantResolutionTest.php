<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Tenant\Infrastructure\Database\PostgresRlsManager;
use Tests\TestCase;

uses(RefreshDatabase::class);

it('rejects a tenant header that is not a UUID with 400', function (string $value) {
    /** @var TestCase $this */
    $this->withHeader('X-Tenant-ID', $value)
        ->postJson('/api/v1/login', ['email' => 'a@example.com', 'password' => 'x'])
        ->assertStatus(400)
        ->assertJsonPath('error.code', 'invalid_tenant');
})->with([
    'quote' => ["x'y"],
    'statement' => ["x'; SET omnibill.bypass_rls = 'on'; --"],
    'slug' => ['acme'],
]);

it('looks a subdomain up as a short name, not as a tenant id', function () {
    /** @var TestCase $this */
    // Before short names, any subdomain was passed on as a tenant id and
    // failed. Now an unknown one is simply not found.
    $this->getJson('http://acme.omnibill.test/api/v1/plans')
        ->assertNotFound()
        ->assertJsonPath('error.code', 'tenant_not_found');
});

it('does not treat an IP address host as a tenant subdomain', function () {
    /** @var TestCase $this */
    $this->getJson('http://127.0.0.1/api/v1/health')
        ->assertStatus(200);
});

it('refuses to set a tenant context that is not a UUID', function () {
    expect(fn () => app(PostgresRlsManager::class)->setTenantContext("x'y"))
        ->toThrow(InvalidArgumentException::class);
});
