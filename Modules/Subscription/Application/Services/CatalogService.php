<?php

declare(strict_types=1);

namespace Modules\Subscription\Application\Services;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Modules\Subscription\Domain\Models\Plan;
use Modules\Subscription\Domain\Models\Price;

class CatalogService
{
    /**
     * The cache holds plain values, not models: Redis, file and database
     * caches only turn plain values back into PHP (cache.serializable_classes
     * is false), so a cached model would come back as an unusable object.
     * The key changed with the format, so old entries are never read.
     */
    private const CACHE_KEY = Plan::CATALOG_CACHE_KEY;

    private const CACHE_TTL = 3600; // 1 hour

    /**
     * @return Collection<int, Plan>
     */
    public function getActivePlans(): Collection
    {
        /** @var list<array{plan: array<string, mixed>, prices: list<array<string, mixed>>}> $rows */
        $rows = Cache::remember(self::CACHE_KEY, self::CACHE_TTL, function () {
            return Plan::where('is_active', true)->with('prices')->get()
                ->map(fn (Plan $plan) => [
                    'plan' => $plan->getAttributes(),
                    'prices' => $plan->prices->map(fn (Price $price) => $price->getAttributes())->values()->all(),
                ])
                ->values()
                ->all();
        });

        $plans = array_map(function (array $row): Plan {
            $plan = (new Plan)->newFromBuilder($row['plan']);
            $plan->setRelation('prices', (new Price)->newCollection(array_map(
                fn (array $attributes): Price => (new Price)->newFromBuilder($attributes),
                $row['prices'],
            )));

            return $plan;
        }, $rows);

        return (new Plan)->newCollection($plans);
    }

    public function clearCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    public function getPlanById(string $planId): ?Plan
    {
        return $this->getActivePlans()->firstWhere('id', $planId);
    }
}
