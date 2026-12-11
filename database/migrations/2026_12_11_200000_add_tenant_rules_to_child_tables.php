<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * invoice_line_items and subscription_items hold a company's billing data but
 * had no tenant_id, so only their parent rows were protected. They now carry
 * their parent's tenant_id, which must match the parent, and the same tenant
 * rules as every other company table.
 *
 * webhook_events holds raw Stripe payloads for every company and has no single
 * company, so the app's login sees none of it; only the system login
 * (BYPASSRLS) records and reads these events.
 */
return new class extends Migration
{
    /** @var array<string, array{parent: string, key: string}> */
    private array $children = [
        'invoice_line_items' => ['parent' => 'invoices', 'key' => 'invoice_id'],
        'subscription_items' => ['parent' => 'subscriptions', 'key' => 'subscription_id'],
    ];

    public function up(): void
    {
        foreach ($this->children as $table => ['parent' => $parent, 'key' => $key]) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->uuid('tenant_id')->nullable()->after('id');
            });

            DB::statement(
                "UPDATE {$table} SET tenant_id = (SELECT {$parent}.tenant_id FROM {$parent} WHERE {$parent}.id = {$table}.{$key})"
            );

            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->uuid('tenant_id')->nullable(false)->change();
                $blueprint->index('tenant_id');
            });
        }

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::transaction(function () {
            foreach ($this->children as $table => ['parent' => $parent, 'key' => $key]) {
                // A child row can only name a parent of the same company, so
                // its tenant_id is always the parent's.
                DB::statement("ALTER TABLE {$parent} ADD CONSTRAINT {$parent}_id_tenant_id_unique UNIQUE (id, tenant_id);");
                DB::statement(<<<SQL
                    ALTER TABLE {$table} ADD CONSTRAINT {$table}_parent_tenant_foreign
                        FOREIGN KEY ({$key}, tenant_id) REFERENCES {$parent} (id, tenant_id) ON DELETE CASCADE;
                SQL);

                DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY;");
                DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY;");
                DB::statement(<<<SQL
                    CREATE POLICY tenant_isolation_policy ON {$table}
                        FOR ALL
                        TO PUBLIC
                        USING (
                            tenant_id = NULLIF(current_setting('omnibill.current_tenant_id', true), '')::uuid
                        );
                SQL);
            }

            // No policy: with row level security on, the app's login sees and
            // changes no rows. The system login bypasses it.
            DB::statement('ALTER TABLE webhook_events ENABLE ROW LEVEL SECURITY;');
            DB::statement('ALTER TABLE webhook_events FORCE ROW LEVEL SECURITY;');
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::transaction(function () {
                DB::statement('ALTER TABLE webhook_events NO FORCE ROW LEVEL SECURITY;');
                DB::statement('ALTER TABLE webhook_events DISABLE ROW LEVEL SECURITY;');

                foreach ($this->children as $table => ['parent' => $parent]) {
                    DB::statement("DROP POLICY IF EXISTS tenant_isolation_policy ON {$table};");
                    DB::statement("ALTER TABLE {$table} NO FORCE ROW LEVEL SECURITY;");
                    DB::statement("ALTER TABLE {$table} DISABLE ROW LEVEL SECURITY;");
                    DB::statement("ALTER TABLE {$table} DROP CONSTRAINT IF EXISTS {$table}_parent_tenant_foreign;");
                    DB::statement("ALTER TABLE {$parent} DROP CONSTRAINT IF EXISTS {$parent}_id_tenant_id_unique;");
                }
            });
        }

        foreach (array_keys($this->children) as $table) {
            Schema::table($table, function (Blueprint $blueprint) use ($table) {
                $blueprint->dropIndex("{$table}_tenant_id_index");
                $blueprint->dropColumn('tenant_id');
            });
        }
    }
};
