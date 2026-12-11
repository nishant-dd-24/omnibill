<?php

declare(strict_types=1);

namespace Modules\Webhook\Infrastructure\Http;

/**
 * Keeps outbound webhooks to public addresses, so a tenant's webhook URL
 * cannot make the server call itself or an internal service.
 */
class WebhookUrlGuard
{
    public function __construct(
        private readonly HostResolver $resolver,
    ) {}

    /**
     * Checks the URL and returns the address to connect to, or null when
     * private addresses are allowed and no pinning is needed.
     *
     * @throws UnsafeWebhookUrl
     */
    public function check(string $url): ?string
    {
        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = (string) ($parts['host'] ?? '');

        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            throw new UnsafeWebhookUrl('The webhook URL must be an http or https address.');
        }

        if (config()->boolean('webhooks.allow_private_urls')) {
            return null;
        }

        $host = trim($host, '[]');
        $addresses = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : $this->resolver->resolve($host);

        if ($addresses === []) {
            throw new UnsafeWebhookUrl("The webhook host {$host} could not be resolved.");
        }

        foreach ($addresses as $address) {
            if (! $this->isPublic($address)) {
                throw new UnsafeWebhookUrl('The webhook URL points to an address that is not allowed.');
            }
        }

        return $addresses[0];
    }

    private function isPublic(string $address): bool
    {
        // An IPv4 address written as IPv6 is checked as IPv4.
        if (preg_match('/^::ffff:(\d+\.\d+\.\d+\.\d+)$/i', $address, $match) === 1) {
            $address = $match[1];
        }

        if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }

        // Shared address space (carrier-grade NAT), not covered by the flags above.
        if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            $long = ip2long($address);

            return ! ($long >= ip2long('100.64.0.0') && $long <= ip2long('100.127.255.255'));
        }

        return true;
    }
}
