<?php

namespace App\Filament\Pages;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use Filament\Pages\Page;
use Illuminate\Support\Collection;

class ProductSalesReport extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar';
    protected static \UnitEnum|string|null $navigationGroup  = 'التقارير';
    protected static ?string $navigationLabel = 'مبيعات المنتجات';
    protected static ?string $title           = 'تقرير مبيعات المنتجات';
    protected static ?int    $navigationSort  = 1;
    protected string $view = 'filament.pages.product-sales-report';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('View:ProductSalesReport') ?? false;
    }

    public ?string $from = null;
    public ?string $to = null;
    public string $search = '';
    public string $sortBy = 'qty_sold';
    public string $sortDir = 'desc';

    private ?Collection $rowsCache = null;

    public function sortByColumn(string $column): void
    {
        if ($this->sortBy === $column) {
            $this->sortDir = $this->sortDir === 'desc' ? 'asc' : 'desc';
        } else {
            $this->sortBy  = $column;
            $this->sortDir = 'desc';
        }
    }

    /** Memoized per-request so the table and the totals row don't each re-run the aggregation. */
    public function getRows(): Collection
    {
        return $this->rowsCache ??= $this->computeRows();
    }

    private function computeRows(): Collection
    {
        $rows = Order::productSalesSummary($this->from ?: null, $this->to ?: null);

        $products = Product::whereIn('id', $rows->pluck('product_id'))->get(['id', 'name', 'sku'])->keyBy('id');

        $rows = $rows->map(function (array $r) use ($products) {
            $p = $products->get($r['product_id']);

            return [
                ...$r,
                // A product can be deleted after it shipped — fall back to
                // the name snapshotted on the order itself rather than
                // showing a blank row for real, historical sales.
                'name' => $p->name ?? ($r['name'] !== '' ? $r['name'] . ' (محذوف)' : 'منتج محذوف'),
                'sku'  => $p->sku ?? '—',
            ];
        });

        if ($this->search !== '') {
            $needle = mb_strtolower($this->search);
            $rows = $rows->filter(
                fn (array $r) => str_contains(mb_strtolower($r['name']), $needle)
                    || str_contains(mb_strtolower($r['sku']), $needle)
            );
        }

        return $rows->sortBy($this->sortBy, SORT_REGULAR, $this->sortDir === 'desc')->values();
    }

    public function getTotals(): array
    {
        $rows = $this->getRows();

        return [
            'products' => $rows->count(),
            'units'    => $rows->sum('qty_sold'),
            'revenue'  => round($rows->sum('revenue'), 2),
        ];
    }

    /** Active products already at/under their low-stock threshold — same is_low_stock rule as ProductResource's table. */
    public function getLowStockProducts(): Collection
    {
        return Product::query()
            ->where('is_active', true)
            ->whereNotNull('stock_quantity')
            ->whereNotNull('low_stock_threshold')
            ->whereColumn('stock_quantity', '<=', 'low_stock_threshold')
            ->orderBy('stock_quantity')
            ->limit(15)
            ->get(['id', 'name', 'sku', 'stock_quantity', 'low_stock_threshold']);
    }

    /** Active products with zero recorded sales in the selected range — candidates to discount, bundle, or delist. */
    public function getDeadStockProducts(): Collection
    {
        $soldIds = $this->getRows()->pluck('product_id')->filter();

        return Product::query()
            ->where('is_active', true)
            ->whereNotIn('id', $soldIds)
            ->orderByDesc('created_at')
            ->limit(15)
            ->get(['id', 'name', 'sku', 'created_at']);
    }

    /**
     * Qty/revenue per category over the same range as the main table — a
     * product in more than one category counts fully under each (no split),
     * a deliberate simplification: good enough for "which categories carry
     * this store" without a materially more complex allocation rule.
     */
    public function getCategoryBreakdown(): Collection
    {
        $rows = $this->getRows();
        $productIds = $rows->pluck('product_id')->filter();

        $categoriesByProduct = Product::query()
            ->whereIn('id', $productIds)
            ->with('categories:id,name')
            ->get(['id'])
            ->mapWithKeys(fn (Product $p) => [$p->id => $p->categories]);

        $totals = [];
        foreach ($rows as $row) {
            foreach ($categoriesByProduct->get($row['product_id']) ?? [] as $category) {
                $totals[$category->id]['name'] ??= $category->name;
                $totals[$category->id]['qty_sold'] = ($totals[$category->id]['qty_sold'] ?? 0) + $row['qty_sold'];
                $totals[$category->id]['revenue'] = ($totals[$category->id]['revenue'] ?? 0) + $row['revenue'];
            }
        }

        return collect($totals)
            ->map(fn ($t) => ['name' => $t['name'], 'qty_sold' => $t['qty_sold'], 'revenue' => round($t['revenue'], 2)])
            ->sortByDesc('revenue')
            ->values();
    }
}
