<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Models\Product;
use Illuminate\Http\Request;

class CouponController extends Controller
{
    // GET /api/v2/coupons/validate?code=X&subtotal=Y&product_ids=1,2,3&quantities=2,1,1
    public function validateCode(Request $request)
    {
        $code = strtoupper(trim((string) $request->query('code', '')));
        $subtotal = (float) $request->query('subtotal', 0);
        $productIds = array_values(array_filter(explode(',', (string) $request->query('product_ids', ''))));
        $quantities = array_values(array_filter(explode(',', (string) $request->query('quantities', ''))));

        if ($code === '') {
            return response()->json(['message' => 'كود الكوبون مطلوب'], 422);
        }

        // Prices/sale status are always the catalog's own, looked up here —
        // never trusted from the client — same principle as OrderController.
        // A missing quantity for a given id (older client, or a mismatched
        // array) falls back to 1 rather than dropping the line entirely.
        $products = Product::whereIn('id', $productIds)->get()->keyBy('id');
        $items = collect($productIds)->map(function ($id, $i) use ($products, $quantities) {
            $product = $products->get((int) $id);
            if (! $product) {
                return null;
            }
            return [
                'id'         => (int) $id,
                'price'      => (float) ($product->sale_price ?? $product->regular_price),
                'quantity'   => (int) ($quantities[$i] ?? 1),
                'is_on_sale' => $product->is_on_sale,
            ];
        })->filter()->values()->all();

        $resolved = Coupon::resolveForOrder($code, $subtotal, $items);
        $coupon = $resolved['coupon'];

        if (! $coupon) {
            $status = $resolved['error'] === 'كود الخصم غير صحيح' ? 404 : 422;
            return response()->json(['message' => $resolved['error']], $status);
        }

        $discountAmount = $resolved['discount_amount'];

        return response()->json([
            'valid' => true,
            'code' => $coupon->code,
            'description' => $coupon->description,
            'type' => $coupon->type,
            'amount' => $coupon->amount,
            'free_shipping' => $coupon->free_shipping,
            'exclude_sale_items' => $coupon->exclude_sale_items,
            'min_order_value' => $coupon->min_order_value,
            'max_order_value' => $coupon->max_order_value,
            'expires_at' => $coupon->expires_at?->toDateString(),
            'discount_amount' => $discountAmount,
        ]);
    }
}
