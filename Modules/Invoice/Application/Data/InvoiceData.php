<?php

declare(strict_types=1);

namespace Modules\Invoice\Application\Data;

use Carbon\CarbonImmutable;

/**
 * An invoice as other modules see it. Amounts are in minor units.
 */
final readonly class InvoiceData
{
    public function __construct(
        public string $id,
        public string $tenantId,
        public string $customerId,
        public ?string $subscriptionId,
        public string $number,
        public string $status,
        public string $currency,
        public int $total,
        public int $amountPaid,
        public int $amountDue,
        public ?CarbonImmutable $finalizedAt,
        public ?CarbonImmutable $paidAt,
    ) {}

    public function isOpen(): bool
    {
        return strtolower($this->status) === 'open';
    }
}
