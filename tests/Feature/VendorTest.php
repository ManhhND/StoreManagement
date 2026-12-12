<?php

use App\Models\Product;
use App\Models\Vendor;

/*
| /api/vendors: everyone reads, admins write. Delete is blocked (409) while
| active products still belong to the vendor.
*/

describe('access', function () {
    it('rejects guests with 401', function () {
        $vendor = Vendor::factory()->create();

        $this->getJson('/api/vendors')->assertUnauthorized();
        $this->getJson("/api/vendors/{$vendor->id}")->assertUnauthorized();
        $this->postJson('/api/vendors', ['name' => 'X'])->assertUnauthorized();
        $this->putJson("/api/vendors/{$vendor->id}", ['name' => 'X'])->assertUnauthorized();
        $this->deleteJson("/api/vendors/{$vendor->id}")->assertUnauthorized();
    });

    it('lets staff read but not write', function () {
        actingAsStaff();
        $vendor = Vendor::factory()->create(['name' => 'Original']);

        $this->getJson('/api/vendors')->assertOk();
        $this->getJson("/api/vendors/{$vendor->id}")->assertOk();

        $this->postJson('/api/vendors', ['name' => 'New'])->assertForbidden();
        $this->putJson("/api/vendors/{$vendor->id}", ['name' => 'Renamed'])->assertForbidden();
        $this->deleteJson("/api/vendors/{$vendor->id}")->assertForbidden();

        expect(Vendor::query()->count())->toBe(1)
            ->and($vendor->fresh()->name)->toBe('Original');
        $this->assertNotSoftDeleted($vendor);
    });

    it('answers 403 before 422 for staff sending invalid data', function () {
        actingAsStaff();
        $vendor = Vendor::factory()->create();

        $this->postJson('/api/vendors', [])->assertForbidden();
        $this->putJson("/api/vendors/{$vendor->id}", [])->assertForbidden();
    });
});

describe('index', function () {
    it('lists newest first with the standard pagination envelope', function () {
        actingAsStaff();
        $old = Vendor::factory()->create();
        $new = Vendor::factory()->create();

        $this->getJson('/api/vendors')
            ->assertOk()
            ->assertJsonPath('data.0.id', $new->id)
            ->assertJsonPath('data.1.id', $old->id)
            ->assertJsonStructure([
                'data' => [['id', 'name', 'address', 'phone', 'created_at', 'updated_at']],
                'links' => ['first', 'last', 'prev', 'next'],
                'meta' => ['current_page', 'last_page', 'per_page', 'total'],
            ]);
    });

    it('searches name and phone case-insensitively', function () {
        actingAsStaff();
        Vendor::factory()->create(['name' => 'ABC Distribution', 'phone' => '0281111111']);
        Vendor::factory()->create(['name' => 'Fresh Farm', 'phone' => '0907654321']);
        Vendor::factory()->create(['name' => 'Other', 'phone' => '0123', 'address' => 'abc street']);

        $this->getJson('/api/vendors?search=abc')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'ABC Distribution');

        $this->getJson('/api/vendors?search=7654')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Fresh Farm');
    });

    it('paginates with ?page= and ?per_page=', function () {
        actingAsStaff();
        Vendor::factory()->count(3)->create();

        $this->getJson('/api/vendors?per_page=2&page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.current_page', 2);
    });

    it('hides soft-deleted rows', function () {
        actingAsStaff();
        Vendor::factory()->create()->delete();

        $this->getJson('/api/vendors')->assertOk()->assertJsonCount(0, 'data');
    });
});

describe('store and update', function () {
    it('lets an admin create a vendor', function () {
        actingAsAdmin();

        $this->postJson('/api/vendors', ['name' => 'ABC', 'address' => '12 Le Loi', 'phone' => '0281234567'])
            ->assertCreated()
            ->assertJsonPath('data.name', 'ABC')
            ->assertJsonPath('data.address', '12 Le Loi')
            ->assertJsonPath('data.phone', '0281234567');

        $this->assertDatabaseHas('vendors', ['name' => 'ABC', 'address' => '12 Le Loi', 'phone' => '0281234567']);
    });

    it('accepts a vendor with only a name and returns null for the rest', function () {
        actingAsAdmin();

        $this->postJson('/api/vendors', ['name' => 'Minimal'])
            ->assertCreated()
            ->assertJsonPath('data.address', null)
            ->assertJsonPath('data.phone', null);

        $this->assertDatabaseHas('vendors', ['name' => 'Minimal', 'address' => null, 'phone' => null]);
    });

    it('validates input', function (array $payload, string $field) {
        actingAsAdmin();

        $this->postJson('/api/vendors', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field]);

        expect(Vendor::query()->count())->toBe(0);
    })->with([
        'missing name' => [['phone' => '0123'], 'name'],
        'name too long' => [['name' => str_repeat('a', 256)], 'name'],
        'address too long' => [['name' => 'A', 'address' => str_repeat('a', 1001)], 'address'],
        'phone too long' => [['name' => 'A', 'phone' => str_repeat('1', 31)], 'phone'],
        'phone not a string' => [['name' => 'A', 'phone' => ['1']], 'phone'],
    ]);

    it('lets an admin update a vendor', function () {
        actingAsAdmin();
        $vendor = Vendor::factory()->create(['name' => 'Old', 'address' => 'Somewhere', 'phone' => '0123']);

        $this->putJson("/api/vendors/{$vendor->id}", ['name' => 'New', 'address' => null, 'phone' => '0999'])
            ->assertOk()
            ->assertJsonPath('data.id', $vendor->id)
            ->assertJsonPath('data.name', 'New')
            ->assertJsonPath('data.address', null)
            ->assertJsonPath('data.phone', '0999');

        expect($vendor->fresh())->name->toBe('New')->address->toBeNull()->phone->toBe('0999');
    });

    it('validates updates', function () {
        actingAsAdmin();
        $vendor = Vendor::factory()->create(['name' => 'Keep']);

        $this->putJson("/api/vendors/{$vendor->id}", ['name' => ''])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);

        expect($vendor->fresh()->name)->toBe('Keep');
    });
});

describe('show', function () {
    it('returns one vendor', function () {
        actingAsStaff();
        $vendor = Vendor::factory()->create(['name' => 'ABC', 'phone' => '0281234567']);

        $this->getJson("/api/vendors/{$vendor->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $vendor->id)
            ->assertJsonPath('data.name', 'ABC')
            ->assertJsonPath('data.phone', '0281234567');
    });

    it('answers 404 for a soft-deleted vendor', function () {
        actingAsAdmin();
        $vendor = Vendor::factory()->create();
        $vendor->delete();

        $this->getJson("/api/vendors/{$vendor->id}")->assertNotFound();
        $this->putJson("/api/vendors/{$vendor->id}", ['name' => 'X'])->assertNotFound();
        $this->deleteJson("/api/vendors/{$vendor->id}")->assertNotFound();
    });
});

describe('destroy', function () {
    it('soft deletes a vendor without products', function () {
        actingAsAdmin();
        $vendor = Vendor::factory()->create();

        $this->deleteJson("/api/vendors/{$vendor->id}")->assertNoContent();

        $this->assertSoftDeleted($vendor);
    });

    it('answers 409 while active products still belong to it', function () {
        actingAsAdmin();
        $vendor = Vendor::factory()->create();
        Product::factory()->for($vendor)->create();

        $this->deleteJson("/api/vendors/{$vendor->id}")
            ->assertConflict()
            ->assertJsonStructure(['message']);

        $this->assertNotSoftDeleted($vendor);
    });

    it('allows deleting when its only products are soft-deleted', function () {
        actingAsAdmin();
        $vendor = Vendor::factory()->create();
        Product::factory()->for($vendor)->create()->delete();

        $this->deleteJson("/api/vendors/{$vendor->id}")->assertNoContent();

        $this->assertSoftDeleted($vendor);
    });
});
