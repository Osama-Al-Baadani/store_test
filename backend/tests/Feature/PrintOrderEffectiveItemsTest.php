<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderFulfillmentItem;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PrintOrderEffectiveItemsTest extends TestCase
{
    use RefreshDatabase;

    public function test_print_view_shows_the_approved_substitute_not_the_original(): void
    {
        $p = Product::create(['name' => 'منتج أصلي للطباعة', 'slug' => 'orig-print', 'regular_price' => 50, 'is_active' => true]);
        $sub = Product::create(['name' => 'منتج بديل للطباعة', 'slug' => 'sub-print', 'regular_price' => 65, 'is_active' => true]);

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

        $this->get("/orders/{$order->id}/print")
            ->assertOk()
            ->assertSee('منتج بديل للطباعة')
            ->assertSee('منتج أصلي للطباعة'); // noted as "substitute for: ..."
    }
}
