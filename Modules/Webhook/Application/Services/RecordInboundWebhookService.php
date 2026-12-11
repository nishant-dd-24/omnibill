<?php

declare(strict_types=1);

namespace Modules\Webhook\Application\Services;

use Modules\Shared\Domain\Contracts\TenantDatabase;
use Modules\Webhook\Domain\Models\WebhookEvent;
use Modules\Webhook\Infrastructure\Jobs\ProcessInboundWebhookJob;

class RecordInboundWebhookService
{
    public function __construct(private readonly TenantDatabase $database) {}

    /**
     * Store a verified provider event once and queue it for processing.
     *
     * @param  array<mixed>  $payload
     * @return bool false when the event was already recorded
     */
    public function execute(string $provider, string $providerEventId, string $eventType, array $payload): bool
    {
        // Stripe events belong to no single company, so they are kept on the
        // system login; the app's login cannot read them.
        $webhookEventId = $this->database->executeBypassed(function () use ($provider, $providerEventId, $eventType, $payload): ?string {
            $exists = WebhookEvent::where('provider', $provider)
                ->where('provider_event_id', $providerEventId)
                ->exists();

            if ($exists) {
                return null;
            }

            return WebhookEvent::create([
                'provider' => $provider,
                'provider_event_id' => $providerEventId,
                'event_type' => $eventType,
                'payload' => $payload,
            ])->id;
        });

        if ($webhookEventId === null) {
            return false;
        }

        ProcessInboundWebhookJob::dispatch($webhookEventId);

        return true;
    }
}
