<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Coupon extends Model
{
    protected $fillable = [
        'code',
        'description',
        'type',
        'amount',
        'min_order_value',
        'max_order_value',
        'usage_limit',
        'usage_limit_per_customer',
        'times_used',
        'free_shipping',
        'exclude_sale_items',
        'expires_at',
        'is_active',
    ];

    protected $casts = [
        'amount' => 'float',
        'min_order_value' => 'float',
        'max_order_value' => 'float',
        'usage_limit' => 'integer',
        'usage_limit_per_customer' => 'integer',
        'times_used' => 'integer',
        'free_shipping' => 'boolean',
        'exclude_sale_items' => 'boolean',
        'expires_at' => 'date',
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::saving(function (Coupon $coupon) {
            if ($coupon->code) {
                $coupon->code = Str::upper(Str::trim($coupon->code));
            }
        });
    }

    public function categories()
    {
        return $this->belongsToMany(Category::class, 'coupon_category');
    }

    public function products()
    {
        return $this->belongsToMany(Product::class, 'coupon_product');
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function hasReachedUsageLimit(): bool
    {
        return $this->usage_limit !== null && $this->times_used >= $this->usage_limit;
    }

    /**
     * Single source of truth for "is this code usable on this cart, and for
     * how much" — used both by the /v2/coupons/validate live preview and by
     * OrderController::create() to compute the actual charge server-side.
     * Never trust a discount/total the client sends; always re-derive it
     * from here against a server-computed subtotal.
     *
     * `$subtotal` still gates min/max order value against the *whole* cart —
     * that's correctly about total spend. The discount itself is computed
     * against `$items` instead, so a coupon restricted to specific
     * products/categories only discounts those lines, not the full cart,
     * and `exclude_sale_items` actually excludes already-discounted lines.
     *
     * @param  array<array{id:int, price:float, quantity:int, is_on_sale?:bool}>  $items
     * @return array{coupon: ?self, discount_amount: float, error: ?string}
     */
    public static function resolveForOrder(string $code, float $subtotal, array $items = []): array
    {
        $code = Str::upper(Str::trim($code));
        $coupon = static::where('code', $code)->first();

        if (! $coupon || ! $coupon->is_active) {
            return ['coupon' => null, 'discount_amount' => 0, 'error' => 'كود الخصم غير صحيح'];
        }

        if ($coupon->isExpired()) {
            return ['coupon' => null, 'discount_amount' => 0, 'error' => 'انتهت صلاحية كود الخصم'];
        }

        if ($coupon->hasReachedUsageLimit()) {
            return ['coupon' => null, 'discount_amount' => 0, 'error' => 'وصل هذا الكود للحد الأقصى من الاستخدام'];
        }

        if ($coupon->min_order_value !== null && $subtotal < $coupon->min_order_value) {
            return [
                'coupon' => null,
                'discount_amount' => 0,
                'error' => 'الحد الأدنى للطلب لاستخدام هذا الكود ' . number_format($coupon->min_order_value, 2) . ' ر.س',
            ];
        }

        if ($coupon->max_order_value !== null && $subtotal > $coupon->max_order_value) {
            return [
                'coupon' => null,
                'discount_amount' => 0,
                'error' => 'هذا الكود صالح للطلبات حتى ' . number_format($coupon->max_order_value, 2) . ' ر.س',
            ];
        }

        $categoryIds = $coupon->categories()->pluck('categories.id')->all();
        $restrictedProductIds = $coupon->products()->pluck('products.id')->all();
        $hasRestriction = count($categoryIds) > 0 || count($restrictedProductIds) > 0;

        // null = unrestricted (every product is eligible); otherwise the
        // exact set of product ids this coupon is allowed to discount.
        $eligibleProductIds = null;
        if ($hasRestriction) {
            $eligibleProductIds = $restrictedProductIds;
            if (count($categoryIds) > 0) {
                $fromCategories = Product::whereHas(
                    'categories',
                    fn ($q) => $q->whereIn('categories.id', $categoryIds)
                )->pluck('id')->all();
                $eligibleProductIds = array_unique(array_merge($eligibleProductIds, $fromCategories));
            }
        }

        // The actual amount the discount is computed against — only lines
        // that match the restriction (if any) and aren't excluded as
        // already-on-sale. Used to be the full `$subtotal` regardless of
        // any of this, so a coupon restricted to one product discounted the
        // whole cart, and exclude_sale_items was never applied at all even
        // though the column has existed since this feature was built.
        $eligibleSubtotal = round(collect($items)->filter(function ($item) use ($eligibleProductIds, $coupon) {
            if ($eligibleProductIds !== null && ! in_array((int) $item['id'], $eligibleProductIds, true)) {
                return false;
            }
            if ($coupon->exclude_sale_items && ! empty($item['is_on_sale'])) {
                return false;
            }
            return true;
        })->sum(fn ($item) => $item['price'] * $item['quantity']), 2);

        if ($eligibleSubtotal <= 0) {
            return ['coupon' => null, 'discount_amount' => 0, 'error' => 'هذا الكود لا يشمل المنتجات الموجودة في سلتك'];
        }

        $discountAmount = $coupon->type === 'percent'
            ? round($eligibleSubtotal * ($coupon->amount / 100), 2)
            : min($coupon->amount, $eligibleSubtotal);

        return ['coupon' => $coupon, 'discount_amount' => $discountAmount, 'error' => null];
    }
}
