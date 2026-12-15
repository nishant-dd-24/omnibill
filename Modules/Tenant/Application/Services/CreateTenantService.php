<?php

declare(strict_types=1);

namespace Modules\Tenant\Application\Services;

use Modules\Tenant\Domain\Models\Tenant;

class CreateTenantService
{
    /**
     * @param  array{name: string, slug?: string}  $data
     */
    public function execute(array $data): Tenant
    {
        return Tenant::create([
            'name' => $data['name'],
            // Without a chosen short name, one is made from the name.
            'slug' => $data['slug'] ?? null,
            'status' => 'Pending',
        ]);
    }
}
