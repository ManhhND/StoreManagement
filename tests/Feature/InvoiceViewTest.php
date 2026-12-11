<?php

use App\Actions\CreateInvoice;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\User;

/*
| GET /api/invoices and GET /api/invoices/{id}: who sees what, list shape,
| search, and invoices that point at soft-deleted records.
*/

/** A customer phone that never contains an invoice id (ids have a non-zero digit). */
const INVOICE_NO_ID_PHONE = '0000000000';

/**
 * Creates a consistent invoice (totals and stock) through the real action.
 */
function invoiceSell(User $seller, ?Customer $customer = null, ?Product $product = null, int $quantity = 1): Invoice
{
    $product ??= Product::factory()->create(['stock' => 100]);

    return app(CreateInvoice::class)->handle($seller, [
        'customer_id' => $customer?->id,
        'items' => [['product_id' => $product->id, 'quantity' => $quantity]],
    ]);
}

describe('access', function () {
    it('rejects guests with 401', function () {
        $invoice = Invoice::factory()->create();

        $this->getJson('/api/invoices')->assertUnauthorized();
        $this->getJson("/api/invoices/{$invoice->id}")->assertUnauthorized();
    });

    it('shows staff only their own invoices in the list', function () {
        $staff = actingAsStaff();
        $mine = Invoice::factory()->for($staff)->create();
        Invoice::factory()->for(User::factory()->staff())->create();
        Invoice::factory()->for(User::factory()->admin())->create();

        $this->getJson('/api/invoices')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $mine->id)
            ->assertJsonPath('meta.total', 1);
    });

    it('shows admins every invoice', function () {
        actingAsAdmin();
        Invoice::factory()->count(2)->for(User::factory()->staff())->create();
        Invoice::factory()->create();

        $this->getJson('/api/invoices')->assertOk()->assertJsonPath('meta.total', 3);
    });

    it('answers 404 when staff open an invoice of someone else, like a missing invoice', function () {
        actingAsStaff();
        $others = invoiceSell(User::factory()->staff()->create());

        $this->getJson("/api/invoices/{$others->id}")
            ->assertNotFound()
            ->assertJsonStructure(['message']);
        $this->getJson('/api/invoices/999999')->assertNotFound();
    });

    it('lets staff open their own invoice', function () {
        $staff = actingAsStaff();
        $invoice = invoiceSell($staff);

        $this->getJson("/api/invoices/{$invoice->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $invoice->id)
            ->assertJsonCount(1, 'data.items');
    });

    it('lets admins open any invoice', function () {
        actingAsAdmin();
        $invoice = invoiceSell(User::factory()->staff()->create());

        $this->getJson("/api/invoices/{$invoice->id}")->assertOk()->assertJsonPath('data.id', $invoice->id);
    });

    it('has no update or delete endpoints', function () {
        actingAsAdmin();
        $invoice = Invoice::factory()->create();

        $this->putJson("/api/invoices/{$invoice->id}", ['note' => 'x'])->assertStatus(405);
        $this->deleteJson("/api/invoices/{$invoice->id}")->assertStatus(405);

        expect(Invoice::query()->count())->toBe(1);
    });
});

describe('index', function () {
    it('lists newest first in the list shape, without items', function () {
        $admin = actingAsAdmin();
        $customer = Customer::factory()->create(['name' => 'Nguyen Van An', 'phone' => '0901111111']);
        $old = invoiceSell($admin);
        $new = app(CreateInvoice::class)->handle($admin, [
            'customer_id' => $customer->id,
            'discount' => 1000,
            'note' => 'Hello',
            'items' => [
                ['product_id' => Product::factory()->create(['price' => 5000, 'stock' => 9])->id, 'quantity' => 1],
                ['product_id' => Product::factory()->create(['price' => 3000, 'stock' => 9])->id, 'quantity' => 2],
            ],
        ]);

        $response = $this->getJson('/api/invoices')
            ->assertOk()
            ->assertJsonPath('data.0.id', $new->id)
            ->assertJsonPath('data.1.id', $old->id)
            ->assertJsonPath('data.0.subtotal', 11000)
            ->assertJsonPath('data.0.discount', 1000)
            ->assertJsonPath('data.0.total', 10000)
            ->assertJsonPath('data.0.note', 'Hello')
            ->assertJsonPath('data.0.items_count', 2)
            ->assertJsonPath('data.0.customer', ['id' => $customer->id, 'name' => 'Nguyen Van An', 'phone' => '0901111111'])
            ->assertJsonPath('data.0.user', ['id' => $admin->id, 'name' => $admin->name])
            ->assertJsonPath('data.1.customer', null)
            ->assertJsonStructure([
                'data' => [['id', 'created_at', 'subtotal', 'discount', 'total', 'note', 'items_count', 'customer', 'user']],
                'links' => ['first', 'last', 'prev', 'next'],
                'meta' => ['current_page', 'last_page', 'per_page', 'total'],
            ]);

        expect($response->json('data.0'))->not->toHaveKey('items')
            ->and($response->json('data.0.created_at'))->toBe($new->created_at->toIso8601String());
    });

    it('paginates with ?page= and ?per_page=', function () {
        actingAsAdmin();
        Invoice::factory()->count(3)->create();

        $this->getJson('/api/invoices?per_page=2&page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.current_page', 2);
    });

    it('still shows soft-deleted customers and staff', function () {
        actingAsAdmin();
        $seller = User::factory()->staff()->create(['name' => 'Former Staff']);
        $customer = Customer::factory()->create(['name' => 'Gone Customer']);
        $invoice = invoiceSell($seller, $customer);
        $seller->delete();
        $customer->delete();

        $this->getJson('/api/invoices')
            ->assertOk()
            ->assertJsonPath('data.0.id', $invoice->id)
            ->assertJsonPath('data.0.customer.name', 'Gone Customer')
            ->assertJsonPath('data.0.user.name', 'Former Staff');
    });
});

describe('search', function () {
    it('matches the exact invoice id when the term is a number', function () {
        actingAsAdmin();
        // Fixed phones: all zeros never contains an id (ids have a non-zero digit).
        $invoices = Invoice::factory()->count(3)
            ->for(Customer::factory()->state(['phone' => INVOICE_NO_ID_PHONE]))
            ->create();
        $target = $invoices[1];

        $this->getJson("/api/invoices?search={$target->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $target->id);
    });

    it('returns both the id match and invoices whose customer phone contains an all-digit term', function () {
        actingAsAdmin();
        $target = Invoice::factory()->for(Customer::factory()->state(['phone' => INVOICE_NO_ID_PHONE]))->create();
        $phoneMatch = Invoice::factory()
            ->for(Customer::factory()->state(['phone' => "09{$target->id}77"]))
            ->create();
        Invoice::factory()->for(Customer::factory()->state(['phone' => INVOICE_NO_ID_PHONE]))->create();

        $this->getJson("/api/invoices?search={$target->id}")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $phoneMatch->id)
            ->assertJsonPath('data.1.id', $target->id);
    });

    it('matches walk-in invoices only by id', function () {
        actingAsAdmin();
        $walkIn = Invoice::factory()->walkIn()->create(['note' => 'walk']);
        Invoice::factory()->for(Customer::factory()->state(['phone' => INVOICE_NO_ID_PHONE]))->create();

        $this->getJson("/api/invoices?search={$walkIn->id}")
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $walkIn->id);
        $this->getJson('/api/invoices?search=walk')->assertOk()->assertJsonCount(0, 'data');
    });

    it('matches customer name case-insensitively and phone as "contains"', function () {
        actingAsAdmin();
        $an = Invoice::factory()->for(Customer::factory()->state(['name' => 'Nguyen Van An', 'phone' => '+84 901 111 111']))->create();
        Invoice::factory()->for(Customer::factory()->state(['name' => 'Tran Thi Binh', 'phone' => '+84 902 222 222']))->create();
        Invoice::factory()->walkIn()->create();

        $this->getJson('/api/invoices?search=van an')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $an->id);
        $this->getJson('/api/invoices?search='.urlencode('901 111'))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $an->id);
    });

    it('matches an all-digit phone fragment', function () {
        actingAsAdmin();
        $an = Invoice::factory()->for(Customer::factory()->state(['phone' => '0901111111']))->create();
        Invoice::factory()->for(Customer::factory()->state(['phone' => '0902222222']))->create();

        // 9011111 is far beyond any invoice id created here.
        $this->getJson('/api/invoices?search=9011111')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $an->id);
    });

    it('finds invoices of soft-deleted customers', function () {
        actingAsAdmin();
        $customer = Customer::factory()->create(['name' => 'Deleted Person']);
        $invoice = Invoice::factory()->for($customer)->create();
        $customer->delete();

        $this->getJson('/api/invoices?search=deleted')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $invoice->id);
    });

    it('treats % and _ in the term literally', function () {
        actingAsAdmin();
        Invoice::factory()->for(Customer::factory()->state(['name' => 'Ann']))->create();
        $percent = Invoice::factory()->for(Customer::factory()->state(['name' => 'Shop 50% off']))->create();
        $underscore = Invoice::factory()->for(Customer::factory()->state(['name' => 'snake_case']))->create();

        $this->getJson('/api/invoices?search='.urlencode('50%'))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $percent->id);
        $this->getJson('/api/invoices?search='.urlencode('e_c'))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $underscore->id);
    });

    it('keeps staff restricted to their own invoices while searching', function () {
        $staff = actingAsStaff();
        $other = User::factory()->staff()->create();
        $customer = Customer::factory()->create(['name' => 'Shared Customer', 'phone' => INVOICE_NO_ID_PHONE]);
        $mine = Invoice::factory()->for($staff)->for($customer)->create();
        Invoice::factory()->for($other)->for($customer)->create();

        $this->getJson('/api/invoices?search=shared')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $mine->id);
    });

    it('keeps staff restricted to their own invoices when the term is a number', function () {
        $staff = actingAsStaff();
        $other = User::factory()->staff()->create();
        $others = Invoice::factory()->for($other)->for(Customer::factory()->state(['phone' => INVOICE_NO_ID_PHONE]))->create();
        // Both match the term through the customer phone; only one is mine.
        $phone = "09{$others->id}77";
        Invoice::factory()->for($other)->for(Customer::factory()->state(['phone' => $phone]))->create();
        $mine = Invoice::factory()->for($staff)->for(Customer::factory()->state(['phone' => $phone]))->create();
        Invoice::factory()->for($staff)->for(Customer::factory()->state(['phone' => INVOICE_NO_ID_PHONE]))->create();

        $this->getJson("/api/invoices?search={$others->id}")
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $mine->id);
    });

    it('ignores a blank term', function () {
        actingAsAdmin();
        Invoice::factory()->count(2)->create();

        $this->getJson('/api/invoices?search=%20%20')->assertOk()->assertJsonCount(2, 'data');
    });
});

describe('show', function () {
    it('returns the detail shape with items in sale order', function () {
        $admin = actingAsAdmin();
        $water = Product::factory()->create(['name' => 'Mineral Water 500ml', 'price' => 5000, 'stock' => 10]);
        $tea = Product::factory()->create(['name' => 'Green Tea 350ml', 'price' => 10000, 'stock' => 10]);
        $invoice = app(CreateInvoice::class)->handle($admin, ['items' => [
            ['product_id' => $tea->id, 'quantity' => 4],
            ['product_id' => $water->id, 'quantity' => 3],
        ]]);

        $this->getJson("/api/invoices/{$invoice->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $invoice->id)
            ->assertJsonPath('data.items_count', 2)
            ->assertJsonPath('data.subtotal', 55000)
            ->assertJsonPath('data.customer', null)
            ->assertJsonPath('data.items.0.product', ['id' => $tea->id, 'name' => 'Green Tea 350ml'])
            ->assertJsonPath('data.items.0.quantity', 4)
            ->assertJsonPath('data.items.0.line_total', 40000)
            ->assertJsonPath('data.items.1.product', ['id' => $water->id, 'name' => 'Mineral Water 500ml'])
            ->assertJsonStructure(['data' => [
                'id', 'created_at', 'subtotal', 'discount', 'total', 'note', 'items_count', 'customer', 'user',
                'items' => [['id', 'product_id', 'product' => ['id', 'name'], 'quantity', 'unit_price', 'line_total']],
            ]]);
    });

    it('still shows soft-deleted products, customers and staff', function () {
        actingAsAdmin();
        $seller = User::factory()->staff()->create(['name' => 'Former Staff']);
        $customer = Customer::factory()->create(['name' => 'Gone Customer', 'phone' => '0900000000']);
        $product = Product::factory()->create(['name' => 'Discontinued Snack', 'stock' => 10]);
        $invoice = invoiceSell($seller, $customer, $product, 2);
        $product->delete();
        $customer->delete();
        $seller->delete();

        $this->getJson("/api/invoices/{$invoice->id}")
            ->assertOk()
            ->assertJsonPath('data.items.0.product', ['id' => $product->id, 'name' => 'Discontinued Snack'])
            ->assertJsonPath('data.customer', ['id' => $customer->id, 'name' => 'Gone Customer', 'phone' => '0900000000'])
            ->assertJsonPath('data.user', ['id' => $seller->id, 'name' => 'Former Staff']);
    });
});
