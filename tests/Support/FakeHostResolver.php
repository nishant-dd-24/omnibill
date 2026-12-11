<?php

declare(strict_types=1);

namespace Tests\Support;

use Modules\Webhook\Infrastructure\Http\HostResolver;

/**
 * Resolves host names without DNS in tests: localhost to 127.0.0.1, any
 * name listed in $hosts to its address, everything else to a public one.
 */
class FakeHostResolver implements HostResolver
{
    /**
     * @param  array<string, list<string>>  $hosts
     */
    public function __construct(public array $hosts = []) {}

    public function resolve(string $host): array
    {
        if ($host === 'localhost') {
            return ['127.0.0.1'];
        }

        return $this->hosts[$host] ?? ['93.184.215.14'];
    }
}
