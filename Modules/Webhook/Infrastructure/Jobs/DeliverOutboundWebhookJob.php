<?php

declare(strict_types=1);

namespace Modules\Webhook\Infrastructure\Jobs;

use Illuminate\Support\Facades\Http;
use Modules\Shared\Domain\Contracts\GetTenantSettings;
use Modules\Shared\Infrastructure\Jobs\TenantAwareJob;
use Modules\Webhook\Domain\Models\OutboundWebhookDelivery;
use Modules\Webhook\Infrastructure\Http\UnsafeWebhookUrl;
use Modules\Webhook\Infrastructure\Http\WebhookUrlGuard;
use Throwable;

class DeliverOutboundWebhookJob extends TenantAwareJob
{
    public int $tries = 3;

    /**
     * @var array<int, int>
     */
    public array $backoff = [10, 60, 300];

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        string $tenantId,
        public readonly string $eventName,
        public readonly array $payload,
        public readonly ?string $deliveryId = null
    ) {
        parent::__construct($tenantId);
    }

    public function handle(GetTenantSettings $getTenantSettings, ?WebhookUrlGuard $guard = null): void
    {
        $guard ??= app(WebhookUrlGuard::class);
        $settings = $getTenantSettings->execute($this->tenantId);
        $webhookUrl = $settings['webhook_url'] ?? null;
        $webhookSecret = $settings['webhook_secret'] ?? null;

        if (! $webhookUrl) {
            return;
        }

        $delivery = $this->deliveryId ? OutboundWebhookDelivery::find($this->deliveryId) : null;

        if ($delivery?->delivered_at !== null) {
            return; // Already delivered.
        }

        if (! $delivery) {
            $delivery = new OutboundWebhookDelivery;
            $delivery->forceFill(array_filter([
                'id' => $this->deliveryId,
                'tenant_id' => $this->tenantId,
                'event_name' => $this->eventName,
                'payload' => $this->payload,
                'attempts' => 0,
            ], fn ($value) => $value !== null))->save();
        }

        $delivery->increment('attempts');

        $url = is_string($webhookUrl) ? $webhookUrl : '';

        // Check where the URL points every time: DNS can change after the
        // URL was saved. The request then goes to the checked address only.
        try {
            $address = $guard->check($url);
        } catch (UnsafeWebhookUrl $e) {
            $delivery->update(['error_message' => $e->getMessage()]);
            $this->fail($e);

            return;
        }

        $body = json_encode($this->payload) ?: '';
        $secret = is_string($webhookSecret) ? $webhookSecret : '';

        $request = Http::withHeaders(array_filter([
            'X-OmniBill-Signature' => hash_hmac('sha256', $body, $secret),
            'X-OmniBill-Event-Id' => $this->deliveryId ?? (is_string($this->payload['id'] ?? null) ? $this->payload['id'] : null),
            'X-OmniBill-Event-Type' => $this->eventName,
        ]))
            ->withBody($body, 'application/json')
            ->timeout(max(1, config()->integer('webhooks.timeout', 10)))
            ->withoutRedirecting();

        if ($address !== null) {
            $request = $request->withOptions(['curl' => [CURLOPT_RESOLVE => [$this->resolveEntry($url, $address)]]]);
        }

        $response = $request->post($url);

        if ($response->successful()) {
            $delivery->update([
                'response_status' => $response->status(),
                'delivered_at' => now(),
                'error_message' => null,
            ]);
        } else {
            $delivery->update([
                'response_status' => $response->status(),
                'error_message' => mb_substr($response->body(), 0, 2000),
            ]);

            $response->throw();
        }
    }

    public function failed(Throwable $exception): void
    {
        if ($this->deliveryId) {
            $delivery = OutboundWebhookDelivery::find($this->deliveryId);
            if ($delivery && $delivery->error_message === null) {
                $delivery->update([
                    'error_message' => $exception->getMessage(),
                ]);
            }
        }
    }

    /**
     * A curl resolve entry ("host:port:address") that pins the host to the
     * address that was checked.
     */
    private function resolveEntry(string $url, string $address): string
    {
        $parts = parse_url($url);
        $host = (string) ($parts['host'] ?? '');
        $port = $parts['port'] ?? (strtolower((string) ($parts['scheme'] ?? '')) === 'https' ? 443 : 80);
        $address = str_contains($address, ':') ? "[{$address}]" : $address;

        return "{$host}:{$port}:{$address}";
    }
}
