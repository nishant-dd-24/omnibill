<?php

declare(strict_types=1);

namespace Modules\Tenant\Application\Services;

use Modules\Tenant\Domain\Models\Tenant;

class UpdateTenantService
{
    /**
     * @param  array{name?: string, slug?: string}  $data
     */
    public function execute(Tenant $tenant, array $data): Tenant
    {
        if (isset($data['name'])) {
            $tenant->name = $data['name'];
        }

        // Changing the short name changes the company's subdomain.
        if (isset($data['slug'])) {
            $tenant->slug = $data['slug'];
        }

        $tenant->save();

        return $tenant;
    }
}
