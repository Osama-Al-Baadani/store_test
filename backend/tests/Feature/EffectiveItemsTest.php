<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderFulfillmentItem;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Order::getEffectiveItemsAttribute() — what the customer is ACTUALLY
 * getting/paying for, reconciled against fulfillment reality. This is what
 * both the admin print view and the customer app's own invoice PDF read
 * (via OrderController::transform()), so these cases are the real contract.
 */
class EffectiveItemsTest extends TestCase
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

    private function order(Product $p, int $qty = 1): Order
    {
        return Order::create([
            'access_key' => 'x' . uniqid(),
            'customer_name' => 'عميل',
            'customer_phone' => '0551234567',
            'address' => 'الرياض',
            'city' => 'الرياض',
            'subtotal' => $p->regular_price * $qty,
            'delivery_fee' => 0,
            'total' => $p->regular_price * $qty,
            'status' => 'cod',
            'delivery_status' => 'qc_review',
            'payment_method' => 'cod',
            'items' => [['id' => $p->id, 'name' => $p->name, 'quantity' => $qty, 'price' => $p->regular_price]],
        ]);
    }

    public function test_falls_back_to_raw_items_when_fulfillment_has_not_started(): void
    {
        $p = $this->product();
        $order = $this->order($p);

        $this->assertSame($order->items, $order->effective_items);
    }

    public function test_falls_back_to_raw_items_for_a_still_pending_line(): void
    {
        $p = $this->product();
        $order = $this->order($p);
        OrderFulfillmentItem::seedForOrder($order);

        $this->assertSame($order->items, $order->effective_items);
    }

    public function test_falls_back_to_raw_items_for_missing_not_yet_resolved(): void
    {
        $p = $this->product();
        $order = $this->order($p);
        OrderFulfillmentItem::seedForOrder($order);
        $order->fulfillmentItems()->update(['status' => 'missing']);

        $this->assertSame($order->items, $order->effective_items);
    }

    public function test_falls_back_to_raw_items_for_a_substitute_still_pending_approval(): void
    {
        $p = $this->product();
        $sub = $this->product();
        $order = $this->order($p);
        OrderFulfillmentItem::seedForOrder($order);
        $order->fulfillmentItems()->update([
            'status' => 'substituted',
            'substitute_product_id' => $sub->id,
            'substitute_price' => $sub->regular_price,
            'customer_approval_status' => 'pending',
        ]);

        $this->assertSame($order->items, $order->fresh()->effective_items);
    }

    public function test_falls_back_to_raw_items_for_a_rejected_substitute(): void
    {
        $p = $this->product();
        $sub = $this->product();
        $order = $this->order($p);
        OrderFulfillmentItem::seedForOrder($order);
        $order->fulfillmentItems()->update([
            'status' => 'substituted',
            'substitute_product_id' => $sub->id,
            'substitute_price' => $sub->regular_price,
            'customer_approval_status' => 'rejected',
        ]);

        $this->assertSame($order->items, $order->fresh()->effective_items);
    }

    public function test_approved_substitute_swaps_name_price_and_id(): void
    {
        $p = $this->product(['name' => 'منتج أصلي']);
        $sub = $this->product(['name' => 'منتج بديل', 'regular_price' => 70]);
        $order = $this->order($p);
        OrderFulfillmentItem::seedForOrder($order);
        $item = $order->fulfillmentItems()->first();
        // A fully-resolved substituted item stores its substitute(s) in the
        // substitutes() history relation, not on the item's own fields
        // (those are reserved for a PENDING, not-yet-confirmed proposal) —
        // see OrderFulfillmentItem::applyApprovedSubstituteToOrder().
        $item->update(['status' => 'substituted', 'customer_approval_status' => 'approved', 'approved_by' => 'staff']);
        $item->substitutes()->create([
            'substitute_product_id' => $sub->id,
            'substitute_price' => 70,
            'substitute_qty' => 1,
            'price_diff' => 20,
        ]);

        $effective = $order->fresh()->effective_items;
        $this->assertCount(1, $effective);
        $this->assertSame($sub->id, $effective[0]['id']);
        $this->assertStringContainsString('منتج بديل', $effective[0]['name']);
        $this->assertStringContainsString('منتج أصلي', $effective[0]['name']);
        $this->assertEquals(70, $effective[0]['price']);
    }

    public function test_refunded_item_shows_zero_price_with_a_note(): void
    {
        $p = $this->product(['name' => 'منتج ملغي']);
        $order = $this->order($p);
        OrderFulfillmentItem::seedForOrder($order);
        $order->fulfillmentItems()->update(['status' => 'refunded', 'refunded_amount' => 50]);

        $effective = $order->fresh()->effective_items;
        $this->assertStringContainsString('منتج ملغي', $effective[0]['name']);
        $this->assertStringContainsString('غير متوفر', $effective[0]['name']);
        $this->assertEquals(0, $effective[0]['price']);
    }

    public function test_partial_item_shows_reduced_quantity_with_a_note(): void
    {
        $p = $this->product(['name' => 'منتج جزئي']);
        $order = $this->order($p, qty: 3);
        OrderFulfillmentItem::seedForOrder($order);
        $order->fulfillmentItems()->update(['status' => 'partial', 'picked_qty' => 2]);

        $effective = $order->fresh()->effective_items;
        $this->assertSame(2, $effective[0]['quantity']);
        $this->assertStringContainsString('توفر 2', $effective[0]['name']);
    }
}
