<?php

declare(strict_types=1);

namespace Modules\IdentityAccess\Domain\Models;

use Laravel\Sanctum\PersonalAccessToken as SanctumPersonalAccessToken;

class Token extends SanctumPersonalAccessToken
{
    /**
     * Sanctum's migration creates `personal_access_tokens`; without this the
     * subclass name makes Eloquent look for a `tokens` table that does not exist.
     */
    protected $table = 'personal_access_tokens';
}
