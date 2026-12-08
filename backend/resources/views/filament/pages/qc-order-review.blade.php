<x-filament-panels::page>
    {{-- Filament's compiled panel CSS only contains its own fi-* component
         classes (confirmed by inspecting the live bundle) — it never
         compiles raw Tailwind utility classes for custom app pages like
         this one, so every layout rule here is real CSS, not Tailwind. --}}
    <style>
        .qc-summary { margin-bottom: 1rem; border-radius: .75rem; border: 1px solid #e5e7eb; background: #f9fafb; padding: .75rem; }
        .qc-summary-row { display: flex; align-items: center; justify-content: space-between; }
        .qc-summary-sub { font-size: .875rem; color: #6b7280; }
        .qc-summary-total { font-size: .875rem; font-weight: 700; color: #111; }
        .qc-summary-note { margin-top: .5rem; font-size: .75rem; font-weight: 700; }
        .qc-summary-note.warn { color: #b45309; }
        .qc-summary-note.ok { color: #16a34a; }

        .qc-list { display: flex; flex-direction: column; gap: .5rem; }
        .qc-item { border-radius: .75rem; border: 1px solid #e5e7eb; padding: .75rem; }
        .qc-item.qc-active { background: #fff; box-shadow: 0 1px 3px rgba(0,0,0,.08); }
        .qc-item.qc-settled { opacity: .7; }
        .qc-item-row { display: flex; align-items: center; gap: .75rem; }
        .qc-thumb { width: 48px; height: 48px; flex-shrink: 0; border-radius: .5rem; border: 1px solid #e5e7eb; object-fit: cover; }
        .qc-thumb-empty { width: 48px; height: 48px; flex-shrink: 0; border-radius: .5rem; border: 1px dashed #d1d5db; display: flex; align-items: center; justify-content: center; font-size: 10px; color: #9ca3af; text-align: center; }
        .qc-item-main { min-width: 0; flex: 1; }
        .qc-item-name { font-weight: 600; color: #111; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .qc-item-sub { font-size: .75rem; color: #6b7280; }
        .qc-item-badge { flex-shrink: 0; display: flex; align-items: center; gap: .5rem; }

        .qc-actions { margin-top: .75rem; border-top: 1px solid #e5e7eb; padding-top: .75rem; display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; }
        .qc-actions-note { font-size: .75rem; color: #6b7280; }
        .qc-candidate-row { display: flex; align-items: center; justify-content: space-between; font-size: .875rem; }
        .qc-candidate-list { margin-top: .75rem; border-top: 1px solid #e5e7eb; padding-top: .75rem; display: flex; flex-direction: column; gap: .5rem; }
        .qc-qty-input { width: 64px; border-radius: .5rem; border: 1px solid #d1d5db; padding: .375rem .5rem; font-size: .875rem; text-align: center; }
        .qc-input { border-radius: .5rem; border: 1px solid #d1d5db; padding: .375rem .5rem; font-size: .875rem; }
        .qc-input-flex { flex: 1; min-width: 150px; }
        .qc-input-w32 { width: 8rem; }
        .qc-input-w24 { width: 6rem; }
        .qc-scanner-wrap { width: 100%; margin-top: .5rem; border-radius: .75rem; border: 1px solid #e5e7eb; padding: .75rem; }
        .qc-adhoc-label { width: 100%; margin-bottom: .5rem; font-size: .75rem; color: #6b7280; }

        .qc-footer { margin-top: 1.5rem; }

        .qc-fee-box { margin-bottom: 1rem; border-radius: .75rem; border: 1px solid #e5e7eb; padding: .75rem; display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; }
        .qc-fee-current { font-size: .875rem; color: #111; }
        .qc-fee-current b { color: #B45309; }
        .qc-addproduct-box { margin-bottom: 1rem; border-radius: .75rem; border: 1px solid #e5e7eb; padding: .75rem; display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; }
        .qc-addproduct-label { width: 100%; font-size: .75rem; color: #6b7280; }
        .qc-addproduct-row { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; width: 100%; }

        .qc-sub-history { margin-top: .5rem; display: flex; flex-direction: column; gap: .375rem; }
        .qc-sub-history-row { display: flex; align-items: center; justify-content: space-between; background: #F0F7FF; border: 1px solid #BFDBFE; border-radius: .5rem; padding: .375rem .625rem; font-size: .8125rem; }
    </style>

    @php
        $items = $this->getItems();
        $unresolved = $this->unresolvedCount();
        $canUndo = in_array($order->delivery_status, ['qc_review', 'awaiting_customer_approval'], true);
    @endphp

    <div class="qc-summary">
        <div class="qc-summary-row">
            <div class="qc-summary-sub">{{ $order->customer_name }} — {{ $order->customer_phone }}</div>
            <div class="qc-summary-total">الإجمالي الحالي: {{ number_format($order->total, 2) }} ر.س</div>
        </div>
        @if ($unresolved > 0)
            <div class="qc-summary-note warn">⚠️ {{ $unresolved }} بند لسا يحتاج قرار (بديل أو رد مبلغ) قبل إنهاء المراجعة</div>
        @else
            <div class="qc-summary-note ok">✅ كل البنود محسومة — جاهز لإنهاء المراجعة</div>
        @endif
    </div>

    {{-- رسوم يدوية إضافية — تُضاف للإجمالي مباشرة، منفصلة عن رسوم التوصيل/الدفع عند الاستلام. --}}
    <div class="qc-fee-box" x-data="{ label: '', amount: '' }">
        @if ($order->extra_fee > 0)
            <span class="qc-fee-current">رسوم مضافة حالياً: <b>{{ $order->extra_fee_label }}</b> — {{ number_format($order->extra_fee, 2) }} ر.س</span>
            <x-filament::button size="sm" color="danger" wire:click="removeManualFee" wire:confirm="تأكيد حذف الرسوم الإضافية من الإجمالي؟">
                حذف الرسوم
            </x-filament::button>
        @endif
        <input type="text" x-model="label" placeholder="اسم الرسوم (مثال: رسوم تغليف)" class="fi-input qc-input qc-input-flex">
        <input type="number" x-model.number="amount" placeholder="المبلغ" min="0" step="0.01" class="fi-input qc-input qc-input-w24">
        <x-filament::button size="sm" color="warning" x-on:click="$wire.addManualFee(label, amount); label = ''; amount = ''">
            إضافة رسوم
        </x-filament::button>
    </div>

    {{-- منتج جديد طلبه العميل بعد إنشاء الطلب (بالهاتف/واتساب) — يُضاف
         للطلب مباشرة ويُعلّم "تم" فوراً (الموظف هنا جاهز للتعبئة، بخلاف
         نفس الميزة بصفحة التجهيز اللي تحتاج بحث فعلي بالمخزون). يدعم أيضاً
         منتج مؤقت غير مسجّل بالكتالوج، نفس فكرة البديل المؤقت. --}}
    <div class="qc-addproduct-box" x-data="{ adhoc: false, barcode: '', qty: 1, name: '', adhocBarcode: '', price: '' }">
        <div class="qc-addproduct-label">➕ إضافة منتج للطلب (طلبه العميل بعد تأكيد الطلب الأصلي — بالهاتف/واتساب)</div>
        <div x-show="! adhoc" class="qc-addproduct-row">
            <input type="text" x-model="barcode" placeholder="باركود المنتج" class="fi-input qc-input qc-input-flex">
            <input type="number" x-model.number="qty" min="1" value="1" class="fi-input qc-qty-input">
            <x-filament::button size="sm" color="primary" x-on:click="$wire.addNewProductToOrder(barcode, qty); barcode = ''; qty = 1">
                إضافة للطلب
            </x-filament::button>
            <x-filament::button size="sm" color="gray" x-on:click="adhoc = true">منتج مؤقت</x-filament::button>
        </div>
        <div x-show="adhoc" x-cloak class="qc-addproduct-row">
            <input type="text" x-model="name" placeholder="اسم المنتج" class="fi-input qc-input qc-input-flex">
            <input type="text" x-model="adhocBarcode" placeholder="باركود (اختياري)" class="fi-input qc-input qc-input-w32">
            <input type="number" x-model.number="price" placeholder="السعر" min="0" step="0.01" class="fi-input qc-input qc-input-w24">
            <input type="number" x-model.number="qty" min="1" value="1" class="fi-input qc-qty-input">
            <x-filament::button size="sm" color="primary"
                x-on:click="$wire.addAdhocProductToOrder(name, adhocBarcode, price, qty); name = ''; adhocBarcode = ''; price = ''; qty = 1">
                إضافة منتج مؤقت
            </x-filament::button>
            <x-filament::button size="sm" color="gray" x-on:click="adhoc = false">إلغاء</x-filament::button>
        </div>
    </div>

    <div class="qc-list">
        @foreach ($items as $item)
            @php
                $needsResolution = in_array($item->status, ['missing', 'partial_review'], true)
                    || ($item->status === 'substituted' && $item->customer_approval_status === 'rejected');
                // How much is STILL uncovered by any substitute already
                // confirmed for this item — the real ceiling for a new
                // substitute proposal or a refund, not the original
                // picking-stage shortfall (which never shrinks on its own).
                $remaining = $item->remainingShortfallQty();
                $isResolved = $item->status === 'refunded'
                    || ($item->status === 'substituted' && $item->customer_approval_status === 'approved');
            @endphp
            <div class="qc-item {{ $needsResolution ? 'qc-active' : 'qc-settled' }}">
                <div class="qc-item-row">
                    @if ($item->display_image)
                        <img src="{{ $item->display_image }}" class="qc-thumb" alt="">
                    @else
                        <div class="qc-thumb-empty">بدون صورة</div>
                    @endif

                    <div class="qc-item-main">
                        <div class="qc-item-name">{{ $item->display_name }}</div>
                        <div class="qc-item-sub">الكمية: {{ $item->picked_qty }}/{{ $item->ordered_qty }} — {{ number_format($item->display_price, 2) }} ر.س — باركود: {{ $item->display_barcode }}</div>
                    </div>

                    <div class="qc-item-badge">
                        @if ($item->status === 'picked')
                            <span class="fi-badge fi-color-success">✅ مكتمل</span>
                        @elseif ($item->status === 'refunded')
                            <span class="fi-badge fi-color-gray">🔄 تم رد {{ number_format($item->refunded_amount, 2) }} ر.س</span>
                        @elseif ($item->status === 'substituted' && $item->customer_approval_status === 'pending')
                            <span class="fi-badge fi-color-warning">📲 بانتظار تأكيد البديل</span>
                        @elseif ($item->status === 'substituted' && $item->customer_approval_status === 'rejected')
                            <span class="fi-badge fi-color-danger">❌ رفض البديل</span>
                        @elseif ($item->status === 'substituted' && $item->customer_approval_status === 'approved')
                            <span class="fi-badge fi-color-success">
                                ✅ {{ $item->approved_by === 'staff' ? 'أكّد الموظف البديل' : 'وافق العميل على البديل (واتساب)' }}
                            </span>
                        @elseif ($item->status === 'missing')
                            <span class="fi-badge fi-color-danger">⚠️ غير موجود</span>
                        @elseif ($item->status === 'partial_review')
                            <span class="fi-badge fi-color-warning">⏳ لسا ناقص {{ $remaining }} من {{ $item->ordered_qty }}</span>
                        @elseif ($item->status === 'partial')
                            <span class="fi-badge fi-color-warning">⚠️ جزئي ({{ $item->picked_qty }}/{{ $item->ordered_qty }}) — تم رد الباقي</span>
                        @endif
                    </div>
                </div>

                {{-- بدائل مؤكدة سابقاً لهذا البند — قد يكون أكثر من بديل
                     واحد (مثلاً ثلاثة منتجات مختلفة تغطي الناقص مجتمعة). --}}
                @if ($item->substitutes->isNotEmpty())
                    <div class="qc-sub-history">
                        @foreach ($item->substitutes as $sub)
                            <div class="qc-sub-history-row">
                                <span>🔁 {{ $sub->substituteProduct?->name ?? $sub->substitute_name }}{{ $sub->isAdhoc() ? ' (مؤقت)' : '' }} × {{ $sub->substitute_qty }}</span>
                                <span>{{ number_format((float) $sub->substitute_price, 2) }} ر.س</span>
                            </div>
                        @endforeach
                    </div>
                @endif

                @if ($needsResolution)
                    <div class="qc-actions">
                        @if ($item->substitutes->isEmpty())
                            <x-filament::button size="sm" color="success" wire:click="markAsAvailable({{ $item->id }})"
                                wire:confirm="تأكيد أن هذا المنتج متوفر فعلاً وتم تعليمه (غير متوفر) بالغلط؟">
                                ✅ موجود فعلاً
                            </x-filament::button>
                        @endif
                        <x-filament::button size="sm" color="gray" wire:click="findCandidates({{ $item->id }})">بحث عن بديل</x-filament::button>
                        <x-filament::button size="sm" color="gray" wire:click="toggleAdhocForm({{ $item->id }})">منتج مؤقت</x-filament::button>
                        <x-filament::button size="sm" color="danger" wire:click="refundMissingItem({{ $item->id }})"
                            wire:confirm="تأكيد رد قيمة الناقص ({{ $remaining }} وحدة) من قيمة الطلب؟">
                            لا يوجد بديل — رد قيمة الناقص
                        </x-filament::button>
                    </div>
                @endif

                {{-- تصحيح قرار سابق تم بالغلط (رد مبلغ أو تأكيد بديل) — يرجّع
                     المبلغ ويفتح البند من جديد للمراجعة. معطّل بعد ما يتجاوز
                     الطلب مرحلة المراجعة. --}}
                @if ($isResolved && $canUndo)
                    <div class="qc-actions">
                        <x-filament::button size="sm" color="gray" wire:click="undoResolution({{ $item->id }})"
                            wire:confirm="تراجع عن هذا القرار وفتح البند للمراجعة من جديد؟">
                            تعديل — تراجع عن هذا القرار
                        </x-filament::button>
                    </div>
                @endif

                @if ($item->status === 'substituted' && $item->customer_approval_status === 'pending')
                    <div class="qc-actions">
                        <span class="qc-actions-note">
                            رسالة الواتساب للعميل لسا مش مفعّلة (قالب Meta بانتظار الاعتماد) — تأكيد الموظف هو الطريق الفعلي حالياً.
                        </span>
                        <x-filament::button size="sm" color="success" wire:click="confirmSubstituteByStaff({{ $item->id }})">
                            تأكيد من الموظف
                        </x-filament::button>
                    </div>
                @endif

                @if ($needsResolution && ! empty($candidatesByItem[$item->id] ?? null))
                    <div class="qc-candidate-list">
                        @foreach ($candidatesByItem[$item->id] as $candidate)
                            <div class="qc-candidate-row" x-data="{ qty: {{ $remaining }} }">
                                <span>{{ $candidate['name'] }} — {{ number_format($candidate['price'], 2) }} ر.س</span>
                                <div class="qc-item-badge">
                                    @if ($remaining > 1)
                                        <span class="qc-actions-note">الكمية المتوفرة من البديل:</span>
                                        <input type="number" x-model.number="qty" min="1" max="{{ $remaining }}" class="fi-input qc-qty-input">
                                    @endif
                                    <x-filament::button size="sm" color="primary"
                                        x-on:click="$wire.proposeSubstitute({{ $item->id }}, {{ $candidate['id'] }}, qty)">
                                        اختر كبديل
                                    </x-filament::button>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif

                {{-- Staff already has the physical replacement in hand — scan or
                     type its barcode to use it directly, skipping the suggestion
                     list above entirely. Same shared scanner partial PickOrderItems
                     uses; scanningForItemId routes a decoded code to this item. --}}
                @if ($needsResolution)
                    <div class="qc-actions" x-data="{ scanning: false, barcode: '', qty: {{ $remaining }} }">
                        <span class="qc-actions-note">أو امسح/اكتب باركود البديل اللي بيدك مباشرة:</span>
                        <input type="text" x-model="barcode" placeholder="باركود البديل" class="fi-input qc-input qc-input-flex">
                        @if ($remaining > 1)
                            <span class="qc-actions-note">الكمية:</span>
                            <input type="number" x-model.number="qty" min="1" max="{{ $remaining }}" class="fi-input qc-qty-input">
                        @endif
                        <x-filament::button size="sm" color="primary"
                            x-on:click="$wire.scanSubstitute({{ $item->id }}, barcode, qty); barcode = ''">
                            استخدام كبديل
                        </x-filament::button>
                        <x-filament::button size="sm" color="gray" icon="heroicon-o-camera"
                            x-on:click="scanning = ! scanning; $wire.scanningForItemId = {{ $item->id }}">
                            مسح بالكاميرا
                        </x-filament::button>
                        <template x-if="scanning">
                            <div class="qc-scanner-wrap">
                                @include('filament.barcode-scanner-modal')
                            </div>
                        </template>
                    </div>
                @endif

                {{-- البديل مؤقت فقط لهذا الطلب — ما يصير له أي أثر بكتالوج
                     المنتجات، للحالة اللي الموظف يلقى بديل فعلي بالفرع بس
                     غير مسجّل بالموقع إطلاقاً. --}}
                @if ($needsResolution && ($adhocFormOpenFor[$item->id] ?? false))
                    <div class="qc-actions" x-data="{ name: '', barcode: '', price: '', qty: {{ $remaining }} }">
                        <div class="qc-adhoc-label">إضافة منتج مؤقت (موجود بالفرع بس غير مسجّل بالموقع) — لهذا الطلب فقط</div>
                        <input type="text" x-model="name" placeholder="اسم المنتج" class="fi-input qc-input qc-input-flex">
                        <input type="text" x-model="barcode" placeholder="باركود (اختياري)" class="fi-input qc-input qc-input-w32">
                        <input type="number" x-model.number="price" placeholder="السعر" min="0" step="0.01" class="fi-input qc-input qc-input-w24">
                        @if ($remaining > 1)
                            <span class="qc-actions-note">الكمية:</span>
                            <input type="number" x-model.number="qty" min="1" max="{{ $remaining }}" class="fi-input qc-qty-input">
                        @endif
                        <x-filament::button size="sm" color="primary"
                            x-on:click="$wire.proposeAdhocSubstitute({{ $item->id }}, name, barcode, price, qty)">
                            استخدام كبديل مؤقت
                        </x-filament::button>
                    </div>
                @endif
            </div>
        @endforeach
    </div>

    <div class="qc-footer">
        <x-filament::button wire:click="finishQc" size="lg" color="success">
            إنهاء المراجعة — جاهز للتوصيل
        </x-filament::button>
    </div>
</x-filament-panels::page>
