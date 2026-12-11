<?php

declare(strict_types=1);

namespace Modules\Webhook\Application\Services;

use Modules\Shared\Domain\Contracts\QueuesOutboundWebhooks;
use Modules\Webhook\Infrastructure\Jobs\DeliverOutboundWebhookJob;

class QueueOutboundWebhook implements QueuesOutboundWebhooks
{
    public function queue(string $tenantId, string $eventName, array $payload, string $deliveryId, string $queue): void
    {
        DeliverOutboundWebhookJob::dispatch($tenantId, $eventName, $payload, $deliveryId)->onQueue($queue);
    }
}
