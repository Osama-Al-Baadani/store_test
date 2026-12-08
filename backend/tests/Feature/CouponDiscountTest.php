<?php

namespace Tests\Feature;

use App\Models\ApiKey;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Regression tests for Coupon::resolveForOrder() computing the discount
 * against the whole cart instead of just the eligible, non-excluded
 * products/categories a coupon is restricted to.
 */
class CouponDiscountTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = '0551234567';

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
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
        $subtotal = collect($items)->sum(function ($i) {
            $p = Product::find($i['id']);
            return (float) ($p->sale_price ?? $p->regular_price) * $i['quantity'];
        });
        return array_merge([
            'customer_name' => 'عميل',
            'customer_phone' => self::PHONE,
            'address' => 'الرياض',
            'city' => 'الرياض',
            'subtotal' => $subtotal,
            'delivery_fee' => 0,
            'total' => $subtotal,
            'payment_method' => 'cod',
            'items' => $items,
        ], $extra);
    }

    public function test_coupon_restricted_to_one_product_only_discounts_that_product(): void
    {
        $a = $this->product(['regular_price' => 100]);
        $b = $this->product(['regular_price' => 50]);
        $coupon = Coupon::create(['code' => 'ACONLY', 'type' => 'percent', 'amount' => 20, 'is_active' => true]);
        $coupon->products()->attach($a->id);

        $this->postJson('/api/paymob-orders/create', $this->orderPayload(
            [['id' => $a->id, 'quantity' => 1], ['id' => $b->id, 'quantity' => 1]],
            ['coupon_code' => 'ACONLY'],
        ))->assertOk();

        // 20% of 100 (product A only) = 20 — not 20% of the 150 full cart (30).
        $this->assertEquals(20, (float) Order::first()->discount);
    }

    public function test_coupon_restricted_to_a_category_discounts_only_matching_products(): void
    {
        $cat = Category::create(['name' => 'فئة', 'slug' => 'cat']);
        $inCat = $this->product(['regular_price' => 80]);
        $inCat->categories()->attach($cat->id);
        $outCat = $this->product(['regular_price' => 40]);

        $coupon = Coupon::create(['code' => 'CATONLY', 'type' => 'fixed', 'amount' => 100, 'is_active' => true]);
        $coupon->categories()->attach($cat->id);

        $this->postJson('/api/paymob-orders/create', $this->orderPayload(
            [['id' => $inCat->id, 'quantity' => 1], ['id' => $outCat->id, 'quantity' => 1]],
            ['coupon_code' => 'CATONLY'],
        ))->assertOk();

        // Fixed 100 capped at the eligible (in-category) subtotal of 80, not
        // the full 120 cart.
        $this->assertEquals(80, (float) Order::first()->discount);
    }

    public function test_exclude_sale_items_removes_discounted_lines_from_the_discount_base(): void
    {
        $onSale = $this->product(['regular_price' => 100, 'sale_price' => 70]);
        $fullPrice = $this->product(['regular_price' => 60]);
        $coupon = Coupon::create([
            'code' => 'NOSALE', 'type' => 'percent', 'amount' => 10,
            'is_active' => true, 'exclude_sale_items' => true,
        ]);

        $this->postJson('/api/paymob-orders/create', $this->orderPayload(
            [['id' => $onSale->id, 'quantity' => 1], ['id' => $fullPrice->id, 'quantity' => 1]],
            ['coupon_code' => 'NOSALE'],
        ))->assertOk();

        // 10% of 60 (full-price item only) = 6 — the 70 sale item is excluded.
        $this->assertEquals(6, (float) Order::first()->discount);
    }

    public function test_unrestricted_coupon_still_discounts_the_whole_cart(): void
    {
        $a = $this->product(['regular_price' => 100]);
        $b = $this->product(['regular_price' => 50]);
        Coupon::create(['code' => 'ALL10', 'type' => 'percent', 'amount' => 10, 'is_active' => true]);

        $this->postJson('/api/paymob-orders/create', $this->orderPayload(
            [['id' => $a->id, 'quantity' => 1], ['id' => $b->id, 'quantity' => 1]],
            ['coupon_code' => 'ALL10'],
        ))->assertOk();

        $this->assertEquals(15, (float) Order::first()->discount);
    }

    public function test_coupon_rejected_when_cart_has_nothing_eligible(): void
    {
        $cat = Category::create(['name' => 'فئة', 'slug' => 'cat2']);
        $eligible = $this->product(['regular_price' => 100]);
        $eligible->categories()->attach($cat->id);
        $notEligible = $this->product(['regular_price' => 40]);

        $coupon = Coupon::create(['code' => 'CATONLY2', 'type' => 'fixed', 'amount' => 10, 'is_active' => true]);
        $coupon->categories()->attach($cat->id);

        $this->postJson('/api/paymob-orders/create', $this->orderPayload(
            [['id' => $notEligible->id, 'quantity' => 1]],
            ['coupon_code' => 'CATONLY2'],
        ))->assertStatus(422);
    }

    public function test_validate_endpoint_agrees_with_what_the_order_actually_charges(): void
    {
        $a = $this->product(['regular_price' => 100]);
        $b = $this->product(['regular_price' => 50]);
        $coupon = Coupon::create(['code' => 'PARITY', 'type' => 'percent', 'amount' => 15, 'is_active' => true]);
        $coupon->products()->attach($a->id);

        // /v2/* routes are API-key protected (Basic Auth), separate from the
        // customer-login tokens the rest of this test suite uses.
        $apiKey = ApiKey::create(['label' => 'test']);
        $auth = ['Authorization' => 'Basic ' . base64_encode($apiKey->key . ':' . $apiKey->plainSecret)];
        $preview = $this->getJson(
            '/api/v2/coupons/validate?code=PARITY&subtotal=150&product_ids=' . $a->id . ',' . $b->id . '&quantities=1,1',
            $auth,
        )->assertOk()->json('discount_amount');

        $this->postJson('/api/paymob-orders/create', $this->orderPayload(
            [['id' => $a->id, 'quantity' => 1], ['id' => $b->id, 'quantity' => 1]],
            ['coupon_code' => 'PARITY'],
        ))->assertOk();

        $this->assertEquals($preview, (float) Order::first()->discount);
    }
}
