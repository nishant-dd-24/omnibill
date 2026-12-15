<?php

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Modules\Customer\Domain\Models\Customer;
use Modules\IdentityAccess\Domain\Enums\Role;
use Modules\IdentityAccess\Domain\Models\User;
use Modules\Invoice\Domain\Models\Invoice;
use Modules\Payment\Domain\Models\Payment;
use Modules\Shared\Domain\Models\OutboxEvent;
use Modules\Tenant\Domain\Models\Tenant;
use Modules\Webhook\Domain\Models\OutboundWebhookDelivery;
use Modules\Webhook\Domain\Models\WebhookEvent;
use Modules\Webhook\Infrastructure\Jobs\ProcessInboundWebhookJob;

uses(RefreshDatabase::class);

beforeEach(function () {
    Mail::fake();
    Http::fake(['https://hooks.example.com/*' => Http::response(['ok' => true], 200)]);

    $this->tenant = Tenant::create(['name' => 'Hooked Tenant', 'status' => 'Active']);
    $this->customer = Customer::create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Hooked Customer',
        'email' => 'hooked@example.com',
    ]);
    $this->invoice = Invoice::factory()->create([
        'tenant_id' => $this->tenant->id,
        'customer_id' => $this->customer->id,
        'subscription_id' => null,
        'status' => 'open',
        'total' => 1200,
        'amount_due' => 1200,
        'amount_paid' => 0,
    ]);
    Payment::withoutGlobalScopes()->create([
        'tenant_id' => $this->tenant->id,
        'invoice_id' => $this->invoice->id,
        'customer_id' => $this->customer->id,
        'stripe_payment_intent_id' => 'pi_hooked',
        'amount' => 1200,
        'currency' => 'USD',
        'status' => 'pending',
    ]);
});

function useWebhookUrl(Tenant $tenant, string $url, string $secret = 'whsec_test'): void
{
    $tenant->settings()->create([
        'settings' => ['webhook_url' => $url, 'webhook_secret' => $secret],
    ]);
}

function payHookedInvoice(): void
{
    $event = WebhookEvent::create([
        'provider' => 'stripe',
        'provider_event_id' => 'evt_'.Str::random(10),
        'event_type' => 'payment_intent.succeeded',
        'payload' => ['data' => ['object' => ['id' => 'pi_hooked']]],
    ]);
    dispatch_sync(new ProcessInboundWebhookJob($event->id));
}

it('sends the company a signed invoice.paid webhook, once', function () {
    useWebhookUrl($this->tenant, 'https://hooks.example.com/omnibill');

    payHookedInvoice();

    $row = OutboxEvent::withoutGlobalScopes()->where('event_name', 'invoice.paid.v1')->first();
    expect($row)->not->toBeNull()
        ->and($row->tenant_id)->toBe($this->tenant->id)
        ->and($row->processed_at)->toBeNull();

    // The outbox dispatcher runs on the app's login, outside any tenant.
    $this->asAppRole(fn () => $this->artisan('omnibill:dispatch-outbox')->assertSuccessful()->run());
    $this->asAppRole(fn () => $this->artisan('omnibill:dispatch-outbox')->assertSuccessful()->run());

    Http::assertSentCount(1);
    Http::assertSent(function ($request) use ($row) {
        $body = json_decode($request->body(), true);

        return $request->url() === 'https://hooks.example.com/omnibill'
            && $request->header('X-OmniBill-Signature')[0] === hash_hmac('sha256', $request->body(), 'whsec_test')
            && $request->header('X-OmniBill-Event-Id')[0] === $row->id
            && $body['id'] === $row->id
            && $body['type'] === 'invoice.paid.v1'
            && $body['data']['invoice']['id'] === $this->invoice->id
            && $body['data']['invoice']['status'] === 'paid';
    });

    expect(OutboxEvent::withoutGlobalScopes()->find($row->id)->processed_at)->not->toBeNull()
        ->and(OutboundWebhookDelivery::withoutGlobalScopes()->find($row->id)?->delivered_at)->not->toBeNull();
});

it('writes no webhook when the company has no webhook URL', function () {
    payHookedInvoice();

    expect(OutboxEvent::withoutGlobalScopes()->count())->toBe(0);
});

it('refuses to post to a private address', function () {
    useWebhookUrl($this->tenant, 'http://10.0.0.5/hook');

    payHookedInvoice();
    $this->asAppRole(fn () => $this->artisan('omnibill:dispatch-outbox')->assertSuccessful()->run());

    Http::assertNothingSent();
    expect(OutboundWebhookDelivery::withoutGlobalScopes()->first()?->error_message)->toContain('not allowed');
});

it('only accepts a public webhook URL and gives the admin a signing secret', function () {
    $admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
    $admin->roles()->create(['role' => Role::TENANT_ADMIN->value]);
    $headers = ['X-Tenant-ID' => $this->tenant->id];

    $this->actingAs($admin)->withHeaders($headers)
        ->putJson('/api/v1/webhook-config', ['webhook_url' => 'http://127.0.0.1:8080/hook'])
        ->assertStatus(422);

    $response = $this->actingAs($admin)->withHeaders($headers)
        ->putJson('/api/v1/webhook-config', ['webhook_url' => 'https://hooks.example.com/omnibill'])
        ->assertStatus(200);

    $secret = $response->json('data.signing_secret');
    expect($secret)->toStartWith('whsec_');

    // The secret stays the same when the URL changes.
    $again = $this->actingAs($admin)->withHeaders($headers)
        ->putJson('/api/v1/webhook-config', ['webhook_url' => 'https://hooks.example.com/v2'])
        ->assertStatus(200);
    expect($again->json('data.signing_secret'))->toBe($secret);
});

it('dispatches the outbox every minute', function () {
    $commands = collect(app(Schedule::class)->events())->map(fn ($event) => $event->command)->implode("\n");

    expect($commands)->toContain('omnibill:dispatch-outbox');
});
