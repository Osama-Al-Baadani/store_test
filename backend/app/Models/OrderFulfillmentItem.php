<?php

namespace App\Models;

use App\Exceptions\InsufficientStockException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class OrderFulfillmentItem extends Model
{
    protected $fillable = [
        'order_id',
        'item_index',
        'product_id',
        'ordered_qty',
        'picked_qty',
        'status',
        'substitute_product_id',
        'substitute_price',
        'substitute_qty',
        'substitute_name',
        'substitute_barcode',
        'customer_approval_status',
        'approval_token',
        'approved_at',
        'approved_by',
        'refunded_amount',
        'picked_by_user_id',
    ];

    protected $casts = [
        'approved_at'      => 'datetime',
        'substitute_price' => 'decimal:2',
        'refunded_amount'  => 'decimal:2',
        'substitute_qty'   => 'integer',
    ];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function substituteProduct()
    {
        return $this->belongsTo(Product::class, 'substitute_product_id');
    }

    /** Every substitute CONFIRMED so far for this item's shortfall — see OrderFulfillmentSubstitute's docblock. */
    public function substitutes()
    {
        return $this->hasMany(OrderFulfillmentSubstitute::class);
    }

    public function pickedBy()
    {
        return $this->belongsTo(User::class, 'picked_by_user_id');
    }

    /** Idempotent: one row per element of $order->items, keyed by item_index. Safe to call repeatedly. */
    public static function seedForOrder(Order $order): Collection
    {
        return collect($order->items)->map(function (array $item, int $index) use ($order) {
            return static::firstOrCreate(
                ['order_id' => $order->id, 'item_index' => $index],
                ['product_id' => $item['id'] ?? null, 'ordered_qty' => $item['quantity'] ?? 1, 'status' => 'pending']
            );
        })->values();
    }

    /** The raw item snapshot (name/sku/image/price) this row correlates to. */
    public function sourceItem(): ?array
    {
        return $this->order->items[$this->item_index] ?? null;
    }

    /**
     * How many units of this line are still unaccounted for by what was
     * physically picked — 0 for a fully-picked item, the full ordered_qty
     * for a 'missing' item (nothing picked), or the remainder for a
     * 'partial_review' item (some picked, the rest deferred to QC). This is
     * the ceiling a QC-stage substitute/refund can ever apply to, so a
     * partially-picked line's substitute never double-counts the units
     * already secured during picking.
     */
    public function shortfallQty(): int
    {
        return max(0, $this->ordered_qty - $this->picked_qty);
    }

    /**
     * shortfallQty() minus whatever's already been covered by a CONFIRMED
     * substitute — the real ceiling for a NEW substitute proposal or a
     * refund once one or more substitutes have already been applied.
     * shortfallQty() itself never changes after picking ends, so this is
     * the number that actually shrinks as substitutes accumulate.
     */
    public function remainingShortfallQty(): int
    {
        return max(0, $this->shortfallQty() - $this->substitutes()->sum('substitute_qty'));
    }

    /** A QC-entered substitute that isn't a real catalog product (no id, no image). */
    public function isAdhocSubstitute(): bool
    {
        return $this->substitute_product_id === null && filled($this->substitute_name);
    }

    /**
     * A product the customer asked to add on top of their original order
     * (confirmed by phone/WhatsApp outside the system, same as every
     * substitute decision here — never a new in-system approval step).
     * Usable from either the picking or QC page: $markPicked false starts
     * it as a normal pending line (picking page — staff hasn't physically
     * grabbed it yet), true marks it picked immediately (QC page — staff
     * is adding it at the point of packing/finalizing, already in hand).
     * Same stock-safe transaction as every other item-affecting action.
     */
    public static function appendNewItem(Order $order, Product $product, int $qty, bool $markPicked): self
    {
        return DB::transaction(function () use ($order, $product, $qty, $markPicked) {
            $shortfalls = Product::decrementStockForItems([['id' => $product->id, 'quantity' => $qty]]);
            if ($shortfalls) {
                throw new InsufficientStockException($shortfalls);
            }

            $price = ($product->sale_price !== null && $product->sale_price < $product->regular_price)
                ? $product->sale_price
                : $product->regular_price;

            return static::appendItemToOrder($order, [
                'id'    => $product->id,
                'name'  => $product->name,
                'sku'   => $product->sku,
                'image' => $product->main_image_url,
            ], (float) $price, $qty, $markPicked, $product->id);
        });
    }

    /**
     * Same idea as appendNewItem(), for when the real replacement the
     * customer asked for in hand isn't a catalog product at all — recorded
     * only on this order, never written to the products table, same as an
     * ad-hoc substitute (proposeAdhocSubstitute()). No stock to decrement
     * since it was never tracked inventory to begin with.
     */
    public static function appendAdhocItem(Order $order, string $name, ?string $barcode, float $price, int $qty, bool $markPicked): self
    {
        return DB::transaction(fn () => static::appendItemToOrder($order, [
            'id'    => null,
            'name'  => $name,
            'sku'   => $barcode,
            'image' => null,
        ], $price, $qty, $markPicked, null));
    }

    /** Shared by appendNewItem()/appendAdhocItem() — appends the order-level items[] line, adjusts subtotal/total, and seeds the matching fulfillment row. */
    private static function appendItemToOrder(Order $order, array $snapshot, float $price, int $qty, bool $markPicked, ?int $productId): self
    {
        $items = $order->items ?? [];
        $newIndex = count($items);
        $items[] = [
            ...$snapshot,
            'quantity'     => $qty,
            'price'        => $price,
            'is_free_gift' => false,
            // Read by Order::getOriginalSubtotalAttribute() — this line
            // was never part of what the customer originally checked out
            // with, so it must not count toward "original total".
            'added_after_checkout' => true,
        ];

        $order->items = $items;
        $order->subtotal = round($order->subtotal + $price * $qty, 2);
        $order->total = round($order->total + $price * $qty, 2);
        $order->admin_notes = trim(($order->admin_notes ? $order->admin_notes . "\n" : '')
            . "➕ أُضيف للطلب بعد تأكيد العميل هاتفياً/واتساب: {$snapshot['name']} × {$qty} — بواسطة " . (auth()->user()?->name ?? 'موظف'));
        $order->save();

        return static::create([
            'order_id'   => $order->id,
            'item_index' => $newIndex,
            'product_id' => $productId,
            'ordered_qty' => $qty,
            'picked_qty' => $markPicked ? $qty : 0,
            'status'     => $markPicked ? 'picked' : 'pending',
        ]);
    }

    /**
     * Call exactly once, right after customer_approval_status flips to
     * 'approved' (by staff or by the customer via the WhatsApp link).
     * Logs this proposal as a permanent row in substitutes() — never
     * overwritten, so an item that needed several different replacement
     * products to cover one shortfall (e.g. three brands, each covering
     * part of it) keeps a full history, not just the last one — then
     * clears the pending substitute_* columns so another one can be
     * proposed for whatever's still short.
     *
     * Deliberately does NOT auto-refund any leftover shortfall the
     * substitute doesn't cover (that used to happen here) — leaving it
     * short is exactly what lets staff propose ANOTHER substitute for the
     * remainder instead of being forced to refund it immediately. The
     * remainder, if staff decides there's no more substitute coming, is
     * refunded explicitly via QcOrderReview::refundMissingItem() same as
     * any other unresolved shortfall.
     */
    public function applyApprovedSubstituteToOrder(): void
    {
        $originalPrice = (float) ($this->sourceItem()['price'] ?? 0);
        // Computed BEFORE logging this substitute, so it's "shortfall not
        // yet covered by any PRIOR confirmed substitute" — substitute_qty
        // was already clamped to this same figure when it was proposed.
        $remainingBefore = $this->remainingShortfallQty();
        $subQty = min($this->substitute_qty ?? $remainingBefore, $remainingBefore);
        $diff = round(((float) $this->substitute_price - $originalPrice) * $subQty, 2);

        $this->substitutes()->create([
            'substitute_product_id' => $this->substitute_product_id,
            'substitute_name'       => $this->substitute_name,
            'substitute_barcode'    => $this->substitute_barcode,
            'substitute_price'      => $this->substitute_price,
            'substitute_qty'        => $subQty,
            'price_diff'            => $diff,
            'confirmed_at'          => now(),
            'confirmed_by'          => $this->approved_by ?? 'staff',
        ]);

        if ($diff !== 0.0) {
            $order = $this->order;
            $sign = $diff > 0 ? '+' : '';
            $order->subtotal = max(0, $order->subtotal + $diff);
            $order->total = max(0, $order->total + $diff);
            $order->admin_notes = trim(($order->admin_notes ? $order->admin_notes . "\n" : '')
                . "🔁 تم اعتماد البديل ({$subQty} وحدة) — تعديل الإجمالي: {$sign}" . number_format($diff, 2) . ' ر.س');
            $order->save();
        }

        // Fully covered now → terminal state, same as the single-substitute
        // flow this replaces. Still short → reopen for another substitute
        // or an explicit refund, so clear the now-stale approval too.
        $remainingAfter = $this->remainingShortfallQty();
        $this->update([
            'substitute_product_id'   => null,
            'substitute_name'         => null,
            'substitute_barcode'      => null,
            'substitute_price'        => null,
            'substitute_qty'          => null,
            'status'                  => $remainingAfter <= 0 ? 'substituted' : ($this->picked_qty > 0 ? 'partial_review' : 'missing'),
            'customer_approval_status' => $remainingAfter <= 0 ? 'approved' : null,
            'approval_token'          => null,
            'approved_at'             => $remainingAfter <= 0 ? $this->approved_at : null,
            'approved_by'             => $remainingAfter <= 0 ? $this->approved_by : null,
        ]);
    }
}
