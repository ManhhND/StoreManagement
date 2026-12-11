<?php

use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Product;
use App\Models\ProductType;
use App\Models\Vendor;

/*
| /api/products: everyone reads, admins write. Delete is a plain soft delete
| (no 409): old invoices keep showing the product.
*/

/**
 * Valid payload with a fresh product type and vendor unless given.
 */
function productPayload(array $overrides = []): array
{
    return [
        'name' => 'Mineral Water 500ml',
        'product_type_id' => $overrides['product_type_id'] ?? ProductType::factory()->create()->id,
        'vendor_id' => $overrides['vendor_id'] ?? Vendor::factory()->create()->id,
        'price' => 5000,
        'stock' => 120,
        ...$overrides,
    ];
}

describe('access', function () {
    it('rejects guests with 401', function () {
        $product = Product::factory()->create();

        $this->getJson('/api/products')->assertUnauthorized();
        $this->getJson("/api/products/{$product->id}")->assertUnauthorized();
        $this->postJson('/api/products', productPayload())->assertUnauthorized();
        $this->putJson("/api/products/{$product->id}", productPayload())->assertUnauthorized();
        $this->deleteJson("/api/products/{$product->id}")->assertUnauthorized();
    });

    it('lets staff read but not write', function () {
        actingAsStaff();
        $product = Product::factory()->create(['name' => 'Original', 'stock' => 10]);

        $this->getJson('/api/products')->assertOk();
        $this->getJson("/api/products/{$product->id}")->assertOk();

        $this->postJson('/api/products', productPayload())->assertForbidden();
        $this->putJson("/api/products/{$product->id}", productPayload(['name' => 'Renamed', 'stock' => 999]))->assertForbidden();
        $this->deleteJson("/api/products/{$product->id}")->assertForbidden();

        expect(Product::query()->count())->toBe(1)
            ->and($product->fresh())->name->toBe('Original')->stock->toBe(10);
        $this->assertNotSoftDeleted($product);
    });

    it('answers 403 before 422 for staff sending invalid data', function () {
        actingAsStaff();
        $product = Product::factory()->create();

        $this->postJson('/api/products', [])->assertForbidden();
        $this->putJson("/api/products/{$product->id}", ['price' => -1])->assertForbidden();
    });
});

describe('index', function () {
    it('lists newest first with type and vendor names', function () {
        actingAsStaff();
        $type = ProductType::factory()->create(['name' => 'Drinks']);
        $vendor = Vendor::factory()->create(['name' => 'ABC Distribution']);
        $old = Product::factory()->create();
        $new = Product::factory()->for($type)->for($vendor)->create(['price' => 5000, 'stock' => 120]);

        $this->getJson('/api/products')
            ->assertOk()
            ->assertJsonPath('data.0.id', $new->id)
            ->assertJsonPath('data.1.id', $old->id)
            ->assertJsonPath('data.0.price', 5000)
            ->assertJsonPath('data.0.stock', 120)
            ->assertJsonPath('data.0.product_type_id', $type->id)
            ->assertJsonPath('data.0.vendor_id', $vendor->id)
            ->assertJsonPath('data.0.product_type', ['id' => $type->id, 'name' => 'Drinks'])
            ->assertJsonPath('data.0.vendor', ['id' => $vendor->id, 'name' => 'ABC Distribution'])
            ->assertJsonStructure([
                'data' => [[
                    'id', 'name', 'price', 'stock', 'product_type_id', 'vendor_id',
                    'product_type' => ['id', 'name'], 'vendor' => ['id', 'name'],
                    'created_at', 'updated_at',
                ]],
                'links' => ['first', 'last', 'prev', 'next'],
                'meta' => ['current_page', 'last_page', 'per_page', 'total'],
            ]);
    });

    it('searches by name case-insensitively', function () {
        actingAsStaff();
        $vendor = Vendor::factory()->create(['name' => 'Water Co']);
        Product::factory()->create(['name' => 'Mineral Water 500ml']);
        Product::factory()->create(['name' => 'Green Tea 350ml']);
        Product::factory()->for($vendor)->create(['name' => 'Orange Juice']);

        $this->getJson('/api/products?search=WATER')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Mineral Water 500ml');
    });

    it('paginates with ?page= and ?per_page=', function () {
        actingAsStaff();
        Product::factory()->count(3)->create();

        $this->getJson('/api/products?per_page=2&page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.current_page', 2);
    });

    it('hides soft-deleted rows', function () {
        actingAsStaff();
        Product::factory()->create()->delete();

        $this->getJson('/api/products')->assertOk()->assertJsonCount(0, 'data');
    });

    it('still shows the names of a soft-deleted type and vendor', function () {
        actingAsStaff();
        $type = ProductType::factory()->create(['name' => 'Old Type']);
        $vendor = Vendor::factory()->create(['name' => 'Old Vendor']);
        Product::factory()->for($type)->for($vendor)->create();
        $type->delete();
        $vendor->delete();

        $this->getJson('/api/products')
            ->assertOk()
            ->assertJsonPath('data.0.product_type.name', 'Old Type')
            ->assertJsonPath('data.0.vendor.name', 'Old Vendor');
    });
});

describe('store and update', function () {
    it('lets an admin create a product', function () {
        actingAsAdmin();
        $type = ProductType::factory()->create(['name' => 'Drinks']);
        $vendor = Vendor::factory()->create(['name' => 'ABC']);

        $this->postJson('/api/products', productPayload(['product_type_id' => $type->id, 'vendor_id' => $vendor->id]))
            ->assertCreated()
            ->assertJsonPath('data.name', 'Mineral Water 500ml')
            ->assertJsonPath('data.price', 5000)
            ->assertJsonPath('data.stock', 120)
            ->assertJsonPath('data.product_type', ['id' => $type->id, 'name' => 'Drinks'])
            ->assertJsonPath('data.vendor', ['id' => $vendor->id, 'name' => 'ABC']);

        $this->assertDatabaseHas('products', [
            'name' => 'Mineral Water 500ml',
            'product_type_id' => $type->id,
            'vendor_id' => $vendor->id,
            'price' => 5000,
            'stock' => 120,
        ]);
    });

    it('accepts the price and stock bounds', function () {
        actingAsAdmin();

        $this->postJson('/api/products', productPayload(['price' => 0, 'stock' => 0]))->assertCreated();
        $this->postJson('/api/products', productPayload(['price' => 1_000_000_000, 'stock' => 1_000_000]))->assertCreated();

        expect(Product::query()->count())->toBe(2);
    });

    it('validates input', function (Closure $payload, string $field) {
        actingAsAdmin();

        $this->postJson('/api/products', $payload())
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field]);

        expect(Product::query()->count())->toBe(0);
    })->with([
        'missing name' => [fn () => productPayload(['name' => null]), 'name'],
        'name too long' => [fn () => productPayload(['name' => str_repeat('a', 256)]), 'name'],
        'missing product type' => [fn () => productPayload(['product_type_id' => null]), 'product_type_id'],
        'unknown product type' => [fn () => productPayload(['product_type_id' => 9999]), 'product_type_id'],
        'soft-deleted product type' => [fn () => productPayload(['product_type_id' => tap(ProductType::factory()->create())->delete()->id]), 'product_type_id'],
        'missing vendor' => [fn () => productPayload(['vendor_id' => null]), 'vendor_id'],
        'unknown vendor' => [fn () => productPayload(['vendor_id' => 9999]), 'vendor_id'],
        'soft-deleted vendor' => [fn () => productPayload(['vendor_id' => tap(Vendor::factory()->create())->delete()->id]), 'vendor_id'],
        'missing price' => [fn () => productPayload(['price' => null]), 'price'],
        'negative price' => [fn () => productPayload(['price' => -1]), 'price'],
        'price too high' => [fn () => productPayload(['price' => 1_000_000_001]), 'price'],
        'decimal price' => [fn () => productPayload(['price' => 5000.5]), 'price'],
        'missing stock' => [fn () => productPayload(['stock' => null]), 'stock'],
        'negative stock' => [fn () => productPayload(['stock' => -1]), 'stock'],
        'stock too high' => [fn () => productPayload(['stock' => 1_000_001]), 'stock'],
        'stock not an integer' => [fn () => productPayload(['stock' => 'many']), 'stock'],
    ]);

    it('lets an admin update a product, including stock and relations', function () {
        actingAsAdmin();
        $product = Product::factory()->create(['stock' => 5]);
        $type = ProductType::factory()->create(['name' => 'Snacks']);
        $vendor = Vendor::factory()->create(['name' => 'Fresh Farm']);

        $this->putJson("/api/products/{$product->id}", [
            'name' => 'Chocolate Biscuits',
            'product_type_id' => $type->id,
            'vendor_id' => $vendor->id,
            'price' => 25000,
            'stock' => 40,
        ])
            ->assertOk()
            ->assertJsonPath('data.id', $product->id)
            ->assertJsonPath('data.name', 'Chocolate Biscuits')
            ->assertJsonPath('data.stock', 40)
            ->assertJsonPath('data.product_type', ['id' => $type->id, 'name' => 'Snacks'])
            ->assertJsonPath('data.vendor', ['id' => $vendor->id, 'name' => 'Fresh Farm']);

        expect($product->fresh())
            ->name->toBe('Chocolate Biscuits')
            ->product_type_id->toBe($type->id)
            ->vendor_id->toBe($vendor->id)
            ->price->toBe(25000)
            ->stock->toBe(40);
    });

    it('validates updates', function () {
        actingAsAdmin();
        $product = Product::factory()->create(['price' => 5000]);

        $this->putJson("/api/products/{$product->id}", productPayload(['price' => -5]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['price']);

        expect($product->fresh()->price)->toBe(5000);
    });
});

describe('show', function () {
    it('returns one product with its type and vendor', function () {
        actingAsStaff();
        $product = Product::factory()->create(['name' => 'Green Tea 350ml']);

        $this->getJson("/api/products/{$product->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $product->id)
            ->assertJsonPath('data.name', 'Green Tea 350ml')
            ->assertJsonPath('data.product_type.id', $product->product_type_id)
            ->assertJsonPath('data.vendor.id', $product->vendor_id);
    });

    it('answers 404 for a soft-deleted product', function () {
        actingAsAdmin();
        $product = Product::factory()->create();
        $product->delete();

        $this->getJson("/api/products/{$product->id}")->assertNotFound();
        $this->putJson("/api/products/{$product->id}", productPayload())->assertNotFound();
        $this->deleteJson("/api/products/{$product->id}")->assertNotFound();
    });
});

describe('destroy', function () {
    it('soft deletes a product even when invoices reference it', function () {
        actingAsAdmin();
        $product = Product::factory()->create(['name' => 'Sold Before']);
        $item = InvoiceItem::factory()->for(Invoice::factory())->for($product)->create();

        $this->deleteJson("/api/products/{$product->id}")->assertNoContent();

        $this->assertSoftDeleted($product);
        expect($item->fresh()->product->name)->toBe('Sold Before');
    });
});
