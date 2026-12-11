<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The first RLS policies let any session that ran
 * SET omnibill.bypass_rls = 'on' see every tenant. Cross-tenant work now runs
 * on a separate database login with the BYPASSRLS attribute, so the policies
 * only compare tenant_id with the session's tenant.
 */
return new class extends Migration
{
    /** @var list<string> */
    private array $tenantTables = [
        'users',
        'tenant_settings',
        'tenant_plan_assignments',
        'customers',
        'payment_methods',
        'subscriptions',
        'invoices',
        'credit_notes',
        'payments',
        'payment_attempts',
        'notification_logs',
        'audit_logs',
        'outbox_events',
        'outbound_webhook_deliveries',
    ];

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::transaction(function () {
            foreach ($this->tenantTables as $table) {
                DB::statement("DROP POLICY IF EXISTS tenant_isolation_policy ON {$table};");
                DB::statement(<<<SQL
                    CREATE POLICY tenant_isolation_policy ON {$table}
                        FOR ALL
                        TO PUBLIC
                        USING (
                            tenant_id = NULLIF(current_setting('omnibill.current_tenant_id', true), '')::uuid
                        );
                SQL);
            }
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::transaction(function () {
            foreach ($this->tenantTables as $table) {
                DB::statement("DROP POLICY IF EXISTS tenant_isolation_policy ON {$table};");
                DB::statement(<<<SQL
                    CREATE POLICY tenant_isolation_policy ON {$table}
                        FOR ALL
                        TO PUBLIC
                        USING (
                            current_setting('omnibill.bypass_rls', true) = 'on'
                            OR
                            (tenant_id IS NULL AND current_setting('omnibill.bypass_rls', true) = 'on')
                            OR
                            (tenant_id IS NOT NULL AND tenant_id = NULLIF(current_setting('omnibill.current_tenant_id', true), '')::uuid)
                        );
                SQL);
            }
        });
    }
};
