<?php

declare(strict_types=1);

namespace Modules\Tenant\Domain\Services;

use Illuminate\Support\Str;

/**
 * A company's short name: the subdomain that finds it (acme.omnibill.app).
 * Lower-case letters, digits and hyphens, 3 to 63 characters, not starting
 * or ending with a hyphen, and not a name the app uses for itself.
 */
final class TenantSlug
{
    public const PATTERN = '/^[a-z0-9][a-z0-9-]{1,61}[a-z0-9]$/';

    public const RESERVED = [
        'admin', 'api', 'app', 'assets', 'auth', 'billing', 'cdn', 'dashboard',
        'docs', 'help', 'login', 'mail', 'omnibill', 'static', 'status', 'support', 'www',
    ];

    public static function isValid(string $slug): bool
    {
        return preg_match(self::PATTERN, $slug) === 1;
    }

    public static function isReserved(string $slug): bool
    {
        return in_array($slug, self::RESERVED, true);
    }

    /**
     * The short name a company would get from its name, before checking
     * whether another company has it.
     */
    public static function baseFrom(string $name): string
    {
        $slug = trim(Str::limit(Str::slug($name), 55, ''), '-');

        if (strlen($slug) < 3) {
            $slug = trim('company-'.$slug, '-');
        }

        return $slug;
    }

    /**
     * The first free short name made from $name: the base, then base-2,
     * base-3 and so on. $taken says whether a short name is in use.
     *
     * @param  callable(string): bool  $taken
     */
    public static function firstFree(string $name, callable $taken): string
    {
        $base = self::baseFrom($name);
        $candidate = $base;

        for ($n = 2; self::isReserved($candidate) || $taken($candidate); $n++) {
            $candidate = "{$base}-{$n}";
        }

        return $candidate;
    }
}
