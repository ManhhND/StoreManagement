<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductType;
use App\Models\Vendor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => ucfirst(fake()->words(2, true)),
            'product_type_id' => ProductType::factory(),
            'vendor_id' => Vendor::factory(),
            'price' => fake()->numberBetween(1, 500) * 1000,
            'stock' => fake()->numberBetween(10, 100),
        ];
    }

    public function outOfStock(): static
    {
        return $this->state(fn () => ['stock' => 0]);
    }
}
