<?php

use App\Models\Product;
use App\Models\ProductType;

/*
| Reference test file. Tests for the other resources follow this layout:
| auth/role checks, list + search + pagination, create/update + validation,
| show, delete rules.
*/

describe('access', function () {
    it('rejects guests with 401', function () {
        $this->getJson('/api/product-types')->assertUnauthorized();
        $this->postJson('/api/product-types', ['name' => 'X'])->assertUnauthorized();
    });

    it('lets staff read but not write', function () {
        actingAsStaff();
        $type = ProductType::factory()->create();

        $this->getJson('/api/product-types')->assertOk();
        $this->getJson("/api/product-types/{$type->id}")->assertOk();

        $this->postJson('/api/product-types', ['name' => 'New'])->assertForbidden();
        $this->putJson("/api/product-types/{$type->id}", ['name' => 'Renamed'])->assertForbidden();
        $this->deleteJson("/api/product-types/{$type->id}")->assertForbidden();

        expect(ProductType::query()->count())->toBe(1)
            ->and($type->fresh()->name)->not->toBe('Renamed');
    });

    it('answers 403 before 422 for staff sending invalid data', function () {
        actingAsStaff();

        $this->postJson('/api/product-types', [])->assertForbidden();
    });
});

describe('index', function () {
    it('lists newest first with the standard pagination envelope', function () {
        actingAsAdmin();
        $old = ProductType::factory()->create(['name' => 'Old']);
        $new = ProductType::factory()->create(['name' => 'New']);

        $this->getJson('/api/product-types')
            ->assertOk()
            ->assertJsonPath('data.0.id', $new->id)
            ->assertJsonPath('data.1.id', $old->id)
            ->assertJsonStructure([
                'data' => [['id', 'name', 'description', 'created_at', 'updated_at']],
                'links' => ['first', 'last', 'prev', 'next'],
                'meta' => ['current_page', 'last_page', 'per_page', 'total'],
            ]);
    });

    it('filters with ?search= case-insensitively', function () {
        actingAsStaff();
        ProductType::factory()->create(['name' => 'Soft Drinks']);
        ProductType::factory()->create(['name' => 'Snacks']);

        $this->getJson('/api/product-types?search=drink')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Soft Drinks');
    });

    it('treats % and _ in the search term literally', function () {
        actingAsStaff();
        ProductType::factory()->create(['name' => 'Snacks']);
        ProductType::factory()->create(['name' => 'Sale 50% off']);
        ProductType::factory()->create(['name' => 'snake_case']);

        $this->getJson('/api/product-types?search='.urlencode('50%'))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Sale 50% off');
        $this->getJson('/api/product-types?search='.urlencode('e_c'))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'snake_case');
        $this->getJson('/api/product-types?search='.urlencode('%'))
            ->assertOk()->assertJsonCount(1, 'data');
    });

    it('paginates with ?page= and ?per_page=', function () {
        actingAsStaff();
        ProductType::factory()->count(3)->create();

        $this->getJson('/api/product-types?per_page=2&page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.current_page', 2);
    });

    it('hides soft-deleted rows', function () {
        actingAsStaff();
        ProductType::factory()->create()->delete();

        $this->getJson('/api/product-types')->assertOk()->assertJsonCount(0, 'data');
    });
});

describe('store and update', function () {
    it('lets an admin create a product type', function () {
        actingAsAdmin();

        $this->postJson('/api/product-types', ['name' => 'Drinks', 'description' => 'Cold drinks'])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Drinks')
            ->assertJsonPath('data.description', 'Cold drinks');

        $this->assertDatabaseHas('product_types', ['name' => 'Drinks', 'description' => 'Cold drinks']);
    });

    it('validates input', function (array $payload, string $field) {
        actingAsAdmin();

        $this->postJson('/api/product-types', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field]);

        expect(ProductType::query()->count())->toBe(0);
    })->with([
        'missing name' => [['description' => 'x'], 'name'],
        'name too long' => [['name' => str_repeat('a', 256)], 'name'],
        'description not a string' => [['name' => 'A', 'description' => ['x']], 'description'],
    ]);

    it('lets an admin update a product type', function () {
        actingAsAdmin();
        $type = ProductType::factory()->create(['name' => 'Old', 'description' => 'd']);

        $this->putJson("/api/product-types/{$type->id}", ['name' => 'New', 'description' => null])
            ->assertOk()
            ->assertJsonPath('data.name', 'New')
            ->assertJsonPath('data.description', null);

        expect($type->fresh())->name->toBe('New')->description->toBeNull();
    });
});

describe('show', function () {
    it('returns one product type', function () {
        actingAsStaff();
        $type = ProductType::factory()->create(['name' => 'Drinks']);

        $this->getJson("/api/product-types/{$type->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $type->id)
            ->assertJsonPath('data.name', 'Drinks');
    });

    it('answers 404 for a soft-deleted product type', function () {
        actingAsAdmin();
        $type = ProductType::factory()->create();
        $type->delete();

        $this->getJson("/api/product-types/{$type->id}")->assertNotFound();
        $this->putJson("/api/product-types/{$type->id}", ['name' => 'X'])->assertNotFound();
        $this->deleteJson("/api/product-types/{$type->id}")->assertNotFound();
    });
});

describe('destroy', function () {
    it('soft deletes an unused product type', function () {
        actingAsAdmin();
        $type = ProductType::factory()->create();

        $this->deleteJson("/api/product-types/{$type->id}")->assertNoContent();

        $this->assertSoftDeleted($type);
    });

    it('answers 409 while active products still use it', function () {
        actingAsAdmin();
        $type = ProductType::factory()->create();
        Product::factory()->for($type)->create();

        $this->deleteJson("/api/product-types/{$type->id}")
            ->assertConflict()
            ->assertJsonStructure(['message']);

        $this->assertNotSoftDeleted($type);
    });

    it('allows deleting when its only products are soft-deleted', function () {
        actingAsAdmin();
        $type = ProductType::factory()->create();
        Product::factory()->for($type)->create()->delete();

        $this->deleteJson("/api/product-types/{$type->id}")->assertNoContent();

        $this->assertSoftDeleted($type);
    });

    it('keeps the type readable from its products after deletion', function () {
        $type = ProductType::factory()->create(['name' => 'Gone']);
        $product = Product::factory()->for($type)->create();
        $product->delete();
        $type->delete();

        expect(Product::withTrashed()->find($product->id)->productType->name)->toBe('Gone');
    });
});
