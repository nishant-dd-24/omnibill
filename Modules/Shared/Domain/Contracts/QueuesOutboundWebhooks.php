<?php

declare(strict_types=1);

namespace Modules\Shared\Domain\Contracts;

/**
 * Hands an outbound webhook recorded in the outbox to the module that sends
 * it. The outbox row's id is the delivery id, so a row is delivered once.
 */
interface QueuesOutboundWebhooks
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function queue(string $tenantId, string $eventName, array $payload, string $deliveryId, string $queue): void;
}
