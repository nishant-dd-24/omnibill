<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Modules\IdentityAccess\Domain\Enums\Role;
use Modules\IdentityAccess\Domain\Models\User;
use Modules\Shared\Domain\Context\CurrentTenant;
use Modules\Shared\Domain\Models\AuditLog;
use Modules\Tenant\Domain\Models\Tenant;

uses(RefreshDatabase::class);

function setupAuditLogTest(): array
{
    $tenant = Tenant::create(['name' => 'Test Tenant', 'status' => 'active']);
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $user->roles()->create(['role' => Role::TENANT_ADMIN->value]);

    $currentTenant = new CurrentTenant($tenant->id);
    app()->instance(CurrentTenant::class, $currentTenant);
    test()->withHeaders(['X-Tenant-ID' => $tenant->id]);

    return [$tenant->id, $user];
}

it('can list audit logs', function () {
    [$tenantId, $user] = setupAuditLogTest();

    $auditLog = new AuditLog([
        'tenant_id' => $tenantId,
        'user_id' => $user->id,
        'action' => 'created',
        'resource_type' => 'invoice',
        'resource_id' => Str::uuid()->toString(),
    ]);
    $auditLog->save();

    $response = test()->actingAs($user)->getJson('/api/v1/audit-logs');

    $response->assertStatus(200)
        ->assertJsonPath('data.0.id', $auditLog->id);
});

it('can show an audit log', function () {
    [$tenantId, $user] = setupAuditLogTest();

    $auditLog = new AuditLog([
        'tenant_id' => $tenantId,
        'user_id' => $user->id,
        'action' => 'created',
        'resource_type' => 'invoice',
        'resource_id' => Str::uuid()->toString(),
    ]);
    $auditLog->save();

    $response = test()->actingAs($user)->getJson("/api/v1/audit-logs/{$auditLog->id}");

    $response->assertStatus(200)
        ->assertJsonPath('data.id', $auditLog->id);
});

it('prevents cross-tenant access to audit logs', function () {
    [$tenantId, $user] = setupAuditLogTest();

    $otherTenant = Tenant::create(['name' => 'Other Tenant', 'status' => 'active']);
    $auditLog = new AuditLog([
        'tenant_id' => $otherTenant->id,
        'user_id' => $user->id,
        'action' => 'created',
        'resource_type' => 'invoice',
        'resource_id' => Str::uuid()->toString(),
    ]);
    $auditLog->save();

    $response = test()->actingAs($user)->getJson("/api/v1/audit-logs/{$auditLog->id}");

    $response->assertStatus(404);
});

it('does not let a tenant member read the audit log', function () {
    [$tenantId] = setupAuditLogTest();
    $member = User::factory()->create(['tenant_id' => $tenantId]);
    $member->roles()->create(['role' => Role::TENANT_USER->value]);

    $auditLog = new AuditLog([
        'tenant_id' => $tenantId,
        'user_id' => $member->id,
        'action' => 'created',
        'resource_type' => 'invoice',
        'resource_id' => Str::uuid()->toString(),
    ]);
    $auditLog->save();

    test()->actingAs($member)->getJson('/api/v1/audit-logs')->assertStatus(403);
    test()->actingAs($member)->getJson("/api/v1/audit-logs/{$auditLog->id}")->assertStatus(403);
});
