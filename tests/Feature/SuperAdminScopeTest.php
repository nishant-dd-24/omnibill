<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\IdentityAccess\Domain\Enums\Role;
use Modules\IdentityAccess\Domain\Models\User;
use Modules\Tenant\Domain\Models\Tenant;

uses(RefreshDatabase::class);

// Decision (Dec 11): platform super admins do platform tasks only (plan
// catalog, monitoring). Company users, the audit log and the webhook URL
// belong to each company's own admins.
it('refuses a super admin on company users, the audit log and the webhook URL', function () {
    $tenant = Tenant::create(['name' => 'Platform', 'status' => 'active']);
    $superAdmin = User::factory()->create(['tenant_id' => $tenant->id]);
    $superAdmin->roles()->create(['role' => Role::SUPER_ADMIN->value]);

    $this->withHeaders(['X-Tenant-ID' => $tenant->id])->actingAs($superAdmin);

    $this->getJson('/api/v1/users')->assertStatus(403);
    $this->getJson('/api/v1/audit-logs')->assertStatus(403);
    $this->putJson('/api/v1/webhook-config', ['webhook_url' => 'https://example.com/hook'])->assertStatus(403);
});
