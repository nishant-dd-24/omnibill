<?php

declare(strict_types=1);

namespace Modules\Subscription\Domain\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Shared\Domain\Scopes\TenantScope;

class SubscriptionItem extends Model
{
    use HasUuids;
    use SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'subscription_id',
        'price_id',
        'quantity',
    ];

    protected $casts = [
        'quantity' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $item) {
            // A child row belongs to its parent's company.
            if (! $item->getAttribute('tenant_id')) {
                $item->setAttribute('tenant_id', Subscription::withoutGlobalScope(TenantScope::class)
                    ->whereKey($item->getAttribute('subscription_id'))
                    ->value('tenant_id'));
            }
        });
    }

    /**
     * @return BelongsTo<Subscription, $this>
     */
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    /**
     * @return BelongsTo<Price, $this>
     */
    public function price(): BelongsTo
    {
        return $this->belongsTo(Price::class);
    }
}
