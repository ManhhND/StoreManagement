<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Creates an invoice header only. Totals are not derived from items;
 * use App\Actions\CreateInvoice when consistent totals and stock matter.
 *
 * @extends Factory<Invoice>
 */
class InvoiceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $subtotal = fake()->numberBetween(1, 100) * 10000;

        return [
            'user_id' => User::factory(),
            'customer_id' => Customer::factory(),
            'subtotal' => $subtotal,
            'discount' => 0,
            'total' => $subtotal,
            'note' => null,
        ];
    }

    public function walkIn(): static
    {
        return $this->state(fn () => ['customer_id' => null]);
    }
}
