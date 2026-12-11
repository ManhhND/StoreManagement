<?php

use App\Models\Invoice;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Carbon;

/*
| GET /api/dashboard: store-wide figures for today (APP_TIMEZONE) and the
| low-stock list.
*/

it('rejects guests with 401', function () {
    $this->getJson('/api/dashboard')->assertUnauthorized();
});

it('returns only the aggregate figures, wrapped in data', function () {
    actingAsStaff();

    $this->getJson('/api/dashboard')
        ->assertOk()
        ->assertExactJson(['data' => [
            'today_revenue' => 0,
            'today_invoice_count' => 0,
            'low_stock_threshold' => 5,
            'low_stock_products' => [],
        ]]);
});

it('counts only invoices created today in the app timezone, for the whole store', function () {
    $tz = config('app.timezone');
    $staff = User::factory()->staff()->create();
    $admin = User::factory()->admin()->create();

    // Just before midnight yesterday: not counted.
    $this->travelTo(Carbon::parse('2026-12-11 23:59:59', $tz));
    Invoice::factory()->for($staff)->create(['subtotal' => 900000, 'total' => 900000]);

    // At midnight and later today, by different people: counted.
    $this->travelTo(Carbon::parse('2026-12-12 00:00:00', $tz));
    Invoice::factory()->for($admin)->create(['subtotal' => 100000, 'total' => 100000]);
    $this->travelTo(Carbon::parse('2026-12-12 09:30:00', $tz));
    Invoice::factory()->for($staff)->create(['subtotal' => 60000, 'discount' => 10000, 'total' => 50000]);

    // A staff member sees the totals of the whole store, admin's sale included.
    $this->travelTo(Carbon::parse('2026-12-12 23:59:59', $tz));
    $this->actingAs($staff);

    $this->getJson('/api/dashboard')
        ->assertOk()
        ->assertJsonPath('data.today_revenue', 150000)
        ->assertJsonPath('data.today_invoice_count', 2);

    // The next morning, "today" starts over.
    $this->travelTo(Carbon::parse('2026-12-13 08:00:00', $tz));

    $this->getJson('/api/dashboard')
        ->assertOk()
        ->assertJsonPath('data.today_revenue', 0)
        ->assertJsonPath('data.today_invoice_count', 0);
});

it('uses Asia/Ho_Chi_Minh by default, not UTC', function () {
    expect(config('app.timezone'))->toBe('Asia/Ho_Chi_Minh');
    $staff = actingAsStaff();

    // 2026-12-12 06:30 in Vietnam is still 2026-12-11 in UTC.
    $this->travelTo(Carbon::parse('2026-12-11 23:30:00', 'UTC'));
    Invoice::factory()->for($staff)->create(['subtotal' => 70000, 'total' => 70000]);

    $this->getJson('/api/dashboard')
        ->assertOk()
        ->assertJsonPath('data.today_revenue', 70000)
        ->assertJsonPath('data.today_invoice_count', 1);
});

it('lists low-stock products by stock then id, at most 10, skipping deleted ones', function () {
    actingAsAdmin();
    config(['store.low_stock_threshold' => 5]);

    $four = Product::factory()->create(['name' => 'Orange Juice 1L', 'stock' => 4]);
    $twoA = Product::factory()->create(['name' => 'Chocolate Biscuits', 'stock' => 2]);
    $twoB = Product::factory()->create(['name' => 'Rice Crackers', 'stock' => 2]);
    $five = Product::factory()->create(['name' => 'At Threshold', 'stock' => 5]);
    Product::factory()->create(['name' => 'Plenty', 'stock' => 6]);
    Product::factory()->create(['name' => 'Deleted', 'stock' => 0])->delete();

    $this->getJson('/api/dashboard')
        ->assertOk()
        ->assertJsonPath('data.low_stock_threshold', 5)
        ->assertJsonPath('data.low_stock_products', [
            ['id' => $twoA->id, 'name' => 'Chocolate Biscuits', 'stock' => 2],
            ['id' => $twoB->id, 'name' => 'Rice Crackers', 'stock' => 2],
            ['id' => $four->id, 'name' => 'Orange Juice 1L', 'stock' => 4],
            ['id' => $five->id, 'name' => 'At Threshold', 'stock' => 5],
        ]);
});

it('caps the low-stock list at 10 products', function () {
    actingAsStaff();
    $products = Product::factory()->count(12)->outOfStock()->create();

    $this->getJson('/api/dashboard')
        ->assertOk()
        ->assertJsonCount(10, 'data.low_stock_products')
        ->assertJsonPath('data.low_stock_products.0.id', $products[0]->id)
        ->assertJsonPath('data.low_stock_products.9.id', $products[9]->id);
});

it('reads the threshold from config', function () {
    actingAsStaff();
    config(['store.low_stock_threshold' => 1]);
    $one = Product::factory()->create(['stock' => 1]);
    Product::factory()->create(['stock' => 2]);

    $this->getJson('/api/dashboard')
        ->assertOk()
        ->assertJsonPath('data.low_stock_threshold', 1)
        ->assertJsonCount(1, 'data.low_stock_products')
        ->assertJsonPath('data.low_stock_products.0.id', $one->id);
});
