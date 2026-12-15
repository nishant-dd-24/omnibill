<?php

namespace App\Providers;

use Dedoc\Scramble\Scramble;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Modules\Customer\Application\Services\CustomerDirectory;
use Modules\IdentityAccess\Domain\Enums\Role;
use Modules\IdentityAccess\Domain\Models\Token;
use Modules\IdentityAccess\Domain\Models\User;
use Modules\Invoice\Application\Adapters\InvoiceRendererInterface;
use Modules\Invoice\Infrastructure\Adapters\DompdfInvoiceRenderer;
use Modules\Payment\Application\Adapters\BillingGatewayInterface;
use Modules\Payment\Infrastructure\Adapters\StripeAdapter;
use Modules\Shared\Domain\Context\CurrentTenant;
use Modules\Shared\Domain\Context\TenantConfig;
use Modules\Shared\Domain\Contracts\FindCustomer;
use Modules\Shared\Domain\Contracts\FindTenant;
use Modules\Shared\Domain\Contracts\GetTenantSettings;
use Modules\Shared\Domain\Contracts\QueuesOutboundWebhooks;
use Modules\Shared\Domain\Contracts\TenantDatabase;
use Modules\Shared\Infrastructure\Database\PostgresRlsManager;
use Modules\Tenant\Infrastructure\CachingGetTenantSettings;
use Modules\Tenant\Infrastructure\EloquentFindTenant;
use Modules\Webhook\Application\Services\QueueOutboundWebhook;
use Modules\Webhook\Infrastructure\Http\DnsHostResolver;
use Modules\Webhook\Infrastructure\Http\HostResolver;
use Ramsey\Uuid\Uuid;
use Spatie\Health\Checks\Checks\CacheCheck;
use Spatie\Health\Checks\Checks\DatabaseCheck;
use Spatie\Health\Checks\Checks\PingCheck;
use Spatie\Health\Checks\Checks\QueueCheck;
use Spatie\Health\Checks\Checks\RedisCheck;
use Spatie\Health\Facades\Health;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(GetTenantSettings::class, CachingGetTenantSettings::class);
        $this->app->bind(FindTenant::class, EloquentFindTenant::class);
        $this->app->bind(HostResolver::class, DnsHostResolver::class);
        $this->app->bind(QueuesOutboundWebhooks::class, QueueOutboundWebhook::class);
        $this->app->bind(FindCustomer::class, CustomerDirectory::class);
        $this->app->bind(TenantDatabase::class, fn (Application $app) => $app->make(PostgresRlsManager::class));
        $this->app->bind(
            BillingGatewayInterface::class,
            StripeAdapter::class
        );
        $this->app->bind(
            InvoiceRendererInterface::class,
            DompdfInvoiceRenderer::class
        );
        // Not a singleton: a queue worker or Octane serves many tenants from
        // one container, and each TenantConfig reads the tenant bound when it
        // is made. The settings themselves are cached by GetTenantSettings.
        $this->app->bind(TenantConfig::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Model::preventLazyLoading(! app()->isProduction());

        RateLimiter::for('api', function (Request $request) {
            if (app()->bound(CurrentTenant::class) && app(CurrentTenant::class)->hasTenant()) {
                $tenantId = app(CurrentTenant::class)->id();
                // Default to 1000 per minute, override via TenantConfig if plan provides it
                $limitValue = app(TenantConfig::class)->get('rate_limit', 1000);
                $limit = is_numeric($limitValue) ? (int) $limitValue : 1000;

                return Limit::perMinute($limit)->by($tenantId);
            }

            // IP based for unauthenticated/unresolved tenant requests (e.g., login)
            return Limit::perMinute(60)->by($request->ip());
        });

        // Password guessing: 5 tries a minute per e-mail and IP.
        RateLimiter::for('login', function (Request $request) {
            $email = $request->input('email');

            return Limit::perMinute(5)->by(Str::lower(is_string($email) ? $email : '').'|'.$request->ip());
        });

        Str::createUuidsUsing(function () {
            return Uuid::uuid7();
        });

        Gate::guessPolicyNamesUsing(function (string $modelClass) {
            // e.g. Modules\Invoice\Domain\Models\Invoice => Modules\Invoice\Http\Policies\InvoicePolicy
            if (str_starts_with($modelClass, 'Modules\\')) {
                return str_replace(
                    '\\Domain\\Models\\',
                    '\\Http\\Policies\\',
                    $modelClass
                ).'Policy';
            }

            return 'App\\Policies\\'.class_basename($modelClass).'Policy';
        });

        Sanctum::usePersonalAccessTokenModel(Token::class);

        Scramble::routes(function (Route $route) {
            return Str::startsWith($route->uri, 'api/');
        });

        // RestrictedDocsAccess always lets local development in.
        Gate::define('viewApiDocs', function ($user = null) {
            return config('scramble.public') === true;
        });

        // The plan catalog is global to every tenant, so only platform operators edit it.
        Gate::define('manageCatalog', function ($user = null) {
            return $user instanceof User && $user->hasRole(Role::SUPER_ADMIN);
        });

        // Members manage billing; only a tenant admin changes where the
        // tenant's events are sent or reads who did what.
        Gate::define('manageWebhookConfig', function ($user = null) {
            return $user instanceof User && $user->hasRole(Role::TENANT_ADMIN);
        });

        Gate::define('viewAuditLog', function ($user = null) {
            return $user instanceof User && $user->hasRole(Role::TENANT_ADMIN);
        });

        Gate::define('viewPulse', function ($user = null) {
            return $user instanceof User && $user->hasRole(Role::SUPER_ADMIN);
        });

        $checks = [
            DatabaseCheck::new(),
            CacheCheck::new(),
            QueueCheck::new(),
            PingCheck::new()->url('https://api.stripe.com'),
        ];

        if (extension_loaded('redis')) {
            $checks[] = RedisCheck::new();
        }

        Health::checks($checks);

        app('events')->listen(
            [JobProcessing::class, JobProcessed::class, JobExceptionOccurred::class, JobFailed::class],
            function () {
                // Line the database setting up with the tenant bound in the app.
                // A queue worker has none, so leftovers from the last job are
                // cleared. A job run straight away inside a tenant's request
                // or job must leave that tenant's rules in place.
                $rls = app(PostgresRlsManager::class);
                $tenantId = app()->bound(CurrentTenant::class) ? app(CurrentTenant::class)->id() : null;

                $tenantId !== null ? $rls->setTenantContext($tenantId) : $rls->clearTenantContext();
            }
        );
    }
}
