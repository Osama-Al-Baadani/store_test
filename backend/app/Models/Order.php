<?php

namespace App\Models;

use App\Notifications\NewOrderNotification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Notification;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Permission\Models\Role;

class Order extends Model
{
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            // `items` used to be excluded (the diff was assumed too noisy to
            // be worth it) — but a staff edit changing the product list is
            // exactly the kind of change that needs to show up here, so it's
            // tracked like every other field now. gps_coordinates/access_key/
            // idempotency_key stay excluded — internal/technical, not
            // something staff change intentionally.
            ->logExcept(['gps_coordinates', 'access_key', 'idempotency_key'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('order');
    }

    protected $fillable = [
        'woo_order_id',
        'access_key',
        'idempotency_key',
        'branch_id',
        'picker_user_id',
        'qc_user_id',
        'driver_user_id',
        'pickup_photo_path',
        'delivery_photo_path',
        'cod_collected_amount',
        'delivery_failed_reason',
        'driver_instructions',
        'driver_notes',
        'customer_handling_note',
        'source',
        'app_platform',
        'app_version',
        'customer_name',
        'customer_phone',
        'customer_email',
        'address',
        'city',
        'subtotal',
        'delivery_fee',
        'free_delivery_order_number',
        'discount',
        'coupon_code',
        'wallet_amount',
        'woo_customer_id',
        'delivery_type',
        'gps_coordinates',
        'total',
        'status',
        'delivery_status',
        'payment_method',
        'cod_fee',
        'extra_fee',
        'extra_fee_label',
        'notes',
        'admin_notes',
        'items',
    ];

    // Secret — never serialized by accident (admin exports, toArray()).
    protected $hidden = ['access_key'];

    protected $casts = [
        'items'         => 'array',
        'subtotal'      => 'decimal:2',
        'delivery_fee'  => 'decimal:2',
        'free_delivery_order_number' => 'integer',
        'discount'      => 'decimal:2',
        'wallet_amount' => 'decimal:2',
        'cod_fee'       => 'decimal:2',
        'extra_fee'     => 'decimal:2',
        'total'         => 'decimal:2',
        'cod_collected_amount' => 'decimal:2',
    ];

    public function payment()
    {
        return $this->hasOne(Payment::class);
    }

    /** المندوب المسنَد له هذا الطلب — تطبيق الموصلين (المرحلة الأولى). */
    public function driver()
    {
        return $this->belongsTo(User::class, 'driver_user_id');
    }

    /**
     * The order number shown to customers and staff everywhere (order
     * confirmation, order history, support). Sequential for now (just the
     * real id) — temporary, pending a non-sequential scheme the customer is
     * happy with (tried scrambled-alphanumeric, then scrambled-numeric;
     * both got reverted). Kept as its own accessor/lookup pair rather than
     * inlining `id` everywhere so swapping the scheme back in later is a
     * one-place change again, same as last time.
     */
    public function getOrderNumberAttribute(): int
    {
        return $this->id;
    }

    /** Reverses getOrderNumberAttribute() — currently a no-op since that's the identity function. */
    public static function findByOrderNumber(int|string $orderNumber): ?self
    {
        return static::find((int) $orderNumber);
    }

    /**
     * Push a "new order" notification to staff who can act on orders. Only
     * called once an order is truly confirmed (COD at creation, card orders
     * only after PayMob's webhook confirms payment) — not for still-pending
     * card orders that might never complete.
     */
    public function notifyStaff(): void
    {
        // Spatie's role() scope throws if ANY name in the list doesn't
        // exist as a real Role row — and 2026-10-31 turned up a real split:
        // production's orders-staff role is actually named 'قسم الطلبات',
        // not 'موظف طلبات' as CLAUDE.md/local dev assumed. Filtering to
        // names that actually exist first means this never throws and new
        // orders can't 500 regardless of which name a given environment
        // happens to use.
        $roleNames = Role::whereIn('name', ['super_admin', 'قسم الطلبات', 'موظف طلبات'])->pluck('name')->all();
        if (empty($roleNames)) {
            return;
        }
        $staff = User::role($roleNames)->get();

        if ($staff->isNotEmpty()) {
            Notification::send($staff, new NewOrderNotification($this));
        }
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function statusLogs()
    {
        return $this->hasMany(OrderStatusLog::class)->latest();
    }

    /**
     * "استلم المندوب" / "انتهى" + المدة بينهما، مستخرجة من statusLogs —
     * نفس الحساب المستخدم بصفحة "تقارير التوصيل" (DispatchBoard) وبتقرير
     * التوصيل القابل للتصدير (DeliveryReportController)، بمكان واحد عشان
     * ما ينحرفوا عن بعض.
     *
     * @return array{shipped_at: ?\Illuminate\Support\Carbon, finished_at: ?\Illuminate\Support\Carbon, finished_status: ?string, duration_minutes: ?int}
     */
    public function deliveryTimeline(): array
    {
        $logs = $this->statusLogs->sortBy('created_at');
        $shippedAt = $logs->firstWhere('to_status', 'shipped')?->created_at;
        $finishedLog = $logs->last(fn ($log) => in_array($log->to_status, ['delivered', 'delivery_failed'], true));
        $finishedAt = $finishedLog?->created_at;

        return [
            'shipped_at'        => $shippedAt,
            'finished_at'       => $finishedAt,
            'finished_status'   => $finishedLog?->to_status,
            'duration_minutes'  => ($shippedAt && $finishedAt) ? (int) round($shippedAt->diffInMinutes($finishedAt)) : null,
        ];
    }

    public function getMapUrlAttribute(): ?string
    {
        // Try gps_coordinates field first
        if (!empty($this->attributes['gps_coordinates'])) {
            return 'https://www.google.com/maps?q=' . trim($this->attributes['gps_coordinates']);
        }
        // Fall back to parsing GPS from notes field: "GPS: lat, lng إحداثيات"
        if ($this->notes && preg_match('/GPS:\s*([\d.]+),\s*([\d.]+)/', $this->notes, $m)) {
            return 'https://www.google.com/maps?q=' . $m[1] . ',' . $m[2];
        }
        return null;
    }

    /**
     * Human-readable "placed from" label — the one place that turns
     * source/app_platform/app_version into display text, so the table
     * column and the view page's infolist can't drift out of sync.
     */
    public function getSourceLabelAttribute(): string
    {
        if ($this->source === 'whatsapp') {
            return '💬 واتساب';
        }

        if ($this->source === 'abandoned_cart') {
            return '🔁 سلة مهجورة';
        }

        if ($this->source !== 'app') {
            return '🌐 الموقع';
        }

        $platformLabel = match ($this->app_platform) {
            'ios'     => 'iPhone',
            'android' => 'Android',
            default   => 'التطبيق',
        };

        return $this->app_version
            ? "📱 {$platformLabel} v{$this->app_version}"
            : "📱 {$platformLabel}";
    }

    public static function toWooStatus(string $deliveryStatus): string
    {
        return match ($deliveryStatus) {
            'confirmed', 'picking', 'qc_review', 'awaiting_customer_approval' => 'processing',
            'preparing', 'ready_for_dispatch', 'shipped'                      => 'on-hold',
            'delivered'                                                      => 'completed',
            'cancelled'                                                      => 'cancelled',
            default                                                          => 'pending',
        };
    }

    /**
     * Staff can edit products/quantities on a manually-entered WhatsApp
     * order right up until it ships — after that it's out for delivery
     * and changing the cart no longer makes sense. App/website orders are
     * customer-submitted and deliberately not staff-editable this way.
     */
    public function isEditableByStaff(): bool
    {
        return $this->source === 'whatsapp'
            && ! in_array($this->delivery_status, ['shipped', 'delivered', 'cancelled'], true);
    }

    public static function deliveryStatusOptions(): array
    {
        return [
            'pending'                    => '⏳ في الانتظار',
            'confirmed'                  => '✅ تم التأكيد',
            'picking'                    => '🧺 جارٍ التجهيز',
            'qc_review'                  => '🔍 مراجعة الجودة',
            'awaiting_customer_approval' => '📲 بانتظار موافقة العميل',
            'ready_for_dispatch'         => '🚛 جاهز للتوصيل',
            'preparing'                  => '📦 جارٍ التحضير',
            'shipped'                    => '🚚 في الطريق',
            'delivered'                  => '🎉 تم التسليم',
            'delivery_failed'            => '⚠️ فشل التسليم',
            'cancelled'                  => '❌ ملغي',
        ];
    }

    public function fulfillmentItems()
    {
        return $this->hasMany(OrderFulfillmentItem::class)->orderBy('item_index');
    }

    /** Orders that actually went through (or are on their way to) the customer. */
    public const COUNTED_STATUSES = ['paid', 'shipped', 'delivered', 'confirmed', 'cod'];

    /**
     * The single source of truth for "this phone's real order history" —
     * previously duplicated privately inside OrderController for welcome-
     * offer/coupon-limit checks. Shared here so the admin panel and the
     * free-first-orders-delivery check (below) count exactly the same way.
     */
    public static function countedOrdersForPhone(string $phone): ?\Illuminate\Database\Eloquent\Builder
    {
        $local = static::normalizePhoneDigits($phone);
        if ($local === '') return null;

        return static::whereIn('status', self::COUNTED_STATUSES)
            ->where('customer_phone', 'like', "%$local");
    }

    /**
     * Digits only, without the country/trunk prefix — mirrors
     * AuthorizesCustomer::normalizePhoneForAuth() (Api controllers' auth
     * check), duplicated here rather than shared across the two since that
     * one is `protected` on a controller trait and this is a model-layer
     * concern with a different purpose (order counting, not auth).
     */
    public static function normalizePhoneDigits(?string $phone): string
    {
        $digits = preg_replace('/\D/', '', (string) $phone);
        return preg_replace('/^(00966|966|0)/', '', $digits);
    }

    public static function phoneHasCountedOrders(string $phone): bool
    {
        return (bool) static::countedOrdersForPhone($phone)?->exists();
    }

    public static function countedOrderCountForPhone(string $phone): int
    {
        return static::countedOrdersForPhone($phone)?->count() ?? 0;
    }

    /**
     * Whether this phone's NEXT order qualifies for the "first N orders free
     * delivery" perk — i.e. it has fewer than the configured count of real
     * orders so far. 0/null setting = feature off.
     */
    public static function qualifiesForFirstOrdersFreeDelivery(string $phone): bool
    {
        $limit = (int) (AppSetting::current()->free_delivery_first_orders_count ?? 0);
        if ($limit <= 0) {
            return false;
        }

        return static::countedOrderCountForPhone($phone) < $limit;
    }

    /**
     * Per-product sales summary for the admin "product sales report" —
     * units sold, distinct customers, and revenue per product, over an
     * optional date range. Built from `effective_items` (post-fulfillment:
     * refunded lines dropped to 0, substitutes counted under the product
     * actually delivered) rather than the raw `items` a customer checked
     * out with, so a refunded/substituted line doesn't inflate the
     * original product's numbers. Cached briefly since this walks every
     * counted order in range and that only grows over time.
     */
    public static function productSalesSummary(?string $from = null, ?string $to = null): \Illuminate\Support\Collection
    {
        $cacheKey = 'product_sales_summary:' . ($from ?: 'all') . ':' . ($to ?: 'all');

        // Cache a plain array, never a Collection object — a cache driver
        // that serializes PHP objects (this app uses CACHE_STORE=database)
        // can come back as __PHP_Incomplete_Class if the read ever races a
        // deploy, which previously crashed every caller of this method
        // with a TypeError (hit live 2026-11-30, /admin/products down for
        // hours). A plain array has no class to fail to resolve.
        $rows = \Illuminate\Support\Facades\Cache::remember($cacheKey, now()->addMinutes(5), function () use ($from, $to) {
            $query = static::whereIn('status', self::COUNTED_STATUSES)
                ->with('fulfillmentItems.substituteProduct')
                ->select('id', 'items', 'customer_phone', 'created_at');

            if ($from) $query->whereDate('created_at', '>=', $from);
            if ($to) $query->whereDate('created_at', '<=', $to);

            $rows = [];
            $query->chunkById(500, function ($orders) use (&$rows) {
                foreach ($orders as $order) {
                    $phone = static::normalizePhoneDigits($order->customer_phone);
                    foreach ($order->effective_items as $item) {
                        $pid = $item['id'] ?? null;
                        if ($pid === null) continue;
                        $qty = (int) ($item['quantity'] ?? 0);
                        $rows[$pid]['qty']     = ($rows[$pid]['qty'] ?? 0) + $qty;
                        $rows[$pid]['revenue'] = ($rows[$pid]['revenue'] ?? 0) + ((float) ($item['price'] ?? 0) * $qty);
                        $rows[$pid]['customers'][$phone] = true;
                        $rows[$pid]['name'] ??= $item['name'] ?? '';
                    }
                }
            });

            return collect($rows)->map(fn ($r, $pid) => [
                'product_id' => $pid,
                'name'       => $r['name'],
                'qty_sold'   => $r['qty'],
                'customers'  => count($r['customers']),
                'revenue'    => round($r['revenue'], 2),
            ])->values()->all();
        });

        // Defensive: a value cached before this fix (or by any future
        // cache-driver hiccup) that isn't a plain array just gets treated
        // as empty instead of crashing every caller.
        return collect(is_array($rows) ? $rows : []);
    }

    /**
     * What the order's subtotal was BEFORE any fulfillment adjustment ever
     * touched it — `items` is the immutable checkout-time snapshot (every
     * refund/substitute/added-item path mutates subtotal/total directly,
     * never `items`), so summing it back is the only way left to recover
     * this. Originally only existed duplicated inside PickingSheetController;
     * moved here so the admin Orders list/view can show the same numbers
     * without re-deriving them a second time.
     */
    public function getOriginalSubtotalAttribute(): float
    {
        return round(collect($this->items ?? [])
            // A line OrderFulfillmentItem::appendNewItem() added after
            // checkout (flagged, never present in the real checkout-time
            // snapshot) — excluded here so it counts entirely as part of
            // the difference instead of inflating "what was originally
            // agreed to", even though it lives in the same `items` array
            // so every existing sourceItem()-based display keeps working.
            ->reject(fn ($i) => $i['added_after_checkout'] ?? false)
            ->sum(fn ($i) => ((float) ($i['price'] ?? 0)) * ((int) ($i['quantity'] ?? 1))), 2);
    }

    /**
     * delivery_fee/discount/cod_fee never change during fulfillment — only
     * subtotal/total do, by the same delta each time — so the gap between
     * them carries forward unchanged. extra_fee (QC's manual fee) is a
     * second, independent post-checkout addition that touches total
     * without touching subtotal, and has to be backed out separately or
     * it would get silently absorbed into "original total" instead of
     * showing up in the difference.
     */
    public function getOriginalTotalAttribute(): float
    {
        return round((float) $this->total - ((float) $this->subtotal - $this->original_subtotal) - (float) ($this->extra_fee ?? 0), 2);
    }

    /**
     * Positive = the customer ends up paying more than they originally
     * agreed to (a pricier substitute, an added item) — "لصالح المتجر".
     * Negative = they pay less (a refund, a cheaper substitute) —
     * "لصالح العميل". Zero = no fulfillment adjustment changed the price.
     */
    public function getPriceDifferenceAttribute(): float
    {
        return round((float) $this->total - $this->original_total, 2);
    }

    /**
     * What the customer is ACTUALLY getting/paying for, not just what they
     * originally ordered — the one place `items` gets reconciled against
     * fulfillment reality (substitute approved, item refunded, partial
     * quantity) before being shown anywhere (admin print, the customer
     * app's order screen and its own client-side invoice PDF, which both
     * read this same shape verbatim with no fields of their own for any of
     * this). Keeps the exact original item shape (id/name/sku/image/
     * quantity/price/bundle_qty/is_free_gift) so every existing consumer
     * works as a drop-in, just with corrected values.
     *
     * Falls back to the raw `items` untouched whenever there's nothing to
     * reconcile against (fulfillment hasn't started yet) or a line is
     * still mid-flight (missing-not-yet-resolved, substitute still
     * pending/rejected) — nothing about the customer's order has actually
     * changed yet for those, so showing anything else would be wrong.
     */
    public function getEffectiveItemsAttribute(): array
    {
        $items = $this->items ?? [];
        $fulfillment = $this->fulfillmentItems;

        if ($fulfillment->isEmpty()) {
            return $items;
        }

        $byIndex = $fulfillment->keyBy('item_index');

        return collect($items)->flatMap(function (array $item, int $index) use ($byIndex) {
            $fi = $byIndex->get($index);
            if (! $fi) {
                return [$item];
            }

            return match (true) {
                // Fully resolved via one or more confirmed substitutes, no
                // refund needed — status is only ever 'substituted' once
                // remainingShortfallQty() hit 0 (see
                // OrderFulfillmentItem::applyApprovedSubstituteToOrder()).
                $fi->status === 'substituted' && $fi->customer_approval_status === 'approved' => $this->effectiveItemsForResolvedItem($item, $fi),
                // Resolved via an explicit refund — possibly on top of one
                // or more substitutes that already covered part of it
                // first (same renderer handles both: picked portion,
                // every confirmed substitute, then whatever's still
                // refunded).
                $fi->status === 'refunded' => $this->effectiveItemsForResolvedItem($item, $fi),
                // picked_qty > 0 here means this was a 'partial_review' item
                // (some already secured during picking) that ended up with
                // no substitute — that portion was genuinely delivered, so
                // it keeps showing as a normal line; only the shortfall
                // (what refunded_amount/shortfallQty() actually cover) is
                // marked unavailable. picked_qty 0 is the plain 'missing'
                // case this already handled.
                $fi->status === 'partial' => [[
                    ...$item,
                    'name'     => ($item['name'] ?? '') . " (توفر {$fi->picked_qty} فقط — تم رد باقي المبلغ)",
                    'quantity' => $fi->picked_qty,
                ]],
                default => [$item],
            };
        })->values()->all();
    }

    /**
     * May expand one ordered line into several effective lines: the
     * portion still coming from the original product (if any was picked
     * before any substitute was proposed), one line per substitute
     * CONFIRMED for this item's shortfall (real catalog product or an
     * ad-hoc one QC entered for this order only — there may be several),
     * and a refunded remainder if nothing covered the rest of the
     * shortfall either.
     */
    private function effectiveItemsForResolvedItem(array $item, OrderFulfillmentItem $fi): array
    {
        $lines = [];

        if ($fi->picked_qty > 0) {
            $lines[] = [...$item, 'quantity' => $fi->picked_qty];
        }

        $substitutedQty = 0;
        foreach ($fi->substitutes as $sub) {
            $substitutedQty += $sub->substitute_qty;
            $subProduct = $sub->substituteProduct;
            $lines[] = [
                ...$item,
                // Null id for an ad-hoc substitute — it isn't a real
                // catalog product, and falling back to the original item's
                // id would wrongly credit its sales to a product that was
                // never actually delivered.
                'id'       => $subProduct?->id,
                'name'     => ($subProduct?->name ?? $sub->substitute_name) . ' (بديل عن: ' . ($item['name'] ?? '') . ')',
                'sku'      => $subProduct ? ($subProduct->barcode ?: $subProduct->sku) : $sub->substitute_barcode,
                'image'    => $subProduct?->main_image_url,
                'price'    => (float) $sub->substitute_price,
                'quantity' => $sub->substitute_qty,
            ];
        }

        if ($fi->status === 'refunded') {
            $remainder = max(0, $fi->ordered_qty - $fi->picked_qty - $substitutedQty);
            if ($remainder > 0) {
                $lines[] = [
                    ...$item,
                    'name'     => ($item['name'] ?? '') . ' (غير متوفر — تم استرجاع المبلغ)',
                    'price'    => 0,
                    'quantity' => $remainder,
                ];
            }
        }

        return $lines ?: [$item];
    }
}
