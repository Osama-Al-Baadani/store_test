<?php

namespace App\Filament\Widgets;

use App\Models\Order;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class StatsOverview extends BaseWidget
{
    // No gating at all before — any authenticated panel user saw total
    // revenue and order counts regardless of role, found while testing the
    // new narrow driver/product-checker roles. View:Dashboard is a new
    // permission (nothing in Shield's resource/page scanning covers the
    // default Dashboard page or its widgets).
    public static function canView(): bool
    {
        return auth()->user()?->can('View:Dashboard') ?? false;
    }

    protected function getStats(): array
    {
        $todayPaid    = Order::whereDate('created_at', today())->where('status', 'paid')->count();
        $todayPending = Order::whereDate('created_at', today())->where('status', 'pending')->count();
        $totalRevenue = Order::where('status', 'paid')->sum('total');
        $totalOrders  = Order::count();

        return [
            Stat::make('طلبات اليوم المدفوعة', $todayPaid)
                ->description('طلبات مكتملة اليوم')
                ->color('success')
                ->icon('heroicon-o-check-circle'),

            Stat::make('طلبات قيد الانتظار', $todayPending)
                ->description('لم تُكتمل بعد')
                ->color('warning')
                ->icon('heroicon-o-clock'),

            Stat::make('إجمالي الإيرادات', number_format($totalRevenue, 2) . ' ر.س')
                ->description('من ' . $totalOrders . ' طلب إجمالاً')
                ->color('primary')
                ->icon('heroicon-o-banknotes'),
        ];
    }
}
