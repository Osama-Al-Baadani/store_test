<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\AuthorizesCustomer;
use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\Customer;
use App\Models\CustomerAuthToken;
use App\Models\Order;
use App\Services\FcmService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class CustomerController extends Controller
{
    use AuthorizesCustomer;

    private function woo(): \Illuminate\Http\Client\PendingRequest
    {
        return Http::withBasicAuth(
            config('services.woocommerce.key'),
            config('services.woocommerce.secret')
        )->baseUrl(rtrim(config('services.woocommerce.url'), '/') . '/wp-json/wc/v3/')
         ->asJson();
    }

    // GET /api/customers/find?phone=05xxxxxxxx
    public function findByPhone(Request $request)
    {
        $phone = $request->query('phone');
        if (!$phone) return response()->json(['message' => 'phone required'], 422);

        $normalized = preg_replace('/^(00966|\+966|0)/', '', $phone);
        $localPhone = "0$normalized";

        // Only count completed/paid orders — pending/cancelled orders don't disqualify a first-time promo
        $hasOrders = Order::whereIn('status', ['paid', 'shipped', 'delivered', 'confirmed', 'cod'])
            ->where('customer_phone', 'like', "%$normalized")
            ->exists();

        // Full profile (id, name, email, wallet balance) only for the
        // owner of that phone — anyone else, including a logged-in
        // customer typing someone else's number into the checkout form,
        // learns at most the first-order promo flag.
        $ownerPhone = $this->verifiedPhone($request);
        $isOwner = $ownerPhone !== null
            && static::normalizePhoneForAuth($ownerPhone) === static::normalizePhoneForAuth($localPhone);

        $customer = Customer::where('phone', $localPhone)->first();
        if ($customer && !$isOwner) {
            return response()->json([
                'has_previous_orders' => $hasOrders || $customer->has_previous_orders,
            ]);
        }
        if ($customer) {
            $data = $customer->toApiArray();
            $data['has_previous_orders'] = $hasOrders || $customer->has_previous_orders;
            return response()->json($data);
        }

        // No account — still return the orders flag so the client can check
        if ($hasOrders) {
            return response()->json(['has_previous_orders' => true]);
        }

        return response()->json(null);
    }

    // GET /api/wallet/{id}
    public function walletBalance(Request $request, int $id)
    {
        $this->authorizeCustomer($request, $id);

        $customer = Customer::find($id);
        if (!$customer) return response()->json(['message' => 'العميل غير موجود'], 404);

        return response()->json(['balance' => $customer->wallet_balance]);
    }

    // POST /api/wallet/{id}/credit
    public function walletCredit(Request $request, int $id)
    {
        $this->authorizeCustomer($request, $id);
        $request->validate(['amount' => 'required|numeric|min:0.01', 'note' => 'nullable|string']);

        $customer = Customer::find($id);
        if (!$customer) return response()->json(['message' => 'العميل غير موجود'], 404);

        $customer->increment('wallet_balance', $request->amount);
        $balance = $customer->fresh()->wallet_balance;

        $fcmToken = DB::table('customer_fcm_tokens')->where('phone', $customer->phone)->value('fcm_token');
        if ($fcmToken) {
            rescue(fn () => (new FcmService())->sendToDevice(
                $fcmToken,
                '💰 تم إضافة رصيد للمحفظة',
                "تمت إضافة {$request->amount} ر.س إلى محفظتك. رصيدك الحالي: {$balance} ر.س",
                ['type' => 'wallet', 'route' => '/profile'],
            ));
        }

        return response()->json(['balance' => $balance]);
    }

    // POST /api/fcm-token
    public function saveFcmToken(Request $request)
    {
        $request->validate([
            'phone'     => 'required|string',
            'fcm_token' => 'required|string',
        ]);
        // Without this, anyone could register their own device against any
        // customer's phone and start receiving that customer's order and
        // wallet notifications.
        $this->authorizeCustomerPhone($request, $request->phone);

        DB::table('customer_fcm_tokens')->updateOrInsert(
            ['phone' => $request->phone],
            ['fcm_token' => $request->fcm_token, 'updated_at' => now(), 'created_at' => now()],
        );

        return response()->json(['ok' => true]);
    }

    // POST /api/wallet/{id}/debit
    public function walletDebit(Request $request, int $id)
    {
        $this->authorizeCustomer($request, $id);
        $request->validate(['amount' => 'required|numeric|min:0.01', 'note' => 'nullable|string']);

        $customer = Customer::find($id);
        if (!$customer) return response()->json(['message' => 'العميل غير موجود'], 404);

        if ($customer->wallet_balance < $request->amount) {
            return response()->json(['message' => 'الرصيد غير كافٍ'], 422);
        }

        $customer->decrement('wallet_balance', $request->amount);

        return response()->json(['balance' => $customer->fresh()->wallet_balance]);
    }

    // POST /api/customers
    public function createCustomer(Request $request)
    {
        $data = $request->validate([
            'first_name' => 'required|string|max:255',
            'phone'      => 'required|string|max:20',
            'email'      => 'nullable|email|max:255',
        ]);

        $existing = Customer::where('phone', $data['phone'])->first();
        if ($existing) {
            return response()->json(['code' => 'customer_exists', 'message' => 'الحساب موجود مسبقاً'], 400);
        }

        $customer = Customer::create($data);
        return response()->json($customer->toApiArray(), 201);
    }

    // GET /api/orders/{id}
    // Still WooCommerce-backed — only reachable for the small number of
    // pre-existing orders that already carry a woo_order_id from before
    // orders went fully native. No order created from now on ever gets
    // one, so this naturally goes unused as those age out.
    //
    // Nothing here used to verify the caller actually owned this order —
    // any id could be substituted to read/edit/cancel someone else's. The
    // local `orders` row mirrored at migration time (used below for the
    // delivery_status override) is also our only record of who it
    // belongs to, so it doubles as the ownership check: no mirror, no way
    // to prove ownership, so it's treated as not found rather than let
    // through.
    public function getOrder(Request $request, $id)
    {
        $local = Order::where('woo_order_id', (string) $id)->first();
        if (!$local) {
            return response()->json(['message' => 'الطلب غير موجود'], 404);
        }
        $this->authorizeCustomerPhone($request, $local->customer_phone);

        $res  = $this->woo()->get("orders/$id");
        $data = $res->json();

        // Override WooCommerce status with our delivery_status if admin has set it
        if ($local->delivery_status) {
            $data['status'] = $local->delivery_status;
        }

        return response()->json($data, $res->status());
    }

    // PUT /api/orders/{id}/items  — update line item quantities (quantity=0 removes item)
    public function updateOrderItems($id, Request $request)
    {
        $local = Order::where('woo_order_id', (string) $id)->first();
        if (!$local) {
            return response()->json(['message' => 'الطلب غير موجود'], 404);
        }
        $this->authorizeCustomerPhone($request, $local->customer_phone);

        $res = $this->woo()->put("orders/$id", [
            'line_items' => $request->input('line_items', []),
        ]);
        return response()->json($res->json(), $res->status());
    }

    // DELETE /api/orders/{id}  — cancel a WooCommerce order
    public function cancelOrder(Request $request, $id)
    {
        $local = Order::where('woo_order_id', (string) $id)->first();
        if (!$local) {
            return response()->json(['message' => 'الطلب غير موجود'], 404);
        }
        $this->authorizeCustomerPhone($request, $local->customer_phone);

        $res = $this->woo()->put("orders/$id", ['status' => 'cancelled']);
        return response()->json($res->json(), $res->status());
    }

    // PUT /api/customers/{id}
    public function updateCustomer(Request $request, int $id)
    {
        $this->authorizeCustomer($request, $id);

        $customer = Customer::find($id);
        if (!$customer) return response()->json(['message' => 'العميل غير موجود'], 404);

        $data = $request->validate([
            'first_name' => 'sometimes|string|max:255',
            'last_name'  => 'sometimes|nullable|string|max:255',
            'email'      => 'sometimes|nullable|email|max:255',
        ]);

        $customer->update($data);

        return response()->json($customer->fresh()->toApiArray());
    }

    // GET /api/customers/{id}
    public function getCustomer(Request $request, int $id)
    {
        $this->authorizeCustomer($request, $id);

        $customer = Customer::find($id);
        if (!$customer) return response()->json(['message' => 'العميل غير موجود'], 404);

        return response()->json($customer->toApiArray());
    }

    // DELETE /api/customers/{id} — irreversible, so this one requires strict
    // (not lenient) proof of ownership via the OTP-issued bearer token.
    public function deleteCustomer(Request $request, int $id)
    {
        $this->authorizeCustomer($request, $id);

        $customer = Customer::find($id);
        if (!$customer) return response()->json(['message' => 'العميل غير موجود'], 404);

        CustomerAuthToken::where('customer_id', $id)->delete();
        \App\Models\CustomerAddress::where('phone', $customer->phone)->delete();
        // Without this the deleted customer's device kept receiving push
        // notifications addressed to that phone (App Store guideline 5.1.1(v)
        // expects account deletion to actually remove the account's data).
        DB::table('customer_fcm_tokens')->where('phone', $customer->phone)->delete();
        $customer->delete();

        return response()->json(['ok' => true]);
    }

    // GET /api/welcome-offer
    public function welcomeOffer()
    {
        $s = AppSetting::current();
        if (!$s->welcome_offer_active) {
            return response()->json(['active' => false]);
        }
        return response()->json([
            'active'            => true,
            'type'              => $s->welcome_offer_type,
            'discount_percent'  => $s->welcome_offer_discount_percent,
            'discount_amount'   => $s->welcome_offer_discount_amount,
            'min_order'         => $s->welcome_offer_discount_min_order,
            'expiry_days'       => $s->welcome_offer_expiry_days,
            'gift_product_id'   => $s->welcome_offer_gift_product_id,
            'gift_product_name' => $s->welcome_offer_gift_product_name,
            'gift_image'        => $s->welcome_offer_gift_image,
        ]);
    }

    // POST /api/welcome-offer/generate-coupon
    public function generateWelcomeCoupon(Request $request)
    {
        $request->validate(['phone' => 'nullable|string|max:20']);

        $s = AppSetting::current();
        if (!$s->welcome_offer_active || !in_array($s->welcome_offer_type, ['discount', 'fixed_discount'])) {
            return response()->json(['message' => 'offer not active'], 422);
        }

        $phone = $request->phone;

        // One welcome coupon per phone, ever — enforced by the unique
        // index on welcome_offer_claims.phone, not just this check, so a
        // race between two simultaneous requests still can't both succeed.
        if ($phone && \App\Models\WelcomeOfferClaim::where('phone', $phone)->exists()) {
            return response()->json(['message' => 'سبق أن استخدمت العرض الترحيبي'], 422);
        }

        $isFixed = $s->welcome_offer_type === 'fixed_discount';
        $code = 'WELCOME-' . strtoupper(Str::random(8));
        $expiry = now()->addDays($s->welcome_offer_expiry_days);

        // Created locally (not via WooCommerce) so it validates against the same
        // /v2/coupons/validate endpoint the app and website already use.
        \App\Models\Coupon::create([
            'code' => $code,
            'description' => 'كوبون العرض الترحيبي',
            'type' => $isFixed ? 'fixed' : 'percent',
            'amount' => $isFixed ? $s->welcome_offer_discount_amount : $s->welcome_offer_discount_percent,
            'min_order_value' => $s->welcome_offer_discount_min_order > 0 ? $s->welcome_offer_discount_min_order : null,
            'usage_limit' => 1,
            'usage_limit_per_customer' => 1,
            'expires_at' => $expiry,
            'is_active' => true,
        ]);

        if ($phone) {
            try {
                \App\Models\WelcomeOfferClaim::create(['phone' => $phone, 'coupon_code' => $code]);
            } catch (\Illuminate\Database\QueryException $e) {
                // Unique-constraint hit — another request for the same phone
                // won the race. The coupon row above is still harmless
                // (single-use, tied to this phone's session only).
                return response()->json(['message' => 'سبق أن استخدمت العرض الترحيبي'], 422);
            }
        }

        return response()->json([
            'code'       => $code,
            'type'       => $isFixed ? 'fixed_discount' : 'discount',
            'percent'    => $s->welcome_offer_discount_percent,
            'amount'     => $s->welcome_offer_discount_amount,
            'expires_at' => $expiry->format('Y-m-d'),
            'min_order'  => $s->welcome_offer_discount_min_order,
        ]);
    }
}
