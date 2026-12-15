<?php

declare(strict_types=1);

namespace Modules\Subscription\Domain\Services;

use Illuminate\Support\Carbon;
use Modules\Shared\Domain\Exceptions\DomainException;
use Modules\Subscription\Domain\Models\Price;

/**
 * Works out where a billing period ends, from the price's interval.
 */
class BillingPeriod
{
    public static function endFor(Carbon $start, Price $price): Carbon
    {
        $count = max(1, (int) $price->interval_count);
        $end = $start->copy();

        return match (strtolower((string) $price->interval)) {
            'day' => $end->addDays($count),
            'week' => $end->addWeeks($count),
            'month' => $end->addMonthsNoOverflow($count),
            'year' => $end->addYearsNoOverflow($count),
            default => throw new DomainException("Unknown billing interval: {$price->interval}"),
        };
    }
}
