<?php

namespace App\Filament\Pages;

use App\Models\Order;
use Filament\Pages\Page;
use Illuminate\Support\Collection;

class CustomersReport extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-users';
    protected static \UnitEnum|string|null $navigationGroup  = 'التقارير';
    protected static ?string $navigationLabel = 'العملاء';
    protected static ?string $title           = 'تقرير العملاء';
    protected static ?int    $navigationSort  = 3;
    protected string $view = 'filament.pages.customers-report';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('View:CustomersReport') ?? false;
    }

    public ?string $from = null;
    public ?string $to = null;

    public function mount(): void
    {
        $this->from = now()->subDays(29)->toDateString();
        $this->to = now()->toDateString();
    }

    private function ordersInRange()
    {
        $query = Order::whereIn('status', Order::COUNTED_STATUSES);
        if ($this->from) $query->whereDate('created_at', '>=', $this->from);
        if ($this->to) $query->whereDate('created_at', '<=', $this->to);
        return $query->get(['customer_name', 'customer_phone', 'total']);
    }

    public function getKpis(): array
    {
        $orders = $this->ordersInRange();
        // reject(), not except(['']) — except() on an Eloquent Collection
        // filters by the model's getKey(), not by array key like the base
        // Support Collection does, and groupBy() on an Eloquent Collection
        // stays an Eloquent Collection of Eloquent Collections (not models),
        // so except() here would try to call ->getKey() on a group and fatal.
        $byPhone = $orders->groupBy(fn ($o) => Order::normalizePhoneDigits($o->customer_phone))
            ->reject(fn ($group, $phone) => $phone === '');

        $uniqueCustomers = $byPhone->count();
        $totalOrders = $orders->count();
        $totalRevenue = (float) $orders->sum('total');

        // "جديد" = first-ever order for that phone falls inside this range;
        // "متكرر" = at least one earlier order exists before $from. One
        // exists() check per distinct customer in range — fine at admin-report
        // scale, no different in spirit from productSalesSummary's per-order walk.
        $repeatCount = 0;
        foreach ($byPhone->keys() as $phone) {
            $hadEarlierOrder = Order::whereIn('status', Order::COUNTED_STATUSES)
                ->where('customer_phone', 'like', "%{$phone}")
                ->when($this->from, fn ($q) => $q->whereDate('created_at', '<', $this->from))
                ->exists();
            if ($hadEarlierOrder) $repeatCount++;
        }

        return [
            'unique_customers' => $uniqueCustomers,
            'new_customers' => $uniqueCustomers - $repeatCount,
            'repeat_customers' => $repeatCount,
            'avg_orders_per_customer' => $uniqueCustomers > 0 ? round($totalOrders / $uniqueCustomers, 2) : 0,
            'avg_spend_per_customer' => $uniqueCustomers > 0 ? round($totalRevenue / $uniqueCustomers, 2) : 0,
        ];
    }

    /** Top 10 customers by total spend within the selected range. */
    public function getTopCustomers(): Collection
    {
        return $this->ordersInRange()
            ->groupBy(fn ($o) => Order::normalizePhoneDigits($o->customer_phone))
            ->reject(fn ($group, $phone) => $phone === '')
            ->map(fn ($group) => [
                'name' => $group->first()->customer_name,
                'phone' => $group->first()->customer_phone,
                'orders_count' => $group->count(),
                'total_spent' => round((float) $group->sum('total'), 2),
            ])
            ->sortByDesc('total_spent')
            ->take(10)
            ->values();
    }
}
