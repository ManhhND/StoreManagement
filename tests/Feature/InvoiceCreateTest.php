<?php

use App\Actions\CreateInvoice;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/*
| POST /api/invoices and App\Actions\CreateInvoice. CI runs this file on
| MySQL too, where lockForUpdate really takes row locks.
*/

/**
 * Asserts that nothing was written: no invoice, no item, stock unchanged.
 *
 * @param  array<int, int>  $stockById
 */
function invoiceAssertNothingWritten(array $stockById): void
{
    expect(Invoice::query()->count())->toBe(0)
        ->and(InvoiceItem::query()->count())->toBe(0);

    foreach ($stockById as $id => $stock) {
        expect(Product::withTrashed()->findOrFail($id)->stock)->toBe($stock);
    }
}

describe('access', function () {
    it('rejects guests with 401', function () {
        $product = Product::factory()->create(['stock' => 10]);

        $this->postJson('/api/invoices', ['items' => [['product_id' => $product->id, 'quantity' => 1]]])
            ->assertUnauthorized();

        invoiceAssertNothingWritten([$product->id => 10]);
    });

    it('lets staff create invoices', function () {
        $staff = actingAsStaff();
        $product = Product::factory()->create(['price' => 5000, 'stock' => 10]);

        $this->postJson('/api/invoices', ['items' => [['product_id' => $product->id, 'quantity' => 2]]])
            ->assertCreated()
            ->assertJsonPath('data.user.id', $staff->id)
            ->assertJsonPath('data.total', 10000);
    });
});

describe('creating an invoice', function () {
    it('saves the invoice and its items, deducts stock and computes totals on the server', function () {
        $admin = actingAsAdmin();
        $customer = Customer::factory()->create(['name' => 'Nguyen Van An', 'phone' => '0901111111']);
        $water = Product::factory()->create(['name' => 'Mineral Water 500ml', 'price' => 5000, 'stock' => 120]);
        $tea = Product::factory()->create(['name' => 'Green Tea 350ml', 'price' => 10000, 'stock' => 10]);

        $response = $this->postJson('/api/invoices', [
            'customer_id' => $customer->id,
            'discount' => 5000,
            'note' => 'Giao trước 5h',
            'items' => [
                ['product_id' => $water->id, 'quantity' => 3],
                ['product_id' => $tea->id, 'quantity' => 4],
            ],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.subtotal', 55000)
            ->assertJsonPath('data.discount', 5000)
            ->assertJsonPath('data.total', 50000)
            ->assertJsonPath('data.note', 'Giao trước 5h')
            ->assertJsonPath('data.items_count', 2)
            ->assertJsonPath('data.customer', ['id' => $customer->id, 'name' => 'Nguyen Van An', 'phone' => '0901111111'])
            ->assertJsonPath('data.user', ['id' => $admin->id, 'name' => $admin->name])
            ->assertJsonPath('data.items.0.product_id', $water->id)
            ->assertJsonPath('data.items.0.product', ['id' => $water->id, 'name' => 'Mineral Water 500ml'])
            ->assertJsonPath('data.items.0.quantity', 3)
            ->assertJsonPath('data.items.0.unit_price', 5000)
            ->assertJsonPath('data.items.0.line_total', 15000)
            ->assertJsonPath('data.items.1.product_id', $tea->id)
            ->assertJsonPath('data.items.1.quantity', 4)
            ->assertJsonPath('data.items.1.unit_price', 10000)
            ->assertJsonPath('data.items.1.line_total', 40000)
            ->assertJsonStructure(['data' => [
                'id', 'created_at', 'subtotal', 'discount', 'total', 'note', 'items_count', 'customer', 'user',
                'items' => [['id', 'product_id', 'product' => ['id', 'name'], 'quantity', 'unit_price', 'line_total']],
            ]]);

        expect($response->json('data.created_at'))->toMatch('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+07:00$/');

        $invoice = Invoice::query()->sole();
        expect($invoice)
            ->id->toBe($response->json('data.id'))
            ->user_id->toBe($admin->id)
            ->customer_id->toBe($customer->id)
            ->subtotal->toBe(55000)
            ->discount->toBe(5000)
            ->total->toBe(50000);

        $this->assertDatabaseHas('invoice_items', [
            'invoice_id' => $invoice->id, 'product_id' => $water->id, 'quantity' => 3, 'unit_price' => 5000, 'line_total' => 15000,
        ]);
        $this->assertDatabaseHas('invoice_items', [
            'invoice_id' => $invoice->id, 'product_id' => $tea->id, 'quantity' => 4, 'unit_price' => 10000, 'line_total' => 40000,
        ]);
        expect($water->fresh()->stock)->toBe(117)
            ->and($tea->fresh()->stock)->toBe(6);
    });

    it('defaults the discount to 0', function () {
        actingAsStaff();
        $product = Product::factory()->create(['price' => 7000, 'stock' => 5]);

        $this->postJson('/api/invoices', ['items' => [['product_id' => $product->id, 'quantity' => 2]]])
            ->assertCreated()
            ->assertJsonPath('data.subtotal', 14000)
            ->assertJsonPath('data.discount', 0)
            ->assertJsonPath('data.total', 14000)
            ->assertJsonPath('data.note', null);
    });

    it('creates a walk-in invoice without a customer', function () {
        actingAsStaff();
        $product = Product::factory()->create(['stock' => 5]);

        $this->postJson('/api/invoices', [
            'customer_id' => null,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ])->assertCreated()->assertJsonPath('data.customer', null);

        expect(Invoice::query()->sole()->customer_id)->toBeNull();
    });

    it('allows selling the last unit and a discount equal to the subtotal', function () {
        actingAsStaff();
        $product = Product::factory()->create(['price' => 8000, 'stock' => 2]);

        $this->postJson('/api/invoices', [
            'discount' => 16000,
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
        ])->assertCreated()->assertJsonPath('data.total', 0);

        expect($product->fresh()->stock)->toBe(0);
    });

    it('ignores prices, totals and user_id sent by the client', function () {
        $staff = actingAsStaff();
        $other = User::factory()->admin()->create();
        $product = Product::factory()->create(['price' => 12000, 'stock' => 10]);

        $this->postJson('/api/invoices', [
            'user_id' => $other->id,
            'subtotal' => 1,
            'total' => 1,
            'price' => 1,
            'items' => [[
                'product_id' => $product->id,
                'quantity' => 2,
                'price' => 1,
                'unit_price' => 1,
                'line_total' => 2,
            ]],
        ])
            ->assertCreated()
            ->assertJsonPath('data.user.id', $staff->id)
            ->assertJsonPath('data.subtotal', 24000)
            ->assertJsonPath('data.total', 24000)
            ->assertJsonPath('data.items.0.unit_price', 12000)
            ->assertJsonPath('data.items.0.line_total', 24000);

        $invoice = Invoice::query()->sole();
        expect($invoice->user_id)->toBe($staff->id)
            ->and($invoice->total)->toBe(24000)
            ->and(InvoiceItem::query()->sole()->unit_price)->toBe(12000);
    });

    it('keeps the sale price on the invoice after the product price changes', function () {
        actingAsAdmin();
        $product = Product::factory()->create(['price' => 10000, 'stock' => 10]);

        $id = $this->postJson('/api/invoices', ['items' => [['product_id' => $product->id, 'quantity' => 1]]])
            ->assertCreated()
            ->json('data.id');

        $product->update(['price' => 99000]);

        $this->getJson("/api/invoices/{$id}")
            ->assertOk()
            ->assertJsonPath('data.items.0.unit_price', 10000)
            ->assertJsonPath('data.items.0.line_total', 10000)
            ->assertJsonPath('data.total', 10000);
    });
});

describe('stock and discount rules', function () {
    it('answers 422 at items.N.quantity when stock is short and writes nothing', function () {
        actingAsStaff();
        $tea = Product::factory()->create(['name' => 'Green Tea 350ml', 'price' => 10000, 'stock' => 3]);

        $this->postJson('/api/invoices', ['items' => [['product_id' => $tea->id, 'quantity' => 4]]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items.0.quantity' => 'Only 3 left in stock for "Green Tea 350ml".']);

        invoiceAssertNothingWritten([$tea->id => 3]);
    });

    it('writes nothing when an earlier item is valid and a later one is short', function () {
        actingAsStaff();
        // Created first, so it has the lower id and is locked first, but the
        // client sends it second: the error key must use the client's index.
        $tea = Product::factory()->create(['name' => 'Green Tea 350ml', 'price' => 10000, 'stock' => 3]);
        $water = Product::factory()->create(['name' => 'Mineral Water 500ml', 'price' => 5000, 'stock' => 50]);

        $this->postJson('/api/invoices', ['items' => [
            ['product_id' => $water->id, 'quantity' => 5],
            ['product_id' => $tea->id, 'quantity' => 4],
        ]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items.1.quantity' => 'Only 3 left in stock for "Green Tea 350ml".'])
            ->assertJsonMissingValidationErrors(['items.0.quantity', 'items.0.product_id']);

        invoiceAssertNothingWritten([$tea->id => 3, $water->id => 50]);
    });

    it('reports every short item at once', function () {
        actingAsStaff();
        $a = Product::factory()->create(['name' => 'A', 'stock' => 1]);
        $b = Product::factory()->create(['name' => 'B', 'stock' => 0]);

        $this->postJson('/api/invoices', ['items' => [
            ['product_id' => $a->id, 'quantity' => 2],
            ['product_id' => $b->id, 'quantity' => 1],
        ]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'items.0.quantity' => 'Only 1 left in stock for "A".',
                'items.1.quantity' => 'Only 0 left in stock for "B".',
            ]);

        invoiceAssertNothingWritten([$a->id => 1, $b->id => 0]);
    });

    it('answers 422 at discount when the discount exceeds the subtotal', function () {
        actingAsStaff();
        $product = Product::factory()->create(['price' => 5000, 'stock' => 10]);

        $this->postJson('/api/invoices', [
            'discount' => 10001,
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['discount']);

        invoiceAssertNothingWritten([$product->id => 10]);
    });
});

describe('validation', function () {
    it('rejects a duplicated product_id at items.N.product_id', function () {
        actingAsStaff();
        $product = Product::factory()->create(['stock' => 10]);

        $this->postJson('/api/invoices', ['items' => [
            ['product_id' => $product->id, 'quantity' => 1],
            ['product_id' => $product->id, 'quantity' => 2],
        ]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items.1.product_id']);

        invoiceAssertNothingWritten([$product->id => 10]);
    });

    it('rejects a soft-deleted product', function () {
        actingAsStaff();
        $product = Product::factory()->create(['stock' => 10]);
        $product->delete();

        $this->postJson('/api/invoices', ['items' => [['product_id' => $product->id, 'quantity' => 1]]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items.0.product_id']);

        invoiceAssertNothingWritten([$product->id => 10]);
    });

    it('rejects a soft-deleted customer', function () {
        actingAsStaff();
        $customer = Customer::factory()->create();
        $customer->delete();
        $product = Product::factory()->create(['stock' => 10]);

        $this->postJson('/api/invoices', [
            'customer_id' => $customer->id,
            'items' => [['product_id' => $product->id, 'quantity' => 1]],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['customer_id']);

        invoiceAssertNothingWritten([$product->id => 10]);
    });

    it('validates the payload', function (Closure $payload, array $errors) {
        actingAsStaff();
        $product = Product::factory()->create(['stock' => 10]);

        $this->postJson('/api/invoices', $payload($product))
            ->assertUnprocessable()
            ->assertJsonValidationErrors($errors);

        invoiceAssertNothingWritten([$product->id => 10]);
    })->with([
        'items missing' => [fn (Product $p) => [], ['items']],
        'items empty' => [fn (Product $p) => ['items' => []], ['items']],
        'items not an array' => [fn (Product $p) => ['items' => 'x'], ['items']],
        'more than 100 items' => [fn (Product $p) => ['items' => array_fill(0, 101, ['product_id' => $p->id, 'quantity' => 1])], ['items']],
        'item not an object' => [fn (Product $p) => ['items' => [5]], ['items.0']],
        'quantity 0' => [fn (Product $p) => ['items' => [['product_id' => $p->id, 'quantity' => 0]]], ['items.0.quantity']],
        'quantity negative' => [fn (Product $p) => ['items' => [['product_id' => $p->id, 'quantity' => -1]]], ['items.0.quantity']],
        'quantity too large' => [fn (Product $p) => ['items' => [['product_id' => $p->id, 'quantity' => 100001]]], ['items.0.quantity']],
        'quantity not an integer' => [fn (Product $p) => ['items' => [['product_id' => $p->id, 'quantity' => 1.5]]], ['items.0.quantity']],
        'quantity missing' => [fn (Product $p) => ['items' => [['product_id' => $p->id]]], ['items.0.quantity']],
        'product_id missing' => [fn (Product $p) => ['items' => [['quantity' => 1]]], ['items.0.product_id']],
        'product_id unknown' => [fn (Product $p) => ['items' => [['product_id' => $p->id + 1000, 'quantity' => 1]]], ['items.0.product_id']],
        'product_id not an integer' => [fn (Product $p) => ['items' => [['product_id' => 'abc', 'quantity' => 1]]], ['items.0.product_id']],
        'customer unknown' => [fn (Product $p) => ['customer_id' => 999999, 'items' => [['product_id' => $p->id, 'quantity' => 1]]], ['customer_id']],
        'discount negative' => [fn (Product $p) => ['discount' => -1, 'items' => [['product_id' => $p->id, 'quantity' => 1]]], ['discount']],
        'discount not an integer' => [fn (Product $p) => ['discount' => 'abc', 'items' => [['product_id' => $p->id, 'quantity' => 1]]], ['discount']],
        'note too long' => [fn (Product $p) => ['note' => str_repeat('a', 1001), 'items' => [['product_id' => $p->id, 'quantity' => 1]]], ['note']],
    ]);
});

describe('CreateInvoice action', function () {
    it('answers 422 for a product deleted after validation', function () {
        $user = User::factory()->staff()->create();
        $kept = Product::factory()->create(['stock' => 10]);
        $gone = Product::factory()->create(['stock' => 10]);
        // Validation already passed; the product disappears before locking.
        $gone->delete();

        try {
            app(CreateInvoice::class)->handle($user, ['items' => [
                ['product_id' => $kept->id, 'quantity' => 1],
                ['product_id' => $gone->id, 'quantity' => 1],
            ]]);
            $this->fail('Expected a ValidationException.');
        } catch (ValidationException $e) {
            expect($e->errors())->toHaveKey('items.1.product_id')
                ->and($e->errors())->not->toHaveKey('items.0.product_id')
                ->and($e->status)->toBe(422);
        }

        invoiceAssertNothingWritten([$kept->id => 10, $gone->id => 10]);
    });

    it('rolls everything back when a later write fails', function () {
        $user = User::factory()->staff()->create();
        $a = Product::factory()->create(['stock' => 10]);
        $b = Product::factory()->create(['stock' => 10]);

        // Fail while saving the second item, after the invoice, the first
        // item and the first stock change have been written.
        $saved = 0;
        InvoiceItem::creating(function () use (&$saved) {
            if (++$saved === 2) {
                throw new RuntimeException('Simulated failure');
            }
        });

        expect(fn () => app(CreateInvoice::class)->handle($user, ['items' => [
            ['product_id' => $a->id, 'quantity' => 1],
            ['product_id' => $b->id, 'quantity' => 1],
        ]]))->toThrow(RuntimeException::class, 'Simulated failure');

        invoiceAssertNothingWritten([$a->id => 10, $b->id => 10]);
    });

    it('locks the product rows in ascending id order', function () {
        $user = User::factory()->staff()->create();
        $low = Product::factory()->create(['stock' => 10]);
        $high = Product::factory()->create(['stock' => 10]);

        $queries = [];
        DB::listen(function (QueryExecuted $query) use (&$queries) {
            $queries[] = $query->sql;
        });

        // Client order is the reverse of id order.
        app(CreateInvoice::class)->handle($user, ['items' => [
            ['product_id' => $high->id, 'quantity' => 1],
            ['product_id' => $low->id, 'quantity' => 1],
        ]]);

        $lockQuery = collect($queries)->first(fn (string $sql) => str_contains($sql, 'from `products`') || str_contains($sql, 'from "products"'));

        expect($lockQuery)->not->toBeNull()
            ->and($lockQuery)->toMatch('/order by [`"]id[`"] asc/')
            // The products are read once, before anything is written.
            ->and(array_search($lockQuery, $queries, true))->toBeLessThan(
                collect($queries)->search(fn (string $sql) => str_starts_with($sql, 'insert'))
            );

        // SQLite has no row locks; its grammar drops FOR UPDATE.
        if (DB::connection()->getDriverName() === 'mysql') {
            expect($lockQuery)->toEndWith('for update');
        }

        expect($low->fresh()->stock)->toBe(9)
            ->and($high->fresh()->stock)->toBe(9);
    });
});
