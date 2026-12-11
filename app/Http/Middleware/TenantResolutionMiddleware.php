<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Modules\Shared\Domain\Context\CurrentTenant;
use Modules\Shared\Domain\Contracts\FindTenant;
use Modules\Tenant\Infrastructure\Database\PostgresRlsManager;
use Symfony\Component\HttpFoundation\Response;

/**
 * Finds the request's company, by subdomain first (acme.omnibill.app) and
 * then by the X-Tenant-ID header, and binds it for the rest of the request.
 * Unknown or deleted companies get 404, suspended or cancelled ones 403.
 */
class TenantResolutionMiddleware
{
    public function __construct(
        private readonly PostgresRlsManager $rlsManager,
        private readonly FindTenant $findTenant,
    ) {}

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $tenant = null;
        $slug = $this->subdomainSlug($request);
        $header = $request->header('X-Tenant-ID');

        if ($slug !== null) {
            $tenant = $this->findTenant->bySlug($slug);
            if ($tenant === null) {
                return $this->error(404, 'tenant_not_found', 'No company uses this subdomain.');
            }
        } elseif (is_string($header) && $header !== '') {
            // Tenant ids are UUIDs; anything else never reaches the database.
            if (! Str::isUuid($header)) {
                return $this->error(400, 'invalid_tenant', 'The tenant identifier must be a UUID.');
            }

            $tenant = $this->findTenant->byId($header);
            if ($tenant === null) {
                return $this->error(404, 'tenant_not_found', 'No company has this tenant identifier.');
            }
        }

        if ($tenant !== null && ! $tenant->isOpen()) {
            return $this->error(403, 'tenant_inactive', 'This company is suspended or cancelled.');
        }

        $tenantId = $tenant?->id;

        // Bind the request-scoped singleton
        app()->instance(CurrentTenant::class, new CurrentTenant($tenantId));

        if ($tenantId !== null) {
            Context::add('tenant_id', $tenantId);
            $this->rlsManager->setTenantContext($tenantId);
        }

        try {
            return $next($request);
        } finally {
            $this->rlsManager->clearTenantContext();
        }
    }

    /**
     * The company short name in the host, or null when the host has none.
     */
    private function subdomainSlug(Request $request): ?string
    {
        $host = strtolower($request->getHost());

        // An IP address is not a company subdomain.
        if ($host === '' || filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return null;
        }

        $baseDomain = config('tenancy.base_domain');

        if (is_string($baseDomain) && $baseDomain !== '') {
            $suffix = '.'.strtolower(ltrim($baseDomain, '.'));
            if (! str_ends_with($host, $suffix)) {
                return null;
            }
            $label = substr($host, 0, -strlen($suffix));

            return $label === '' || str_contains($label, '.') || $label === 'api' || $label === 'www' ? null : $label;
        }

        $parts = explode('.', $host);
        if (count($parts) >= 3 && $parts[0] !== 'api' && $parts[0] !== 'www') {
            return $parts[0];
        }

        return null;
    }

    private function error(int $status, string $code, string $message): JsonResponse
    {
        return response()->json([
            'error' => [
                'code' => $code,
                'message' => $message,
                'correlation_id' => Context::get('correlation_id'),
            ],
        ], $status);
    }
}
