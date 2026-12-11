<?php

declare(strict_types=1);

namespace Modules\Webhook\Application\Services;

use Modules\Webhook\Domain\Models\WebhookEvent;
use Modules\Webhook\Infrastructure\Jobs\ProcessInboundWebhookJob;

class RecordInboundWebhookService
{
    /**
     * Store a verified provider event once and queue it for processing.
     *
     * @param  array<mixed>  $payload
     * @return bool false when the event was already recorded
     */
    public function execute(string $provider, string $providerEventId, string $eventType, array $payload): bool
    {
        $exists = WebhookEvent::where('provider', $provider)
            ->where('provider_event_id', $providerEventId)
            ->exists();

        if ($exists) {
            return false;
        }

        $webhookEvent = WebhookEvent::create([
            'provider' => $provider,
            'provider_event_id' => $providerEventId,
            'event_type' => $eventType,
            'payload' => $payload,
        ]);

        ProcessInboundWebhookJob::dispatch($webhookEvent->id);

        return true;
    }
}
