<x-filament-panels::page>
    {{-- Same root cause as the picking/QC pages: Filament's compiled panel
         CSS only ships its own fi-* component classes, never raw Tailwind
         utilities — so every layout rule below is real CSS. --}}
    <style>
        .sr-filters { display: flex; flex-wrap: wrap; align-items: flex-start; gap: 1rem; }
        .sr-filter-group { display: flex; flex-direction: column; gap: .25rem; }
        .sr-filter-group:last-child { min-width: 240px; flex: 1; }
        .sr-filter-label { font-size: .75rem; font-weight: 700; color: #6b7280; }

        .sr-stats { margin-top: 1rem; display: grid; grid-template-columns: repeat(1, minmax(0, 1fr)); gap: 1rem; }
        @media (min-width: 640px) { .sr-stats { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
        .sr-stat-card { border-radius: .75rem; border: 1px solid #e5e7eb; padding: 1rem; }
        .sr-stat-label { font-size: .875rem; color: #6b7280; }
        .sr-stat-value { font-size: 1.5rem; font-weight: 700; color: #111; }

        .sr-empty { margin-top: 1rem; color: #6b7280; }

        .sr-table-wrap { margin-top: 1rem; overflow-x: auto; border-radius: .75rem; border: 1px solid #e5e7eb; }
        .sr-table { width: 100%; font-size: .875rem; border-collapse: collapse; }
        .sr-table thead tr { border-bottom: 1px solid #e5e7eb; }
        .sr-table th { padding: .75rem; text-align: start; }
        .sr-table th button { font-weight: 600; background: none; border: none; cursor: pointer; padding: 0; color: inherit; }
        .sr-table tbody tr { border-bottom: 1px solid #e5e7eb; }
        .sr-table tbody tr:last-child { border-bottom: none; }
        .sr-table td { padding: .75rem; }
        .sr-table td.sr-muted { color: #6b7280; }

        .sr-grid { margin-top: 1.5rem; display: grid; grid-template-columns: repeat(1, minmax(0, 1fr)); gap: 1rem; }
        @media (min-width: 1024px) { .sr-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
        .sr-section { border-radius: .75rem; border: 1px solid #e5e7eb; padding: 1rem; }
        .sr-section-title { font-size: .9rem; font-weight: 700; color: #111; margin-bottom: .75rem; }
        .sr-mini-row { display: flex; align-items: center; justify-content: space-between; font-size: .8rem; padding: .375rem 0; border-bottom: 1px solid #f3f4f6; }
        .sr-mini-row:last-child { border-bottom: none; }
        .sr-mini-name { color: #111; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; max-width: 60%; }
        .sr-mini-sub { color: #6b7280; }
    </style>

    @php($rows = $this->getRows())
    @php($totals = $this->getTotals())

    <div class="sr-filters">
        <div class="sr-filter-group">
            <label class="sr-filter-label">من تاريخ</label>
            <x-filament::input.wrapper>
                <x-filament::input type="date" wire:model.live="from" />
            </x-filament::input.wrapper>
        </div>

        <div class="sr-filter-group">
            <label class="sr-filter-label">إلى تاريخ</label>
            <x-filament::input.wrapper>
                <x-filament::input type="date" wire:model.live="to" />
            </x-filament::input.wrapper>
        </div>

        <div class="sr-filter-group">
            <label class="sr-filter-label">بحث باسم المنتج أو SKU</label>
            <x-filament::input.wrapper>
                <x-filament::input type="text" wire:model.live.debounce.400ms="search" placeholder="بحث..." />
            </x-filament::input.wrapper>
        </div>
    </div>

    <div class="sr-stats">
        <div class="sr-stat-card">
            <div class="sr-stat-label">عدد المنتجات المباعة</div>
            <div class="sr-stat-value">{{ $totals['products'] }}</div>
        </div>
        <div class="sr-stat-card">
            <div class="sr-stat-label">إجمالي الوحدات المباعة</div>
            <div class="sr-stat-value">{{ $totals['units'] }}</div>
        </div>
        <div class="sr-stat-card">
            <div class="sr-stat-label">إجمالي الإيرادات</div>
            <div class="sr-stat-value">{{ number_format($totals['revenue'], 2) }} ر.س</div>
        </div>
    </div>

    @if ($rows->isEmpty())
        <p class="sr-empty">لا توجد مبيعات ضمن هذه الفترة/البحث.</p>
    @else
        <div class="sr-table-wrap">
            <table class="sr-table">
                <thead>
                    <tr>
                        <th><button wire:click="sortByColumn('name')">المنتج</button></th>
                        <th>SKU</th>
                        <th><button wire:click="sortByColumn('qty_sold')">الوحدات المباعة</button></th>
                        <th><button wire:click="sortByColumn('customers')">عدد العملاء</button></th>
                        <th><button wire:click="sortByColumn('revenue')">الإيرادات</button></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            <td>{{ $row['name'] }}</td>
                            <td class="sr-muted">{{ $row['sku'] }}</td>
                            <td>{{ $row['qty_sold'] }}</td>
                            <td>{{ $row['customers'] }}</td>
                            <td>{{ number_format($row['revenue'], 2) }} ر.س</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <div class="sr-grid">
        <div class="sr-section">
            <div class="sr-section-title">⚠️ مخزون منخفض</div>
            @php($lowStock = $this->getLowStockProducts())
            @if ($lowStock->isEmpty())
                <p class="sr-empty" style="margin-top:0">لا يوجد منتج وصل حد التنبيه حالياً.</p>
            @else
                @foreach ($lowStock as $p)
                    <div class="sr-mini-row">
                        <span class="sr-mini-name">{{ $p->name }}</span>
                        <span class="sr-mini-sub">{{ $p->stock_quantity }} / حد {{ $p->low_stock_threshold }}</span>
                    </div>
                @endforeach
            @endif
        </div>

        <div class="sr-section">
            <div class="sr-section-title">🧊 منتجات بدون مبيعات (ضمن الفترة)</div>
            @php($deadStock = $this->getDeadStockProducts())
            @if ($deadStock->isEmpty())
                <p class="sr-empty" style="margin-top:0">كل المنتجات المفعّلة باعت شيئاً ضمن هذه الفترة.</p>
            @else
                @foreach ($deadStock as $p)
                    <div class="sr-mini-row">
                        <span class="sr-mini-name">{{ $p->name }}</span>
                        <span class="sr-mini-sub">{{ $p->sku ?: '—' }}</span>
                    </div>
                @endforeach
            @endif
        </div>

        <div class="sr-section">
            <div class="sr-section-title">📂 الأداء حسب التصنيف</div>
            @php($categories = $this->getCategoryBreakdown())
            @if ($categories->isEmpty())
                <p class="sr-empty" style="margin-top:0">لا توجد بيانات ضمن هذه الفترة.</p>
            @else
                @foreach ($categories->take(10) as $cat)
                    <div class="sr-mini-row">
                        <span class="sr-mini-name">{{ $cat['name'] }}</span>
                        <span class="sr-mini-sub">{{ number_format($cat['revenue'], 2) }} ر.س</span>
                    </div>
                @endforeach
            @endif
        </div>
    </div>
</x-filament-panels::page>
