<?php

namespace App\Actions;

use App\Models\Invoice;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates an invoice and takes the sold quantities out of stock, all in one
 * transaction. Prices and totals are computed here from the database; the
 * client only chooses products and quantities.
 *
 * Business-rule failures are thrown as ValidationException so they reach the
 * client as standard 422 errors. Error keys use the index of the item in the
 * array the client sent (items.N.*), not the locking order.
 */
class CreateInvoice
{
    /**
     * @param  array{customer_id?: int|string|null, discount?: int|string|null, note?: string|null, items: array<int|string, array{product_id: int|string, quantity: int|string}>}  $data
     *
     * @throws ValidationException
     */
    public function handle(User $user, array $data): Invoice
    {
        return DB::transaction(function () use ($user, $data): Invoice {
            $lines = [];
            foreach ($data['items'] as $index => $item) {
                $lines[$index] = [
                    'product_id' => (int) $item['product_id'],
                    'quantity' => (int) $item['quantity'],
                ];
            }

            // Lock in ascending id order so two concurrent sales touching the
            // same products always queue in the same order (no deadlock).
            // SoftDeletes keeps products deleted after validation out of here.
            $products = Product::query()
                ->whereIn('id', array_column($lines, 'product_id'))
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $errors = [];
            $subtotal = 0;
            $allProductsFound = true;

            foreach ($lines as $index => $line) {
                $product = $products->get($line['product_id']);

                if ($product === null) {
                    $allProductsFound = false;
                    $errors["items.{$index}.product_id"] = ['The selected product is no longer available.'];

                    continue;
                }

                if ($line['quantity'] > $product->stock) {
                    $errors["items.{$index}.quantity"] = [
                        sprintf('Only %d left in stock for "%s".', $product->stock, $product->name),
                    ];
                }

                $subtotal += $line['quantity'] * $product->price;
            }

            $discount = (int) ($data['discount'] ?? 0);

            if ($allProductsFound && $discount > $subtotal) {
                $errors['discount'] = ['The discount may not be greater than the subtotal.'];
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $invoice = $user->invoices()->create([
                'customer_id' => $data['customer_id'] ?? null,
                'subtotal' => $subtotal,
                'discount' => $discount,
                'total' => $subtotal - $discount,
                'note' => $data['note'] ?? null,
            ]);

            foreach ($lines as $line) {
                /** @var Product $product */
                $product = $products->get($line['product_id']);

                $invoice->items()->create([
                    'product_id' => $product->id,
                    'quantity' => $line['quantity'],
                    'unit_price' => $product->price,
                    'line_total' => $line['quantity'] * $product->price,
                ]);

                $product->decrement('stock', $line['quantity']);
            }

            return $invoice;
        });
    }
}
