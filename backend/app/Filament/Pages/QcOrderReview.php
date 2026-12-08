<?php

namespace App\Filament\Pages;

use App\Exceptions\InsufficientStockException;
use App\Filament\Resources\OrderResource;
use App\Models\Order;
use App\Models\OrderFulfillmentItem;
use App\Models\Product;
use App\Services\SubstituteFinder;
use App\Services\WhatsAppService;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Str;

class QcOrderReview extends Page
{
    protected static \BackedEnum|string|null $navigationIcon = null;
    protected static bool $shouldRegisterNavigation = false;
    protected string $view = 'filament.pages.qc-order-review';

    public Order $order;

    /** @var array<int, array{id:int, name:string, price:float}> keyed by fulfillment item id while a QC staffer browses candidates */
    public array $candidatesByItem = [];

    /** Which fulfillment item the barcode-scanner modal's next decode should apply to — only one scanner can be open at a time. */
    public ?int $scanningForItemId = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('View:QcBoard') ?? false;
    }

    public static function getSlug(?\Filament\Panel $panel = null): string
    {
        return 'qc-order-review/{record}';
    }

    // Same uninitialized-property hazard as PickOrderItems::getTitle() — see
    // its comment.
    public function getTitle(): string
    {
        return isset($this->order) ? "مراجعة جودة طلب #{$this->order->order_number}" : 'مراجعة جودة طلب';
    }

    public function mount(int $record): void
    {
        $this->order = Order::findOrFail($record);
    }

    public function getItems()
    {
        return $this->order->fulfillmentItems()->with('substitutes.substituteProduct')->get()->map(function (OrderFulfillmentItem $item) {
            $snapshot = $item->sourceItem();
            $item->setAttribute('display_name', $snapshot['name'] ?? $item->product?->name ?? '—');
            $item->setAttribute('display_image', $item->product?->main_image_url ?? ($snapshot['image'] ?? null));
            // Barcode (not sku) is what QC actually scans against physically —
            // falls back to sku, then whatever the order snapshot itself
            // carries (an ad-hoc/WhatsApp-entered line has no linked product).
            $item->setAttribute('display_barcode', $item->product?->barcode ?: ($item->product?->sku ?: ($snapshot['sku'] ?? '—')));
            // The price the customer was actually charged for this line, not
            // the product's live current price (which may have changed since).
            $item->setAttribute('display_price', (float) ($snapshot['price'] ?? $item->product?->regular_price ?? 0));
            return $item;
        });
    }

    /** For the progress bar at the top — how many lines still need a decision. */
    public function unresolvedCount(): int
    {
        // Grouped in one where() so the relation's own order_id constraint
        // ANDs with the whole OR below, instead of leaking past it and
        // counting substituted/pending|rejected rows from OTHER orders too.
        return $this->order->fulfillmentItems()
            ->where(function ($q) {
                $q->whereIn('status', ['missing', 'partial_review'])
                    ->orWhere(function ($q2) {
                        $q2->where('status', 'substituted')->whereIn('customer_approval_status', ['pending', 'rejected']);
                    });
            })
            ->count();
    }

    public function findCandidates(int $itemId): void
    {
        $item = $this->order->fulfillmentItems()->whereKey($itemId)->first();
        if (! $item || ! $item->product) {
            Notification::make()->title('لا يمكن اقتراح بديل لهذا المنتج')->warning()->send();
            return;
        }

        $this->candidatesByItem[$itemId] = (new SubstituteFinder())->suggest($item->product, $this->order)
            ->take(5)
            ->map(fn (Product $p) => ['id' => $p->id, 'name' => $p->name, 'price' => $p->sale_price && $p->sale_price < $p->regular_price ? $p->sale_price : $p->regular_price])
            ->values()
            ->all();

        if (empty($this->candidatesByItem[$itemId])) {
            Notification::make()->title('ما لقيت بديل مناسب بنفس التصنيف والسعر القريب')->warning()->send();
        }
    }

    /**
     * Guards proposeSubstitute()/proposeAdhocSubstitute() against being
     * called on a line that isn't actually short anything — the UI only
     * ever shows these actions for missing/partial_review/rejected items,
     * but the methods are public Livewire actions and shouldn't trust that
     * blindly. Without this, a 0-shortfall line (already fully picked)
     * could get flagged 'substituted' with nothing really being replaced,
     * which would then block finishQc on a pointless pending approval.
     */
    private function eligibleForSubstitute(OrderFulfillmentItem $item, int $shortfall): bool
    {
        if ($shortfall <= 0) {
            return false;
        }

        return in_array($item->status, ['missing', 'partial_review'], true)
            || ($item->status === 'substituted' && $item->customer_approval_status === 'rejected');
    }

    /** Hides the ad-hoc "منتج مؤقت" entry form until staff asks for it, per item. */
    public array $adhocFormOpenFor = [];

    public function toggleAdhocForm(int $itemId): void
    {
        $this->adhocFormOpenFor[$itemId] = ! ($this->adhocFormOpenFor[$itemId] ?? false);
    }

    /** Called from the barcode scanner modal's JS once a code is decoded —
     * same method name PickOrderItems.php already uses, so the shared
     * modal partial needs no changes to work here too. Routes to whichever
     * item's scanner was opened (scanningForItemId), since (unlike the
     * picker) a scanned code here isn't the ordered item itself — it's a
     * replacement for one specific item the staffer is choosing. */
    public function searchByBarcode(string $code): void
    {
        if (! $this->scanningForItemId) {
            return;
        }

        $this->scanSubstitute($this->scanningForItemId, $code);
        $this->scanningForItemId = null;
    }

    /** Staff already has the physical replacement in hand and knows exactly
     * what it is — scan/type its barcode to use it directly as the
     * substitute, skipping the algorithmic suggestion list entirely. $qty
     * null means "covers the whole shortfall" (staff has enough of it). */
    public function scanSubstitute(int $itemId, string $code, ?int $qty = null): void
    {
        $code = trim($code);
        if ($code === '') {
            Notification::make()->title('اكتب أو امسح باركود البديل أولاً')->warning()->send();
            return;
        }

        $item = $this->order->fulfillmentItems()->whereKey($itemId)->first();
        if (! $item) {
            return;
        }

        $product = Product::findByAnyCode($code);
        if (! $product) {
            Notification::make()->title("لا يوجد منتج بهذا الباركود: {$code}")->warning()->send();
            return;
        }

        if ($item->product_id === $product->id) {
            Notification::make()->title('هذا نفس المنتج الأصلي — اختر بديل مختلف')->warning()->send();
            return;
        }

        $this->proposeSubstitute($itemId, $product->id, $qty);
    }

    /**
     * $qty is how many units the substitute covers — may be less than the
     * item's shortfall (substitute itself has limited stock); whatever's
     * left over is auto-refunded once the substitute is approved (see
     * OrderFulfillmentItem::applyApprovedSubstituteToOrder()). Null covers
     * the full shortfall, same as the original all-or-nothing behavior.
     */
    public function proposeSubstitute(int $itemId, int $substituteProductId, ?int $qty = null): void
    {
        $item = $this->order->fulfillmentItems()->whereKey($itemId)->firstOrFail();
        $shortfall = $item->remainingShortfallQty();
        if (! $this->eligibleForSubstitute($item, $shortfall)) {
            Notification::make()->title('لا يوجد نقص بهذا البند لإضافة بديل له')->warning()->send();
            return;
        }

        $sub = Product::findOrFail($substituteProductId);
        $effectivePrice = $sub->sale_price && $sub->sale_price < $sub->regular_price ? $sub->sale_price : $sub->regular_price;
        $qty = $qty !== null ? max(1, min($qty, $shortfall)) : $shortfall;

        $item->update([
            'substitute_product_id' => $sub->id,
            'substitute_name' => null,
            'substitute_barcode' => null,
            'substitute_price' => $effectivePrice,
            'substitute_qty' => $qty,
            'status' => 'substituted',
            'customer_approval_status' => 'pending',
            'approval_token' => Str::random(40),
        ]);

        unset($this->candidatesByItem[$itemId]);

        OrderResource::applyStatusChange($this->order, 'awaiting_customer_approval');

        app(WhatsAppService::class)->sendSubstituteApproval(
            $this->order->customer_phone,
            $item->sourceItem()['name'] ?? $item->product?->name ?? 'منتج',
            $sub->name . ($qty < $shortfall ? " ({$qty} من {$shortfall})" : ''),
            route('substitute-approval.show', $item->approval_token),
        );

        Notification::make()->title('تم إرسال طلب الموافقة للعميل عبر واتساب')->success()->send();
    }

    /**
     * For when the real replacement in hand isn't a catalog product at all
     * — recorded only on this order's fulfillment row, never written to
     * the products table. Same shortfall/partial-coverage rules as a real
     * catalog substitute.
     */
    public function proposeAdhocSubstitute(int $itemId, string $name, ?string $barcode, float $price, int $qty): void
    {
        $name = trim($name);
        $item = $this->order->fulfillmentItems()->whereKey($itemId)->first();

        if (! $item) {
            return;
        }
        $shortfall = $item->remainingShortfallQty();
        if (! $this->eligibleForSubstitute($item, $shortfall)) {
            Notification::make()->title('لا يوجد نقص بهذا البند لإضافة بديل له')->warning()->send();
            return;
        }
        if ($name === '') {
            Notification::make()->title('اكتب اسم المنتج المؤقت')->warning()->send();
            return;
        }
        if ($price < 0) {
            Notification::make()->title('السعر غير صحيح')->warning()->send();
            return;
        }

        $qty = max(1, min($qty, $shortfall));

        $item->update([
            'substitute_product_id' => null,
            'substitute_name' => $name,
            'substitute_barcode' => $barcode ? trim($barcode) : null,
            'substitute_price' => $price,
            'substitute_qty' => $qty,
            'status' => 'substituted',
            'customer_approval_status' => 'pending',
            'approval_token' => Str::random(40),
        ]);

        unset($this->candidatesByItem[$itemId]);
        $this->adhocFormOpenFor[$itemId] = false;

        OrderResource::applyStatusChange($this->order, 'awaiting_customer_approval');

        app(WhatsAppService::class)->sendSubstituteApproval(
            $this->order->customer_phone,
            $item->sourceItem()['name'] ?? $item->product?->name ?? 'منتج',
            $name . ($qty < $shortfall ? " ({$qty} من {$shortfall})" : ''),
            route('substitute-approval.show', $item->approval_token),
        );

        Notification::make()->title('تم إرسال طلب الموافقة للعميل عبر واتساب')->success()->send();
    }

    /**
     * Stands in for the customer's WhatsApp approval, right now the only
     * real way to unblock this — the Meta template isn't approved yet, so
     * sendSubstituteApproval() above just logs instead of actually
     * reaching the customer. Tagged approved_by=staff so it's clearly
     * distinguishable later from a real customer approval.
     */
    public function confirmSubstituteByStaff(int $itemId): void
    {
        $item = $this->order->fulfillmentItems()->whereKey($itemId)->first();
        if (! $item || $item->customer_approval_status !== 'pending') {
            Notification::make()->title('لا يوجد بديل بانتظار تأكيد لهذا البند')->warning()->send();
            return;
        }

        $item->update([
            'customer_approval_status' => 'approved',
            'approved_at' => now(),
            'approved_by' => 'staff',
        ]);
        $item->applyApprovedSubstituteToOrder();

        Notification::make()->title('تم تأكيد البديل من الموظف')->success()->send();
    }

    /**
     * The picker marked this "غير موجود"/left it short by mistake — it's
     * actually fully available. Corrects the line back to fully picked
     * directly from QC, no need to send the order back to the picking
     * page. Only touches picked_qty/status; no money has moved yet for
     * either 'missing' or 'partial_review' at this point, so there's
     * nothing to reverse on the order total.
     */
    public function markAsAvailable(int $itemId): void
    {
        $item = $this->order->fulfillmentItems()->whereKey($itemId)->first();
        if (! $item || ! in_array($item->status, ['missing', 'partial_review'], true)) {
            Notification::make()->title('هذا البند مو معلّم "غير متوفر" حالياً')->warning()->send();
            return;
        }

        if ($item->substitutes()->exists()) {
            Notification::make()
                ->title('هذا البند له بديل مؤكد بالفعل — تراجع عن البديل أولاً قبل تصحيحه كمتوفر بالكامل')
                ->warning()->send();
            return;
        }

        $name = $item->sourceItem()['name'] ?? $item->product?->name ?? 'منتج';
        $item->update(['status' => 'picked', 'picked_qty' => $item->ordered_qty]);

        $this->order->admin_notes = trim(($this->order->admin_notes ? $this->order->admin_notes . "\n" : '')
            . "↩️ تصحيح: تبيّن أن \"{$name}\" متوفر فعلاً — تراجع الموظف عن تعليمه \"غير متوفر\" بالغلط");
        $this->order->save();

        Notification::make()->title("تم تصحيح \"{$name}\" — صار متوفر بالكامل")->success()->send();
    }

    /**
     * Customer asked to add something on top of their original order,
     * confirmed by phone/WhatsApp outside the system (no new in-system
     * approval step — same trust model every substitute decision here
     * already uses). Marked picked immediately: QC is the finalize-for-
     * dispatch stage, so adding it here means staff already has it in
     * hand ready to pack, unlike the picking page's version of this same
     * action where it still needs to be physically found first.
     */
    public function addNewProductToOrder(string $code, int $qty): void
    {
        $code = trim($code);
        if ($code === '' || $qty < 1) {
            Notification::make()->title('اكتب باركود صحيح وكمية أكبر من صفر')->warning()->send();
            return;
        }

        $product = Product::findByAnyCode($code);
        if (! $product) {
            Notification::make()->title("لا يوجد منتج بهذا الباركود: {$code}")->warning()->send();
            return;
        }

        try {
            OrderFulfillmentItem::appendNewItem($this->order, $product, $qty, markPicked: true);
        } catch (InsufficientStockException $e) {
            Notification::make()->title("الكمية المتوفرة من \"{$product->name}\" غير كافية الآن")->danger()->send();
            return;
        }

        $this->order->refresh();
        Notification::make()->title("تمت إضافة {$product->name} × {$qty} للطلب")->success()->send();
    }

    /**
     * Same as addNewProductToOrder() above, for when what the customer
     * asked to add isn't a catalog product at all — same ad-hoc idea as
     * proposeAdhocSubstitute(), just adding a brand-new line instead of
     * replacing one.
     */
    public function addAdhocProductToOrder(string $name, ?string $barcode, float $price, int $qty): void
    {
        $name = trim($name);
        if ($name === '' || $qty < 1) {
            Notification::make()->title('اكتب اسم المنتج وكمية أكبر من صفر')->warning()->send();
            return;
        }
        if ($price < 0) {
            Notification::make()->title('السعر غير صحيح')->warning()->send();
            return;
        }

        OrderFulfillmentItem::appendAdhocItem($this->order, $name, $barcode ? trim($barcode) : null, $price, $qty, markPicked: true);

        $this->order->refresh();
        Notification::make()->title("تمت إضافة {$name} × {$qty} للطلب")->success()->send();
    }

    /**
     * No viable substitute — remove the item's cost from the order instead.
     * For COD this simply means the driver collects less; for a card order
     * (already charged via Paymob) this only adjusts the total and leaves a
     * clear note — an actual gateway refund stays a manual step for staff,
     * never automatic, per the "never trust the client for money" posture.
     */
    public function refundMissingItem(int $itemId): void
    {
        $item = $this->order->fulfillmentItems()->whereKey($itemId)->first();
        $refundable = $item && (in_array($item->status, ['missing', 'partial_review'], true)
            || ($item->status === 'substituted' && $item->customer_approval_status === 'rejected'));

        if (! $refundable) {
            Notification::make()->title('هذا البند غير قابل لرد المبلغ حالياً')->warning()->send();
            return;
        }

        unset($this->candidatesByItem[$itemId]);

        $snapshot = $item->sourceItem();
        $name = $snapshot['name'] ?? $item->product?->name ?? 'منتج';
        $unitPrice = (float) ($snapshot['price'] ?? 0);
        // remainingShortfallQty(), not shortfallQty() — one or more
        // substitutes may already have covered part of the shortfall (see
        // OrderFulfillmentItem::applyApprovedSubstituteToOrder()), so only
        // what's STILL uncovered gets refunded here. With no substitutes
        // yet, remainingShortfallQty() === shortfallQty(), unchanged from
        // before.
        $amount = round($unitPrice * $item->remainingShortfallQty(), 2);

        $item->update(['status' => 'refunded', 'refunded_amount' => $amount]);

        $this->order->subtotal = max(0, $this->order->subtotal - $amount);
        $this->order->total = max(0, $this->order->total - $amount);

        $note = "🔄 تم استرجاع {$amount} ر.س من قيمة الطلب — المنتج غير متوفر: {$name}";
        if ($this->order->payment_method === 'card') {
            $note .= ' — ⚠️ دفع بطاقة: يحتاج رد فعلي يدوي عبر لوحة Paymob';
        }
        $this->order->admin_notes = trim(($this->order->admin_notes ? $this->order->admin_notes . "\n" : '') . $note);
        $this->order->save();

        Notification::make()->title("تم استرجاع {$amount} ر.س من قيمة الطلب")->success()->send();
    }

    /** A finalized decision (refund or approved substitute) that can still safely be undone. */
    private function isResolved(OrderFulfillmentItem $item): bool
    {
        return $item->status === 'refunded'
            || ($item->status === 'substituted' && $item->customer_approval_status === 'approved');
    }

    /**
     * Staff hit "رد المبلغ" / "تأكيد من الموظف" by mistake — reverses the
     * exact money adjustment that decision applied and reopens the line
     * for a fresh decision. For a refund this is just its stored amount;
     * for a substituted item this scraps its ENTIRE substitute history at
     * once (every confirmed substitute reversed, not just the last one) —
     * same "start over" semantics as before this item could ever have more
     * than one. Not allowed once the order has moved past QC — a
     * driver/customer may already be acting on the current total by then.
     */
    public function undoResolution(int $itemId): void
    {
        if (! in_array($this->order->delivery_status, ['qc_review', 'awaiting_customer_approval'], true)) {
            Notification::make()->title('لا يمكن التراجع بعد ما تجاوز الطلب مرحلة المراجعة')->warning()->send();
            return;
        }

        $item = $this->order->fulfillmentItems()->whereKey($itemId)->first();
        if (! $item || ! $this->isResolved($item)) {
            Notification::make()->title('هذا البند مو محسوم حالياً — ما فيه شي للتراجع عنه')->warning()->send();
            return;
        }

        if ($item->status === 'refunded') {
            $amount = (float) $item->refunded_amount;
            $this->order->subtotal = max(0, $this->order->subtotal + $amount);
            $this->order->total = max(0, $this->order->total + $amount);
        } else {
            // status === 'substituted' here only means FULLY resolved by one
            // or more confirmed substitutes (see applyApprovedSubstituteToOrder()) —
            // reverse all of them at once (sum of their price_diff, exact by
            // construction) and scrap the whole history, same "start over"
            // semantics as before, just correct for more than one substitute.
            $totalDiff = (float) $item->substitutes()->sum('price_diff');
            $this->order->subtotal = max(0, $this->order->subtotal - $totalDiff);
            $this->order->total = max(0, $this->order->total - $totalDiff);
            $item->substitutes()->delete();
        }

        $name = $item->sourceItem()['name'] ?? $item->product?->name ?? 'منتج';
        $restoredStatus = ($item->picked_qty > 0 && $item->picked_qty < $item->ordered_qty) ? 'partial_review' : 'missing';

        $item->update([
            'status' => $restoredStatus,
            'substitute_product_id' => null,
            'substitute_name' => null,
            'substitute_barcode' => null,
            'substitute_price' => null,
            'substitute_qty' => null,
            'customer_approval_status' => null,
            'approval_token' => null,
            'approved_at' => null,
            'approved_by' => null,
            'refunded_amount' => null,
        ]);

        unset($this->candidatesByItem[$itemId]);

        $this->order->admin_notes = trim(($this->order->admin_notes ? $this->order->admin_notes . "\n" : '')
            . "↩️ تراجع الموظف عن قرار سابق لبند \"{$name}\" — أُعيد فتحه للمراجعة");
        $this->order->save();

        Notification::make()->title('تم التراجع — البند صار قابل للتعديل من جديد')->success()->send();
    }

    /**
     * A one-off manual charge QC can add on top of the order (e.g. extra
     * packaging) — additive only, never replaces delivery_fee/cod_fee.
     * Accumulates if called more than once (label joined, amount summed),
     * same convention as admin_notes accumulating across actions.
     */
    public function addManualFee(string $label, float $amount): void
    {
        $label = trim($label);
        if ($label === '' || $amount <= 0) {
            Notification::make()->title('اكتب اسم الرسوم ومبلغ أكبر من صفر')->warning()->send();
            return;
        }

        $amount = round($amount, 2);
        $this->order->extra_fee = round(($this->order->extra_fee ?? 0) + $amount, 2);
        $this->order->extra_fee_label = $this->order->extra_fee_label
            ? $this->order->extra_fee_label . ' + ' . $label
            : $label;
        $this->order->total = round($this->order->total + $amount, 2);

        $this->order->admin_notes = trim(($this->order->admin_notes ? $this->order->admin_notes . "\n" : '')
            . "➕ رسوم إضافية يدوية: {$label} — " . number_format($amount, 2) . ' ر.س');
        $this->order->save();

        Notification::make()->title("تمت إضافة {$amount} ر.س رسوم: {$label}")->success()->send();
    }

    /** Same mistake-recovery idea as undoResolution() — the fee itself was a mistake, not a line item. */
    public function removeManualFee(): void
    {
        if (! $this->order->extra_fee) {
            return;
        }

        $amount = (float) $this->order->extra_fee;
        $label = $this->order->extra_fee_label;

        $this->order->total = max(0, round($this->order->total - $amount, 2));
        $this->order->extra_fee = 0;
        $this->order->extra_fee_label = null;

        $this->order->admin_notes = trim(($this->order->admin_notes ? $this->order->admin_notes . "\n" : '')
            . "↩️ حُذفت الرسوم الإضافية: {$label} — " . number_format($amount, 2) . ' ر.س');
        $this->order->save();

        Notification::make()->title('تم حذف الرسوم الإضافية')->success()->send();
    }

    public function hasPendingApprovals(): bool
    {
        return $this->order->fulfillmentItems()->where('customer_approval_status', 'pending')->exists();
    }

    /** A "missing"/"partial_review" item left with no substitute proposed and no refund recorded yet. */
    public function hasUnresolvedMissingItems(): bool
    {
        return $this->order->fulfillmentItems()->whereIn('status', ['missing', 'partial_review'])->exists();
    }

    public function finishQc(): void
    {
        if ($this->hasPendingApprovals()) {
            Notification::make()->title('يوجد بديل بانتظار موافقة العميل — لا يمكن إنهاء المراجعة بعد')->warning()->send();
            return;
        }

        if ($this->hasUnresolvedMissingItems()) {
            Notification::make()->title('يوجد منتج ناقص بلا بديل أو رد مبلغ — لازم تحسم كل البنود الناقصة أولاً')->warning()->send();
            return;
        }

        OrderResource::applyStatusChange($this->order, 'ready_for_dispatch');
        Notification::make()->title('الطلب جاهز للتوصيل')->success()->send();
        $this->redirect(QcBoard::getUrl());
    }
}
