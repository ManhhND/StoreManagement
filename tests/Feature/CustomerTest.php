<?php

use App\Models\Customer;
use App\Models\Invoice;

/*
| /api/customers: everyone reads, creates and updates (staff manage customers
| from the Sale screen); only admins delete. No 409 on delete.
*/

function customerPayload(array $overrides = []): array
{
    return [
        'name' => 'Nguyen Van An',
        'phone' => '0901111111',
        'address' => '1 Nguyen Hue, HCMC',
        'email' => 'an@example.com',
        ...$overrides,
    ];
}

describe('access', function () {
    it('rejects guests with 401', function () {
        $customer = Customer::factory()->create();

        $this->getJson('/api/customers')->assertUnauthorized();
        $this->getJson("/api/customers/{$customer->id}")->assertUnauthorized();
        $this->postJson('/api/customers', customerPayload())->assertUnauthorized();
        $this->putJson("/api/customers/{$customer->id}", customerPayload())->assertUnauthorized();
        $this->deleteJson("/api/customers/{$customer->id}")->assertUnauthorized();

        expect(Customer::query()->count())->toBe(1);
    });

    it('lets staff create a customer', function () {
        actingAsStaff();

        $this->postJson('/api/customers', customerPayload())
            ->assertCreated()
            ->assertJsonPath('data.name', 'Nguyen Van An');

        $this->assertDatabaseHas('customers', ['name' => 'Nguyen Van An', 'phone' => '0901111111']);
    });

    it('lets staff update a customer', function () {
        actingAsStaff();
        $customer = Customer::factory()->create();

        $this->putJson("/api/customers/{$customer->id}", customerPayload(['name' => 'Renamed']))
            ->assertOk()
            ->assertJsonPath('data.name', 'Renamed');

        expect($customer->fresh()->name)->toBe('Renamed');
    });

    it('forbids staff from deleting a customer', function () {
        actingAsStaff();
        $customer = Customer::factory()->create();

        $this->deleteJson("/api/customers/{$customer->id}")->assertForbidden();

        $this->assertNotSoftDeleted($customer);
    });
});

describe('index', function () {
    it('lists newest first with the standard pagination envelope', function () {
        actingAsStaff();
        $old = Customer::factory()->create();
        $new = Customer::factory()->create();

        $this->getJson('/api/customers')
            ->assertOk()
            ->assertJsonPath('data.0.id', $new->id)
            ->assertJsonPath('data.1.id', $old->id)
            ->assertJsonStructure([
                'data' => [['id', 'name', 'address', 'phone', 'email', 'created_at', 'updated_at']],
                'links' => ['first', 'last', 'prev', 'next'],
                'meta' => ['current_page', 'last_page', 'per_page', 'total'],
            ]);
    });

    it('searches name, phone and email case-insensitively', function (string $term, string $expected) {
        actingAsStaff();
        Customer::factory()->create(['name' => 'Nguyen Van An', 'phone' => '0901111111', 'email' => 'an@example.com', 'address' => 'x']);
        Customer::factory()->create(['name' => 'Tran Thi Binh', 'phone' => '0902222222', 'email' => 'BINH@shop.vn', 'address' => 'x']);
        Customer::factory()->create(['name' => 'Le Van Cuong', 'phone' => '0903333333', 'email' => null, 'address' => 'nguyen street']);

        $this->getJson('/api/customers?search='.urlencode($term))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', $expected);
    })->with([
        'name' => ['nguyen van', 'Nguyen Van An'],
        'phone' => ['2222', 'Tran Thi Binh'],
        'email' => ['binh@SHOP', 'Tran Thi Binh'],
    ]);

    it('paginates with ?page= and ?per_page=', function () {
        actingAsStaff();
        Customer::factory()->count(3)->create();

        $this->getJson('/api/customers?per_page=2&page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.current_page', 2);
    });

    it('hides soft-deleted rows', function () {
        actingAsStaff();
        Customer::factory()->create()->delete();

        $this->getJson('/api/customers')->assertOk()->assertJsonCount(0, 'data');
    });
});

describe('store and update', function () {
    it('lets an admin create a customer', function () {
        actingAsAdmin();

        $this->postJson('/api/customers', customerPayload())
            ->assertCreated()
            ->assertJsonPath('data.name', 'Nguyen Van An')
            ->assertJsonPath('data.phone', '0901111111')
            ->assertJsonPath('data.address', '1 Nguyen Hue, HCMC')
            ->assertJsonPath('data.email', 'an@example.com');

        $this->assertDatabaseHas('customers', customerPayload());
    });

    it('accepts a customer without address and email', function () {
        actingAsStaff();

        $this->postJson('/api/customers', ['name' => 'Walk-in Regular', 'phone' => '0909'])
            ->assertCreated()
            ->assertJsonPath('data.address', null)
            ->assertJsonPath('data.email', null);

        $this->assertDatabaseHas('customers', ['name' => 'Walk-in Regular', 'address' => null, 'email' => null]);
    });

    it('validates input', function (array $payload, string $field) {
        actingAsStaff();

        $this->postJson('/api/customers', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field]);

        expect(Customer::query()->count())->toBe(0);
    })->with([
        'missing name' => [customerPayload(['name' => null]), 'name'],
        'name too long' => [customerPayload(['name' => str_repeat('a', 256)]), 'name'],
        'missing phone' => [customerPayload(['phone' => null]), 'phone'],
        'phone too long' => [customerPayload(['phone' => str_repeat('1', 31)]), 'phone'],
        'address too long' => [customerPayload(['address' => str_repeat('a', 1001)]), 'address'],
        'invalid email' => [customerPayload(['email' => 'not-an-email']), 'email'],
        'email too long' => [customerPayload(['email' => str_repeat('a', 250).'@example.com']), 'email'],
    ]);

    it('lets an admin update a customer and clear optional fields', function () {
        actingAsAdmin();
        $customer = Customer::factory()->create(['email' => 'old@example.com']);

        $this->putJson("/api/customers/{$customer->id}", ['name' => 'New', 'phone' => '0911', 'address' => null, 'email' => null])
            ->assertOk()
            ->assertJsonPath('data.id', $customer->id)
            ->assertJsonPath('data.name', 'New')
            ->assertJsonPath('data.email', null);

        expect($customer->fresh())->name->toBe('New')->phone->toBe('0911')->address->toBeNull()->email->toBeNull();
    });

    it('validates updates', function () {
        actingAsStaff();
        $customer = Customer::factory()->create(['phone' => '0901']);

        $this->putJson("/api/customers/{$customer->id}", customerPayload(['phone' => '']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['phone']);

        expect($customer->fresh()->phone)->toBe('0901');
    });
});

describe('show', function () {
    it('returns one customer', function () {
        actingAsStaff();
        $customer = Customer::factory()->create(customerPayload());

        $this->getJson("/api/customers/{$customer->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $customer->id)
            ->assertJsonPath('data.email', 'an@example.com');
    });

    it('answers 404 for a soft-deleted customer', function () {
        actingAsAdmin();
        $customer = Customer::factory()->create();
        $customer->delete();

        $this->getJson("/api/customers/{$customer->id}")->assertNotFound();
        $this->putJson("/api/customers/{$customer->id}", customerPayload())->assertNotFound();
        $this->deleteJson("/api/customers/{$customer->id}")->assertNotFound();
    });
});

describe('destroy', function () {
    it('soft deletes a customer even when invoices reference it', function () {
        actingAsAdmin();
        $customer = Customer::factory()->create(['name' => 'Old Customer']);
        $invoice = Invoice::factory()->for($customer)->create();

        $this->deleteJson("/api/customers/{$customer->id}")->assertNoContent();

        $this->assertSoftDeleted($customer);
        expect($invoice->fresh()->customer->name)->toBe('Old Customer');
    });
});
