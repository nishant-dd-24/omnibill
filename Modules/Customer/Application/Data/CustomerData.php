<?php

declare(strict_types=1);

namespace Modules\Customer\Application\Data;

/**
 * A customer as other modules see it.
 */
final readonly class CustomerData
{
    public function __construct(
        public string $id,
        public string $tenantId,
        public string $name,
        public string $email,
        public ?string $stripeId,
    ) {}
}
