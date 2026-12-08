<x-filament-panels::page>
    {{-- Filament's compiled panel CSS only contains its own fi-* component
         classes (confirmed by inspecting the live bundle) — it never
         compiles raw Tailwind utility classes for custom app pages like
         this one, so every layout rule here is real CSS, not Tailwind. --}}
    <style>
        .pf-summary { margin-bottom: 1rem; border-radius: .75rem; border: 1px solid #e5e7eb; background: #f9fafb; padding: .75rem; }
        .pf-summary-row { display: flex; align-items: center; justify-content: space-between; margin-bottom: .5rem; }
        .pf-summary-sub { font-size: .875rem; color: #6b7280; }
        .pf-summary-count { font-size: .875rem; font-weight: 700; color: #111; }
        .pf-progress-track { height: .5rem; width: 100%; overflow: hidden; border-radius: 999px; background: #e5e7eb; }
        .pf-progress-fill { height: .5rem; border-radius: 999px; background: #22c55e; }

        .pf-scan-row { margin-bottom: 1rem; display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; }
        .pf-input { flex: 1; min-width: 200px; border-radius: .5rem; border: 1px solid #d1d5db; padding: .375rem .5rem; font-size: .875rem; }
        .pf-scanner-wrap { width: 100%; border-radius: .75rem; border: 1px solid #e5e7eb; padding: 1rem; }

        .pf-list { display: flex; flex-direction: column; gap: .5rem; }
        .pf-item { border-radius: .75rem; border: 1px solid #e5e7eb; padding: .75rem; background: #fff; }
        .pf-item.pf-done { opacity: .6; }
        .pf-item.pf-pending { box-shadow: 0 1px 3px rgba(0,0,0,.08); }
        .pf-item-row { display: flex; align-items: center; gap: .75rem; }
        .pf-thumb { width: 48px; height: 48px; flex-shrink: 0; border-radius: .5rem; border: 1px solid #e5e7eb; object-fit: cover; }
        .pf-thumb-empty { width: 48px; height: 48px; flex-shrink: 0; border-radius: .5rem; border: 1px dashed #d1d5db; display: flex; align-items: center; justify-content: center; font-size: 10px; color: #9ca3af; text-align: center; }
        .pf-item-main { min-width: 0; flex: 1; }
        .pf-item-name { font-weight: 600; color: #111; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .pf-item-sub { font-size: .75rem; color: #6b7280; }
        .pf-item-badge { flex-shrink: 0; }

        .pf-actions { margin-top: .75rem; border-top: 1px solid #e5e7eb; padding-top: .75rem; display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; }
        .pf-actions-note { font-size: .75rem; color: #6b7280; }

        .pf-footer { margin-top: 1.5rem; }

        .pf-addproduct-box { margin-bottom: 1rem; border-radius: .75rem; border: 1px solid #e5e7eb; padding: .75rem; display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; }
        .pf-addproduct-label { width: 100%; font-size: .75rem; color: #6b7280; }
        .pf-addproduct-row { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; width: 100%; }
        .pf-qty-input { width: 64px; border-radius: .5rem; border: 1px solid #d1d5db; padding: .375rem .5rem; font-size: .875rem; text-align: center; }
        .pf-price-input { width: 84px; }
    </style>

    @php
        $items = $this->getItems();
        $total = $items->count();
        $resolved = $this->resolvedCount();
    @endphp

    <div class="pf-summary">
        <div class="pf-summary-row">
            <div class="pf-summary-sub">{{ $order->customer_name }} — {{ $order->customer_phone }}</div>
            <div class="pf-summary-count">{{ $resolved }} / {{ $total }} بند</div>
        </div>
        <div class="pf-progress-track">
            <div class="pf-progress-fill" style="width: {{ $total > 0 ? round($resolved / $total * 100) : 0 }}%"></div>
        </div>
    </div>

    <div class="pf-scan-row" x-data="{ scanning: false, barcode: '' }">
        <input
            type="text"
            x-model="barcode"
            x-on:keydown.enter.prevent="$wire.searchByBarcode(barcode); barcode = ''"
            placeholder="ابحث بالباركود (كتابة أو جهاز خارجي)"
            class="fi-input pf-input"
        >
        <x-filament::button color="primary" x-on:click="$wire.searchByBarcode(barcode); barcode = ''">
            بحث
        </x-filament::button>
        <x-filament::button icon="heroicon-o-camera" color="gray" x-on:click="scanning = ! scanning">
            مسح الباركود
        </x-filament::button>

        {{-- x-if (not x-show) so the camera only initializes once the staff member
             actually asks to scan, not on every page load. --}}
        <template x-if="scanning">
            <div class="pf-scanner-wrap">
                @include('filament.barcode-scanner-modal')
            </div>
        </template>
    </div>

    {{-- منتج جديد طلبه العميل بعد إنشاء الطلب (بالهاتف/واتساب) — يُضاف
         للطلب بحالة "لم يُجهّز" عادية، يحتاج بحث فعلي زي أي بند ثاني
         بالصفحة (بخلاف نفس الميزة بصفحة مراجعة الجودة اللي تُعلّمه "تم"
         فوراً، لأن تلك المرحلة تفترض الموظف جاهز للتعبئة مباشرة). يدعم
         أيضاً منتج مؤقت غير مسجّل بالكتالوج، نفس فكرة البديل المؤقت. --}}
    <div class="pf-addproduct-box" x-data="{ adhoc: false, barcode: '', qty: 1, name: '', adhocBarcode: '', price: '' }">
        <div class="pf-addproduct-label">➕ إضافة منتج للطلب (طلبه العميل بعد تأكيد الطلب الأصلي — بالهاتف/واتساب)</div>
        <div x-show="! adhoc" class="pf-addproduct-row">
            <input type="text" x-model="barcode" placeholder="باركود المنتج" class="fi-input pf-input">
            <input type="number" x-model.number="qty" min="1" value="1" class="fi-input pf-qty-input">
            <x-filament::button size="sm" color="primary" x-on:click="$wire.addNewProductToOrder(barcode, qty); barcode = ''; qty = 1">
                إضافة للطلب
            </x-filament::button>
            <x-filament::button size="sm" color="gray" x-on:click="adhoc = true">منتج مؤقت</x-filament::button>
        </div>
        <div x-show="adhoc" x-cloak class="pf-addproduct-row">
            <input type="text" x-model="name" placeholder="اسم المنتج" class="fi-input pf-input">
            <input type="text" x-model="adhocBarcode" placeholder="باركود (اختياري)" class="fi-input pf-input">
            <input type="number" x-model.number="price" placeholder="السعر" min="0" step="0.01" class="fi-input pf-qty-input pf-price-input">
            <input type="number" x-model.number="qty" min="1" value="1" class="fi-input pf-qty-input">
            <x-filament::button size="sm" color="primary"
                x-on:click="$wire.addAdhocProductToOrder(name, adhocBarcode, price, qty); name = ''; adhocBarcode = ''; price = ''; qty = 1">
                إضافة منتج مؤقت
            </x-filament::button>
            <x-filament::button size="sm" color="gray" x-on:click="adhoc = false">إلغاء</x-filament::button>
        </div>
    </div>

    <div class="pf-list">
        @foreach ($items as $item)
            @php $done = in_array($item->status, ['picked', 'missing', 'substituted', 'partial', 'partial_review'], true); @endphp
            <div class="pf-item {{ $done ? 'pf-done' : 'pf-pending' }}" x-data="{ confirming: false, altBarcode: '' }">
                <div class="pf-item-row">
                    @if ($item->display_image)
                        <img src="{{ $item->display_image }}" class="pf-thumb" alt="">
                    @else
                        <div class="pf-thumb-empty">بدون صورة</div>
                    @endif

                    <div class="pf-item-main">
                        <div class="pf-item-name">{{ $item->display_name }}</div>
                        <div class="pf-item-sub">SKU: {{ $item->display_sku }} — الكمية: {{ $item->picked_qty }}/{{ $item->ordered_qty }}</div>
                    </div>

                    <div class="pf-item-badge">
                        @if ($item->status === 'picked')
                            <span class="fi-badge fi-color-success">✅ تم</span>
                        @elseif ($item->status === 'missing')
                            <span class="fi-badge fi-color-danger">⚠️ غير موجود</span>
                        @elseif ($item->status === 'substituted')
                            <span class="fi-badge fi-color-warning">🔁 بديل مطلوب</span>
                        @elseif ($item->status === 'partial')
                            <span class="fi-badge fi-color-warning">⚠️ {{ $item->picked_qty }}/{{ $item->ordered_qty }}</span>
                        @elseif ($item->status === 'partial_review')
                            <span class="fi-badge fi-color-warning">⏳ {{ $item->picked_qty }}/{{ $item->ordered_qty }}</span>
                        @else
                            <span class="fi-badge fi-color-gray">⏳ لم يُجهّز</span>
                        @endif
                    </div>
                </div>

                {{-- Primary actions only for a line still pending — once resolved,
                     the row above just shows the outcome, no buttons cluttering it. --}}
                @if (! $done)
                    <div class="pf-actions">
                        <x-filament::button size="sm" color="gray" x-on:click="confirming = ! confirming">تأكيد يدوي</x-filament::button>
                        @if ($item->picked_qty > 0 && $item->picked_qty < $item->ordered_qty)
                            <x-filament::button size="sm" color="warning" wire:click="finalizePartialPick({{ $item->id }})"
                                wire:confirm="تأكيد إن {{ $item->picked_qty }} من {{ $item->ordered_qty }} بس المتوفر، ورد باقي المبلغ؟">
                                هذا كل الموجود — رد الباقي ({{ $item->picked_qty }}/{{ $item->ordered_qty }})
                            </x-filament::button>
                            <x-filament::button size="sm" color="gray" wire:click="finalizePartialPickForQc({{ $item->id }})"
                                wire:confirm="تثبيت {{ $item->picked_qty }} الآن، وتحويل الباقي ({{ $item->ordered_qty - $item->picked_qty }}) لمراجعة الجودة لمحاولة إيجاد بديل بدل الرد المباشر؟">
                                جزئي — جرّب بديل بمراجعة الجودة
                            </x-filament::button>
                        @endif
                        <x-filament::button size="sm" color="danger" wire:click="markMissing({{ $item->id }})">لم أجده</x-filament::button>
                    </div>
                @elseif ($item->status === 'missing')
                    <div class="pf-actions">
                        <x-filament::button size="sm" color="gray" wire:click="markFound({{ $item->id }})">تراجع</x-filament::button>
                    </div>
                @endif

                {{-- Manual confirm — for when the physical item genuinely won't scan
                     (e.g. a real second barcode the panel never registered), not as
                     the default path. Entering a code here registers it as an
                     alternate barcode on this product for next time. --}}
                <div x-show="confirming" x-cloak class="pf-actions">
                    <span class="pf-actions-note">تأكيد إن هذا المنتج موجود فعلياً بالطلب بدون مسح الباركود</span>
                    <input
                        type="text"
                        x-model="altBarcode"
                        placeholder="باركود مختلف لقيته على القطعة؟ (اختياري)"
                        class="fi-input pf-input"
                    >
                    <x-filament::button
                        size="sm"
                        color="success"
                        x-on:click="$wire.confirmItemManually({{ $item->id }}, altBarcode); confirming = false; altBarcode = ''"
                    >
                        تأكيد
                    </x-filament::button>
                </div>
            </div>
        @endforeach
    </div>

    <div class="pf-footer">
        <x-filament::button wire:click="finishPicking" size="lg" color="success">
            إنهاء التجهيز وإرسال للمراجعة
        </x-filament::button>
    </div>
</x-filament-panels::page>
