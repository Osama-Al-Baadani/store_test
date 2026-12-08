<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderFulfillmentItem;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The customer-facing order endpoint (OrderController::transform(), used by
 * both GET /api/paymob-orders/{id} and the list endpoint) is what the app's
 * own order screen AND its client-side invoice PDF both read verbatim —
 * confirmed no transform of its own exists in the Flutter app. So fixing
 * this one field is what actually reaches the customer, with zero app
 * changes needed.
 */
class OrderApiEffectiveItemsTest extends TestCase
{
    use RefreshDatabase;

    private function product(array $attrs = []): Product
    {
        static $n = 0;
        $n++;
        return Product::create(array_merge([
            'name' => "منتج $n",
            'slug' => "p-$n",
            'regular_price' => 50,
            'stock_status' => 'instock',
            'is_active' => true,
        ], $attrs));
    }

    public function test_the_customer_order_endpoint_returns_the_approved_substitute_not_the_original(): void
    {
        $p = $this->product(['name' => 'منتج أصلي']);
        $sub = $this->product(['name' => 'منتج بديل', 'regular_price' => 65]);

        $order = Order::create([
            'access_key' => 'x' . uniqid(),
            'customer_name' => 'عميل',
            'customer_phone' => '0551234567',
            'address' => 'الرياض',
            'city' => 'الرياض',
            'subtotal' => 50,
            'delivery_fee' => 0,
            'total' => 50,
            'status' => 'cod',
            'delivery_status' => 'ready_for_dispatch',
            'payment_method' => 'cod',
            'items' => [['id' => $p->id, 'name' => $p->name, 'quantity' => 1, 'price' => 50]],
        ]);
        OrderFulfillmentItem::seedForOrder($order);
        $order->fulfillmentItems()->update([
            'status' => 'substituted',
            'customer_approval_status' => 'approved',
            'approved_by' => 'staff',
        ]);
        $order->fulfillmentItems()->first()->substitutes()->create([
            'substitute_product_id' => $sub->id,
            'substitute_qty' => 1,
            'substitute_price' => 65,
            'price_diff' => 15,
        ]);

        $response = $this->getJson("/api/paymob-orders/{$order->id}?key={$order->access_key}")->assertOk();

        $items = $response->json('items');
        $this->assertCount(1, $items);
        $this->assertStringContainsString('منتج بديل', $items[0]['name']);
        $this->assertEquals(65, $items[0]['price']);
    }

    public function test_the_customer_order_endpoint_still_returns_raw_items_before_fulfillment_starts(): void
    {
        $p = $this->product(['name' => 'منتج عادي']);
        $order = Order::create([
            'access_key' => 'x' . uniqid(),
            'customer_name' => 'عميل',
            'customer_phone' => '0551234567',
            'address' => 'الرياض',
            'city' => 'الرياض',
            'subtotal' => 50,
            'delivery_fee' => 0,
            'total' => 50,
            'status' => 'cod',
            'delivery_status' => 'confirmed',
            'payment_method' => 'cod',
            'items' => [['id' => $p->id, 'name' => $p->name, 'quantity' => 1, 'price' => 50]],
        ]);

        $response = $this->getJson("/api/paymob-orders/{$order->id}?key={$order->access_key}")->assertOk();

        $this->assertSame('منتج عادي', $response->json('items.0.name'));
        $this->assertEquals(50, $response->json('items.0.price'));
    }
}
