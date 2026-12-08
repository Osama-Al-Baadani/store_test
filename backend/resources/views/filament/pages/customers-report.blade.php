<x-filament-panels::page>
    <style>
        .rp-filters { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 1rem; margin-bottom: 1rem; }

        .rp-kpis { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1rem; margin-bottom: 1.5rem; }
        @media (min-width: 768px) { .rp-kpis { grid-template-columns: repeat(5, minmax(0, 1fr)); } }
        .rp-kpi-card { border-radius: .75rem; border: 1px solid #e5e7eb; padding: 1rem; background: #fff; }
        .rp-kpi-label { font-size: .8rem; color: #6b7280; display: flex; align-items: center; gap: .375rem; }
        .rp-kpi-value { font-size: 1.75rem; font-weight: 700; color: #111; margin-top: .25rem; }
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
        .rp-rank { display: inline-flex; align-items: center; justify-content: center; width: 1.5rem; height: 1.5rem; border-radius: 999px; background: #f3f4f6; font-size: .75rem; font-weight: 700; color: #4b5563; }
    </style>

    <div class="rp-filters">
        <x-filament::input.wrapper label="من تاريخ">
            <x-filament::input type="date" wire:model.live="from" />
        </x-filament::input.wrapper>
        <x-filament::input.wrapper label="إلى تاريخ">
            <x-filament::input type="date" wire:model.live="to" />
        </x-filament::input.wrapper>
    </div>

    @php($kpis = $this->getKpis())

    <div class="rp-kpis">
        <div class="rp-kpi-card">
            <div class="rp-kpi-label">👥 عملاء فريدون</div>
            <div class="rp-kpi-value">{{ $kpis['unique_customers'] }}</div>
        </div>
        <div class="rp-kpi-card">
            <div class="rp-kpi-label">✨ عملاء جدد</div>
            <div class="rp-kpi-value">{{ $kpis['new_customers'] }}</div>
        </div>
        <div class="rp-kpi-card">
            <div class="rp-kpi-label">🔁 عملاء متكررون</div>
            <div class="rp-kpi-value">{{ $kpis['repeat_customers'] }}</div>
        </div>
        <div class="rp-kpi-card">
            <div class="rp-kpi-label">📦 متوسط الطلبات/عميل</div>
            <div class="rp-kpi-value">{{ $kpis['avg_orders_per_customer'] }}</div>
        </div>
        <div class="rp-kpi-card">
            <div class="rp-kpi-label">💵 متوسط الإنفاق/عميل</div>
            <div class="rp-kpi-value" style="font-size:1.3rem">{{ number_format($kpis['avg_spend_per_customer'], 2) }}</div>
            <div class="rp-kpi-sub">ر.س</div>
        </div>
    </div>

    <div class="rp-section">
        <div class="rp-section-title">أفضل العملاء إنفاقاً</div>
        @php($customers = $this->getTopCustomers())
        @if ($customers->isEmpty())
            <p class="rp-empty">لا توجد بيانات ضمن هذه الفترة.</p>
        @else
            <table class="rp-table">
                <thead><tr><th></th><th>العميل</th><th>الهاتف</th><th>عدد الطلبات</th><th>إجمالي الإنفاق</th></tr></thead>
                <tbody>
                    @foreach ($customers as $index => $row)
                        <tr>
                            <td><span class="rp-rank">{{ $index + 1 }}</span></td>
                            <td>{{ $row['name'] }}</td>
                            <td dir="ltr">{{ $row['phone'] }}</td>
                            <td>{{ $row['orders_count'] }}</td>
                            <td>{{ number_format($row['total_spent'], 2) }} ر.س</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
</x-filament-panels::page>
