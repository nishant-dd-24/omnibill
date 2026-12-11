<?php

namespace Tests;

use Illuminate\Database\Connection;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Queue\Events\JobAttempted;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Modules\Customer\Domain\Models\Customer;
use Modules\IdentityAccess\Domain\Models\User;
use Modules\Shared\Infrastructure\Database\PostgresRlsManager;
use Modules\Subscription\Application\Adapters\BillingGatewayInterface;
use Modules\Subscription\Domain\Models\Plan;
use Modules\Subscription\Domain\Models\Price;
use Modules\Tenant\Domain\Models\Tenant;
use Modules\Webhook\Infrastructure\Http\HostResolver;
use RuntimeException;
use Tests\Support\FakeBillingGateway;
use Tests\Support\FakeHostResolver;

/**
 * @property Tenant $tenant
 * @property string $tenantId
 * @property User $user
 * @property Customer $customer
 * @property Plan $plan
 * @property Price $price
 */
abstract class TestCase extends BaseTestCase
{
    /**
     * How many HTTP requests or queued jobs are running right now. While it
     * is above zero, queries on PostgreSQL run as the app's role, which the
     * tenant rules apply to.
     */
    private int $appRoleDepth = 0;

    protected function setUp(): void
    {
        parent::setUp();

        // Tests must not reach real services; fake each call a test needs.
        Http::preventStrayRequests();

        // Stripe and S3 are faked for every test, so nothing is charged or uploaded.
        $this->app->instance(BillingGatewayInterface::class, new FakeBillingGateway);
        Storage::fake('s3');
        $this->app->instance(HostResolver::class, new FakeHostResolver);

        $this->applyTenantRulesInRequestsAndJobs();
    }

    protected function tearDown(): void
    {
        Context::flush();
        parent::tearDown();
    }

    /**
     * {@inheritDoc}
     */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        return $this->asAppRole(fn () => parent::call($method, $uri, $parameters, $cookies, $files, $server, $content));
    }

    /**
     * Runs a callback as the app's database role, as a request or job would.
     *
     * @template T
     *
     * @param  \Closure(): T  $callback
     * @return T
     */
    public function asAppRole(\Closure $callback): mixed
    {
        $this->appRoleDepth++;
        try {
            return $callback();
        } finally {
            $this->appRoleDepth--;
        }
    }

    /**
     * On PostgreSQL the tests log in as the system role (BYPASSRLS), so test
     * setup can create and check rows for any tenant. Requests and jobs run
     * as the app's role (DB_TEST_APP_ROLE), so the tenant rules apply to them
     * as in production. The system connection shares the test's connection,
     * so it sees rows that the test has not committed.
     */
    private function applyTenantRulesInRequestsAndJobs(): void
    {
        $default = DB::getDefaultConnection();
        if (DB::connection($default)->getDriverName() !== 'pgsql') {
            return;
        }

        $appRole = env('DB_TEST_APP_ROLE');
        if (! is_string($appRole) || $appRole === '') {
            throw new RuntimeException('Set DB_TEST_APP_ROLE to the app\'s database role to run the tests on PostgreSQL.');
        }
        $setAppRole = 'SET ROLE "'.str_replace('"', '""', $appRole).'"';

        DB::purge(PostgresRlsManager::SYSTEM_CONNECTION);
        DB::extend(PostgresRlsManager::SYSTEM_CONNECTION, fn () => DB::connection($default));

        DB::connection($default)->beforeExecuting(function (string $query, array $bindings, Connection $connection) use ($setAppRole) {
            $asSystem = DB::getDefaultConnection() === PostgresRlsManager::SYSTEM_CONNECTION;
            if ($connection->getRawPdo() === null) {
                $connection->reconnect();
            }
            $connection->getPdo()->exec($this->appRoleDepth > 0 && ! $asSystem ? $setAppRole : 'RESET ROLE');
        });

        Event::listen(JobProcessing::class, function () {
            $this->appRoleDepth++;
        });
        Event::listen(JobAttempted::class, function () {
            $this->appRoleDepth = max(0, $this->appRoleDepth - 1);
        });
    }
}
