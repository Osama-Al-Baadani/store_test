<x-filament-panels::page>
    {{-- Same root cause as the picking/QC pages: Filament's compiled panel
         CSS only ships its own fi-* component classes, never raw Tailwind
         utilities — so every layout rule below is real CSS. --}}
    <style>
        .db-filters { margin-bottom: 1rem; display: flex; flex-wrap: wrap; gap: .75rem; }
        .db-filter-group { width: 100%; max-width: 20rem; }
        .db-filter-label { margin-bottom: .25rem; display: block; font-size: .75rem; font-weight: 700; color: #6b7280; }
        .db-select { display: block; width: 100%; border-radius: .5rem; border: 1px solid #d1d5db; padding: .375rem .5rem; font-size: .875rem; }

        .db-empty { border-radius: .75rem; border: 1px dashed #d1d5db; padding: 2.5rem; text-align: center; color: #6b7280; }

        .db-table-wrap { overflow: hidden; border-radius: .75rem; border: 1px solid #e5e7eb; }
        .db-table { width: 100%; font-size: .875rem; border-collapse: collapse; }
        .db-table thead tr { border-bottom: 1px solid #e5e7eb; background: #f9fafb; }
        .db-table th { padding: .75rem; text-align: start; font-size: .75rem; font-weight: 700; color: #6b7280; }
        .db-table tbody tr { border-bottom: 1px solid #e5e7eb; }
        .db-table tbody tr:last-child { border-bottom: none; }
        .db-table td { padding: .75rem; vertical-align: middle; }
        .db-order-link { font-weight: 700; color: #16a34a; text-decoration: none; }
        .db-order-link:hover { text-decoration: underline; }
        .db-customer-name { font-weight: 600; color: #111; }
        .db-customer-phone { font-size: .75rem; color: #9ca3af; }
        .db-muted { color: #4b5563; }
        .db-dash { color: #9ca3af; }
        .db-photos { display: flex; align-items: center; gap: .375rem; }
        .db-photo-thumb { width: 36px; height: 36px; border-radius: .375rem; border: 1px solid #e5e7eb; object-fit: cover; }
        .db-details-link { font-size: .75rem; font-weight: 600; color: #6b7280; text-decoration: none; }
        .db-details-link:hover { color: #16a34a; }
    </style>

    @php($drivers = $this->getDrivers())
    @php($rows = $this->getReportRows())

    <div class="db-filters">
        <div class="db-filter-group">
            <label class="db-filter-label">المندوب</label>
            <select wire:model.live="driverFilter" class="fi-select-input db-select">
                <option value="">كل الموصلين</option>
                @foreach ($drivers as $id => $name)
                    <option value="{{ $id }}">{{ $name }}</option>
                @endforeach
            </select>
        </div>
        <div class="db-filter-group">
            <label class="db-filter-label">النتيجة</label>
            <select wire:model.live="resultFilter" class="fi-select-input db-select">
                <option value="">الكل</option>
                <option value="ongoing">قيد التوصيل</option>
                <option value="delivered">تم التسليم</option>
                <option value="failed">فشل التسليم</option>
            </select>
        </div>
    </div>

    @if ($rows->isEmpty())
        <div class="db-empty">لا توجد طلبات مطابقة.</div>
    @else
        <div class="db-table-wrap">
            <table class="db-table">
                <thead>
                    <tr>
                        <th>رقم الطلب</th>
                        <th>العميل</th>
                        <th>المندوب</th>
                        <th>استلم الطلب</th>
                        <th>انتهى</th>
                        <th>المدة</th>
                        <th>الصور</th>
                        <th>النتيجة</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        @php($viewUrl = \App\Filament\Resources\OrderResource::getUrl('view', ['record' => $row->order]))
                        <tr>
                            <td>
                                <a href="{{ $viewUrl }}" class="db-order-link">#{{ $row->order->order_number }}</a>
                            </td>
                            <td>
                                <div class="db-customer-name">{{ $row->order->customer_name }}</div>
                                <div class="db-customer-phone" dir="ltr">{{ $row->order->customer_phone }}</div>
                            </td>
                            <td>{{ $row->order->driver?->name ?? '—' }}</td>
                            <td class="db-muted">{{ $row->shipped_at?->format('d/m/Y H:i') ?? '—' }}</td>
                            <td class="db-muted">{{ $row->finished_at?->format('d/m/Y H:i') ?? '—' }}</td>
                            <td>
                                @if ($row->duration_minutes !== null)
                                    <span style="font-weight:600">{{ intdiv($row->duration_minutes, 60) }} س {{ $row->duration_minutes % 60 }} د</span>
                                @else
                                    <span class="db-dash">—</span>
                                @endif
                            </td>
                            <td>
                                <div class="db-photos">
                                    @if ($row->pickup_photo_url)
                                        <a href="{{ $row->pickup_photo_url }}" target="_blank" title="صورة الاستلام من الفرع">
                                            <img src="{{ $row->pickup_photo_url }}" class="db-photo-thumb" alt="استلام">
                                        </a>
                                    @endif
                                    @if ($row->delivery_photo_url)
                                        <a href="{{ $row->delivery_photo_url }}" target="_blank" title="صورة التسليم للعميل">
                                            <img src="{{ $row->delivery_photo_url }}" class="db-photo-thumb" alt="تسليم">
                                        </a>
                                    @endif
                                    @if (! $row->pickup_photo_url && ! $row->delivery_photo_url)
                                        <span class="db-dash" style="font-size:.75rem">—</span>
                                    @endif
                                </div>
                            </td>
                            <td>
                                @if ($row->finished_status === 'delivered')
                                    <span class="fi-badge fi-color-success">تم التسليم</span>
                                @elseif ($row->finished_status === 'delivery_failed')
                                    <span class="fi-badge fi-color-danger">فشل التسليم</span>
                                @else
                                    <span class="fi-badge fi-color-info">قيد التوصيل</span>
                                @endif
                            </td>
                            <td>
                                <a href="{{ $viewUrl }}" class="db-details-link">التفاصيل ↗</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-filament-panels::page>
