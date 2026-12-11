<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Tenant\Domain\Services\TenantSlug;

/**
 * Gives each company a unique short name, used as its subdomain
 * (acme.omnibill.app). Existing companies get one made from their name.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->string('slug', 63)->nullable()->after('name');
        });

        $taken = [];
        DB::table('tenants')->orderBy('created_at')->orderBy('id')->select(['id', 'name'])
            ->each(function (object $tenant) use (&$taken): void {
                $slug = TenantSlug::firstFree(is_scalar($tenant->name) ? (string) $tenant->name : '', fn (string $s): bool => isset($taken[$s]));
                $taken[$slug] = true;
                DB::table('tenants')->where('id', $tenant->id)->update(['slug' => $slug]);
            });

        Schema::table('tenants', function (Blueprint $table) {
            $table->string('slug', 63)->nullable(false)->change();
            $table->unique('slug');
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropUnique(['slug']);
            $table->dropColumn('slug');
        });
    }
};
