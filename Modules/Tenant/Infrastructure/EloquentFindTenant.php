<?php

declare(strict_types=1);

namespace Modules\Tenant\Infrastructure;

use Modules\Shared\Domain\Contracts\FindTenant;
use Modules\Shared\Domain\ValueObjects\TenantReference;
use Modules\Tenant\Domain\Models\Tenant;

class EloquentFindTenant implements FindTenant
{
    public function byId(string $id): ?TenantReference
    {
        return $this->reference(Tenant::query()->whereKey($id)->first(['id', 'status']));
    }

    public function bySlug(string $slug): ?TenantReference
    {
        return $this->reference(Tenant::query()->where('slug', strtolower($slug))->first(['id', 'status']));
    }

    private function reference(?Tenant $tenant): ?TenantReference
    {
        return $tenant === null ? null : new TenantReference((string) $tenant->id, (string) $tenant->status);
    }
}
