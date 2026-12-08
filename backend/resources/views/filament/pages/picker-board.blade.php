<x-filament-panels::page>
    {{-- Same root cause as the picking/QC pages: Filament's compiled panel
         CSS only ships its own fi-* component classes, never raw Tailwind
         utilities — so every layout rule below is real CSS. --}}
    <style>
        .pkb-empty { color: #6b7280; }
        .pkb-list { display: flex; flex-direction: column; gap: .75rem; }
        .pkb-row { display: flex; align-items: center; justify-content: space-between; gap: .75rem; border-radius: .75rem; border: 1px solid #e5e7eb; padding: 1rem; }
        .pkb-title { font-weight: 700; color: #111; }
        .pkb-sub { font-size: .875rem; color: #6b7280; margin-top: .125rem; }
    </style>

    @php($orders = $this->getOrders())

    @if ($orders->isEmpty())
        <p class="pkb-empty">لا توجد طلبات بانتظار التجهيز حالياً.</p>
    @else
        <div class="pkb-list">
            @foreach ($orders as $order)
                <div class="pkb-row">
                    <div>
                        <div class="pkb-title">طلب #{{ $order->order_number }} — {{ $order->customer_name }}</div>
                        <div class="pkb-sub">
                            {{ $order->customer_phone }} ·
                            {{ $order->payment_method === 'cod' ? 'عند الاستلام' : 'مدفوع' }} ·
                            {{ $order->created_at->format('d/m/Y H:i') }}
                        </div>
                        @if ($order->picker_user_id === auth()->id())
                            <span class="fi-badge fi-color-info">مجهَّز من قبلك — استمر</span>
                        @endif
                    </div>
                    <x-filament::button wire:click="claim({{ $order->id }})" color="primary">
                        {{ $order->picker_user_id === auth()->id() ? 'استمرار التجهيز' : 'تجهيز' }}
                    </x-filament::button>
                </div>
            @endforeach
        </div>
    @endif
</x-filament-panels::page>
