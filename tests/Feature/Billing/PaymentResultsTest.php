<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Modules\Customer\Domain\Models\Customer;
use Modules\Invoice\Application\Services\FinalizeInvoiceService;
use Modules\Invoice\Domain\Models\Invoice;
use Modules\Notification\Domain\Models\NotificationLog;
use Modules\Notification\Infrastructure\Mail\InvoicePaidMailable;
use Modules\Notification\Infrastructure\Mail\PaymentFailedMailable;
use Modules\Payment\Domain\Models\Payment;
use Modules\Shared\Domain\Scopes\TenantScope;
use Modules\Tenant\Domain\Models\Tenant;
use Modules\Webhook\Domain\Models\WebhookEvent;
use Modules\Webhook\Infrastructure\Jobs\ProcessInboundWebhookJob;

uses(RefreshDatabase::class);

beforeEach(function () {
    Mail::fake();

    $this->tenant = Tenant::create(['name' => 'Billing Tenant', 'status' => 'active']);
    $this->customer = Customer::create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Paying Customer',
        'email' => 'payer@example.com',
    ]);
    $this->invoice = Invoice::factory()->create([
        'tenant_id' => $this->tenant->id,
        'customer_id' => $this->customer->id,
        'subscription_id' => null,
        'status' => 'open',
        'subtotal' => 1000,
        'tax_total' => 0,
        'total' => 1000,
        'amount_due' => 1000,
        'amount_paid' => 0,
    ]);
    $this->payment = Payment::withoutGlobalScopes()->create([
        'tenant_id' => $this->tenant->id,
        'invoice_id' => $this->invoice->id,
        'customer_id' => $this->customer->id,
        'stripe_payment_intent_id' => 'pi_results_1',
        'amount' => 1000,
        'currency' => 'USD',
        'status' => 'pending',
    ]);
});

function receiveStripeEvent(string $type, string $paymentIntentId, array $object = []): void
{
    $event = WebhookEvent::create([
        'provider' => 'stripe',
        'provider_event_id' => 'evt_'.uniqid(),
        'event_type' => $type,
        'payload' => ['data' => ['object' => ['id' => $paymentIntentId] + $object]],
    ]);

    // On the queue, as the app's role with no tenant set.
    dispatch_sync(new ProcessInboundWebhookJob($event->id));
}

it('marks the payment and its invoice paid and e-mails a receipt', function () {
    receiveStripeEvent('payment_intent.succeeded', 'pi_results_1');

    $payment = Payment::withoutGlobalScope(TenantScope::class)->find($this->payment->id);
    $invoice = Invoice::withoutGlobalScope(TenantScope::class)->find($this->invoice->id);

    expect($payment->status)->toBe('succeeded')
        ->and($payment->attempts()->withoutGlobalScope(TenantScope::class)->count())->toBe(1)
        ->and($invoice->status)->toBe('paid')
        ->and($invoice->amount_paid)->toBe(1000)
        ->and($invoice->amount_due)->toBe(0)
        ->and($invoice->paid_at)->not->toBeNull();

    Mail::assertSent(InvoicePaidMailable::class, fn ($mail) => $mail->hasTo('payer@example.com'));
    expect(NotificationLog::withoutGlobalScope(TenantScope::class)
        ->where('type', 'invoice_paid')->where('status', 'sent')->count())->toBe(1);
});

it('marks the payment failed, flags the invoice and e-mails the customer', function () {
    receiveStripeEvent('payment_intent.payment_failed', 'pi_results_1', [
        'last_payment_error' => ['message' => 'Your card was declined.'],
    ]);

    $payment = Payment::withoutGlobalScope(TenantScope::class)->find($this->payment->id);
    $invoice = Invoice::withoutGlobalScope(TenantScope::class)->find($this->invoice->id);

    expect($payment->status)->toBe('failed')
        ->and($invoice->status)->toBe('payment_failed')
        ->and($invoice->amount_due)->toBe(1000);

    Mail::assertSent(PaymentFailedMailable::class, fn ($mail) => $mail->hasTo('payer@example.com'));
    Mail::assertNotSent(InvoicePaidMailable::class);
});

it('does nothing more when Stripe repeats a success', function () {
    receiveStripeEvent('payment_intent.succeeded', 'pi_results_1');
    receiveStripeEvent('payment_intent.succeeded', 'pi_results_1');

    $invoice = Invoice::withoutGlobalScope(TenantScope::class)->find($this->invoice->id);
    expect($invoice->amount_paid)->toBe(1000)
        ->and($invoice->amount_due)->toBe(0);
    Mail::assertSentCount(1);
});

it('renders and stores the PDF when an invoice is finalized', function () {
    Storage::fake('s3');
    $draft = Invoice::factory()->create([
        'tenant_id' => $this->tenant->id,
        'customer_id' => $this->customer->id,
        'subscription_id' => null,
        'status' => 'draft',
    ]);

    app(FinalizeInvoiceService::class)->execute($draft);

    $draft = Invoice::withoutGlobalScope(TenantScope::class)->find($draft->id);
    expect($draft->status)->toBe('open')
        ->and($draft->pdf_url)->not->toBeNull();
    Storage::disk('s3')->assertExists($draft->pdf_url);
});

it('keeps the invoice open with the rest due after a part payment', function () {
    Payment::withoutGlobalScopes()->whereKey($this->payment->id)->update(['amount' => 400]);

    receiveStripeEvent('payment_intent.succeeded', 'pi_results_1');

    $invoice = Invoice::withoutGlobalScope(TenantScope::class)->find($this->invoice->id);
    expect($invoice->status)->toBe('open')
        ->and($invoice->amount_paid)->toBe(400)
        ->and($invoice->amount_due)->toBe(600)
        ->and($invoice->paid_at)->toBeNull();
    Mail::assertNotSent(InvoicePaidMailable::class);
});

it('reads the payment from an invoice.payment_failed event', function () {
    $event = WebhookEvent::create([
        'provider' => 'stripe',
        'provider_event_id' => 'evt_invoice_failed',
        'event_type' => 'invoice.payment_failed',
        'payload' => ['data' => ['object' => ['id' => 'in_123', 'payment_intent' => 'pi_results_1']]],
    ]);

    dispatch_sync(new ProcessInboundWebhookJob($event->id));

    $payment = Payment::withoutGlobalScope(TenantScope::class)->find($this->payment->id);
    $invoice = Invoice::withoutGlobalScope(TenantScope::class)->find($this->invoice->id);
    expect($payment->status)->toBe('failed')
        ->and($invoice->status)->toBe('payment_failed');
});
