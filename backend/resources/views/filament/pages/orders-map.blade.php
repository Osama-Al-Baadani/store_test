<x-filament-panels::page>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>

    {{-- Same root cause as the picking/QC pages: Filament's compiled panel
         CSS only ships its own fi-* component classes, never raw Tailwind
         utilities — so every layout rule below is real CSS. --}}
    <style>
        .om-filters { margin-bottom: 1rem; display: flex; flex-wrap: wrap; gap: 1rem; }
        .om-filter-label { margin-bottom: .25rem; display: block; font-size: .75rem; font-weight: 700; color: #6b7280; }
        .om-input, .om-select { display: block; border-radius: .5rem; border: 1px solid #d1d5db; padding: .375rem .5rem; font-size: .875rem; }

        .om-legend { margin-bottom: .75rem; display: flex; flex-wrap: wrap; gap: 1rem; font-size: .75rem; color: #4b5563; }
        .om-legend-item { display: flex; align-items: center; gap: .375rem; }
        .om-legend-dot { width: .75rem; height: .75rem; border-radius: 999px; display: inline-block; }
    </style>

    <div class="om-filters">
        <div>
            <label class="om-filter-label">اليوم</label>
            <input type="date" wire:model.live="dateFilter" class="fi-input om-input" />
        </div>
        <div>
            <label class="om-filter-label">المندوب</label>
            <select wire:model.live="driverFilter" class="fi-select-input om-select">
                <option value="">الكل</option>
                @foreach ($this->getDrivers() as $id => $name)
                    <option value="{{ $id }}">{{ $name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="om-filter-label">الحالة</label>
            <select wire:model.live="statusFilter" class="fi-select-input om-select">
                <option value="">كل الحالات</option>
                @foreach ($this->getStatusOptions() as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
        </div>
    </div>

    <div class="om-legend">
        <span class="om-legend-item"><span class="om-legend-dot" style="background:#16A34A"></span> تم التسليم</span>
        <span class="om-legend-item"><span class="om-legend-dot" style="background:#EF4444"></span> فشل التسليم</span>
        <span class="om-legend-item"><span class="om-legend-dot" style="background:#1B75BB"></span> بالطريق</span>
        <span class="om-legend-item"><span class="om-legend-dot" style="background:#F59E0B"></span> قيد التجهيز</span>
        <span class="om-legend-item"><span class="om-legend-dot" style="background:#6B7280"></span> ملغي</span>
        <span class="om-legend-item"><span class="om-legend-dot" style="background:#9CA3AF"></span> بانتظار</span>
    </div>

    <div wire:ignore id="orders-map" style="height: 600px; border-radius: 1rem;"></div>

    <script>
        document.addEventListener('livewire:init', () => {
            const initialMarkers = @json($this->getMarkersData());

            const map = L.map('orders-map').setView([24.7136, 46.6753], 11);
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: '&copy; OpenStreetMap contributors',
            }).addTo(map);

            const markerLayer = L.layerGroup().addTo(map);

            function renderMarkers(markers) {
                markerLayer.clearLayers();
                const points = [];
                markers.forEach((m) => {
                    const marker = L.circleMarker([m.lat, m.lng], {
                        radius: 9,
                        color: '#fff',
                        weight: 2,
                        fillColor: m.color,
                        fillOpacity: 0.9,
                    });
                    marker.bindPopup(
                        '<div style="font-family: inherit; direction: rtl; text-align: right; min-width: 190px;">' +
                        '<div style="font-weight: bold;">طلب #' + m.order_number + ' — ' + m.customer_name + '</div>' +
                        '<div style="font-size: 12px; color: #666; margin-top: 4px;">' + (m.address ?? '') + '</div>' +
                        '<div style="margin-top: 6px; font-size: 13px;">الحالة: <b>' + m.status_label + '</b></div>' +
                        '<div style="font-size: 13px;">الدفع: ' + m.payment_label + ' — ' + m.total + ' ر.س</div>' +
                        (m.driver_name ? '<div style="font-size: 13px;">المندوب: ' + m.driver_name + '</div>' : '') +
                        '<div style="font-size: 11px; color: #999; margin-top: 4px;">' + (m.created_at ?? '') + '</div>' +
                        '</div>'
                    );
                    marker.addTo(markerLayer);
                    points.push([m.lat, m.lng]);
                });
                if (points.length > 0) {
                    map.fitBounds(points, { padding: [30, 30], maxZoom: 14 });
                }
            }

            renderMarkers(initialMarkers);

            Livewire.on('orders-map-updated', (event) => {
                const markers = (event && event.markers) ? event.markers : (Array.isArray(event) ? event[0]?.markers : []);
                renderMarkers(markers || []);
            });
        });
    </script>
</x-filament-panels::page>
