<x-filament-panels::page>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>

    <style>
        .rp-filters { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 1rem; margin-bottom: 1rem; }

        .rp-kpis { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1rem; margin-bottom: 1.5rem; }
        @media (min-width: 768px) { .rp-kpis { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
        .rp-kpi-card { border-radius: .75rem; border: 1px solid #e5e7eb; padding: 1rem; background: #fff; }
        .rp-kpi-label { font-size: .8rem; color: #6b7280; display: flex; align-items: center; gap: .375rem; }
        .rp-kpi-value { font-size: 1.75rem; font-weight: 700; color: #111; margin-top: .25rem; }
        .rp-kpi-sub { font-size: .75rem; color: #9ca3af; margin-top: .25rem; }

        .rp-section { border-radius: .75rem; border: 1px solid #e5e7eb; padding: 1.25rem; margin-bottom: 1.5rem; background: #fff; }
        .rp-section-title { font-size: .95rem; font-weight: 700; color: #111; margin-bottom: 1rem; }

        .rp-table { width: 100%; font-size: .875rem; border-collapse: collapse; }
        .rp-table thead tr { border-bottom: 1px solid #e5e7eb; }
        .rp-table th { padding: .5rem .75rem; text-align: start; font-size: .75rem; font-weight: 700; color: #6b7280; }
        .rp-table tbody tr { border-bottom: 1px solid #f3f4f6; }
        .rp-table tbody tr:last-child { border-bottom: none; }
        .rp-table td { padding: .5rem .75rem; }
        .rp-empty { color: #6b7280; font-size: .875rem; }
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
            <div class="rp-kpi-label">💰 إجمالي الإيرادات</div>
            <div class="rp-kpi-value">{{ number_format($kpis['revenue'], 2) }}</div>
            <div class="rp-kpi-sub">ر.س</div>
        </div>
        <div class="rp-kpi-card">
            <div class="rp-kpi-label">🧾 عدد الطلبات</div>
            <div class="rp-kpi-value">{{ $kpis['orders'] }}</div>
        </div>
        <div class="rp-kpi-card">
            <div class="rp-kpi-label">📊 متوسط قيمة الطلب</div>
            <div class="rp-kpi-value">{{ number_format($kpis['aov'], 2) }}</div>
            <div class="rp-kpi-sub">ر.س</div>
        </div>
        <div class="rp-kpi-card">
            <div class="rp-kpi-label">💳 طريقة الدفع</div>
            <div class="rp-kpi-value" style="font-size:1.1rem">{{ $kpis['cod_pct'] }}٪ عند الاستلام</div>
            <div class="rp-kpi-sub">{{ $kpis['card_pct'] }}٪ بطاقة</div>
        </div>
    </div>

    <div class="rp-section" wire:ignore.self>
        <div class="rp-section-title">اتجاه المبيعات</div>
        <canvas id="sales-trend-canvas" height="90"></canvas>
    </div>

    <div class="rp-section">
        <div class="rp-section-title">أعلى الأحياء طلباً (الرياض)</div>
        @php($districts = $this->getTopDistricts())
        @if ($districts->isEmpty())
            <p class="rp-empty">لا توجد بيانات ضمن هذه الفترة.</p>
        @else
            <table class="rp-table">
                <thead><tr><th>الحي</th><th>عدد الطلبات</th><th>الإيرادات</th></tr></thead>
                <tbody>
                    @foreach ($districts as $row)
                        <tr>
                            <td>{{ $row['district'] }}</td>
                            <td>{{ $row['orders_count'] }}</td>
                            <td>{{ number_format($row['revenue'], 2) }} ر.س</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <script>
        document.addEventListener('livewire:init', () => {
            let chart = null;

            function renderChart(series) {
                const ctx = document.getElementById('sales-trend-canvas');
                if (!ctx) return;
                if (chart) chart.destroy();
                chart = new Chart(ctx, {
                    type: 'line',
                    data: {
                        labels: series.labels,
                        datasets: [
                            { label: 'الإيرادات (ر.س)', data: series.revenue, borderColor: '#16A34A', backgroundColor: 'rgba(22,163,74,.1)', fill: true, tension: .3, yAxisID: 'y' },
                            { label: 'عدد الطلبات', data: series.orders, borderColor: '#1B75BB', backgroundColor: 'rgba(27,117,187,.1)', fill: false, tension: .3, yAxisID: 'y1' },
                        ],
                    },
                    options: {
                        responsive: true,
                        scales: { y: { position: 'left' }, y1: { position: 'right', grid: { drawOnChartArea: false } } },
                    },
                });
            }

            renderChart(@json($this->getDailySeries()));

            Livewire.on('sales-data-updated', (event) => {
                const series = (event && event.series) ? event.series : (Array.isArray(event) ? event[0]?.series : null);
                if (series) renderChart(series);
            });
        });
    </script>
</x-filament-panels::page>
