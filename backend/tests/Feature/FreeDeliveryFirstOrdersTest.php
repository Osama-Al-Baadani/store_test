<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * "توصيل مجاني لأول N طلبات" (2026-11-01): a customer's first
 * `AppSetting::free_delivery_first_orders_count` real orders are free to
 * deliver, taking priority over zone/near-branch rules — enforced here at
 * resolveDeliveryFee() (server-authoritative, never the client's number)
 * plus the public eligibility endpoint the website calls to show the same
 * thing before checkout.
 */
class FreeDeliveryFirstOrdersTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = '0551234567';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.paymob.secret_key' => 'sk', 'services.paymob.public_key' => 'pk', 'services.paymob.hmac_secret' => 'hmac']);
        AppSetting::current()->update([
            'cod_enabled' => true,
            'delivery_fee' => 30,
            'free_shipping_threshold' => 0,
            'free_delivery_near_branch_enabled' => false,
            'free_delivery_first_orders_count' => 2,
        ]);
        Http::fake(['ksa.paymob.com/*' => Http::response(['client_secret' => 'cs_test', 'intention_order_id' => 9001])]);
    }

    private function product(): Product
    {
        static $n = 0;
        $n++;
        return Product::create([
            'name' => "منتج $n",
            'slug' => "p-$n",
            'regular_price' => 100,
            'stock_status' => 'instock',
            'is_active' => true,
        ]);
    }

    private function placeOrder(string $phone, array $extra = []): float
    {
        return (float) Order::find($this->placeOrderRaw($phone, $extra)->json('order_id'))->delivery_fee;
    }

    private function placeOrderRaw(string $phone, array $extra = [])
    {
        $p = $this->product();
        return $this->postJson('/api/paymob-orders/create', array_merge([
            'customer_name' => 'عميل',
            'customer_phone' => $phone,
            'address' => 'الرياض',
            'city' => 'الرياض',
            'subtotal' => 100,
            'delivery_fee' => 0,
            'total' => 100,
            'payment_method' => 'cod',
            'items' => [['id' => $p->id, 'quantity' => 1]],
        ], $extra))->assertOk();
    }

    public function test_a_brand_new_phones_first_orders_are_free_up_to_the_limit(): void
    {
        $this->assertEquals(0, $this->placeOrder(self::PHONE), 'order #1 free');
        $this->assertEquals(0, $this->placeOrder(self::PHONE), 'order #2 free (limit is 2)');
        $this->assertEquals(30, $this->placeOrder(self::PHONE), 'order #3 pays the normal fee');
    }

    public function test_cancelled_or_failed_orders_do_not_count_toward_the_limit(): void
    {
        $phone = '0559990001';
        $first = $this->placeOrder($phone);
        $this->assertEquals(0, $first);
        Order::where('customer_phone', $phone)->update(['status' => 'cancelled']);

        // Still counts as "0 real orders so far" since the only one was cancelled.
        $this->assertEquals(0, $this->placeOrder($phone));
        $this->assertEquals(0, $this->placeOrder($phone));
        $this->assertEquals(30, $this->placeOrder($phone), 'now 2 real (non-cancelled) orders exist');
    }

    public function test_disabling_the_setting_turns_off_the_perk(): void
    {
        AppSetting::current()->update(['free_delivery_first_orders_count' => 0]);
        $this->assertEquals(30, $this->placeOrder(self::PHONE));
    }

    public function test_it_overrides_a_zone_fee_that_would_otherwise_apply(): void
    {
        \App\Models\DeliveryZone::create([
            'name' => 'الرياض', 'cities' => ['الرياض'], 'base_fee' => 19,
            'free_threshold' => 0, 'is_active' => true, 'sort_order' => 0,
        ]);
        $this->assertEquals(0, $this->placeOrder(self::PHONE), 'perk beats the zone base fee');
    }

    public function test_eligibility_endpoint_reports_a_new_phone_as_eligible(): void
    {
        $this->getJson('/api/delivery-eligibility?phone=' . self::PHONE)
            ->assertOk()
            ->assertJson(['eligible' => true, 'remaining' => 2]);
    }

    public function test_eligibility_endpoint_reflects_orders_already_placed(): void
    {
        $this->placeOrder(self::PHONE);

        $this->getJson('/api/delivery-eligibility?phone=' . self::PHONE)
            ->assertOk()
            ->assertJson(['eligible' => true, 'remaining' => 1]);

        $this->placeOrder(self::PHONE);

        $this->getJson('/api/delivery-eligibility?phone=' . self::PHONE)
            ->assertOk()
            ->assertJson(['eligible' => false, 'remaining' => 0]);
    }

    public function test_eligibility_endpoint_requires_a_phone(): void
    {
        $this->getJson('/api/delivery-eligibility')->assertStatus(422);
    }

    /** The confirmation-screen data: "this was your free order N of LIMIT". */
    public function test_create_response_reports_this_orders_free_delivery_rank(): void
    {
        $this->placeOrderRaw(self::PHONE)
            ->assertJson(['free_delivery' => ['applied' => true, 'order_number' => 1, 'limit' => 2]]);

        $this->placeOrderRaw(self::PHONE)
            ->assertJson(['free_delivery' => ['applied' => true, 'order_number' => 2, 'limit' => 2]]);

        $this->placeOrderRaw(self::PHONE)
            ->assertJson(['free_delivery' => ['applied' => false, 'order_number' => null, 'limit' => 2]]);
    }

    /** A free order's rank is snapshotted — later orders/limit changes don't retroactively alter it. */
    public function test_free_delivery_order_number_is_snapshotted_on_the_order(): void
    {
        $first = $this->placeOrderRaw(self::PHONE);
        $id = $first->json('order_id');
        $accessKey = $first->json('access_key');

        AppSetting::current()->update(['free_delivery_first_orders_count' => 5]);
        $this->placeOrder(self::PHONE);
        $this->placeOrder(self::PHONE);

        $this->assertEquals(1, Order::find($id)->free_delivery_order_number);

        $this->getJson('/api/paymob-orders/' . $id, ['X-Order-Key' => $accessKey])
            ->assertOk()
            ->assertJson(['free_delivery' => ['applied' => true, 'order_number' => 1, 'limit' => 5]]);
    }

    /** A coupon's own free_shipping zeroing the fee isn't this perk — don't claim credit for it. */
    public function test_coupon_free_shipping_does_not_count_as_the_perk(): void
    {
        AppSetting::current()->update(['free_delivery_first_orders_count' => 0]);
        \App\Models\Coupon::create([
            'code' => 'FREESHIP', 'type' => 'percent', 'amount' => 0,
            'free_shipping' => true, 'is_active' => true,
        ]);

        $this->placeOrderRaw(self::PHONE, ['coupon_code' => 'FREESHIP'])
            ->assertJson(['free_delivery' => ['applied' => false, 'order_number' => null]]);
    }
}
