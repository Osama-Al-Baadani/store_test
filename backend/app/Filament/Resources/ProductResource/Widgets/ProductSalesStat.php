<?php

namespace App\Filament\Resources\ProductResource\Widgets;

use App\Models\Order;
use App\Models\Product;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Header widget on ViewProduct — Filament passes the current record in
 * automatically (InteractsWithRecord::getWidgetData() returns
 * ['record' => ...]) as long as this public property is named exactly
 * $record, no extra wiring needed in the page class beyond listing this
 * widget in getHeaderWidgets().
 */
class ProductSalesStat extends BaseWidget
{
    public ?Product $record = null;

    protected function getStats(): array
    {
        $summary = Order::productSalesSummary()->firstWhere('product_id', $this->record?->id);

        return [
            Stat::make('إجمالي الوحدات المباعة', $summary['qty_sold'] ?? 0)
                ->description('كل الوقت')
                ->color('success')
                ->icon('heroicon-o-shopping-cart'),

            Stat::make('إجمالي الإيرادات', number_format($summary['revenue'] ?? 0, 2) . ' ر.س')
                ->color('primary')
                ->icon('heroicon-o-banknotes'),

            Stat::make('عدد العملاء الفريدين', $summary['customers'] ?? 0)
                ->color('info')
                ->icon('heroicon-o-users'),
        ];
    }
}
