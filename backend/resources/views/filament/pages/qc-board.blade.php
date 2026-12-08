<x-filament-panels::page>
    {{-- Same root cause as the picking/QC pages: Filament's compiled panel
         CSS only ships its own fi-* component classes, never raw Tailwind
         utilities — so every layout rule below is real CSS. --}}
    <style>
        .qcb-empty { color: #6b7280; }
        .qcb-list { display: flex; flex-direction: column; gap: .75rem; }
        .qcb-row { display: flex; align-items: center; justify-content: space-between; gap: .75rem; border-radius: .75rem; border: 1px solid #e5e7eb; padding: 1rem; }
        .qcb-title { font-weight: 700; color: #111; }
        .qcb-sub { font-size: .875rem; color: #6b7280; margin-top: .125rem; }
    </style>

    @php($orders = $this->getOrders())

    @if ($orders->isEmpty())
        <p class="qcb-empty">لا توجد طلبات بانتظار مراجعة الجودة حالياً.</p>
    @else
        <div class="qcb-list">
            @foreach ($orders as $order)
                <div class="qcb-row">
                    <div>
                        <div class="qcb-title">طلب #{{ $order->order_number }} — {{ $order->customer_name }}</div>
                        <div class="qcb-sub">
                            {{ $order->customer_phone }} ·
                            {{ $order->payment_method === 'cod' ? 'عند الاستلام' : 'مدفوع' }} ·
                            {{ $order->created_at->format('d/m/Y H:i') }}
                        </div>
                        @if ($order->qc_user_id === auth()->id())
                            <span class="fi-badge fi-color-info">قيد مراجعتك — استمر</span>
                        @endif
                    </div>
                    <x-filament::button wire:click="claim({{ $order->id }})" color="primary">
                        {{ $order->qc_user_id === auth()->id() ? 'استمرار المراجعة' : 'مراجعة' }}
                    </x-filament::button>
                </div>
            @endforeach
        </div>
    @endif
</x-filament-panels::page>
