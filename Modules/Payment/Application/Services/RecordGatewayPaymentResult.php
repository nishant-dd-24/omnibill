<?php

declare(strict_types=1);

namespace Modules\Payment\Application\Services;

use Modules\Payment\Domain\Models\Payment;
use Modules\Shared\Domain\Context\CurrentTenant;
use Modules\Shared\Domain\Contracts\TenantDatabase;

/**
 * Records what the payment provider says happened to a payment, found by
 * its payment intent. Callers such as the inbound webhook job do not know
 * the company yet, so this finds it and works inside it.
 */
class RecordGatewayPaymentResult
{
    public function __construct(
        private readonly TenantDatabase $tenantDatabase,
        private readonly PaymentProcessor $paymentProcessor,
    ) {}

    /**
     * @param  array<string, mixed>  $gatewayResponse  only what the payment record needs
     * @return bool false when no payment has this intent (yet)
     */
    public function forPaymentIntent(string $paymentIntentId, string $status, array $gatewayResponse): bool
    {
        // The tenant rules hide every payment from the app's login without a
        // tenant. Look the payment up on the system connection, then act
        // inside its tenant.
        $found = $this->tenantDatabase->executeBypassed(
            fn () => Payment::withoutGlobalScopes()
                ->where('stripe_payment_intent_id', $paymentIntentId)
                ->first(['id', 'tenant_id'])
        );

        if (! $found instanceof Payment) {
            return false;
        }

        $tenantId = (string) $found->tenant_id;
        $previousTenant = app()->bound(CurrentTenant::class) ? app(CurrentTenant::class) : null;
        app()->instance(CurrentTenant::class, new CurrentTenant($tenantId));
        $this->tenantDatabase->setTenantContext($tenantId);

        try {
            /** @var Payment $payment */
            $payment = Payment::findOrFail($found->id);

            // The provider can send the same result more than once.
            if ($payment->status !== $status) {
                $this->paymentProcessor->processWebhook($payment, $status, $gatewayResponse);
            }
        } finally {
            $this->tenantDatabase->clearTenantContext();
            if ($previousTenant !== null) {
                app()->instance(CurrentTenant::class, $previousTenant);
            } else {
                app()->forgetInstance(CurrentTenant::class);
            }
        }

        return true;
    }
}
