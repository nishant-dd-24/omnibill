<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Modules\Customer\Domain\Models\Customer;
use Modules\IdentityAccess\Domain\Models\User;
use Modules\Subscription\Domain\Models\Plan;
use Modules\Subscription\Domain\Models\Price;
use Modules\Subscription\Domain\Models\Subscription;
use Modules\Tenant\Domain\Models\Tenant;

uses(RefreshDatabase::class);

function subscribeWithKey(User $user, Customer $customer, Price $price, string $key): TestResponse
{
    return test()->actingAs($user)
        ->withHeaders(['X-Tenant-ID' => $user->tenant_id, 'Idempotency-Key' => $key])
        ->postJson('/api/v1/subscriptions', [
            'customer_id' => $customer->id,
            'plan_id' => $price->plan_id,
            'items' => [['price_id' => $price->id, 'quantity' => 1]],
        ]);
}

beforeEach(function () {
    $this->price = Price::factory()->create([
        'plan_id' => Plan::factory()->create(['is_active' => true])->id,
    ]);
});

it('never replays one company\'s response to another that sends the same key', function () {
    [$first, $second] = collect(['First', 'Second'])->map(function (string $name): array {
        $tenant = Tenant::create(['name' => $name, 'status' => 'active']);

        return [
            User::factory()->create(['tenant_id' => $tenant->id]),
            Customer::factory()->create(['tenant_id' => $tenant->id]),
        ];
    })->all();

    $firstResponse = subscribeWithKey($first[0], $first[1], $this->price, 'shared-key');
    $secondResponse = subscribeWithKey($second[0], $second[1], $this->price, 'shared-key');

    $firstResponse->assertCreated()->assertJsonPath('data.customer_id', $first[1]->id);
    $secondResponse->assertCreated()->assertJsonPath('data.customer_id', $second[1]->id);

    // A retry by the first company still gets its own reply and creates nothing new.
    $retry = subscribeWithKey($first[0], $first[1], $this->price, 'shared-key');
    $retry->assertCreated();
    expect($retry->json())->toBe($firstResponse->json())
        ->and(Subscription::withoutGlobalScopes()->count())->toBe(2);
});

it('never replays one user\'s response to a colleague who sends the same key', function () {
    $tenant = Tenant::create(['name' => 'Shared Company', 'status' => 'active']);
    [$alice, $bob] = User::factory()->count(2)->create(['tenant_id' => $tenant->id])->all();
    [$aliceCustomer, $bobCustomer] = Customer::factory()->count(2)->create(['tenant_id' => $tenant->id])->all();

    subscribeWithKey($alice, $aliceCustomer, $this->price, 'shared-key')
        ->assertCreated()->assertJsonPath('data.customer_id', $aliceCustomer->id);
    subscribeWithKey($bob, $bobCustomer, $this->price, 'shared-key')
        ->assertCreated()->assertJsonPath('data.customer_id', $bobCustomer->id);
});
