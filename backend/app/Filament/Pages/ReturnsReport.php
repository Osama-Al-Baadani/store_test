<?php

namespace App\Filament\Pages;

use App\Models\Order;
use App\Models\OrderFulfillmentItem;
use Filament\Pages\Page;
use Illuminate\Support\Collection;

class ReturnsReport extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-arrow-uturn-left';
    protected static \UnitEnum|string|null $navigationGroup  = 'التقارير';
    protected static ?string $navigationLabel = 'المرتجعات والنواقص';
    protected static ?string $title           = 'تقرير المرتجعات والنواقص';
    protected static ?int    $navigationSort  = 2;
    protected string $view = 'filament.pages.returns-report';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('View:ReturnsReport') ?? false;
    }

    public ?string $from = null;
    public ?string $to = null;

    public function mount(): void
    {
        $this->from = now()->subDays(29)->toDateString();
        $this->to = now()->toDateString();
    }

    /**
     * Every finalized variance from what was originally ordered — not just
     * a refund. A fully-covered substitute (its confirmed substitutes()
     * cover the whole shortfall, nothing left to refund) has
     * refunded_amount = null and was invisible here before; it's still a
     * product that didn't ship as ordered, so it belongs in this report too.
     */
    private function affectedItems(): Collection
    {
        return OrderFulfillmentItem::query()
            ->where(function ($q) {
                $q->whereIn('status', ['refunded', 'partial'])
                    ->orWhere(function ($q2) {
                        $q2->where('status', 'substituted')->where('customer_approval_status', 'approved');
                    });
            })
            ->when($this->from, fn ($q) => $q->whereDate('updated_at', '>=', $this->from))
            ->when($this->to, fn ($q) => $q->whereDate('updated_at', '<=', $this->to))
            ->with(['order', 'product', 'substitutes.substituteProduct'])
            ->get();
    }

    /** Total sales over the same range — the denominator for the "% of sales" stat. */
    private function salesTotalForRange(): float
    {
        $query = Order::whereIn('status', Order::COUNTED_STATUSES);
        if ($this->from) $query->whereDate('created_at', '>=', $this->from);
        if ($this->to) $query->whereDate('created_at', '<=', $this->to);
        return (float) $query->sum('total');
    }

    public function getKpis(): array
    {
        $items = $this->affectedItems();
        $amount = round((float) $items->sum('refunded_amount'), 2);
        $sales = $this->salesTotalForRange();

        return [
            'amount' => $amount,
            'items_count' => $items->count(),
            'orders_count' => $items->pluck('order_id')->unique()->count(),
            'pct_of_sales' => $sales > 0 ? round($amount / $sales * 100, 1) : 0,
        ];
    }

    /** Row per affected line — order, product, barcode, substitute (if any),
     *  amount, and the free-text reason (no structured reason column
     *  exists; see admin_notes). */
    public function getRows(): Collection
    {
        return $this->affectedItems()
            ->sortByDesc('updated_at')
            ->map(function (OrderFulfillmentItem $item) {
                $order = $item->order;
                $snapshot = $item->sourceItem();

                // An item can now have more than one confirmed substitute
                // (see OrderFulfillmentSubstitute) — list all of them, not
                // just one, and regardless of status: a 'refunded' item may
                // still have had one or more substitutes cover part of it
                // first.
                $substituteName = $item->substitutes
                    ->map(fn ($sub) => ($sub->substituteProduct?->name ?? $sub->substitute_name) . " ×{$sub->substitute_qty}")
                    ->implode('، ') ?: null;

                return [
                    'order_number' => $order?->order_number,
                    'customer_name' => $order?->customer_name,
                    'product_name' => $snapshot['name'] ?? $item->product?->name ?? '—',
                    'barcode' => $item->product?->barcode ?: ($item->product?->sku ?: ($snapshot['sku'] ?? '—')),
                    'status' => $item->status,
                    'substitute_name' => $substituteName,
                    'amount' => (float) $item->refunded_amount,
                    'date' => $item->updated_at?->format('d/m/Y H:i'),
                ];
            })
            ->values();
    }

    /** CSV export of exactly what's on screen for the current date range. */
    public function exportCsv(): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $rows = $this->getRows();
        $statusLabels = [
            'refunded' => 'غير متوفر — تم رد المبلغ',
            'partial' => 'جزئي — تم رد الباقي',
            'substituted' => 'تم استبداله',
        ];

        return response()->streamDownload(function () use ($rows, $statusLabels) {
            // UTF-8 BOM so Excel renders Arabic correctly instead of mojibake.
            echo "\xEF\xBB\xBF";
            $out = fopen('php://output', 'w');
            fputcsv($out, ['رقم الطلب', 'العميل', 'المنتج', 'الباركود', 'الحالة', 'استُبدل بـ', 'المبلغ', 'التاريخ']);
            foreach ($rows as $row) {
                fputcsv($out, [
                    $row['order_number'],
                    $row['customer_name'],
                    $row['product_name'],
                    $row['barcode'],
                    $statusLabels[$row['status']] ?? $row['status'],
                    $row['substitute_name'] ?? '—',
                    number_format($row['amount'], 2),
                    $row['date'],
                ]);
            }
            fclose($out);
        }, 'تقرير-المرتجعات-' . now()->format('Y-m-d') . '.csv');
    }
}
