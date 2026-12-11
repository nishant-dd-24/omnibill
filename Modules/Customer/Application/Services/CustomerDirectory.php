<?php

declare(strict_types=1);

namespace Modules\Customer\Application\Services;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Modules\Customer\Application\Data\CustomerData;
use Modules\Customer\Domain\Models\Customer;
use Modules\Shared\Domain\Contracts\FindCustomer;

/**
 * What other modules may read and record about customers, without the
 * Customer model.
 */
class CustomerDirectory implements FindCustomer
{
    public function existsInTenant(string $customerId, string $tenantId): bool
    {
        return Customer::query()->whereKey($customerId)->where('tenant_id', $tenantId)->exists();
    }

    /**
     * The customer, within the given company when one is named.
     *
     * @throws ModelNotFoundException when there is no such customer
     */
    public function get(string $customerId, ?string $tenantId = null): CustomerData
    {
        $customer = Customer::query()
            ->whereKey($customerId)
            ->when($tenantId !== null, fn ($query) => $query->where('tenant_id', $tenantId))
            ->firstOrFail();

        return new CustomerData(
            id: (string) $customer->id,
            tenantId: (string) $customer->tenant_id,
            name: (string) $customer->name,
            email: (string) $customer->email,
            stripeId: is_string($customer->stripe_id) && $customer->stripe_id !== '' ? $customer->stripe_id : null,
        );
    }

    /**
     * Remember the customer's id at the payment provider.
     */
    public function recordStripeId(string $customerId, string $stripeId): void
    {
        Customer::query()->whereKey($customerId)->firstOrFail()->update(['stripe_id' => $stripeId]);
    }
}
