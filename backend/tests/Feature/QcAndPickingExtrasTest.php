<?php

namespace Tests\Feature;

use App\Filament\Pages\PickOrderItems;
use App\Filament\Pages\QcOrderReview;
use App\Models\Order;
use App\Models\OrderFulfillmentItem;
use App\Models\Product;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Three QC-board features requested after the redesign: correcting a
 * wrongly-marked-missing item back to available, letting staff add a
 * brand-new product the customer asked for by phone/WhatsApp after the
 * order was placed (on both the picking and QC pages), and showing the
 * original/current/difference totals on the main Orders page.
 */
class QcAndPickingExtrasTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Gate::before(fn () => true);
        $admin = User::create(['name' => 'QC', 'email' => 'qc-extras@test.local', 'password' => bcrypt('x')]);
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function product(array $attrs = []): Product
    {
        static $n = 0;
        $n++;
        return Product::create(array_merge([
            'name' => "منتج اضافي $n",
            'slug' => "extra-p-$n",
            'regular_price' => 100,
            'stock_status' => 'instock',
            'is_active' => true,
        ], $attrs));
    }

    private function order(array $items, array $overrides = []): Order
    {
        $order = Order::create(array_merge([
            'access_key' => 'x' . uniqid(),
            'customer_name' => 'عميل',
            'customer_phone' => '0551234567',
            'address' => 'الرياض',
            'city' => 'الرياض',
            'subtotal' => 100,
            'delivery_fee' => 0,
            'total' => 100,
            'status' => 'cod',
            'delivery_status' => 'qc_review',
            'payment_method' => 'cod',
            'items' => $items,
        ], $overrides));
        OrderFulfillmentItem::seedForOrder($order);
        return $order;
    }

    // --- markAsAvailable ---------------------------------------------------

    public function test_mark_as_available_reverses_a_missing_item_to_fully_picked(): void
    {
        $p = $this->product(['regular_price' => 40]);
        $order = $this->order(
            [['id' => $p->id, 'name' => $p->name, 'quantity' => 3, 'price' => 40]],
            ['subtotal' => 120, 'total' => 120]
        );
        $item = $order->fulfillmentItems()->first();
        $item->update(['status' => 'missing', 'picked_qty' => 0]);

        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('markAsAvailable', $item->id);

        $item->refresh();
        $this->assertSame('picked', $item->status);
        $this->assertSame(3, $item->picked_qty);
        $this->assertStringContainsString('تصحيح', $order->refresh()->admin_notes ?? '');
    }

    public function test_mark_as_available_reverses_a_partial_review_item_too(): void
    {
        $p = $this->product();
        $order = $this->order(
            [['id' => $p->id, 'name' => $p->name, 'quantity' => 5, 'price' => 100]],
        );
        $item = $order->fulfillmentItems()->first();
        $item->update(['status' => 'partial_review', 'picked_qty' => 2]);

        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('markAsAvailable', $item->id);

        $item->refresh();
        $this->assertSame('picked', $item->status);
        $this->assertSame(5, $item->picked_qty);
    }

    public function test_mark_as_available_refuses_an_item_that_is_not_missing_or_partial_review(): void
    {
        $p = $this->product();
        $order = $this->order([['id' => $p->id, 'name' => $p->name, 'quantity' => 1, 'price' => 100]]);
        $item = $order->fulfillmentItems()->first();
        $item->update(['status' => 'picked', 'picked_qty' => 1]);

        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('markAsAvailable', $item->id);

        $this->assertSame('picked', $item->refresh()->status);
        $this->assertSame(1, $item->refresh()->picked_qty);
    }

    // --- addNewProductToOrder (QC page: marks picked immediately) ----------

    public function test_qc_add_new_product_appends_item_marks_it_picked_and_updates_order_total(): void
    {
        $p = $this->product();
        $order = $this->order([['id' => $p->id, 'name' => $p->name, 'quantity' => 1, 'price' => 100]]);
        $extra = $this->product(['barcode' => 'EXTRA001', 'regular_price' => 30, 'stock_quantity' => 10]);

        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('addNewProductToOrder', 'EXTRA001', 2);

        $order->refresh();
        $this->assertCount(2, $order->items);
        $this->assertTrue($order->items[1]['added_after_checkout']);
        $this->assertEquals(160.0, (float) $order->subtotal); // 100 + 30*2
        $this->assertEquals(160.0, (float) $order->total);

        $newFi = $order->fulfillmentItems()->where('item_index', 1)->first();
        $this->assertNotNull($newFi);
        $this->assertSame('picked', $newFi->status);
        $this->assertSame(2, $newFi->picked_qty);
        $this->assertSame(2, $newFi->ordered_qty);

        $this->assertEquals(8, $extra->refresh()->stock_quantity);
    }

    public function test_qc_add_new_product_rejects_unknown_barcode_without_touching_the_order(): void
    {
        $p = $this->product();
        $order = $this->order([['id' => $p->id, 'name' => $p->name, 'quantity' => 1, 'price' => 100]]);

        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('addNewProductToOrder', 'DOES-NOT-EXIST', 1);

        $this->assertCount(1, $order->refresh()->items);
        $this->assertEquals(100.0, (float) $order->total);
    }

    public function test_qc_add_new_product_aborts_cleanly_on_insufficient_stock(): void
    {
        $p = $this->product();
        $order = $this->order([['id' => $p->id, 'name' => $p->name, 'quantity' => 1, 'price' => 100]]);
        $extra = $this->product(['barcode' => 'LOWSTOCK', 'regular_price' => 30, 'stock_quantity' => 1]);

        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('addNewProductToOrder', 'LOWSTOCK', 5);

        $this->assertCount(1, $order->refresh()->items);
        $this->assertEquals(100.0, (float) $order->total);
        $this->assertEquals(1, $extra->refresh()->stock_quantity);
        $this->assertSame(1, $order->fulfillmentItems()->count());
    }

    // --- addNewProductToOrder (picking page: stays pending, needs picking) -

    public function test_picking_add_new_product_appends_item_as_pending_not_picked(): void
    {
        $p = $this->product();
        $order = $this->order(
            [['id' => $p->id, 'name' => $p->name, 'quantity' => 1, 'price' => 100]],
            ['delivery_status' => 'picking']
        );
        $extra = $this->product(['barcode' => 'EXTRA002', 'regular_price' => 25, 'stock_quantity' => 10]);

        Livewire::test(PickOrderItems::class, ['record' => $order->id])
            ->call('addNewProductToOrder', 'EXTRA002', 3);

        $order->refresh();
        $this->assertCount(2, $order->items);
        $this->assertEquals(175.0, (float) $order->subtotal); // 100 + 25*3

        $newFi = $order->fulfillmentItems()->where('item_index', 1)->first();
        $this->assertSame('pending', $newFi->status);
        $this->assertSame(0, $newFi->picked_qty);
        $this->assertSame(3, $newFi->ordered_qty);
    }

    // --- addAdhocProductToOrder (not a catalog product at all) -------------

    public function test_qc_add_adhoc_product_appends_item_marks_it_picked_with_no_catalog_product(): void
    {
        $p = $this->product();
        $order = $this->order([['id' => $p->id, 'name' => $p->name, 'quantity' => 1, 'price' => 100]]);

        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('addAdhocProductToOrder', 'منتج مؤقت من الفرع', 'TEMP777', 15.0, 2);

        $order->refresh();
        $this->assertCount(2, $order->items);
        $this->assertNull($order->items[1]['id']);
        $this->assertSame('منتج مؤقت من الفرع', $order->items[1]['name']);
        $this->assertSame('TEMP777', $order->items[1]['sku']);
        $this->assertTrue($order->items[1]['added_after_checkout']);
        $this->assertEquals(130.0, (float) $order->subtotal); // 100 + 15*2

        $newFi = $order->fulfillmentItems()->where('item_index', 1)->first();
        $this->assertNull($newFi->product_id);
        $this->assertSame('picked', $newFi->status);
        $this->assertSame(2, $newFi->picked_qty);
    }

    public function test_picking_add_adhoc_product_appends_item_as_pending_not_picked(): void
    {
        $p = $this->product();
        $order = $this->order(
            [['id' => $p->id, 'name' => $p->name, 'quantity' => 1, 'price' => 100]],
            ['delivery_status' => 'picking']
        );

        Livewire::test(PickOrderItems::class, ['record' => $order->id])
            ->call('addAdhocProductToOrder', 'منتج مؤقت', null, 20.0, 1);

        $order->refresh();
        $newFi = $order->fulfillmentItems()->where('item_index', 1)->first();
        $this->assertSame('pending', $newFi->status);
        $this->assertSame(0, $newFi->picked_qty);
        $this->assertNull($order->items[1]['sku']); // no barcode given
    }

    public function test_add_adhoc_product_rejects_empty_name_or_negative_price(): void
    {
        $p = $this->product();
        $order = $this->order([['id' => $p->id, 'name' => $p->name, 'quantity' => 1, 'price' => 100]]);

        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('addAdhocProductToOrder', '  ', null, 10.0, 1);
        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('addAdhocProductToOrder', 'منتج', null, -5.0, 1);

        $this->assertCount(1, $order->refresh()->items);
    }

    // --- Order::original_subtotal / original_total / price_difference -----

    public function test_original_subtotal_excludes_items_added_after_checkout(): void
    {
        $p = $this->product();
        $order = $this->order([['id' => $p->id, 'name' => $p->name, 'quantity' => 1, 'price' => 100]]);
        $extra = $this->product(['barcode' => 'EXTRA003', 'regular_price' => 40, 'stock_quantity' => 10]);

        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('addNewProductToOrder', 'EXTRA003', 1);

        $order->refresh();
        $this->assertEquals(100.0, $order->original_subtotal);
        $this->assertEquals(100.0, $order->original_total);
        $this->assertEquals(40.0, $order->price_difference); // added item is pure upside for the store
    }

    public function test_price_difference_is_zero_when_nothing_changed(): void
    {
        $p = $this->product();
        $order = $this->order([['id' => $p->id, 'name' => $p->name, 'quantity' => 1, 'price' => 100]]);

        $this->assertEquals(0.0, $order->price_difference);
        $this->assertEquals($order->total, $order->original_total);
    }

    public function test_price_difference_accounts_for_extra_fee_separately_from_added_items(): void
    {
        $p = $this->product();
        $order = $this->order([['id' => $p->id, 'name' => $p->name, 'quantity' => 1, 'price' => 100]]);
        $extra = $this->product(['barcode' => 'EXTRA004', 'regular_price' => 20, 'stock_quantity' => 10]);

        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('addNewProductToOrder', 'EXTRA004', 1)
            ->call('addManualFee', 'رسوم تغليف', 5.0);

        $order->refresh();
        // original: 100, total: 100 + 20 (added item) + 5 (fee) = 125
        $this->assertEquals(100.0, $order->original_total);
        $this->assertEquals(125.0, (float) $order->total);
        $this->assertEquals(25.0, $order->price_difference);
    }
}
