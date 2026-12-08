<x-filament-panels::page>
    <style>
        .rp-filters { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 1rem; margin-bottom: 1rem; }

        .rp-kpis { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1rem; margin-bottom: 1.5rem; }
        @media (min-width: 768px) { .rp-kpis { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
        .rp-kpi-card { border-radius: .75rem; border: 1px solid #e5e7eb; padding: 1rem; background: #fff; }
        .rp-kpi-label { font-size: .8rem; color: #6b7280; display: flex; align-items: center; gap: .375rem; }
        .rp-kpi-value { font-size: 1.75rem; font-weight: 700; color: #111; margin-top: .25rem; }
        .rp-kpi-value.danger { color: #DC2626; }
        .rp-kpi-sub { font-size: .75rem; color: #9ca3af; margin-top: .25rem; }

        .rp-section { border-radius: .75rem; border: 1px solid #e5e7eb; padding: 1.25rem; background: #fff; }
        .rp-section-title { font-size: .95rem; font-weight: 700; color: #111; margin-bottom: 1rem; }

        .rp-table { width: 100%; font-size: .875rem; border-collapse: collapse; }
        .rp-table thead tr { border-bottom: 1px solid #e5e7eb; }
        .rp-table th { padding: .5rem .75rem; text-align: start; font-size: .75rem; font-weight: 700; color: #6b7280; }
        .rp-table tbody tr { border-bottom: 1px solid #f3f4f6; }
        .rp-table tbody tr:last-child { border-bottom: none; }
        .rp-table td { padding: .5rem .75rem; }
        .rp-empty { color: #6b7280; font-size: .875rem; }
        .rp-muted { color: #6b7280; font-size: .75rem; margin-top: .125rem; }
    </style>

    <div class="rp-filters">
        <x-filament::input.wrapper label="من تاريخ">
            <x-filament::input type="date" wire:model.live="from" />
        </x-filament::input.wrapper>
        <x-filament::input.wrapper label="إلى تاريخ">
            <x-filament::input type="date" wire:model.live="to" />
        </x-filament::input.wrapper>
        <x-filament::button wire:click="exportCsv" color="gray" icon="heroicon-o-arrow-down-tray">
            تصدير CSV
        </x-filament::button>
    </div>

    @php($kpis = $this->getKpis())

    <div class="rp-kpis">
        <div class="rp-kpi-card">
            <div class="rp-kpi-label">🔄 قيمة المرتجعات/النواقص</div>
            <div class="rp-kpi-value danger">{{ number_format($kpis['amount'], 2) }}</div>
            <div class="rp-kpi-sub">ر.س</div>
        </div>
        <div class="rp-kpi-card">
            <div class="rp-kpi-label">📦 عدد البنود المتأثرة</div>
            <div class="rp-kpi-value">{{ $kpis['items_count'] }}</div>
        </div>
        <div class="rp-kpi-card">
            <div class="rp-kpi-label">🧾 عدد الطلبات المتأثرة</div>
            <div class="rp-kpi-value">{{ $kpis['orders_count'] }}</div>
        </div>
        <div class="rp-kpi-card">
            <div class="rp-kpi-label">📉 نسبة من إجمالي المبيعات</div>
            <div class="rp-kpi-value">{{ $kpis['pct_of_sales'] }}٪</div>
        </div>
    </div>

    <div class="rp-section">
        <div class="rp-section-title">تفاصيل المرتجعات والنواقص</div>
        @php($rows = $this->getRows())
        @if ($rows->isEmpty())
            <p class="rp-empty">لا توجد مرتجعات أو نواقص ضمن هذه الفترة.</p>
        @else
            <table class="rp-table">
                <thead>
                    <tr>
                        <th>رقم الطلب</th>
                        <th>العميل</th>
                        <th>المنتج</th>
                        <th>الباركود</th>
                        <th>الحالة</th>
                        <th>المبلغ</th>
                        <th>التاريخ</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            <td>#{{ $row['order_number'] }}</td>
                            <td>{{ $row['customer_name'] }}</td>
                            <td>
                                {{ $row['product_name'] }}
                                @if ($row['substitute_name'])
                                    <div class="rp-muted">🔁 استُبدل بـ: {{ $row['substitute_name'] }}</div>
                                @endif
                            </td>
                            <td dir="ltr">{{ $row['barcode'] }}</td>
                            <td>
                                @if ($row['status'] === 'refunded')
                                    <span class="fi-badge fi-color-gray">غير متوفر كاملاً</span>
                                @elseif ($row['status'] === 'partial')
                                    <span class="fi-badge fi-color-warning">جزئي</span>
                                @elseif ($row['status'] === 'substituted')
                                    <span class="fi-badge fi-color-info">تم استبداله</span>
                                @else
                                    <span class="fi-badge fi-color-warning">{{ $row['status'] }}</span>
                                @endif
                            </td>
                            <td>{{ number_format($row['amount'], 2) }} ر.س</td>
                            <td>{{ $row['date'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
</x-filament-panels::page>
