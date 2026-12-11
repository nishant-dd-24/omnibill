<?php

declare(strict_types=1);

namespace Modules\Tenant\Domain\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Tenant\Domain\Services\TenantSlug;

class Tenant extends Model
{
    use HasUuids, SoftDeletes;

    protected $fillable = [
        'name',
        'slug',
        'status',
    ];

    /**
     * Fill the id and, unless one was chosen, the short name made from the
     * company's name. Laravel calls this before every insert, even when
     * model events are faked in tests.
     */
    public function setUniqueIds(): void
    {
        parent::setUniqueIds();

        if (blank($this->slug)) {
            $this->slug = self::freeSlugFor((string) $this->name);
        }
    }

    /**
     * The first short name made from $name that no company, deleted or not,
     * has yet.
     */
    public static function freeSlugFor(string $name): string
    {
        return TenantSlug::firstFree(
            $name,
            fn (string $slug): bool => static::withTrashed()->where('slug', $slug)->exists()
        );
    }

    /**
     * Short names are stored in lower case, as hosts are compared.
     */
    public function setSlugAttribute(?string $value): void
    {
        $this->attributes['slug'] = $value === null ? null : strtolower($value);
    }

    /**
     * @return HasOne<TenantSettings, $this>
     */
    public function settings(): HasOne
    {
        return $this->hasOne(TenantSettings::class);
    }

    /**
     * @return HasOne<TenantPlanAssignment, $this>
     */
    public function planAssignment(): HasOne
    {
        return $this->hasOne(TenantPlanAssignment::class);
    }
}
