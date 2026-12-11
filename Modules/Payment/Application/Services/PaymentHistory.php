<?php

declare(strict_types=1);

namespace Modules\Payment\Application\Services;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Modules\Payment\Domain\Models\Payment;

/**
 * What other modules may read about past payments, without the Payment model.
 */
class PaymentHistory
{
    public function failedCountForInvoice(string $invoiceId): int
    {
        return Payment::query()->where('invoice_id', $invoiceId)->where('status', 'failed')->count();
    }

    public function lastFailureForInvoice(string $invoiceId): ?CarbonImmutable
    {
        $updatedAt = Payment::query()
            ->where('invoice_id', $invoiceId)
            ->where('status', 'failed')
            ->latest('updated_at')
            ->value('updated_at');

        if ($updatedAt instanceof DateTimeInterface) {
            return CarbonImmutable::instance($updatedAt);
        }

        return is_string($updatedAt) ? CarbonImmutable::parse($updatedAt) : null;
    }
}
