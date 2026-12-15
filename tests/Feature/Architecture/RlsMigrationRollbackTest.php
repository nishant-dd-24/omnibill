<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

// Rolling back the migration that turned row level security on must leave
// the tables as they were before it: no policy, RLS off and not forced.
// The test's transaction undoes the rollback afterwards.
it('turns row level security fully off when the migration is rolled back', function () {
    if (DB::getDriverName() !== 'pgsql') {
        $this->markTestSkipped('Row level security needs PostgreSQL: run composer test:pgsql.');
    }

    $migration = require database_path('migrations/2026_07_24_114843_enable_postgres_rls_on_tenant_tables.php');
    $migration->down();

    $flags = DB::selectOne(
        "SELECT relrowsecurity, relforcerowsecurity FROM pg_class WHERE relname = 'users' AND relkind = 'r'"
    );
    $policies = DB::selectOne("SELECT count(*) AS total FROM pg_policies WHERE tablename = 'users'");

    expect($flags->relrowsecurity)->toBeFalse()
        ->and($flags->relforcerowsecurity)->toBeFalse()
        ->and((int) $policies->total)->toBe(0);
});
