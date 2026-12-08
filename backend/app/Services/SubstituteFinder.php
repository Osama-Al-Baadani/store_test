<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Product;
use Illuminate\Support\Collection;

/**
 * When a picker can't find an ordered item, suggests in-stock products from
 * the same category within a price tolerance of the original — the same
 * "close enough" substitute a human would hunt for manually, just ranked.
 */
class SubstituteFinder
{
    /** @return Collection<int, Product> ranked by closest effective price */
    public function suggest(Product $original, Order $order, float $tolerancePct = 0.15): Collection
    {
        $effectivePrice = fn (Product $p) => ($p->sale_price !== null && $p->sale_price < $p->regular_price)
            ? $p->sale_price
            : $p->regular_price;

        $basePrice = $effectivePrice($original);
        $min = $basePrice * (1 - $tolerancePct);
        $max = $basePrice * (1 + $tolerancePct);

        $excludeIds = collect($order->items)->pluck('id')->push($original->id)->unique();
        $categoryIds = $original->categories()->pluck('categories.id');

        if ($categoryIds->isEmpty()) {
            return collect();
        }

        return Product::query()
            ->whereHas('categories', fn ($q) => $q->whereIn('categories.id', $categoryIds))
            ->whereNotIn('id', $excludeIds)
            ->where('is_active', true)
            ->where('stock_status', '!=', 'outofstock')
            ->where(fn ($q) => $q->whereNull('stock_quantity')->orWhere('stock_quantity', '>', 0))
            ->get()
            ->filter(fn (Product $p) => $effectivePrice($p) >= $min && $effectivePrice($p) <= $max)
            ->sortBy(fn (Product $p) => abs($effectivePrice($p) - $basePrice))
            ->values();
    }
}
