<?php

declare(strict_types=1);

namespace Modules\Shared\Domain\ValueObjects;

/**
 * The little a request needs to know about its company: who it is and
 * whether it may use the API.
 */
final readonly class TenantReference
{
    /** Companies in these states are turned away. */
    private const CLOSED_STATUSES = ['Suspended', 'Cancelled'];

    public function __construct(
        public string $id,
        public string $status,
    ) {}

    public function isOpen(): bool
    {
        return ! in_array($this->status, self::CLOSED_STATUSES, true);
    }
}
