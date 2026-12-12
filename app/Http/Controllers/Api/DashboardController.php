<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\DashboardResource;
use App\Models\Invoice;
use App\Models\Product;
use Illuminate\Http\Request;

/**
 * Store-wide figures for every signed-in user (staff see the totals of the
 * whole store too). Never returns invoice details.
 */
class DashboardController extends Controller
{
    private const LOW_STOCK_LIMIT = 10;

    public function __invoke(Request $request): DashboardResource
    {
        // "Today" is 00:00 to the end of the day in APP_TIMEZONE.
        $today = Invoice::query()->whereBetween('created_at', [now()->startOfDay(), now()->endOfDay()]);

        $threshold = (int) config('store.low_stock_threshold');

        return new DashboardResource([
            'today_revenue' => (int) (clone $today)->sum('total'),
            'today_invoice_count' => (clone $today)->count(),
            'low_stock_threshold' => $threshold,
            'low_stock_products' => Product::query()
                ->where('stock', '<=', $threshold)
                ->orderBy('stock')
                ->orderBy('id')
                ->limit(self::LOW_STOCK_LIMIT)
                ->get(['id', 'name', 'stock']),
        ]);
    }
}
