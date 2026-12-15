<?php

namespace Tests\Modules\IdentityAccess\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\IdentityAccess\Domain\Enums\Role;
use Modules\IdentityAccess\Domain\Models\User;
use Modules\Tenant\Domain\Models\Tenant;
use Tests\TestCase;

class UserControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Assume tenant middleware is bypassed or mock handled for feature tests
        // For this test, we will create a tenant and set header
    }

    public function test_tenant_admin_can_create_user(): void
    {
        $admin = User::factory()->create([
            // Requests name a company that exists, so the tenant check lets them in.
            'tenant_id' => Tenant::create(['name' => 'Acme', 'status' => 'Active'])->id,
        ]);
        $admin->roles()->create(['role' => Role::TENANT_ADMIN->value]);

        $response = $this->actingAs($admin)->postJson('/api/v1/users', [
            'name' => 'New User',
            'email' => 'new@example.com',
            'password' => 'password123',
            'role' => 'tenant_user',
        ], [
            'X-Tenant-ID' => $admin->tenant_id,
        ]);

        $response->assertStatus(201);
        $response->assertJsonPath('data.name', 'New User');
        $this->assertDatabaseHas('users', ['email' => 'new@example.com', 'tenant_id' => $admin->tenant_id]);
    }

    public function test_tenant_admin_cannot_create_a_super_admin(): void
    {
        $admin = User::factory()->create([
            // Requests name a company that exists, so the tenant check lets them in.
            'tenant_id' => Tenant::create(['name' => 'Acme', 'status' => 'Active'])->id,
        ]);
        $admin->roles()->create(['role' => Role::TENANT_ADMIN->value]);

        $response = $this->actingAs($admin)->postJson('/api/v1/users', [
            'name' => 'Escalated',
            'email' => 'escalated@example.com',
            'password' => 'password123',
            'role' => Role::SUPER_ADMIN->value,
        ], [
            'X-Tenant-ID' => $admin->tenant_id,
        ]);

        $response->assertStatus(422);
        $this->assertDatabaseMissing('users', ['email' => 'escalated@example.com']);
    }
}
