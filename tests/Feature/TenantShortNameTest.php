<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Modules\IdentityAccess\Domain\Enums\Role;
use Modules\IdentityAccess\Domain\Models\User;
use Modules\Tenant\Application\Services\CreateTenantService;
use Modules\Tenant\Domain\Models\Tenant;
use Modules\Tenant\Http\Requests\StoreTenantRequest;
use Tests\TestCase;

uses(RefreshDatabase::class);

/**
 * Companies are found by a unique short name in the subdomain
 * (acme.omnibill.test), or by id in the X-Tenant-ID header. Unknown
 * companies get 404 and suspended or cancelled ones get 403.
 */
function shortNameUser(Tenant $tenant): User
{
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $user->roles()->create(['role' => Role::TENANT_ADMIN->value]);

    return $user;
}

it('gives every new company a short name made from its name', function () {
    $first = Tenant::create(['name' => 'Acme Widgets Ltd.', 'status' => 'Active']);
    $second = Tenant::create(['name' => 'Acme Widgets Ltd.', 'status' => 'Active']);

    expect($first->slug)->toBe('acme-widgets-ltd')
        ->and($second->slug)->toBe('acme-widgets-ltd-2');
});

it('does not hand out short names the app uses for itself', function () {
    expect(Tenant::create(['name' => 'API', 'status' => 'Active'])->slug)->toBe('api-2')
        ->and(Tenant::create(['name' => 'www', 'status' => 'Active'])->slug)->toBe('www-2');
});

it('finds the company from its subdomain', function () {
    /** @var TestCase $this */
    $tenant = Tenant::create(['name' => 'Acme', 'status' => 'Active']);
    $user = shortNameUser($tenant);

    $this->actingAs($user, 'sanctum')
        ->getJson('http://acme.omnibill.test/api/v1/customers')
        ->assertOk();
});

it('reads the subdomain without caring about upper case', function () {
    /** @var TestCase $this */
    $tenant = Tenant::create(['name' => 'Acme', 'status' => 'Active']);

    $this->actingAs(shortNameUser($tenant), 'sanctum')
        ->getJson('http://ACME.omnibill.test/api/v1/customers')
        ->assertOk();
});

it('answers 404 for a subdomain no company has', function () {
    /** @var TestCase $this */
    $this->getJson('http://nobody.omnibill.test/api/v1/health')
        ->assertNotFound()
        ->assertJsonPath('error.code', 'tenant_not_found');
});

it('answers 404 for a tenant id that no company has', function () {
    /** @var TestCase $this */
    $this->withHeader('X-Tenant-ID', '0195f0a2-0000-7000-8000-000000000000')
        ->getJson('/api/v1/health')
        ->assertNotFound()
        ->assertJsonPath('error.code', 'tenant_not_found');
});

it('answers 404 for a deleted company', function () {
    /** @var TestCase $this */
    $tenant = Tenant::create(['name' => 'Gone', 'status' => 'Active']);
    $tenant->delete();

    $this->withHeader('X-Tenant-ID', $tenant->id)
        ->getJson('/api/v1/health')
        ->assertNotFound();
});

it('turns away suspended and cancelled companies with 403', function (string $status) {
    /** @var TestCase $this */
    $tenant = Tenant::create(['name' => 'Paused Co', 'status' => $status]);

    $this->withHeader('X-Tenant-ID', $tenant->id)
        ->getJson('/api/v1/health')
        ->assertForbidden()
        ->assertJsonPath('error.code', 'tenant_inactive');

    $this->getJson("http://{$tenant->slug}.omnibill.test/api/v1/health")
        ->assertForbidden();
})->with(['Suspended', 'Cancelled']);

it('lets new, active and past-due companies in', function (string $status) {
    /** @var TestCase $this */
    $tenant = Tenant::create(['name' => 'Open Co', 'status' => $status]);

    $this->withHeader('X-Tenant-ID', $tenant->id)
        ->getJson('/api/v1/health')
        ->assertOk();
})->with(['Pending', 'Active', 'PastDue']);

it('accepts a chosen short name only if it is valid, free and not reserved', function () {
    Tenant::create(['name' => 'Taken', 'status' => 'Active']);
    $rules = (new StoreTenantRequest)->rules();

    expect(Validator::make(['name' => 'Globex', 'slug' => 'globex'], $rules)->passes())->toBeTrue();

    foreach (['taken', 'api', 'Not Valid', 'a', '-bad', 'bad-', str_repeat('x', 64)] as $slug) {
        expect(Validator::make(['name' => 'Someone', 'slug' => $slug], $rules)->errors()->has('slug'))
            ->toBeTrue("'{$slug}' should be refused");
    }
});

it('keeps a short name chosen when the company is created', function () {
    $tenant = app(CreateTenantService::class)->execute(['name' => 'Globex Corporation', 'slug' => 'globex']);

    expect($tenant->slug)->toBe('globex')
        ->and(app(CreateTenantService::class)->execute(['name' => 'Initech'])->slug)->toBe('initech');
});
