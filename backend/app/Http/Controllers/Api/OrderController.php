<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\InsufficientStockException;
use App\Http\Controllers\Api\Concerns\AuthorizesCustomer;
use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Services\WhatsAppService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class OrderController extends Controller
{
    use AuthorizesCustomer;

    /**
     * POST /api/paymob-orders/create
     *
     * Creates an internal order then obtains a PayMob client_secret via the
     * Intention API. The Flutter app opens PayMob's hosted checkout in a WebView
     * using the returned client_secret + public_key.
     */
    public function create(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'customer_name'    => 'required|string|max:255',
            'customer_phone'   => 'required|string|max:30',
            'customer_email'   => 'nullable|email|max:255',
            'address'          => 'required|string|max:500',
            'city'             => 'required|string|max:100',
            'subtotal'         => 'required|numeric|min:0',
            'delivery_fee'     => 'required|numeric|min:0',
            'discount'         => 'nullable|numeric|min:0',
            'wallet_amount'    => 'nullable|numeric|min:0',
            'payment_method'   => 'nullable|in:card,cod',
            'cod_fee'          => 'nullable|numeric|min:0',
            'total'            => 'required|numeric|min:1',
            'notes'            => 'nullable|string|max:1000',
            'delivery_type'    => 'nullable|string|max:100',
            'lat'              => 'nullable|numeric',
            'lng'              => 'nullable|numeric',
            'woo_customer_id'  => 'nullable|integer',
            // 'app' or 'web' — which client placed the order, for support/CS
            // context. Not trusted for anything beyond display.
            'source'           => 'nullable|in:app,web',
            // Sent by the app only (PackageInfo.fromPlatform() at the moment
            // of this exact order) — which OS and which release, for support
            // triage ("do customers on iOS 1.4.0 hit X"). Always null from
            // the website.
            'app_platform'     => 'nullable|in:ios,android',
            'app_version'      => 'nullable|string|max:20',
            // Sent by browser clients (the website) so PayMob can redirect the
            // customer back after payment — the app instead stays on its own
            // in-app WebView and never needs this. Just the base path; the
            // order id is appended below once it exists.
            'return_url_base'  => 'nullable|url|max:500',
            'coupon_code'      => 'nullable|string|max:100',
            'idempotency_key'  => 'nullable|string|max:100',
            'items'            => 'required|array|min:1',
            'items.*.id'       => 'required|integer',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.is_free_gift' => 'nullable|boolean',
        ], [
            // PayMob (and most card networks) can't process a sub-1-SAR
            // charge — the default English validator message for this is
            // confusing shown raw in an Arabic-only app.
            'total.min' => 'الحد الأدنى لإجمالي الطلب 1 ر.س',
            'items.min' => 'السلة فارغة',
        ]);

        if ($validator->fails()) {
            // The app only ever surfaces `message` on a non-2xx response
            // (woo_service.dart's _checkStatus) — without this it fell back
            // to a bare "خطأ 422", which is what a sub-1-SAR total (a card
            // payment floor PayMob itself requires) showed the customer
            // instead of an understandable reason.
            return response()->json([
                'message' => $validator->errors()->first(),
                'errors'  => $validator->errors(),
            ], 422);
        }

        // Retry of a checkout attempt this server already handled (the app
        // resends the same key when a response was lost on the way back).
        // The app used to send this all along, but nothing here read it.
        if ($request->filled('idempotency_key')) {
            $previous = Order::where('idempotency_key', $request->idempotency_key)
                ->where('customer_phone', $request->customer_phone)
                ->latest('id')
                ->first();
            if ($previous) {
                if ($previous->payment_method === 'cod' && $previous->status === 'cod') {
                    return response()->json($this->createdResponse($previous, ['payment_method' => 'cod']));
                }
                if ($previous->status === 'paid') {
                    return response()->json(['message' => 'تم دفع هذا الطلب مسبقاً — تجده في صفحة طلباتي'], 409);
                }
                // An unpaid card attempt: its PayMob intention can't be
                // handed out again, so it's retired and a fresh one is made
                // below. If it does turn out to have been paid, the
                // webhook still flips it to 'paid' regardless.
                if ($previous->status === 'pending') {
                    $previous->update(['status' => 'failed']);
                }
            }
        }

        // The client only ever sends {id, quantity} — snapshot the rest
        // (name/sku/image/price) from the catalog now, at order time, so the
        // admin panel and customer-facing PDF have something to show and the
        // order keeps the price actually charged even if the product's price
        // changes or the product is edited/deleted later.
        $products = Product::whereIn('id', collect($request->items)->pluck('id'))
            ->get()->keyBy('id');

        $missingIds = collect($request->items)->pluck('id')->diff($products->keys());
        if ($missingIds->isNotEmpty()) {
            return response()->json(['message' => 'أحد المنتجات في طلبك لم يعد متوفراً'], 422);
        }

        // Hidden or sold-out products used to be accepted here as long as
        // the id existed — the catalog API hides them, but a stale cart (or
        // a hand-built request) could still order them. Quantity vs. tracked
        // stock is checked here too as a fast, non-locking UX rejection —
        // the authoritative, race-safe check is the transaction below
        // (Product::decrementStockForItems), this just avoids making someone
        // fill the whole checkout form first for a cart that was already
        // short.
        $unavailable = $products->first(function ($p) use ($request) {
            if (! $p->is_active || $p->stock_status === 'outofstock') {
                return true;
            }
            if ($p->stock_quantity !== null) {
                $qty = collect($request->items)->firstWhere('id', $p->id)['quantity'] ?? 0;
                if ($p->stock_quantity < $qty) {
                    return true;
                }
            }
            return false;
        });
        if ($unavailable) {
            return response()->json([
                'message' => "المنتج \"{$unavailable->name}\" غير متوفر حالياً — احذفه من السلة وحاول مرة أخرى",
            ], 422);
        }

        // Prices are always the catalog's own, snapshotted now — never a
        // number the client sends — so a tampered request can't buy at an
        // arbitrary price. A free-gift line (promo mechanic, not yet backed
        // by any server-side legitimacy check) is priced at 0 the same way
        // the client used to assume unilaterally, just enforced here now too.
        $items = collect($request->items)->map(function ($item) use ($products) {
            $product = $products->get($item['id']);
            $isFreeGift = (bool) ($item['is_free_gift'] ?? false);
            return [
                'id'       => $item['id'],
                'name'     => $product->name,
                'sku'      => $product->sku,
                'image'    => $product->main_image_url,
                'quantity'   => $item['quantity'],
                'price'      => $isFreeGift ? 0.0 : (float) ($product->sale_price ?? $product->regular_price),
                'is_free_gift' => $isFreeGift,
                'is_on_sale' => $product->is_on_sale,
                // "1+1"/"1+2" bundle deal, if this product was one — so CS
                // and the customer's own PDF both know it applied at order
                // time, even if the deal is edited/removed later.
                'bundle_qty' => $product->bundle_qty,
            ];
        })->all();

        $subtotal = round(collect($items)->sum(fn ($i) => $i['price'] * $i['quantity']), 2);

        $settings = AppSetting::current();

        // A free-gift line used to be priced at 0 on the client's word
        // alone — any request could mark every item is_free_gift and order
        // the whole cart for free. It's only honored now for exactly the two
        // promos the app itself can put in a cart (one gift at most, qty 1):
        //  - the spend-threshold gift (app-config's `gift` block, same
        //    defaults): the configured product, on a cart reaching the minimum;
        //  - the welcome-offer gift (welcome popup, type 'gift'): its
        //    configured product, on this phone's first order only.
        $giftLines = collect($items)->where('is_free_gift', true);
        if ($giftLines->isNotEmpty()) {
            $gift = $giftLines->first();
            $giftId = (int) $gift['id'];

            $thresholdGiftOk = (bool) ($settings->gift_enabled ?? true)
                && $giftId === (int) ($settings->gift_product_id ?? 175115)
                && $subtotal >= (float) ($settings->gift_min_amount ?? 200.0);

            $welcomeGiftOk = $settings->welcome_offer_active
                && $settings->welcome_offer_type === 'gift'
                && $giftId === (int) $settings->welcome_offer_gift_product_id
                && ! Order::phoneHasCountedOrders((string) $request->customer_phone);

            if ($giftLines->count() > 1
                || (int) $gift['quantity'] !== 1
                || (! $thresholdGiftOk && ! $welcomeGiftOk)) {
                return response()->json([
                    'message' => 'الهدية المجانية غير متاحة لهذا الطلب — حدّث السلة وحاول مرة أخرى',
                ], 422);
            }
        }

        $discount = 0.0;
        $couponCode = null;
        $freeShipping = false;
        if ($request->filled('coupon_code')) {
            $resolved = Coupon::resolveForOrder(
                $request->coupon_code,
                $subtotal,
                $items,
            );
            if (! $resolved['coupon']) {
                return response()->json(['message' => $resolved['error']], 422);
            }

            // Neither of these was enforced anywhere before: the per-customer
            // limit field existed but was never read, and welcome coupons
            // (handed to anyone who opens the app) could be generated and
            // used over and over by the same customer.
            $couponError = $this->couponUsageError($resolved['coupon'], (string) $request->customer_phone);
            if ($couponError) {
                return response()->json(['message' => $couponError], 422);
            }
            $discount = $resolved['discount_amount'];
            $couponCode = $resolved['coupon']->code;
            $freeShipping = $resolved['coupon']->free_shipping;
        }

        $isCod = $request->input('payment_method') === 'cod';
        $deliveryFee = $freeShipping ? 0.0 : $this->resolveDeliveryFee(
            $settings,
            (string) $request->city,
            $request->filled('lat') ? (float) $request->lat : null,
            $request->filled('lng') ? (float) $request->lng : null,
            $subtotal,
            (string) $request->customer_phone,
        );
        // Snapshotted now (not recomputed later) so it stays correct even
        // if the limit setting changes afterward — only set when the fee
        // was actually zeroed by THIS perk, not a coupon's free_shipping or
        // a zone/near-branch promo that happened to also land on 0.
        $freeDeliveryRank = (!$freeShipping && Order::qualifiesForFirstOrdersFreeDelivery((string) $request->customer_phone))
            ? Order::countedOrderCountForPhone((string) $request->customer_phone) + 1
            : null;
        $codFee = ($isCod && $settings->cod_fee_enabled) ? (float) $settings->cod_fee_amount : 0.0;
        $total = max(0, round($subtotal + $deliveryFee + $codFee - $discount, 2));
        if ($isCod && !$settings->cod_enabled) {
            return response()->json(['message' => 'الدفع عند الاستلام غير متاح حالياً'], 422);
        }
        // `total` min:1 above only checks the client's own number — the
        // recomputed one (e.g. a 100% coupon) can still land below what
        // PayMob will accept for a card charge.
        if (! $isCod && $total < 1) {
            return response()->json(['message' => 'الحد الأدنى للدفع بالبطاقة 1 ر.س — اختر الدفع عند الاستلام'], 422);
        }

        $gps = ($request->filled('lat') && $request->filled('lng'))
            ? $request->lat . ',' . $request->lng
            : null;

        $orderData = [
            'access_key'      => \Illuminate\Support\Str::random(40),
            'idempotency_key' => $request->idempotency_key,
            'customer_name'   => $request->customer_name,
            'customer_phone'  => $request->customer_phone,
            'customer_email'  => $request->customer_email,
            'address'         => $request->address,
            'city'            => $request->city,
            'subtotal'        => $subtotal,
            'delivery_fee'    => $deliveryFee,
            'free_delivery_order_number' => $freeDeliveryRank,
            'discount'        => $discount,
            'coupon_code'     => $couponCode,
            'wallet_amount'   => $request->wallet_amount ?? 0,
            'cod_fee'         => $codFee,
            'woo_customer_id' => $request->woo_customer_id,
            'source'          => $request->source,
            'app_platform'    => $request->app_platform,
            'app_version'     => $request->app_version,
            'delivery_type'   => $request->delivery_type,
            'gps_coordinates' => $gps,
            'total'           => $total,
            // Cash on delivery needs no online payment step — it's confirmed
            // immediately, unlike a card order which stays 'pending' until
            // PayMob's webhook fires.
            'status'          => $isCod ? 'cod' : 'pending',
            'payment_method'  => $isCod ? 'cod' : 'card',
            'notes'           => $request->notes,
            'items'           => $items,
        ];

        if ($isCod) {
            // No money has moved yet for COD, so a stock shortfall can
            // reject the order outright — decrement (or bail) inside the
            // same transaction as the order row itself, never leaving an
            // order on the books for stock that wasn't actually there.
            // Card orders commit at the webhook instead (see PaymentController)
            // because by then the charge has already gone through.
            try {
                $order = DB::transaction(function () use ($orderData, $items) {
                    $shortfalls = Product::decrementStockForItems($items);
                    if ($shortfalls) {
                        throw new InsufficientStockException($shortfalls);
                    }
                    return Order::create($orderData);
                });
            } catch (InsufficientStockException $e) {
                $short = $e->shortfalls[0]['product'];
                return response()->json([
                    'message' => "الكمية المتوفرة من \"{$short->name}\" غير كافية الآن — حدّث السلة وحاول مرة أخرى",
                ], 422);
            }

            // "أول طلب" promo eligibility should flip true the moment a
            // qualifying order is actually placed — a COD order qualifies
            // immediately (status is 'cod' from creation, no separate
            // payment-confirmation step). This was computed correctly by
            // CustomerController::findByPhone() but never actually
            // persisted anywhere, so the stored column stayed false forever
            // regardless of real order history.
            Customer::where('phone', $order->customer_phone)
                ->update(['has_previous_orders' => true]);

            if ($couponCode) {
                Coupon::where('code', $couponCode)->increment('times_used');
            }

            $order->notifyStaff();
            app(WhatsAppService::class)->sendOrderConfirmation($order->customer_phone, $order->customer_name, $order->order_number);

            return response()->json($this->createdResponse($order, ['payment_method' => 'cod']));
        }

        $order = Order::create($orderData);

        $amountCents = (int) round($order->total * 100);

        // ── PayMob Intention API ──────────────────────────────────────────────
        // PayMob's API is region-scoped: accept.paymob.com is Egypt's server,
        // which rejects a Saudi-issued key ("Authentication credentials were
        // not provided") because the merchant simply isn't registered there.
        // This merchant's keys are sau_sk_live_/sau_pk_live_ (KSA), so the
        // request has to go to PayMob's KSA endpoint instead.
        $createIntention = fn (array $paymentMethods) => Http::timeout(30)
            ->withHeaders(['Authorization' => 'Token ' . config('services.paymob.secret_key')])
            ->post('https://ksa.paymob.com/v1/intention/', [
                'amount'            => $amountCents,
                'currency'          => config('services.paymob.currency', 'SAR'),
                // Shows up as "Merchant Order ID" in PayMob's dashboard —
                // `extras` below is free-form data PayMob stores but doesn't
                // surface in that column, so this is the field that actually
                // makes a transaction traceable back to our order number.
                'special_reference' => (string) $order->id,
                'payment_methods'   => $paymentMethods,
                'items'           => [[
                    'name'        => 'طلب #' . $order->id,
                    'amount'      => $amountCents,
                    'description' => 'طلب شراء من المخازن الاقتصادية',
                    'quantity'    => 1,
                ]],
                'billing_data' => [
                    'apartment'    => 'NA',
                    'floor'        => 'NA',
                    'building'     => 'NA',
                    'postal_code'  => 'NA',
                    'last_name'    => 'NA',
                    'state'        => 'NA',
                    'first_name'   => $order->customer_name,
                    'street'       => $order->address,
                    'email'        => $order->customer_email ?? 'guest@storeseco.com',
                    'phone_number' => $order->customer_phone,
                    'city'         => $order->city,
                    'country'      => 'SAU',
                ],
                'customer' => [
                    'first_name'   => $order->customer_name,
                    'last_name'    => 'NA',
                    'email'        => $order->customer_email ?? 'guest@storeseco.com',
                    'phone_number' => $order->customer_phone,
                ],
                'extras' => ['internal_order_id' => (string) $order->id],
                // "with transaction details included as query parameters" per
                // PayMob's docs — the redirect itself is only a UX nicety
                // (bring the customer back to the site), never trusted as
                // payment confirmation. That still only comes from the
                // HMAC-verified webhook via the status-polling endpoint.
                // The access key rides in the path, not a query string —
                // PayMob appends its own transaction query params to this
                // URL, which would mangle a `?key=` already on it.
                ...($request->filled('return_url_base') ? [
                    'redirection_url' => rtrim($request->return_url_base, '/') . '/' . $order->id . '/' . $order->access_key,
                ] : []),
            ]);

        // Cards (Visa/Mastercard/mada) plus Apple Pay. Only the card
        // integration used to be sent, so PayMob's page never offered Apple
        // Pay even though the account has it and the app advertises it. If
        // PayMob rejects the Apple Pay integration (wrong id, not enabled for
        // this merchant), retry with cards alone rather than fail every card
        // checkout over it.
        $cardId  = (int) config('services.paymob.card_integration_id');
        $appleId = (int) config('services.paymob.apple_integration_id');
        $methods = array_values(array_unique(array_filter([$cardId, $appleId])));
        $intentionRes = $createIntention($methods);
        if (! $intentionRes->successful() && count($methods) > 1) {
            Log::warning('PayMob intention with Apple Pay rejected — retrying with cards only', ['body' => $intentionRes->body()]);
            $intentionRes = $createIntention([$cardId]);
        }

        if (!$intentionRes->successful()) {
            $order->update(['status' => 'failed']);
            Log::error('PayMob intention failed', ['body' => $intentionRes->body()]);
            return response()->json(['message' => 'فشل التواصل مع بوابة الدفع'], 500);
        }

        // No coupon usage counted here for card orders any more — it was
        // counted the moment the PayMob page opened, so a declined or
        // abandoned payment still burned a single-use (e.g. welcome)
        // coupon. PaymentController::webhook() counts it on success.

        $intentionData = $intentionRes->json();
        $clientSecret = $intentionData['client_secret'];

        Payment::create([
            'order_id'        => $order->id,
            // PayMob's own order reference — this is what the webhook sends
            // back as `obj.order`, and the ONLY thing PaymentController::
            // webhook() matches a payment by. Left as '' before, which meant
            // no webhook for any card payment could ever find its Payment
            // row (always a 404) — confirmed order history had every card
            // order stuck on 'pending' forever regardless of integration.
            'paymob_order_id' => (string) ($intentionData['intention_order_id'] ?? ''),
            'status'          => 'pending',
            'payment_method'  => 'card',
            'amount'          => $order->total,
            'currency'        => config('services.paymob.currency', 'SAR'),
            'paymob_response' => ['client_secret_prefix' => substr($clientSecret, 0, 20)],
        ]);

        return response()->json($this->createdResponse($order, [
            'client_secret' => $clientSecret,
            'public_key'    => config('services.paymob.public_key'),
            'amount'        => $amountCents,
        ]));
    }

    /** Shape returned to the creator of an order — the only place access_key is ever handed out. */
    private function createdResponse(Order $order, array $extra): array
    {
        return [
            'order_id'      => $order->id,
            'order_number'  => $order->order_number,
            'access_key'    => $order->access_key,
            'free_delivery' => $this->freeDeliveryInfo($order),
            ...$extra,
        ];
    }

    /**
     * What the confirmation screen (app + website) needs to tell the
     * customer about this specific order's free-delivery perk — "this was
     * your free order 3 of 5" — without a second round trip. `limit` reads
     * the CURRENT setting (not snapshotted), same as the app-config
     * endpoint already does, since it's only shown alongside an
     * already-snapshotted order_number for context, not used to recompute
     * eligibility.
     */
    private function freeDeliveryInfo(Order $order): array
    {
        return [
            'applied'      => $order->free_delivery_order_number !== null,
            'order_number' => $order->free_delivery_order_number,
            'limit'        => (int) (AppSetting::current()->free_delivery_first_orders_count ?? 0),
        ];
    }

    private function couponUsageError(Coupon $coupon, string $phone): ?string
    {
        $phoneOrders = Order::countedOrdersForPhone($phone);
        if (! $phoneOrders) return null;

        if (str_starts_with($coupon->code, 'WELCOME-') && (clone $phoneOrders)->exists()) {
            return 'العرض الترحيبي متاح للطلب الأول فقط';
        }

        if ($coupon->usage_limit_per_customer !== null
            && (clone $phoneOrders)->where('coupon_code', $coupon->code)->count() >= $coupon->usage_limit_per_customer) {
            return 'سبق أن استخدمت هذا الكود الحد الأقصى المسموح';
        }

        return null;
    }

    public function status(Request $request, $orderId)
    {
        $order = Order::with('payment')->find($orderId);
        if (!$order) {
            return response()->json(['message' => 'الطلب غير موجود'], 404);
        }
        $this->authorizeOrderAccess($request, $order);

        return response()->json([
            'order_id'      => $order->id,
            'order_number'  => $order->order_number,
            'status'        => $order->status,
            'woo_order_id'  => $order->woo_order_id,
            'free_delivery' => $this->freeDeliveryInfo($order),
        ]);
    }

    /**
     * POST /api/paymob-orders/{id}/cancel
     * Self-service cancellation — the customer can cancel their own order
     * within 10 minutes of placing it; after that, or once it's past
     * preparing, it's staff-only via the admin panel (customer service
     * handles it from there). The 10-minute window is enforced here, not
     * just hidden in the app UI, so it can't be bypassed by a stale client.
     */
    public function cancel(Request $request, int $orderId)
    {
        $order = Order::find($orderId);
        if (!$order) {
            return response()->json(['message' => 'الطلب غير موجود'], 404);
        }
        $this->authorizeOrderAccess($request, $order);

        if (in_array($order->status, ['cancelled', 'failed'])) {
            return response()->json(['message' => 'الطلب ملغى مسبقاً'], 422);
        }
        if (in_array($order->delivery_status, ['shipped', 'delivered'])) {
            return response()->json(['message' => 'تم شحن الطلب بالفعل — تواصل مع خدمة العملاء لإلغائه'], 422);
        }
        if ($order->created_at->diffInMinutes(now()) > 10) {
            return response()->json(['message' => 'انتهت مهلة الإلغاء الذاتي (10 دقائق) — تواصل مع خدمة العملاء لإلغاء الطلب'], 422);
        }

        $order->update(['status' => 'cancelled', 'delivery_status' => 'cancelled']);

        return response()->json(['message' => 'تم إلغاء الطلب بنجاح']);
    }

    /**
     * GET /api/paymob-orders?phone=05xxxxxxxx
     * Lists a customer's own locally-created (native PayMob) orders, keyed
     * by phone like AddressController — not customer_id, since orders carry
     * no reliable link to a `customers` row (woo_customer_id is a distinct,
     * unrelated id space: a prior version of this endpoint compared it
     * directly against the authenticated customer's real id and could
     * never have matched anything real). Separate from
     * CustomerController::getOrders, which lists the older
     * WooCommerce-proxied orders. A customer who has ordered through both
     * flows needs both endpoints for now.
     */
    public function index(Request $request)
    {
        $phone = $request->query('phone');
        if (!$phone) {
            return response()->json(['message' => 'phone required'], 422);
        }
        $this->authorizeCustomerPhone($request, $phone);

        $orders = Order::where('customer_phone', $phone)
            ->orderByDesc('created_at')
            ->get();

        return response()->json($orders->map(fn ($o) => $this->transform($o))->values());
    }

    /**
     * GET /api/paymob-orders/{id}
     * Full detail for one locally-created order (line items included) —
     * `status()` above stays minimal/fast since it's polled every few
     * seconds during checkout.
     */
    public function show(Request $request, $orderId)
    {
        $order = Order::find($orderId);
        if (!$order) {
            return response()->json(['message' => 'الطلب غير موجود'], 404);
        }
        $this->authorizeOrderAccess($request, $order);

        return response()->json($this->transform($order));
    }

    /**
     * GET /api/delivery-eligibility?phone=05xxxxxxxx
     * Lets a client (currently the website's checkout form; the app can
     * start calling this too once it's updated) ask "would this phone's
     * next order get free delivery?" BEFORE placing it, so the displayed
     * estimate can match what resolveDeliveryFee() will actually charge.
     * Public/no-auth like /welcome-offer — nothing sensitive, just a count
     * derived from a phone number — but throttled since it's an
     * unauthenticated phone-keyed lookup.
     */
    public function deliveryEligibility(Request $request)
    {
        $phone = (string) $request->query('phone', '');
        if ($phone === '') {
            return response()->json(['message' => 'phone required'], 422);
        }

        $limit = (int) (AppSetting::current()->free_delivery_first_orders_count ?? 0);
        $count = Order::countedOrderCountForPhone($phone);

        return response()->json([
            'eligible'  => Order::qualifiesForFirstOrdersFreeDelivery($phone),
            'remaining' => max(0, $limit - $count),
        ]);
    }

    /**
     * Same precedence as the app (cartDeliveryFeeProvider) and the
     * website (delivery.ts): near-branch first, if the customer shared
     * their location and is within radius, then a city-matched zone, then
     * the store's general fallback. Never the delivery_fee a client sends.
     */
    private function resolveDeliveryFee(AppSetting $s, string $city, ?float $lat, ?float $lng, float $subtotal, string $phone = ''): float
    {
        // Takes priority over every other delivery-fee rule below (branch
        // proximity, zone promos, general threshold) — a customer still
        // inside their free first-N-orders window gets free delivery
        // regardless of where they are.
        if (Order::qualifiesForFirstOrdersFreeDelivery($phone)) {
            return 0.0;
        }

        if ($s->free_delivery_near_branch_enabled && $lat !== null && $lng !== null) {
            $earthRadius = 6371;
            $dLat = deg2rad($lat - $s->branch_lat);
            $dLng = deg2rad($lng - $s->branch_lng);
            $a = sin($dLat / 2) ** 2
                + cos(deg2rad($s->branch_lat)) * cos(deg2rad($lat)) * sin($dLng / 2) ** 2;
            $distanceKm = 2 * $earthRadius * asin(sqrt($a));

            if ($distanceKm <= ($s->free_delivery_radius_km ?? 5)) {
                if ($s->near_branch_free_threshold !== null && $subtotal >= $s->near_branch_free_threshold) {
                    return 0.0;
                }
                return (float) ($s->near_branch_delivery_fee ?? 0);
            }
        }

        // The app sends the city exactly as OpenStreetMap names it in the
        // customer's language — "Riyadh" in English — while zones are set up
        // in Arabic. An exact match missed every English-language order and
        // dropped it to the general fee without the zone's free threshold.
        $city = static::canonicalCity($city);
        $zone = DeliveryZone::where('is_active', true)
            ->get()
            ->first(fn ($z) => collect($z->cities ?? [])->map(fn ($c) => static::canonicalCity((string) $c))->contains($city));

        if ($zone) {
            // promo_type is 'schedule' or 'first_order' (the only two the
            // panel offers) — this used to check for 'free_delivery', which
            // nothing ever sets, so a free-delivery promo the app showed the
            // customer was never actually applied and they were charged.
            if ($zone->isPromoActive()) {
                if ($zone->promo_type === 'schedule') return 0.0;
                if ($zone->promo_type === 'first_order' && ! Order::phoneHasCountedOrders($phone)) return 0.0;
            }
            if ($zone->free_threshold > 0 && $subtotal >= $zone->free_threshold) {
                return 0.0;
            }
            return (float) $zone->base_fee;
        }

        // General fallback, with the store-wide free-shipping threshold the
        // app already applies here.
        if ($s->free_shipping_threshold > 0 && $subtotal >= $s->free_shipping_threshold) {
            return 0.0;
        }
        return (float) $s->delivery_fee;
    }

    private const CITY_ALIASES = [
        'riyadh' => 'الرياض', 'ar riyadh' => 'الرياض', 'al riyadh' => 'الرياض',
        'jeddah' => 'جدة', 'jiddah' => 'جدة', 'mecca' => 'مكة المكرمة', 'makkah' => 'مكة المكرمة',
        'medina' => 'المدينة المنورة', 'madinah' => 'المدينة المنورة', 'al madinah' => 'المدينة المنورة',
        'dammam' => 'الدمام', 'khobar' => 'الخبر', 'al khobar' => 'الخبر', 'dhahran' => 'الظهران',
        'taif' => 'الطائف', 'tabuk' => 'تبوك', 'buraydah' => 'بريدة', 'abha' => 'أبها',
        'hail' => 'حائل', 'jazan' => 'جازان', 'najran' => 'نجران', 'al kharj' => 'الخرج',
        'diriyah' => 'الدرعية', 'ad diriyah' => 'الدرعية',
    ];

    /** One spelling per city, so an English or Arabic name matches the same zone. */
    private static function canonicalCity(string $city): string
    {
        $c = trim(preg_replace('/\s+/u', ' ', $city));
        $c = preg_replace('/^(منطقة|محافظة|مدينة)\s+/u', '', $c);
        $key = strtolower(str_replace(['-', "'"], [' ', ''], $c));
        return self::CITY_ALIASES[$key] ?? $c;
    }

    protected function transform(Order $order): array
    {
        return [
            'id'              => $order->id,
            'order_number'    => $order->order_number,
            // Only set on the handful of pre-existing orders migrated from
            // WooCommerce — every order placed through paymob-orders/create
            // is null here. The app uses this (not its own numeric `id`,
            // which every order has either way) to tell a legacy order
            // apart from a native one, e.g. to pick the right cancel
            // endpoint.
            'woo_order_id'    => $order->woo_order_id,
            'status'          => $order->status,
            'delivery_status' => $order->delivery_status,
            'customer_name'   => $order->customer_name,
            'customer_phone'  => $order->customer_phone,
            'address'         => $order->address,
            'city'            => $order->city,
            'subtotal'        => (float) $order->subtotal,
            'delivery_fee'    => (float) $order->delivery_fee,
            'free_delivery'   => $this->freeDeliveryInfo($order),
            'cod_fee'         => (float) $order->cod_fee,
            'discount'        => (float) $order->discount,
            'total'           => (float) $order->total,
            'payment_method'  => $order->payment_method,
            'notes'           => $order->notes,
            'items'           => $order->effective_items ?? [],
            'created_at'      => $order->created_at?->toIso8601String(),
        ];
    }

}
