<?php

declare(strict_types=1);

namespace Modules\Webhook\Infrastructure\Http;

interface HostResolver
{
    /**
     * The IP addresses a host name resolves to.
     *
     * @return list<string>
     */
    public function resolve(string $host): array;
}
