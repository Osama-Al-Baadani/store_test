<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\Customer;
use App\Models\CustomerAuthToken;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use App\Notifications\NewOrderNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Regression tests for the holes closed on 2026-10-05: order/customer data
 * readable by sequential id with no login, client-trusted free-gift pricing,
 * unlimited welcome coupons, ignored idempotency keys, and a webhook that
 * dropped a successful payment arriving after a failed attempt.
 */
class OrderSecurityTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = '0551234567';

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        // Order::notifyStaff() looks these roles up by name.
        Role::create(['name' => 'super_admin', 'guard_name' => 'web']);
        Role::create(['name' => 'موظف طلبات', 'guard_name' => 'web']);
        config(['services.paymob.secret_key' => 'sk', 'services.paymob.public_key' => 'pk', 'services.paymob.hmac_secret' => 'hmac']);
        \App\Models\AppSetting::current()->update(['cod_enabled' => true]);
        Http::fake(['ksa.paymob.com/*' => Http::response(['client_secret' => 'cs_test', 'intention_order_id' => 9001])]);
    }

    private function product(array $attrs = []): Product
    {
        static $n = 0;
        $n++;
        return Product::create(array_merge([
            'name' => "منتج $n",
            'slug' => "p-$n",
            'regular_price' => 100,
            'stock_status' => 'instock',
            'is_active' => true,
        ], $attrs));
    }

    private function orderPayload(array $items, array $extra = []): array
    {
        return array_merge([
            'customer_name' => 'عميل',
            'customer_phone' => self::PHONE,
            'address' => 'الرياض',
            'city' => 'الرياض',
            'subtotal' => 100,
            'delivery_fee' => 0,
            'total' => 100,
            'payment_method' => 'cod',
            'items' => $items,
        ], $extra);
    }

    private function token(): string
    {
        $c = Customer::create(['first_name' => 'عميل', 'phone' => self::PHONE, 'email' => 'a@b.c']);
        return CustomerAuthToken::issue($c->id, self::PHONE);
    }

    /**
     * Regression for a role-name mismatch found 2026-10-31: notifyStaff()
     * used to look up a role ('قسم الطلبات') that doesn't exist in the real
     * Shield roles table — only 'موظف طلبات' does — so staff notifications
     * for new orders were silently never delivered to anyone but
     * super_admin. This proves a real 'موظف طلبات' staff member now
     * actually receives it.
     */
    public function test_order_confirmation_notifies_staff_under_the_real_role_name(): void
    {
        $staff = User::create(['name' => 'موظف', 'email' => 'staff@test.local', 'password' => bcrypt('x')]);
        $staff->assignRole('موظف طلبات');

        $p = $this->product();
        $this->postJson('/api/paymob-orders/create', $this->orderPayload([['id' => $p->id, 'quantity' => 1]]))->assertOk();

        Notification::assertSentTo($staff, NewOrderNotification::class);
    }

    /**
     * Regression for the 2026-10-31 finding: production's real role is
     * 'قسم الطلبات', not 'موظف طلبات' — this must notify correctly (not
     * throw RoleDoesNotExist) in an environment where ONLY the production
     * name exists, with no 'موظف طلبات' role at all.
     */
    public function test_order_confirmation_notifies_staff_under_the_production_role_name(): void
    {
        Role::create(['name' => 'قسم الطلبات', 'guard_name' => 'web']);
        $staff = User::create(['name' => 'موظف', 'email' => 'staff2@test.local', 'password' => bcrypt('x')]);
        $staff->assignRole('قسم الطلبات');

        $p = $this->product();
        $this->postJson('/api/paymob-orders/create', $this->orderPayload([['id' => $p->id, 'quantity' => 1]]))->assertOk();

        Notification::assertSentTo($staff, NewOrderNotification::class);
    }

    /** Neither candidate role exists at all — must not throw, just notify no one. */
    public function test_order_confirmation_does_not_throw_when_no_staff_role_exists_yet(): void
    {
        \Spatie\Permission\Models\Role::where('name', 'موظف طلبات')->delete();
        $p = $this->product();

        $this->postJson('/api/paymob-orders/create', $this->orderPayload([['id' => $p->id, 'quantity' => 1]]))->assertOk();
    }

    public function test_order_is_not_readable_by_id_alone(): void
    {
        $p = $this->product();
        $res = $this->postJson('/api/paymob-orders/create', $this->orderPayload([['id' => $p->id, 'quantity' => 1]]))->assertOk();
        $id = $res->json('order_id');
        $key = $res->json('access_key');
        $this->assertNotEmpty($key);

        $this->getJson("/api/paymob-orders/$id")->assertStatus(401);
        $this->getJson("/api/paymob-orders/$id/status")->assertStatus(401);
        $this->getJson("/api/paymob-orders/$id?key=wrong")->assertStatus(401);
        $this->getJson("/api/paymob-orders/$id?key=$key")->assertOk()->assertJsonPath('id', $id);
        $this->getJson("/api/paymob-orders/$id/status", ['X-Order-Key' => $key])->assertOk();
        // Owner's own login still works without the key.
        $this->getJson("/api/paymob-orders/$id", ['Authorization' => 'Bearer ' . $this->token()])->assertOk();
        // access_key never leaks through the detail endpoint itself.
        $this->getJson("/api/paymob-orders/$id?key=$key")->assertJsonMissingPath('access_key');
    }

    public function test_order_list_and_customer_profile_need_a_login(): void
    {
        $token = $this->token();
        $id = Customer::first()->id;

        $this->getJson('/api/paymob-orders?phone=' . self::PHONE)->assertStatus(401);
        $this->getJson('/api/paymob-orders?phone=' . self::PHONE, ['Authorization' => "Bearer $token"])->assertOk();
        $this->getJson("/api/customers/$id")->assertStatus(401);
        $this->getJson("/api/customers/$id", ['Authorization' => "Bearer $token"])->assertOk();
        // Same number written differently is still the owner.
        $this->getJson('/api/addresses?phone=966551234567', ['Authorization' => "Bearer $token"])->assertOk();

        // Lookup by phone: full profile only for the owner.
        $this->getJson('/api/customers/find?phone=' . self::PHONE)->assertOk()->assertJsonMissingPath('id');
        $this->getJson('/api/customers/find?phone=' . self::PHONE, ['Authorization' => "Bearer $token"])
            ->assertOk()->assertJsonPath('id', $id);
    }

    public function test_fcm_token_needs_the_phone_owner(): void
    {
        $this->postJson('/api/fcm-token', ['phone' => self::PHONE, 'fcm_token' => 'x'])->assertStatus(401);
        $this->postJson('/api/fcm-token', ['phone' => self::PHONE, 'fcm_token' => 'x'], ['Authorization' => 'Bearer ' . $this->token()])->assertOk();
    }

    public function test_account_deletion_removes_the_account_and_its_push_token(): void
    {
        $auth = ['Authorization' => 'Bearer ' . $this->token()];
        $id = Customer::first()->id;
        $this->postJson('/api/fcm-token', ['phone' => self::PHONE, 'fcm_token' => 'x'], $auth)->assertOk();

        $this->deleteJson("/api/customers/$id")->assertStatus(401);
        $this->deleteJson("/api/customers/$id", [], $auth)->assertOk();

        $this->assertNull(Customer::find($id));
        $this->assertSame(0, \DB::table('customer_fcm_tokens')->where('phone', self::PHONE)->count());
        // The session token died with the account.
        $this->getJson("/api/customers/$id", $auth)->assertStatus(401);
    }

    public function test_wallet_credit_route_is_gone(): void
    {
        $token = $this->token();
        $id = Customer::first()->id;
        $this->postJson("/api/wallet/$id/credit", ['amount' => 1000], ['Authorization' => "Bearer $token"])
            ->assertNotFound();
        $this->assertEquals(0, (float) Customer::first()->wallet_balance);
    }

    public function test_free_gift_flag_cannot_make_any_item_free(): void
    {
        $p = $this->product(['regular_price' => 500]);
        $this->postJson('/api/paymob-orders/create', $this->orderPayload([
            ['id' => $p->id, 'quantity' => 3, 'is_free_gift' => true],
        ]))->assertStatus(422);
        $this->assertSame(0, Order::count());
    }

    public function test_the_real_configured_gift_is_still_free(): void
    {
        $gift = $this->product(['slug' => 'gift', 'regular_price' => 30]);
        \App\Models\AppSetting::current()->update(['gift_product_id' => $gift->id]);
        $paid = $this->product(['regular_price' => 250]);
        $this->postJson('/api/paymob-orders/create', $this->orderPayload([
            ['id' => $paid->id, 'quantity' => 1],
            ['id' => $gift->id, 'quantity' => 1, 'is_free_gift' => true],
        ]))->assertOk();
        $this->assertEquals(250, (float) Order::first()->subtotal);
    }

    public function test_welcome_gift_is_free_on_first_order_only(): void
    {
        $gift = $this->product(['slug' => 'wgift', 'regular_price' => 40]);
        $paid = $this->product(['regular_price' => 50]);
        \App\Models\AppSetting::current()->update([
            'welcome_offer_active' => true,
            'welcome_offer_type' => 'gift',
            'welcome_offer_gift_product_id' => $gift->id,
        ]);
        $items = [['id' => $paid->id, 'quantity' => 1], ['id' => $gift->id, 'quantity' => 1, 'is_free_gift' => true]];

        $this->postJson('/api/paymob-orders/create', $this->orderPayload($items))->assertOk();
        $this->assertEquals(50, (float) Order::first()->subtotal);
        $this->postJson('/api/paymob-orders/create', $this->orderPayload($items))->assertStatus(422);
    }

    public function test_stock_decrements_on_cod_order_and_rejects_a_second_order_for_the_last_unit(): void
    {
        $p = $this->product(['stock_quantity' => 1]);
        $this->postJson('/api/paymob-orders/create', $this->orderPayload([['id' => $p->id, 'quantity' => 1]]))
            ->assertOk();
        $this->assertSame(0, $p->fresh()->stock_quantity);
        $this->assertSame('outofstock', $p->fresh()->stock_status);
        $this->assertSame(1, Order::count());

        // Same product, now out of stock — rejected, no second order created.
        $this->postJson('/api/paymob-orders/create', $this->orderPayload([['id' => $p->id, 'quantity' => 1]]))
            ->assertStatus(422);
        $this->assertSame(1, Order::count());
        $this->assertSame(0, $p->fresh()->stock_quantity, 'rejected order must not touch stock further');
    }

    public function test_untracked_stock_product_is_never_blocked_or_decremented(): void
    {
        // stock_quantity left null (the product() helper's default) — never
        // stock-tracked, so an order for any quantity goes through untouched.
        $p = $this->product();
        $this->postJson('/api/paymob-orders/create', $this->orderPayload([['id' => $p->id, 'quantity' => 50]]))
            ->assertOk();
        $this->assertNull($p->fresh()->stock_quantity);
        $this->assertSame('instock', $p->fresh()->stock_status);
    }

    public function test_hidden_or_sold_out_products_are_rejected(): void
    {
        $out = $this->product(['stock_status' => 'outofstock']);
        $hidden = $this->product(['is_active' => false]);
        $this->postJson('/api/paymob-orders/create', $this->orderPayload([['id' => $out->id, 'quantity' => 1]]))->assertStatus(422);
        $this->postJson('/api/paymob-orders/create', $this->orderPayload([['id' => $hidden->id, 'quantity' => 1]]))->assertStatus(422);
    }

    public function test_welcome_coupon_only_applies_to_a_first_order(): void
    {
        $p = $this->product();
        Coupon::create(['code' => 'WELCOME-AAAA1111', 'type' => 'percent', 'amount' => 20, 'is_active' => true]);
        Coupon::create(['code' => 'WELCOME-BBBB2222', 'type' => 'percent', 'amount' => 20, 'is_active' => true]);

        $this->postJson('/api/paymob-orders/create', $this->orderPayload([['id' => $p->id, 'quantity' => 1]], ['coupon_code' => 'WELCOME-AAAA1111']))
            ->assertOk();
        $this->assertEquals(20, (float) Order::first()->discount);

        $this->postJson('/api/paymob-orders/create', $this->orderPayload([['id' => $p->id, 'quantity' => 1]], ['coupon_code' => 'WELCOME-BBBB2222']))
            ->assertStatus(422);
    }

    public function test_per_customer_coupon_limit_is_enforced(): void
    {
        $p = $this->product();
        Coupon::create(['code' => 'ONCE', 'type' => 'fixed', 'amount' => 10, 'is_active' => true, 'usage_limit_per_customer' => 1]);
        $this->postJson('/api/paymob-orders/create', $this->orderPayload([['id' => $p->id, 'quantity' => 1]], ['coupon_code' => 'ONCE']))->assertOk();
        $this->postJson('/api/paymob-orders/create', $this->orderPayload([['id' => $p->id, 'quantity' => 1]], ['coupon_code' => 'ONCE']))->assertStatus(422);
    }

    public function test_cod_retry_with_same_idempotency_key_returns_the_same_order(): void
    {
        $p = $this->product();
        $payload = $this->orderPayload([['id' => $p->id, 'quantity' => 1]], ['idempotency_key' => 'k-1']);
        $a = $this->postJson('/api/paymob-orders/create', $payload)->assertOk()->json('order_id');
        $b = $this->postJson('/api/paymob-orders/create', $payload)->assertOk()->json('order_id');
        $this->assertSame($a, $b);
        $this->assertSame(1, Order::count());
    }

    public function test_card_coupon_is_only_counted_once_paid_and_late_success_is_not_dropped(): void
    {
        $p = $this->product(['stock_quantity' => 5]);
        Coupon::create(['code' => 'CARD10', 'type' => 'fixed', 'amount' => 10, 'is_active' => true]);
        $id = $this->postJson('/api/paymob-orders/create', $this->orderPayload(
            [['id' => $p->id, 'quantity' => 1]],
            ['payment_method' => 'card', 'coupon_code' => 'CARD10'],
        ))->assertOk()->json('order_id');
        $this->assertSame(0, Coupon::first()->times_used, 'opening the payment page must not use up the coupon');
        $this->assertSame(5, $p->fresh()->stock_quantity, 'a card order must not touch stock before payment succeeds');

        // Declined attempt first…
        $this->postJson('/api/webhooks/paymob', $this->webhook(txn: 1, success: false))->assertOk();
        $this->assertSame('failed', Order::find($id)->status);
        $this->assertSame(5, $p->fresh()->stock_quantity, 'a declined attempt must not touch stock');
        // …then the customer retries in the same checkout and it succeeds.
        $this->postJson('/api/webhooks/paymob', $this->webhook(txn: 2, success: true))->assertOk();
        $this->assertSame('paid', Order::find($id)->status);
        $this->assertSame(1, Coupon::first()->times_used);
        $this->assertSame(4, $p->fresh()->stock_quantity, 'stock decrements exactly once, on the successful webhook');

        // A replay of the success is a no-op.
        $this->postJson('/api/webhooks/paymob', $this->webhook(txn: 2, success: true))->assertOk();
        $this->assertSame(1, Coupon::first()->times_used);
        $this->assertSame('paid', Payment::first()->status);
        $this->assertSame(4, $p->fresh()->stock_quantity, 'a replayed webhook must not decrement stock again');
    }

    public function test_referral_redeem_needs_the_new_customers_own_login(): void
    {
        $referrer = Customer::create(['first_name' => 'داعي', 'phone' => '0559999999', 'email' => 'r@x.y']);
        \App\Models\AppSetting::current()->update(['referral_reward_referrer' => 10]);

        // Anonymous redeem for a made-up phone: rejected, nobody credited.
        $this->postJson('/api/referral/redeem', ['phone' => '0511111111', 'code' => $referrer->referral_code])->assertStatus(401);
        $this->assertEquals(0, (float) $referrer->fresh()->wallet_balance);

        // The new customer themself, logged in: works once.
        $token = $this->token();
        $this->postJson('/api/referral/redeem', ['phone' => self::PHONE, 'code' => $referrer->referral_code], ['Authorization' => "Bearer $token"])->assertOk();
        $this->assertEquals(10, (float) $referrer->fresh()->wallet_balance);
        $this->postJson('/api/referral/redeem', ['phone' => self::PHONE, 'code' => $referrer->referral_code], ['Authorization' => "Bearer $token"])->assertStatus(422);
    }

    public function test_existing_customer_with_orders_cannot_redeem_a_referral(): void
    {
        $referrer = Customer::create(['first_name' => 'داعي', 'phone' => '0559999999', 'email' => 'r@x.y']);
        $p = $this->product();
        $this->postJson('/api/paymob-orders/create', $this->orderPayload([['id' => $p->id, 'quantity' => 1]]))->assertOk();
        $this->postJson('/api/referral/redeem', ['phone' => self::PHONE, 'code' => $referrer->referral_code], ['Authorization' => 'Bearer ' . $this->token()])
            ->assertStatus(422);
    }

    public function test_delivery_fee_follows_the_zone_promos_the_app_shows(): void
    {
        $p = $this->product(['regular_price' => 50]);
        \App\Models\AppSetting::current()->update([
            'delivery_fee' => 30, 'free_shipping_threshold' => 0, 'free_delivery_near_branch_enabled' => false,
            // Isolate zone-promo behavior from the separate "first N orders
            // free" perk (on by default) — it would otherwise make every
            // never-before-seen phone in this test free regardless of zone.
            'free_delivery_first_orders_count' => 0,
        ]);
        $zone = \App\Models\DeliveryZone::create(['name' => 'الرياض', 'cities' => ['الرياض'], 'base_fee' => 19, 'free_threshold' => 150, 'is_active' => true, 'sort_order' => 0]);
        $fee = function (array $extra = [], ?array $items = null) use ($p) {
            $id = $this->postJson('/api/paymob-orders/create', $this->orderPayload($items ?? [['id' => $p->id, 'quantity' => 1]], $extra))->assertOk()->json('order_id');
            return (float) Order::find($id)->delivery_fee;
        };

        $this->assertEquals(19, $fee(), 'zone base fee');
        $this->assertEquals(19, $fee(['city' => 'Riyadh']), 'English city name still matches the Arabic zone');
        $this->assertEquals(0, $fee(['city' => 'Riyadh'], [['id' => $p->id, 'quantity' => 3]]), 'zone free threshold, English city');
        $this->assertEquals(30, $fee(['city' => 'جدة']), 'no zone → general fee');

        $zone->update(['promo_active' => true, 'promo_type' => 'schedule', 'promo_start' => now()->subDay(), 'promo_end' => now()->addDay()]);
        $this->assertEquals(0, $fee(), 'scheduled free-delivery promo');

        $zone->update(['promo_type' => 'first_order']);
        $this->assertEquals(19, $fee(), 'first-order promo: this phone already ordered above');
        $this->assertEquals(0, $fee(['customer_phone' => '0577777777']), 'first-order promo: new customer');
    }

    public function test_app_review_demo_login_only_for_the_configured_phone(): void
    {
        // Off unless configured: the code is random.
        $this->postJson('/api/otp/send', ['phone' => '0503240216'])->assertOk();
        $this->postJson('/api/otp/verify', ['phone' => '0503240216', 'code' => '0000'])->assertStatus(401);

        config(['services.app_review.phone' => '0503240216', 'services.app_review.code' => '0000']);
        $this->travel(2)->minutes(); // past the per-phone resend limit
        $this->postJson('/api/otp/send', ['phone' => '0503240216'])->assertOk();
        $this->postJson('/api/otp/verify', ['phone' => '0503240216', 'code' => '0000'])
            ->assertOk()->assertJsonStructure(['auth_token']);

        // Every other number still gets a random code.
        $this->postJson('/api/otp/send', ['phone' => '0598765432'])->assertOk();
        $this->postJson('/api/otp/verify', ['phone' => '0598765432', 'code' => '0000'])->assertStatus(401);
    }

    public function test_card_checkout_offers_apple_pay_and_falls_back_to_cards_only(): void
    {
        config(['services.paymob.card_integration_id' => 111, 'services.paymob.apple_integration_id' => 222]);
        $p = $this->product();
        // Fresh fakes per stage — setUp's catch-all stub would otherwise win.
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['ksa.paymob.com/*' => Http::response(['client_secret' => 'cs', 'intention_order_id' => 1])]);
        $this->postJson('/api/paymob-orders/create', $this->orderPayload([['id' => $p->id, 'quantity' => 1]], ['payment_method' => 'card']))->assertOk();
        Http::assertSent(fn ($r) => $r['payment_methods'] === [111, 222]);

        // PayMob rejects the Apple Pay integration → retried with cards only, checkout still works.
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['ksa.paymob.com/*' => Http::sequence()
            ->push(['detail' => 'invalid integration'], 400)
            ->push(['client_secret' => 'cs2', 'intention_order_id' => 2])]);
        $this->postJson('/api/paymob-orders/create', $this->orderPayload([['id' => $p->id, 'quantity' => 1]], ['payment_method' => 'card']))
            ->assertOk()->assertJsonPath('client_secret', 'cs2');
    }

    public function test_english_name_fill_never_overwrites_an_admin_entered_name(): void
    {
        $p1 = Product::forceCreate(['id' => 7807, 'name' => 'مياة افا', 'slug' => 'a', 'regular_price' => 1, 'is_active' => true]);
        $p2 = Product::forceCreate(['id' => 10559, 'name' => 'صابون', 'name_en' => 'Admin Typed Name', 'slug' => 'b', 'regular_price' => 1, 'is_active' => true]);
        $this->artisan('catalog:fill-english-names')->assertSuccessful();
        $this->assertSame('Ava Water 20 × 200 ml', $p1->fresh()->name_en);
        $this->assertSame('Admin Typed Name', $p2->fresh()->name_en);
    }

    private function webhook(int $txn, bool $success): array
    {
        $obj = [
            'amount_cents' => 9000, 'created_at' => '2026-10-05T10:00:00', 'currency' => 'SAR',
            'error_occured' => false, 'has_parent_transaction' => false, 'id' => $txn,
            'integration_id' => 1, 'is_3d_secure' => true, 'is_auth' => false, 'is_capture' => false,
            'is_refunded' => false, 'is_standalone_payment' => true, 'is_voided' => false,
            'order' => ['id' => 9001], 'owner' => 1, 'pending' => false,
            'source_data' => ['pan' => '1234', 'sub_type' => 'Visa', 'type' => 'card'],
            'success' => $success,
        ];
        $fields = ['amount_cents', 'created_at', 'currency', 'error_occured', 'has_parent_transaction', 'id',
            'integration_id', 'is_3d_secure', 'is_auth', 'is_capture', 'is_refunded', 'is_standalone_payment',
            'is_voided', 'order', 'owner', 'pending', 'source_data.pan', 'source_data.sub_type', 'source_data.type', 'success'];
        $concat = '';
        foreach ($fields as $f) {
            $v = $f === 'order' ? $obj['order']['id'] : (str_contains($f, '.') ? $obj[explode('.', $f)[0]][explode('.', $f)[1]] : $obj[$f]);
            $concat .= is_bool($v) ? ($v ? 'true' : 'false') : $v;
        }
        return ['obj' => $obj, 'hmac' => hash_hmac('sha512', $concat, 'hmac')];
    }
}
