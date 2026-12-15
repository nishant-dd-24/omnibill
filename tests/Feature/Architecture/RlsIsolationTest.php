<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\IdentityAccess\Domain\Models\User;
use Modules\Shared\Domain\Context\CurrentTenant;
use Modules\Shared\Domain\Scopes\TenantScope;
use Modules\Shared\Infrastructure\Database\PostgresRlsManager;
use Modules\Shared\Infrastructure\Jobs\TenantAwareJob;

uses(RefreshDatabase::class);

beforeEach(function () {
    if (DB::getDriverName() !== 'pgsql') {
        $this->markTestSkipped('Row level security needs PostgreSQL: run composer test:pgsql.');
    }

    // Test setup runs as the system role, which sees every tenant.
    $this->tenantAId = (string) Str::uuid();
    $this->tenantBId = (string) Str::uuid();
    DB::table('tenants')->insert([
        ['id' => $this->tenantAId, 'name' => 'Tenant A', 'slug' => 'tenant-a', 'created_at' => now(), 'updated_at' => now()],
        ['id' => $this->tenantBId, 'name' => 'Tenant B', 'slug' => 'tenant-b', 'created_at' => now(), 'updated_at' => now()],
    ]);
    User::factory()->create(['tenant_id' => $this->tenantAId, 'email' => 'a@example.com']);
    User::factory()->create(['tenant_id' => $this->tenantBId, 'email' => 'b@example.com']);
    expect(User::withoutGlobalScope(TenantScope::class)->count())->toBe(2);
});

/**
 * @return list<string>
 */
function visibleEmails(): array
{
    return array_map(fn ($u) => $u->email, DB::select('SELECT email FROM users ORDER BY email'));
}

it('shows the app role only the current tenant\'s rows', function () {
    $rls = app(PostgresRlsManager::class);

    $this->asAppRole(function () use ($rls) {
        $rls->setTenantContext($this->tenantAId);

        expect(visibleEmails())->toBe(['a@example.com'])
            ->and(User::withoutGlobalScope(TenantScope::class)->pluck('email')->all())->toBe(['a@example.com'])
            ->and(DB::update('UPDATE users SET name = ? WHERE email = ?', ['Hacked', 'b@example.com']))->toBe(0)
            ->and(DB::delete('DELETE FROM users WHERE email = ?', ['b@example.com']))->toBe(0);

        $insert = fn () => DB::transaction(fn () => DB::insert(
            'INSERT INTO users (id, tenant_id, name, email, password) VALUES (?, ?, ?, ?, ?)',
            [(string) Str::uuid(), $this->tenantBId, 'Hacker', 'hacker@example.com', 'secret'],
        ));
        expect($insert)->toThrow(Exception::class, 'row-level security');
    });
});

it('shows the app role nothing without a tenant', function () {
    $rls = app(PostgresRlsManager::class);

    $this->asAppRole(function () use ($rls) {
        $rls->setTenantContext($this->tenantAId);
        $rls->clearTenantContext();

        expect(visibleEmails())->toBe([])
            ->and(DB::update('UPDATE users SET name = ?', ['Hacked']))->toBe(0)
            ->and(DB::delete('DELETE FROM users'))->toBe(0);
    });
});

it('ignores the old bypass setting', function () {
    $this->asAppRole(function () {
        DB::statement("SET omnibill.bypass_rls = 'on'");

        expect(visibleEmails())->toBe([])
            ->and(DB::delete('DELETE FROM users'))->toBe(0);
    });
});

it('lets executeBypassed see and change every tenant\'s rows', function () {
    $rls = app(PostgresRlsManager::class);

    $this->asAppRole(function () use ($rls) {
        $rls->executeBypassed(function () {
            expect(visibleEmails())->toBe(['a@example.com', 'b@example.com'])
                ->and(DB::update('UPDATE users SET name = ? WHERE email = ?', ['AdminUpdated', 'b@example.com']))->toBe(1)
                ->and(DB::delete('DELETE FROM users WHERE email = ?', ['b@example.com']))->toBe(1);
        });

        // Back on the app's connection, the tenant rules apply again.
        expect(visibleEmails())->toBe([]);
    });
});

class RlsTestNoopTenantJob extends TenantAwareJob
{
    public function handle(): void {}
}

it('keeps the tenant rules after a job runs inside a tenant\'s work', function () {
    $rls = app(PostgresRlsManager::class);

    $this->asAppRole(function () use ($rls) {
        app()->instance(CurrentTenant::class, new CurrentTenant($this->tenantAId));
        $rls->setTenantContext($this->tenantAId);

        // A job run straight away, as the sync queue and dispatch_sync do.
        dispatch_sync(new RlsTestNoopTenantJob($this->tenantAId));

        expect(visibleEmails())->toBe(['a@example.com']);

        app()->forgetInstance(CurrentTenant::class);
        $rls->clearTenantContext();
    });
});
