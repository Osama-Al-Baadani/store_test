<?php

namespace App\Filament\Pages;

use App\Exceptions\InsufficientStockException;
use App\Filament\Resources\OrderResource;
use App\Models\Order;
use App\Models\OrderFulfillmentItem;
use App\Models\Product;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

class PickOrderItems extends Page
{
    protected static \BackedEnum|string|null $navigationIcon = null;
    protected static bool $shouldRegisterNavigation = false;
    protected string $view = 'filament.pages.pick-order-items';

    // Deliberately NOT named $record — Livewire treats a public property whose
    // name matches a route segment as a direct binding target and tries to
    // assign the raw route value to it before mount() runs, which blows up
    // against an Order-typed property. mount() below still accepts $record
    // (matching the {record} route slug) and stores the resolved model here.
    public Order $order;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('View:PickerBoard') ?? false;
    }

    public static function getSlug(?\Filament\Panel $panel = null): string
    {
        return 'pick-order-items/{record}';
    }

    // Filament's command-palette/global-search catalog calls getTitle() on
    // every registered page (even one with shouldRegisterNavigation false)
    // without mounting it first, so $this->order can genuinely be
    // uninitialized here — isset() guards against that without throwing.
    public function getTitle(): string
    {
        return isset($this->order) ? "تجهيز طلب #{$this->order->order_number}" : 'تجهيز طلب';
    }

    public function mount(int $record): void
    {
        $this->order = Order::findOrFail($record);
        // Idempotent safety net — covers an order that reached "picking"
        // before this feature existed, or a retry after a partial failure.
        OrderFulfillmentItem::seedForOrder($this->order);
    }

    public function getItems()
    {
        return $this->order->fulfillmentItems()->get()->map(function (OrderFulfillmentItem $item) {
            $snapshot = $item->sourceItem();
            $item->setAttribute('display_name', $snapshot['name'] ?? $item->product?->name ?? '—');
            $item->setAttribute('display_sku', $snapshot['sku'] ?? $item->product?->sku ?? '—');
            $item->setAttribute('display_image', $item->product?->main_image_url ?? ($snapshot['image'] ?? null));
            return $item;
        });
    }

    /** For the progress bar at the top — how many of the order's lines are resolved either way. */
    public function resolvedCount(): int
    {
        return $this->order->fulfillmentItems()
            ->whereIn('status', ['picked', 'missing', 'substituted', 'partial', 'partial_review'])
            ->count();
    }

    /** Called from the barcode scanner modal's JS once a code is decoded — same
     * method name ListProducts.php already uses, so the shared modal partial
     * needs no changes to work on this page too. */
    public function searchByBarcode(string $code): void
    {
        $code = trim($code);
        $product = Product::findByAnyCode($code);

        if (! $product) {
            Notification::make()->title("لا يوجد منتج بهذا الباركود: {$code}")->warning()->send();
            return;
        }

        $item = $this->order->fulfillmentItems()
            ->where('product_id', $product->id)
            ->where('status', '!=', 'picked')
            ->first();

        if (! $item) {
            Notification::make()->title('هذا المنتج غير موجود بهذا الطلب أو تم تجهيزه بالكامل')->warning()->send();
            return;
        }

        $this->registerPick($item, $product);
    }

    /**
     * For the rare case a physical unit carries a real second barcode the
     * panel never registered (repackaging, supplier change) — the scan
     * genuinely won't match anything. The picker confirms by eye instead,
     * optionally giving the mismatched code so it's registered as an
     * alternate barcode on this product and recognized from then on.
     */
    public function confirmItemManually(int $itemId, ?string $newBarcode = null): void
    {
        $item = $this->order->fulfillmentItems()->whereKey($itemId)->where('status', '!=', 'picked')->first();
        if (! $item) {
            Notification::make()->title('لا يمكن تأكيد هذا البند يدوياً')->warning()->send();
            return;
        }

        $newBarcode = trim((string) $newBarcode);

        if (! $item->product) {
            // An ad-hoc line (e.g. from a manually-entered WhatsApp order)
            // with no real catalog product — nothing to attach an alternate
            // barcode to. If staff typed one anyway, it's recorded in the
            // note for reference only, never written to product_barcodes.
            $this->registerPick($item, null, manual: true, manualBarcodeNote: $newBarcode !== '' ? $newBarcode : null);
            return;
        }

        if ($newBarcode !== '') {
            if (Product::barcodeIsTaken($newBarcode)) {
                Notification::make()->title("الباركود {$newBarcode} مسجّل أصلاً لمنتج آخر — تحقق منه قبل الإضافة")->danger()->send();
                return;
            }
            $item->product->barcodes()->create(['barcode' => $newBarcode, 'added_by_user_id' => auth()->id()]);
            Notification::make()->title("تم تسجيل {$newBarcode} كباركود إضافي لـ {$item->product->name}")->success()->send();
        }

        $this->registerPick($item, $item->product, manual: true);
    }

    private function registerPick(OrderFulfillmentItem $item, ?Product $product, bool $manual = false, ?string $manualBarcodeNote = null): void
    {
        $item->increment('picked_qty');
        $item->update([
            'status' => $item->picked_qty >= $item->ordered_qty ? 'picked' : 'pending',
            'picked_by_user_id' => auth()->id(),
        ]);

        $name = $product?->name ?? ($item->sourceItem()['name'] ?? '—');

        if ($manual) {
            $note = "✋ تأكيد يدوي بدون مسح: {$name} ({$item->picked_qty}/{$item->ordered_qty})";
            if ($manualBarcodeNote) {
                $note .= " — باركود مُدخل للمرجعية فقط (بدون منتج مرتبط): {$manualBarcodeNote}";
            }
            $this->order->update(['admin_notes' => trim(($this->order->admin_notes ? $this->order->admin_notes . "\n" : '') . $note)]);
        }

        Notification::make()->title("تم: {$name} ({$item->picked_qty}/{$item->ordered_qty})")->success()->send();
    }

    /**
     * Customer asked to add something on top of their original order,
     * confirmed by phone/WhatsApp outside the system (no new in-system
     * approval step needed — same trust model every substitute decision
     * here already uses). Starts 'pending' like any other line — staff
     * still has to physically find/scan it, same as everything else on
     * this page. QcOrderReview has the same action but marks it picked
     * immediately instead, since that stage means staff already has it
     * in hand ready to pack.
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
            OrderFulfillmentItem::appendNewItem($this->order, $product, $qty, markPicked: false);
        } catch (InsufficientStockException $e) {
            Notification::make()->title("الكمية المتوفرة من \"{$product->name}\" غير كافية الآن")->danger()->send();
            return;
        }

        $this->order->refresh();
        Notification::make()->title("تمت إضافة {$product->name} × {$qty} للطلب — يحتاج تجهيز")->success()->send();
    }

    /**
     * Same as addNewProductToOrder() above, for when what the customer
     * asked to add isn't a catalog product at all — same ad-hoc idea as
     * QC's proposeAdhocSubstitute(). Starts 'pending' like every other
     * line here; QcOrderReview's equivalent marks it picked immediately
     * instead, since that stage means staff already has it in hand.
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

        OrderFulfillmentItem::appendAdhocItem($this->order, $name, $barcode ? trim($barcode) : null, $price, $qty, markPicked: false);

        $this->order->refresh();
        Notification::make()->title("تمت إضافة {$name} × {$qty} للطلب — يحتاج تجهيز")->success()->send();
    }

    public function markMissing(int $itemId): void
    {
        $this->order->fulfillmentItems()->whereKey($itemId)->update(['status' => 'missing']);
    }

    public function markFound(int $itemId): void
    {
        $item = $this->order->fulfillmentItems()->whereKey($itemId)->first();
        if ($item) {
            $item->update(['status' => $item->picked_qty >= $item->ordered_qty ? 'picked' : 'pending']);
        }
    }

    /**
     * Some but not all of the ordered quantity exists (2 of 3 on the
     * shelf) — not "missing" (some WAS found) and can't reach "picked"
     * (never will hit the full ordered_qty). Locks in whatever picked_qty
     * currently is and refunds just the shortfall, so the order isn't
     * stuck with no way to resolve this line.
     */
    public function finalizePartialPick(int $itemId): void
    {
        $item = $this->order->fulfillmentItems()->whereKey($itemId)->first();
        if (! $item || $item->picked_qty <= 0 || $item->picked_qty >= $item->ordered_qty) {
            Notification::make()->title('هذا البند غير قابل للتثبيت الجزئي حالياً')->warning()->send();
            return;
        }

        $shortfall = $item->ordered_qty - $item->picked_qty;
        $unitPrice = (float) ($item->sourceItem()['price'] ?? 0);
        $amount = round($unitPrice * $shortfall, 2);
        $name = $item->sourceItem()['name'] ?? ($item->product?->name ?? '—');

        // refunded_amount recorded here too (not just the order-total
        // mutation below) — otherwise a returns report built on this column
        // would silently miss every 'partial' line, only ever seeing
        // 'refunded' and the remainder-refund portion of an approved
        // substitute.
        $item->update(['status' => 'partial', 'refunded_amount' => $amount]);

        $this->order->subtotal = max(0, $this->order->subtotal - $amount);
        $this->order->total = max(0, $this->order->total - $amount);
        $note = "⚠️ تجهيز جزئي: {$name} ({$item->picked_qty}/{$item->ordered_qty}) — تم رد {$amount} ر.س عن النقص";
        $this->order->admin_notes = trim(($this->order->admin_notes ? $this->order->admin_notes . "\n" : '') . $note);
        $this->order->save();

        Notification::make()->title("تم تثبيت {$item->picked_qty}/{$item->ordered_qty} ورد {$amount} ر.س عن الباقي")->success()->send();
    }

    /**
     * Same starting point as finalizePartialPick (some but not all found),
     * but instead of refunding the shortfall right away, locks in picked_qty
     * and defers that decision to QC review — for when a substitute might
     * cover some or all of what's missing (2 of 5 picked here, QC later
     * finds 2 more via substitute, only the last unit ends up refunded)
     * instead of committing to a refund the picker can't undo.
     */
    public function finalizePartialPickForQc(int $itemId): void
    {
        $item = $this->order->fulfillmentItems()->whereKey($itemId)->first();
        if (! $item || $item->picked_qty <= 0 || $item->picked_qty >= $item->ordered_qty) {
            Notification::make()->title('هذا البند غير قابل للتثبيت الجزئي حالياً')->warning()->send();
            return;
        }

        $item->update(['status' => 'partial_review']);

        Notification::make()->title("تم تثبيت {$item->picked_qty}/{$item->ordered_qty} — الباقي يُحسم بمراجعة الجودة (بديل أو رد)")->success()->send();
    }

    public function allItemsResolved(): bool
    {
        return $this->order->fulfillmentItems()
            ->whereNotIn('status', ['picked', 'missing', 'substituted', 'partial', 'partial_review'])
            ->doesntExist();
    }

    public function finishPicking(): void
    {
        if (! $this->allItemsResolved()) {
            Notification::make()->title('لسا فيه منتجات غير معلّمة — جهّز أو علّم الكل "غير موجود" أولاً')->warning()->send();
            return;
        }

        OrderResource::applyStatusChange($this->order, 'qc_review');
        Notification::make()->title('تم إرسال الطلب لمراجعة الجودة')->success()->send();
        $this->redirect(PickerBoard::getUrl());
    }
}
