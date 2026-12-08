<?php

namespace App\Filament\Pages;

use App\Models\Order;
use Filament\Pages\Page;
use Illuminate\Support\Collection;

class SalesReport extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-banknotes';
    protected static \UnitEnum|string|null $navigationGroup  = 'التقارير';
    protected static ?string $navigationLabel = 'المبيعات';
    protected static ?string $title           = 'تقرير المبيعات';
    protected static ?int    $navigationSort  = 0;
    protected string $view = 'filament.pages.sales-report';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('View:SalesReport') ?? false;
    }

    public ?string $from = null;
    public ?string $to = null;

    public function mount(): void
    {
        $this->from = now()->subDays(29)->toDateString();
        $this->to = now()->toDateString();
    }

    /** The chart canvas lives outside Livewire's morph (wire:ignore.self) so a
     *  date-range change has to push fresh data to it explicitly — same
     *  dispatch-event pattern OrdersMap.php already uses for its map markers. */
    public function updatedFrom(): void
    {
        $this->dispatch('sales-data-updated', series: $this->getDailySeries());
    }

    public function updatedTo(): void
    {
        $this->dispatch('sales-data-updated', series: $this->getDailySeries());
    }

    private function baseQuery()
    {
        $query = Order::whereIn('status', Order::COUNTED_STATUSES);
        if ($this->from) $query->whereDate('created_at', '>=', $this->from);
        if ($this->to) $query->whereDate('created_at', '<=', $this->to);
        return $query;
    }

    /** KPI row — revenue/orders/AOV/payment split for the selected range. */
    public function getKpis(): array
    {
        $orders = $this->baseQuery()->get(['total', 'payment_method']);
        $count = $orders->count();
        $revenue = round((float) $orders->sum('total'), 2);
        $codCount = $orders->where('payment_method', 'cod')->count();

        return [
            'orders' => $count,
            'revenue' => $revenue,
            'aov' => $count > 0 ? round($revenue / $count, 2) : 0,
            'cod_pct' => $count > 0 ? (int) round($codCount / $count * 100) : 0,
            'card_pct' => $count > 0 ? 100 - (int) round($codCount / $count * 100) : 0,
        ];
    }

    /** Daily revenue/order-count series for the chart — same shape SalesTrendChart expects. */
    public function getDailySeries(): array
    {
        $from = $this->from ?: now()->subDays(29)->toDateString();
        $to = $this->to ?: now()->toDateString();

        $days = [];
        $cursor = \Illuminate\Support\Carbon::parse($from);
        $end = \Illuminate\Support\Carbon::parse($to);
        while ($cursor->lte($end)) {
            $days[] = $cursor->toDateString();
            $cursor = $cursor->copy()->addDay();
        }

        $rows = Order::whereIn('status', Order::COUNTED_STATUSES)
            ->whereDate('created_at', '>=', $from)
            ->whereDate('created_at', '<=', $to)
            ->selectRaw('DATE(created_at) as day, COUNT(*) as orders_count, SUM(total) as revenue')
            ->groupBy('day')
            ->get()
            ->keyBy('day');

        return [
            'labels' => array_map(fn ($d) => \Illuminate\Support\Carbon::parse($d)->format('d/m'), $days),
            'revenue' => array_map(fn ($d) => round((float) ($rows[$d]->revenue ?? 0), 2), $days),
            'orders' => array_map(fn ($d) => (int) ($rows[$d]->orders_count ?? 0), $days),
        ];
    }

    /**
     * No structured district/neighborhood column exists on orders — only
     * free-text `address` (a Google-Places-style string whose segment
     * order varies: sometimes "street, district, city", sometimes just
     * "district, city", sometimes the district repeated). The `city`
     * column itself is just as inconsistent (sub-municipality names like
     * "بلدية الشمال" mixed with "الرياض"/"منطقة الرياض"/plain city typos),
     * so matching against a known list of Riyadh districts inside the raw
     * address text is the only reliable signal available — an
     * approximation, not a verified GPS-based assignment. Delivery is
     * Riyadh-only right now, so no city filter is applied beyond that.
     */
    private const RIYADH_DISTRICTS = [
        'النسيم الشرقي', 'النسيم الغربي', 'النسيم', 'الورود', 'طويق', 'حي الجزيرة', 'الجزيرة', 'حطين',
        'النخيل', 'الملقا', 'المونسية', 'الدار البيضاء', 'الغدير', 'ظهرة لبن', 'ظهره لبن', 'العليا',
        'الملز', 'النرجس', 'الياسمين', 'الربيع', 'الصحافة', 'الواحة', 'النزهة', 'السليمانية', 'المروج',
        'قرطبة', 'الروضة', 'غرناطة', 'إشبيلية', 'اشبيلية', 'الرمال', 'الخليج', 'جرير', 'الريان', 'الفلاح',
        'الحمراء', 'العزيزية', 'الشفا', 'السويدي', 'نمار', 'عرقة', 'شبرا', 'الديرة', 'المرقب', 'الفاخرية',
        'جبرة', 'منفوحة', 'البطحاء', 'عتيقة', 'الناصرية', 'الدريهمية', 'سلطانة', 'الشميسي', 'أم الحمام',
        'الورقاء', 'الصالحية', 'القادسية', 'الخزامى', 'الازدهار', 'اليرموك', 'الندى', 'العريجاء', 'ديراب',
        'المعذر', 'البديعة', 'الخالدية', 'العود', 'المنار', 'معكال', 'بنبان', 'المصيف',
    ];

    private function extractDistrict(?string $address): string
    {
        $address = (string) $address;
        foreach (self::RIYADH_DISTRICTS as $district) {
            if (str_contains($address, $district)) {
                return $district;
            }
        }
        return 'غير محدد';
    }

    /** Top Riyadh districts by order count/revenue within the selected range. */
    public function getTopDistricts(): Collection
    {
        $orders = $this->baseQuery()->get(['address', 'total']);

        $grouped = [];
        foreach ($orders as $order) {
            $district = $this->extractDistrict($order->address);
            $grouped[$district]['orders_count'] = ($grouped[$district]['orders_count'] ?? 0) + 1;
            $grouped[$district]['revenue'] = ($grouped[$district]['revenue'] ?? 0) + (float) $order->total;
        }

        return collect($grouped)
            ->map(fn ($g, $name) => ['district' => $name, 'orders_count' => $g['orders_count'], 'revenue' => round($g['revenue'], 2)])
            ->sortByDesc('orders_count')
            ->take(10)
            ->values();
    }
}
