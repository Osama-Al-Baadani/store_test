<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderFulfillmentItem;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PickingSheetTest extends TestCase
{
    use RefreshDatabase;

    public function test_picking_sheet_renders_with_a_barcode_per_item(): void
    {
        $p = Product::create(['name' => 'منتج تجريبي', 'slug' => 'test-item', 'sku' => '123456', 'regular_price' => 50, 'is_active' => true]);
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
            'delivery_status' => 'picking',
            'payment_method' => 'cod',
            'items' => [['id' => $p->id, 'name' => $p->name, 'quantity' => 2, 'sku' => $p->sku]],
        ]);

        $this->get("/orders/{$order->id}/picking-sheet")
            ->assertOk()
            ->assertSee('منتج تجريبي')
            ->assertSee('data-sku="123456"', false);

        $this->assertSame(1, $order->fulfillmentItems()->count());
    }

    public function test_picking_sheet_shows_original_current_and_difference_totals(): void
    {
        $p = Product::create(['name' => 'منتج', 'slug' => 'totals-item', 'regular_price' => 20, 'is_active' => true]);
        $order = Order::create([
            'access_key' => 'x' . uniqid(),
            'customer_name' => 'عميل',
            'customer_phone' => '0551234567',
            'address' => 'الرياض',
            'city' => 'الرياض',
            // subtotal/total already adjusted by a prior refund — items[]
            // (the checkout-time snapshot) is the only way left to recover
            // what the original total was.
            'subtotal' => 60,
            'delivery_fee' => 10,
            'total' => 70,
            'status' => 'cod',
            'delivery_status' => 'qc_review',
            'payment_method' => 'cod',
            'items' => [['id' => $p->id, 'name' => $p->name, 'quantity' => 4, 'price' => 20]], // original subtotal 80
        ]);

        $response = $this->get("/orders/{$order->id}/picking-sheet")->assertOk();
        // original total = 80 subtotal + 10 delivery = 90; current = 70; diff = -20
        $response->assertSee(number_format(90, 2), false);
        $response->assertSee(number_format(70, 2), false);
        $response->assertSee('-20.00', false);
    }

    public function test_picking_sheet_shows_an_approved_substitute_box_and_marks_the_original_unavailable(): void
    {
        $original = Product::create(['name' => 'المنتج الأصلي', 'slug' => 'orig-sheet-item', 'regular_price' => 30, 'is_active' => true]);
        $sub = Product::create(['name' => 'المنتج البديل', 'slug' => 'sub-sheet-item', 'regular_price' => 35, 'is_active' => true]);

        $order = Order::create([
            'access_key' => 'x' . uniqid(),
            'customer_name' => 'عميل',
            'customer_phone' => '0551234567',
            'address' => 'الرياض',
            'city' => 'الرياض',
            'subtotal' => 35,
            'delivery_fee' => 0,
            'total' => 35,
            'status' => 'cod',
            'delivery_status' => 'qc_review',
            'payment_method' => 'cod',
            'items' => [['id' => $original->id, 'name' => $original->name, 'quantity' => 1, 'price' => 30]],
        ]);

        $fi = OrderFulfillmentItem::create([
            'order_id' => $order->id,
            'item_index' => 0,
            'product_id' => $original->id,
            'ordered_qty' => 1,
            'picked_qty' => 0,
            'status' => 'substituted',
            'customer_approval_status' => 'approved',
            'approved_by' => 'staff',
        ]);
        $fi->substitutes()->create([
            'substitute_product_id' => $sub->id,
            'substitute_qty' => 1,
            'substitute_price' => 35,
            'price_diff' => 5,
        ]);

        $this->get("/orders/{$order->id}/picking-sheet")
            ->assertOk()
            ->assertSee('البديل المعتمد')
            ->assertSee('المنتج البديل')
            ->assertSee('class="item-card unavailable"', false);
    }

    public function test_picking_sheet_shows_an_adhoc_substitute_without_a_catalog_image(): void
    {
        $original = Product::create(['name' => 'منتج محتاج بديل', 'slug' => 'orig-adhoc-item', 'regular_price' => 15, 'is_active' => true]);

        $order = Order::create([
            'access_key' => 'x' . uniqid(),
            'customer_name' => 'عميل',
            'customer_phone' => '0551234567',
            'address' => 'الرياض',
            'city' => 'الرياض',
            'subtotal' => 18,
            'delivery_fee' => 0,
            'total' => 18,
            'status' => 'cod',
            'delivery_status' => 'qc_review',
            'payment_method' => 'cod',
            'items' => [['id' => $original->id, 'name' => $original->name, 'quantity' => 1, 'price' => 15]],
        ]);

        $fi = OrderFulfillmentItem::create([
            'order_id' => $order->id,
            'item_index' => 0,
            'product_id' => $original->id,
            'ordered_qty' => 1,
            'picked_qty' => 0,
            'status' => 'substituted',
            'customer_approval_status' => 'approved',
            'approved_by' => 'staff',
        ]);
        $fi->substitutes()->create([
            'substitute_name' => 'بديل مؤقت من الفرع',
            'substitute_barcode' => 'TEMP123',
            'substitute_qty' => 1,
            'substitute_price' => 18,
            'price_diff' => 3,
        ]);

        $this->get("/orders/{$order->id}/picking-sheet")
            ->assertOk()
            ->assertSee('منتج مؤقت — غير مسجّل بالموقع')
            ->assertSee('بديل مؤقت من الفرع')
            ->assertSee('TEMP123');
    }

    public function test_picking_sheet_marks_a_fully_refunded_item_unavailable(): void
    {
        $p = Product::create(['name' => 'منتج غير متوفر', 'slug' => 'refunded-sheet-item', 'regular_price' => 25, 'is_active' => true]);

        $order = Order::create([
            'access_key' => 'x' . uniqid(),
            'customer_name' => 'عميل',
            'customer_phone' => '0551234567',
            'address' => 'الرياض',
            'city' => 'الرياض',
            'subtotal' => 0,
            'delivery_fee' => 0,
            'total' => 0,
            'status' => 'cod',
            'delivery_status' => 'qc_review',
            'payment_method' => 'cod',
            'items' => [['id' => $p->id, 'name' => $p->name, 'quantity' => 1, 'price' => 25]],
        ]);

        OrderFulfillmentItem::create([
            'order_id' => $order->id,
            'item_index' => 0,
            'product_id' => $p->id,
            'ordered_qty' => 1,
            'picked_qty' => 0,
            'status' => 'refunded',
            'refunded_amount' => 25,
        ]);

        $this->get("/orders/{$order->id}/picking-sheet")
            ->assertOk()
            ->assertSee('غير متوفر — تم رد المبلغ كاملاً')
            ->assertSee('class="item-card unavailable"', false);
    }
}
