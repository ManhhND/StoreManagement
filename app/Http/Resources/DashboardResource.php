<?php

namespace App\Http\Resources;

use App\Models\Product;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Wraps the aggregate figures computed by DashboardController.
 *
 * @property array{today_revenue: int, today_invoice_count: int, low_stock_threshold: int, low_stock_products: Collection<int, Product>} $resource
 */
class DashboardResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'today_revenue' => $this->resource['today_revenue'],
            'today_invoice_count' => $this->resource['today_invoice_count'],
            'low_stock_threshold' => $this->resource['low_stock_threshold'],
            'low_stock_products' => $this->resource['low_stock_products']
                ->map(fn (Product $product) => [
                    'id' => $product->id,
                    'name' => $product->name,
                    'stock' => $product->stock,
                ])
                ->values()
                ->all(),
        ];
    }
}
