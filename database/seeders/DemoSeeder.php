<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductType;
use App\Models\Vendor;
use Illuminate\Database\Seeder;

/**
 * Deterministic demo catalogue for local development and E2E tests.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $drinks = ProductType::query()->create(['name' => 'Drinks', 'description' => 'Bottled and canned drinks']);
        $snacks = ProductType::query()->create(['name' => 'Snacks', 'description' => 'Chips, biscuits and candy']);
        $household = ProductType::query()->create(['name' => 'Household', 'description' => null]);

        $abc = Vendor::query()->create(['name' => 'ABC Distribution', 'address' => '12 Le Loi, District 1, HCMC', 'phone' => '0281234567']);
        $xyz = Vendor::query()->create(['name' => 'XYZ Trading', 'address' => '45 Tran Hung Dao, Hanoi', 'phone' => '0247654321']);

        $products = [
            ['Mineral Water 500ml', $drinks, $abc, 5000, 120],
            ['Green Tea 350ml', $drinks, $abc, 10000, 60],
            ['Orange Juice 1L', $drinks, $xyz, 35000, 4],
            ['Potato Chips 50g', $snacks, $xyz, 12000, 80],
            ['Chocolate Biscuits', $snacks, $abc, 25000, 2],
            ['Dish Soap 750ml', $household, $xyz, 30000, 25],
        ];

        foreach ($products as [$name, $type, $vendor, $price, $stock]) {
            Product::query()->create([
                'name' => $name,
                'product_type_id' => $type->id,
                'vendor_id' => $vendor->id,
                'price' => $price,
                'stock' => $stock,
            ]);
        }

        Customer::query()->create(['name' => 'Nguyen Van An', 'address' => '1 Nguyen Hue, HCMC', 'phone' => '0901111111', 'email' => 'an@example.com']);
        Customer::query()->create(['name' => 'Tran Thi Binh', 'address' => null, 'phone' => '0902222222', 'email' => null]);
    }
}
