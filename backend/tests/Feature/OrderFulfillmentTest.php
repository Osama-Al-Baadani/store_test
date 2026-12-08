<?php

namespace Tests\Feature;

use App\Filament\Pages\PickerBoard;
use App\Filament\Pages\PickOrderItems;
use App\Filament\Pages\QcBoard;
use App\Filament\Pages\QcOrderReview;
use App\Filament\Resources\OrderResource;
use App\Filament\Resources\OrderResource\Pages\ListOrders;
use App\Models\Category;
use App\Models\Order;
use App\Models\OrderFulfillmentItem;
use App\Models\Product;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class OrderFulfillmentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Gate::before(fn () => true);
        $admin = User::create(['name' => 'Picker', 'email' => 'picker@test.local', 'password' => bcrypt('x')]);
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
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

    private function orderInPicking(array $items): Order
    {
        $order = Order::create([
            'access_key' => 'x' . uniqid(),
            'customer_name' => 'عميل',
            'customer_phone' => '0551234567',
            'address' => 'الرياض',
            'city' => 'الرياض',
            'subtotal' => 100,
            'delivery_fee' => 0,
            'total' => 100,
            'status' => 'cod',
            'delivery_status' => 'picking',
            'payment_method' => 'cod',
            'items' => $items,
        ]);
        OrderFulfillmentItem::seedForOrder($order);
        return $order;
    }

    public function test_seeding_keys_by_item_index_even_with_duplicate_product_ids(): void
    {
        $p = $this->product();
        // Two lines for the same product — nothing upstream dedupes this today.
        $order = $this->orderInPicking([
            ['id' => $p->id, 'name' => $p->name, 'quantity' => 1],
            ['id' => $p->id, 'name' => $p->name, 'quantity' => 2],
        ]);

        $this->assertSame(2, $order->fulfillmentItems()->count());
        $this->assertSame([0, 1], $order->fulfillmentItems()->pluck('item_index')->all());

        // Calling it again (e.g. a retry) must not create duplicates.
        OrderFulfillmentItem::seedForOrder($order->refresh());
        $this->assertSame(2, $order->fulfillmentItems()->count());
    }

    public function test_scanning_a_barcode_increments_picked_qty_and_completes_at_target(): void
    {
        $p = $this->product(['barcode' => '1234567890123']);
        $order = $this->orderInPicking([
            ['id' => $p->id, 'name' => $p->name, 'quantity' => 2],
        ]);

        Livewire::test(PickOrderItems::class, ['record' => $order->id])
            ->call('searchByBarcode', '1234567890123');

        $item = $order->fulfillmentItems()->first();
        $this->assertSame(1, $item->picked_qty);
        $this->assertSame('pending', $item->status);

        Livewire::test(PickOrderItems::class, ['record' => $order->id])
            ->call('searchByBarcode', '1234567890123');

        $this->assertSame(2, $item->refresh()->picked_qty);
        $this->assertSame('picked', $item->status);
    }

    /**
     * UPC-A (12 digits) and EAN-13 (13 digits, leading "0" + same 12 digits)
     * encode the same physical barcode — a scanner reporting one form must
     * still match a product saved under the other, in both directions.
     */
    public function test_scanning_matches_the_upc_a_ean_13_equivalent_form(): void
    {
        $savedAsEan13 = $this->product(['barcode' => '0123456789012']);
        $order = $this->orderInPicking([
            ['id' => $savedAsEan13->id, 'name' => $savedAsEan13->name, 'quantity' => 1],
        ]);

        Livewire::test(PickOrderItems::class, ['record' => $order->id])
            ->call('searchByBarcode', '123456789012'); // scanner reported the UPC-A form

        $this->assertSame(1, $order->fulfillmentItems()->first()->picked_qty);

        $savedAsUpcA = $this->product(['barcode' => '987654321098']);
        $order2 = $this->orderInPicking([
            ['id' => $savedAsUpcA->id, 'name' => $savedAsUpcA->name, 'quantity' => 1],
        ]);

        Livewire::test(PickOrderItems::class, ['record' => $order2->id])
            ->call('searchByBarcode', '0987654321098'); // scanner reported the EAN-13 form

        $this->assertSame(1, $order2->fulfillmentItems()->first()->picked_qty);
    }

    public function test_scanning_a_barcode_not_in_the_order_changes_nothing(): void
    {
        $p = $this->product(['barcode' => 'AAA111']);
        $other = $this->product(['barcode' => 'BBB222']);
        $order = $this->orderInPicking([
            ['id' => $p->id, 'name' => $p->name, 'quantity' => 1],
        ]);

        Livewire::test(PickOrderItems::class, ['record' => $order->id])
            ->call('searchByBarcode', 'BBB222');

        $item = $order->fulfillmentItems()->first();
        $this->assertSame(0, $item->picked_qty);
        $this->assertSame('pending', $item->status);
    }

    public function test_finish_picking_is_blocked_while_items_are_unresolved(): void
    {
        $p = $this->product();
        $order = $this->orderInPicking([
            ['id' => $p->id, 'name' => $p->name, 'quantity' => 1],
        ]);

        Livewire::test(PickOrderItems::class, ['record' => $order->id])
            ->call('finishPicking');

        $this->assertSame('picking', $order->refresh()->delivery_status);
    }

    public function test_finish_picking_moves_order_to_qc_review_once_everything_is_resolved(): void
    {
        $p = $this->product();
        $order = $this->orderInPicking([
            ['id' => $p->id, 'name' => $p->name, 'quantity' => 1],
        ]);
        $order->fulfillmentItems()->update(['status' => 'picked', 'picked_qty' => 1]);

        Livewire::test(PickOrderItems::class, ['record' => $order->id])
            ->call('finishPicking');

        $this->assertSame('qc_review', $order->refresh()->delivery_status);
        $this->assertSame(1, $order->statusLogs()->count());
    }

    public function test_picker_board_claim_assigns_the_order_to_the_claiming_user_only(): void
    {
        $p = $this->product();
        $order = $this->orderInPicking([['id' => $p->id, 'name' => $p->name, 'quantity' => 1]]);
        $otherStaff = User::create(['name' => 'Other', 'email' => 'other@test.local', 'password' => bcrypt('x')]);

        Livewire::test(PickerBoard::class)->call('claim', $order->id);
        $this->assertSame(auth()->id(), $order->refresh()->picker_user_id);

        // A second staff member can't steal an already-claimed order.
        $this->actingAs($otherStaff);
        Livewire::test(PickerBoard::class)->call('claim', $order->id);
        $this->assertNotSame($otherStaff->id, $order->refresh()->picker_user_id);
    }

    public function test_start_picking_action_seeds_fulfillment_items_and_moves_to_picking(): void
    {
        $p = $this->product();
        $order = Order::create([
            'access_key' => 'x' . uniqid(),
            'customer_name' => 'عميل',
            'customer_phone' => '0551234567',
            'address' => 'الرياض',
            'city' => 'الرياض',
            'subtotal' => 100,
            'delivery_fee' => 0,
            'total' => 100,
            'status' => 'cod',
            'delivery_status' => 'confirmed',
            'payment_method' => 'cod',
            'items' => [['id' => $p->id, 'name' => $p->name, 'quantity' => 1]],
        ]);

        OrderFulfillmentItem::seedForOrder($order);
        OrderResource::applyStatusChange($order, 'picking');

        $this->assertSame('picking', $order->refresh()->delivery_status);
        $this->assertSame(1, $order->fulfillmentItems()->count());
    }

    /**
     * Regression for a real dead end hit live 2026-10-31 (order #300598):
     * an order sitting on the old legacy 'preparing' status (reachable via
     * the plain "تغيير الحالة" dropdown) was invisible to both "بدء
     * التجهيز" (needed 'confirmed') and لوحة التجهيز (needed 'picking') —
     * stuck with no way to enter the new fulfillment flow at all.
     */
    public function test_start_picking_action_is_also_usable_from_the_legacy_preparing_status(): void
    {
        $p = $this->product();
        $order = Order::create([
            'access_key' => 'x' . uniqid(),
            'customer_name' => 'عميل',
            'customer_phone' => '0551234567',
            'address' => 'الرياض',
            'city' => 'الرياض',
            'subtotal' => 100,
            'delivery_fee' => 0,
            'total' => 100,
            'status' => 'cod',
            'delivery_status' => 'preparing',
            'payment_method' => 'cod',
            'items' => [['id' => $p->id, 'name' => $p->name, 'quantity' => 1]],
        ]);

        Livewire::test(ListOrders::class)->callTableAction('startPicking', $order);

        $this->assertSame('picking', $order->refresh()->delivery_status);
        $this->assertSame(1, $order->fulfillmentItems()->count());
    }

    private function orderInQcReview(array $items): Order
    {
        $order = Order::create([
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
        ]);
        OrderFulfillmentItem::seedForOrder($order);
        return $order;
    }

    public function test_qc_board_claim_assigns_the_order_to_the_claiming_user_only(): void
    {
        $p = $this->product();
        $order = $this->orderInQcReview([['id' => $p->id, 'name' => $p->name, 'quantity' => 1]]);
        $otherStaff = User::create(['name' => 'Other', 'email' => 'other2@test.local', 'password' => bcrypt('x')]);

        Livewire::test(QcBoard::class)->call('claim', $order->id);
        $this->assertSame(auth()->id(), $order->refresh()->qc_user_id);

        $this->actingAs($otherStaff);
        Livewire::test(QcBoard::class)->call('claim', $order->id);
        $this->assertNotSame($otherStaff->id, $order->refresh()->qc_user_id);
    }

    public function test_finish_qc_moves_order_to_ready_for_dispatch_when_everything_is_resolved(): void
    {
        $p = $this->product();
        $order = $this->orderInQcReview([['id' => $p->id, 'name' => $p->name, 'quantity' => 1]]);
        $order->fulfillmentItems()->update(['status' => 'picked', 'picked_qty' => 1]);

        Livewire::test(QcOrderReview::class, ['record' => $order->id])->call('finishQc');

        $this->assertSame('ready_for_dispatch', $order->refresh()->delivery_status);
    }

    public function test_finish_qc_is_blocked_while_a_substitute_approval_is_pending(): void
    {
        $cat = Category::create(['name' => 'فئة', 'slug' => 'qc-cat']);
        $p = $this->product();
        $p->categories()->attach($cat->id);
        $sub = $this->product();
        $sub->categories()->attach($cat->id);

        $order = $this->orderInQcReview([['id' => $p->id, 'name' => $p->name, 'quantity' => 1]]);
        $item = $order->fulfillmentItems()->first();
        $item->update(['status' => 'missing']);

        Http::fake(); // no real WhatsApp calls in tests
        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('proposeSubstitute', $item->id, $sub->id);

        $item->refresh();
        $this->assertSame('substituted', $item->status);
        $this->assertSame('pending', $item->customer_approval_status);
        $this->assertNotEmpty($item->approval_token);
        $this->assertSame('awaiting_customer_approval', $order->refresh()->delivery_status);

        Livewire::test(QcOrderReview::class, ['record' => $order->id])->call('finishQc');
        $this->assertSame('awaiting_customer_approval', $order->refresh()->delivery_status);

        // Once the customer approves, finishing QC works.
        $item->update(['customer_approval_status' => 'approved']);
        Livewire::test(QcOrderReview::class, ['record' => $order->id])->call('finishQc');
        $this->assertSame('ready_for_dispatch', $order->refresh()->delivery_status);
    }

    public function test_staff_can_confirm_a_substitute_in_place_of_the_customer(): void
    {
        $cat = Category::create(['name' => 'فئة', 'slug' => 'qc-cat-staff']);
        $p = $this->product();
        $p->categories()->attach($cat->id);
        $sub = $this->product();
        $sub->categories()->attach($cat->id);

        $order = $this->orderInQcReview([['id' => $p->id, 'name' => $p->name, 'quantity' => 1]]);
        $item = $order->fulfillmentItems()->first();
        $item->update(['status' => 'missing']);

        Http::fake();
        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('proposeSubstitute', $item->id, $sub->id)
            ->call('confirmSubstituteByStaff', $item->id);

        $item->refresh();
        $this->assertSame('approved', $item->customer_approval_status);
        $this->assertSame('staff', $item->approved_by);
        $this->assertNotNull($item->approved_at);

        Livewire::test(QcOrderReview::class, ['record' => $order->id])->call('finishQc');
        $this->assertSame('ready_for_dispatch', $order->refresh()->delivery_status);
    }

    public function test_refunding_a_missing_item_deducts_its_price_from_the_order_total(): void
    {
        $p = $this->product(['regular_price' => 40]);
        $order = $this->orderInQcReview([
            ['id' => $p->id, 'name' => $p->name, 'quantity' => 2, 'price' => 40],
        ]);
        $order->update(['subtotal' => 80, 'total' => 80]);
        $item = $order->fulfillmentItems()->first();
        $item->update(['status' => 'missing']);

        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('refundMissingItem', $item->id);

        $item->refresh();
        $order->refresh();
        $this->assertSame('refunded', $item->status);
        $this->assertEquals(80.0, (float) $item->refunded_amount);
        $this->assertEquals(0.0, (float) $order->subtotal);
        $this->assertEquals(0.0, (float) $order->total);
        $this->assertStringContainsString($p->name, $order->admin_notes);
    }

    public function test_refunding_a_card_order_item_flags_manual_gateway_refund_needed(): void
    {
        $p = $this->product(['regular_price' => 40]);
        $order = $this->orderInQcReview([
            ['id' => $p->id, 'name' => $p->name, 'quantity' => 1, 'price' => 40],
        ]);
        $order->update(['payment_method' => 'card', 'subtotal' => 40, 'total' => 40]);
        $item = $order->fulfillmentItems()->first();
        $item->update(['status' => 'missing']);

        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('refundMissingItem', $item->id);

        $this->assertStringContainsString('Paymob', $order->refresh()->admin_notes);
    }

    public function test_finish_qc_is_blocked_by_an_unresolved_missing_item_with_no_substitute_or_refund(): void
    {
        $p = $this->product();
        $order = $this->orderInQcReview([['id' => $p->id, 'name' => $p->name, 'quantity' => 1]]);
        $order->fulfillmentItems()->update(['status' => 'missing']);

        Livewire::test(QcOrderReview::class, ['record' => $order->id])->call('finishQc');

        $this->assertSame('qc_review', $order->refresh()->delivery_status);
    }

    public function test_manual_confirm_picks_the_item_without_a_scan(): void
    {
        $p = $this->product(['barcode' => 'PRIMARY123']);
        $order = $this->orderInPicking([['id' => $p->id, 'name' => $p->name, 'quantity' => 1]]);
        $item = $order->fulfillmentItems()->first();

        Livewire::test(PickOrderItems::class, ['record' => $order->id])
            ->call('confirmItemManually', $item->id, null);

        $item->refresh();
        $this->assertSame(1, $item->picked_qty);
        $this->assertSame('picked', $item->status);
        $this->assertStringContainsString('تأكيد يدوي', $order->refresh()->admin_notes ?? '');
    }

    public function test_manual_confirm_with_a_new_barcode_registers_it_as_an_alternate(): void
    {
        $p = $this->product(['barcode' => 'PRIMARY999']);
        $order = $this->orderInPicking([['id' => $p->id, 'name' => $p->name, 'quantity' => 1]]);
        $item = $order->fulfillmentItems()->first();

        Livewire::test(PickOrderItems::class, ['record' => $order->id])
            ->call('confirmItemManually', $item->id, 'SECONDARY777');

        $this->assertSame('picked', $item->refresh()->status);
        $this->assertDatabaseHas('product_barcodes', ['product_id' => $p->id, 'barcode' => 'SECONDARY777']);

        // The product is now findable system-wide by either barcode.
        $this->assertSame($p->id, Product::findByAnyCode('PRIMARY999')->id);
        $this->assertSame($p->id, Product::findByAnyCode('SECONDARY777')->id);

        // And a fresh scan of the newly-registered barcode now matches too.
        $order2 = $this->orderInPicking([['id' => $p->id, 'name' => $p->name, 'quantity' => 1]]);
        Livewire::test(PickOrderItems::class, ['record' => $order2->id])
            ->call('searchByBarcode', 'SECONDARY777');
        $this->assertSame(1, $order2->fulfillmentItems()->first()->picked_qty);
    }

    public function test_manual_confirm_refuses_a_barcode_already_claimed_by_another_product(): void
    {
        $other = $this->product(['barcode' => 'TAKEN555']);
        $p = $this->product(['barcode' => 'PRIMARY111']);
        $order = $this->orderInPicking([['id' => $p->id, 'name' => $p->name, 'quantity' => 1]]);
        $item = $order->fulfillmentItems()->first();

        Livewire::test(PickOrderItems::class, ['record' => $order->id])
            ->call('confirmItemManually', $item->id, 'TAKEN555');

        $item->refresh();
        $this->assertSame(0, $item->picked_qty);
        $this->assertSame('pending', $item->status);
        $this->assertDatabaseMissing('product_barcodes', ['barcode' => 'TAKEN555', 'product_id' => $p->id]);
    }

    public function test_qc_scan_substitute_proposes_the_scanned_product_directly(): void
    {
        $p = $this->product();
        $sub = $this->product(['barcode' => 'SUBCODE1']);

        $order = $this->orderInQcReview([['id' => $p->id, 'name' => $p->name, 'quantity' => 1]]);
        $item = $order->fulfillmentItems()->first();
        $item->update(['status' => 'missing']);

        Http::fake();
        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('scanSubstitute', $item->id, 'SUBCODE1');

        $item->refresh();
        $this->assertSame('substituted', $item->status);
        $this->assertSame($sub->id, $item->substitute_product_id);
        $this->assertSame('pending', $item->customer_approval_status);
    }

    public function test_qc_scan_substitute_rejects_the_original_products_own_barcode(): void
    {
        $p = $this->product(['barcode' => 'ORIGCODE1']);
        $order = $this->orderInQcReview([['id' => $p->id, 'name' => $p->name, 'quantity' => 1]]);
        $item = $order->fulfillmentItems()->first();
        $item->update(['status' => 'missing']);

        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('scanSubstitute', $item->id, 'ORIGCODE1');

        $this->assertSame('missing', $item->refresh()->status);
    }

    public function test_qc_scan_substitute_warns_on_an_unknown_barcode(): void
    {
        $p = $this->product();
        $order = $this->orderInQcReview([['id' => $p->id, 'name' => $p->name, 'quantity' => 1]]);
        $item = $order->fulfillmentItems()->first();
        $item->update(['status' => 'missing']);

        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('scanSubstitute', $item->id, 'NOPE');

        $this->assertSame('missing', $item->refresh()->status);
    }

    public function test_qc_camera_scan_routes_the_decoded_code_to_the_item_being_scanned(): void
    {
        $p = $this->product();
        $sub = $this->product(['barcode' => 'CAMCODE1']);

        $order = $this->orderInQcReview([['id' => $p->id, 'name' => $p->name, 'quantity' => 1]]);
        $item = $order->fulfillmentItems()->first();
        $item->update(['status' => 'missing']);

        Http::fake();
        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->set('scanningForItemId', $item->id)
            ->call('searchByBarcode', 'CAMCODE1');

        $item->refresh();
        $this->assertSame('substituted', $item->status);
        $this->assertSame($sub->id, $item->substitute_product_id);
    }

    public function test_staff_confirming_a_substitute_adjusts_order_total_by_the_price_difference(): void
    {
        $cat = Category::create(['name' => 'فئة', 'slug' => 'qc-total-cat']);
        $p = $this->product(['regular_price' => 50]);
        $p->categories()->attach($cat->id);
        $sub = $this->product(['regular_price' => 70]);
        $sub->categories()->attach($cat->id);

        $order = $this->orderInQcReview([['id' => $p->id, 'name' => $p->name, 'quantity' => 1, 'price' => 50]]);
        $order->update(['subtotal' => 50, 'total' => 50]);
        $item = $order->fulfillmentItems()->first();
        $item->update(['status' => 'missing']);

        Http::fake();
        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('proposeSubstitute', $item->id, $sub->id)
            ->call('confirmSubstituteByStaff', $item->id);

        $order->refresh();
        $this->assertEquals(70.0, (float) $order->subtotal); // 50 + (70-50)
        $this->assertEquals(70.0, (float) $order->total);
        $this->assertStringContainsString('تعديل الإجمالي', $order->admin_notes ?? '');
    }

    public function test_finalize_partial_pick_refunds_only_the_shortfall_and_unblocks_finishing(): void
    {
        $p = $this->product(['regular_price' => 40]);
        $order = $this->orderInPicking([['id' => $p->id, 'name' => $p->name, 'quantity' => 3, 'price' => 40]]);
        $order->update(['subtotal' => 120, 'total' => 120]);
        $item = $order->fulfillmentItems()->first();
        $item->update(['picked_qty' => 2]);

        Livewire::test(PickOrderItems::class, ['record' => $order->id])
            ->call('finalizePartialPick', $item->id);

        $item->refresh();
        $order->refresh();
        $this->assertSame('partial', $item->status);
        $this->assertEquals(80.0, (float) $order->subtotal); // 120 - 40 (one unit short)
        $this->assertEquals(80.0, (float) $order->total);
        $this->assertEquals(40.0, (float) $item->refunded_amount); // needed by the returns report, not just the order total
        $this->assertStringContainsString('تجهيز جزئي', $order->admin_notes ?? '');

        // The order can now proceed to QC without being stuck.
        Livewire::test(PickOrderItems::class, ['record' => $order->id])->call('finishPicking');
        $this->assertSame('qc_review', $order->refresh()->delivery_status);
    }

    public function test_finalize_partial_pick_refuses_a_fully_picked_or_untouched_item(): void
    {
        $p = $this->product();
        $order = $this->orderInPicking([['id' => $p->id, 'name' => $p->name, 'quantity' => 2]]);
        $item = $order->fulfillmentItems()->first();

        // Nothing picked yet (picked_qty = 0).
        Livewire::test(PickOrderItems::class, ['record' => $order->id])
            ->call('finalizePartialPick', $item->id);
        $this->assertSame('pending', $item->refresh()->status);

        // Fully picked.
        $item->update(['picked_qty' => 2]);
        Livewire::test(PickOrderItems::class, ['record' => $order->id])
            ->call('finalizePartialPick', $item->id);
        $this->assertSame('pending', $item->refresh()->status);
    }

    public function test_finalize_partial_pick_for_qc_locks_picked_qty_without_refunding_yet(): void
    {
        $p = $this->product(['regular_price' => 20]);
        $order = $this->orderInPicking([['id' => $p->id, 'name' => $p->name, 'quantity' => 5, 'price' => 20]]);
        $order->update(['subtotal' => 100, 'total' => 100]);
        $item = $order->fulfillmentItems()->first();
        $item->update(['picked_qty' => 2]);

        Livewire::test(PickOrderItems::class, ['record' => $order->id])
            ->call('finalizePartialPickForQc', $item->id);

        $item->refresh();
        $order->refresh();
        $this->assertSame('partial_review', $item->status);
        $this->assertEquals(100.0, (float) $order->subtotal); // nothing refunded yet
        $this->assertEquals(100.0, (float) $order->total);

        // Resolved from the picker's perspective — picking can finish even
        // though the money side is still deferred to QC.
        Livewire::test(PickOrderItems::class, ['record' => $order->id])->call('finishPicking');
        $this->assertSame('qc_review', $order->refresh()->delivery_status);
    }

    /**
     * The exact scenario this was built for: ordered 5, only 2 of the
     * original found, and the substitute QC finds only has 2 units too —
     * covers 2+2=4. The last unit isn't auto-refunded anymore (staff might
     * find a second substitute for it instead — the whole point of
     * supporting more than one substitute per item), so it stays open
     * until staff explicitly refunds it; both the substitute price
     * difference AND that explicit refund must land in the same total.
     */
    public function test_partial_pick_plus_partial_substitute_refunds_only_the_true_remainder(): void
    {
        $cat = Category::create(['name' => 'فئة', 'slug' => 'qc-partial-sub-cat']);
        $p = $this->product(['regular_price' => 20]);
        $p->categories()->attach($cat->id);
        $sub = $this->product(['regular_price' => 25]);
        $sub->categories()->attach($cat->id);

        $order = $this->orderInPicking([['id' => $p->id, 'name' => $p->name, 'quantity' => 5, 'price' => 20]]);
        $order->update(['subtotal' => 100, 'total' => 100]);
        $item = $order->fulfillmentItems()->first();
        $item->update(['picked_qty' => 2]);

        Livewire::test(PickOrderItems::class, ['record' => $order->id])
            ->call('finalizePartialPickForQc', $item->id)
            ->call('finishPicking');
        $this->assertSame('qc_review', $order->refresh()->delivery_status);

        $this->assertSame(3, $item->refresh()->shortfallQty());

        Http::fake();
        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('proposeSubstitute', $item->id, $sub->id, 2) // substitute only covers 2 of the 3 missing
            ->call('confirmSubstituteByStaff', $item->id);

        $item->refresh();
        $order->refresh();
        $this->assertSame(2, $item->substitutes()->sole()->substitute_qty);
        $this->assertNull($item->refunded_amount); // the last unit is still open, not auto-refunded
        $this->assertSame('partial_review', $item->status); // reopened — 1 unit still needs a decision
        // subtotal = 100 + (25-20)*2 [substitute diff] = 110, nothing refunded yet
        $this->assertEquals(110.0, (float) $order->subtotal);
        $this->assertEquals(110.0, (float) $order->total);

        // finishQc is still blocked — the last unit hasn't been decided.
        Livewire::test(QcOrderReview::class, ['record' => $order->id])->call('finishQc');
        $this->assertNotSame('ready_for_dispatch', $order->refresh()->delivery_status);

        // Staff decides there's no second substitute for the last unit — refunds it explicitly.
        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('refundMissingItem', $item->id);

        $item->refresh();
        $order->refresh();
        $this->assertEquals(20.0, (float) $item->refunded_amount); // 1 unit * 20
        // subtotal = 110 - 20 [remainder refund] = 90
        $this->assertEquals(90.0, (float) $order->subtotal);
        $this->assertEquals(90.0, (float) $order->total);

        Livewire::test(QcOrderReview::class, ['record' => $order->id])->call('finishQc');
        $this->assertSame('ready_for_dispatch', $order->refresh()->delivery_status);
    }

    public function test_qc_substitute_quantity_is_clamped_to_the_shortfall(): void
    {
        $cat = Category::create(['name' => 'فئة', 'slug' => 'qc-clamp-cat']);
        $p = $this->product(['regular_price' => 20]);
        $p->categories()->attach($cat->id);
        $sub = $this->product(['regular_price' => 20]);
        $sub->categories()->attach($cat->id);

        $order = $this->orderInQcReview([['id' => $p->id, 'name' => $p->name, 'quantity' => 1, 'price' => 20]]);
        $item = $order->fulfillmentItems()->first();
        $item->update(['status' => 'missing']);

        Http::fake();
        // Asked for 5 units of the substitute, but the shortfall is only 1.
        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('proposeSubstitute', $item->id, $sub->id, 5);

        $this->assertSame(1, $item->refresh()->substitute_qty);
    }

    public function test_refunding_a_partial_review_item_refunds_only_the_shortfall_not_the_full_qty(): void
    {
        $p = $this->product(['regular_price' => 20]);
        $order = $this->orderInQcReview([['id' => $p->id, 'name' => $p->name, 'quantity' => 5, 'price' => 20]]);
        $order->update(['subtotal' => 100, 'total' => 100]);
        $item = $order->fulfillmentItems()->first();
        $item->update(['status' => 'partial_review', 'picked_qty' => 2]);

        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('refundMissingItem', $item->id);

        $item->refresh();
        $order->refresh();
        $this->assertSame('refunded', $item->status);
        $this->assertEquals(60.0, (float) $item->refunded_amount); // 3 units short * 20, not 5*20
        $this->assertEquals(40.0, (float) $order->subtotal); // 100 - 60
    }

    public function test_adhoc_temporary_substitute_has_no_catalog_product_and_applies_its_price_on_approval(): void
    {
        $p = $this->product(['regular_price' => 20]);
        $order = $this->orderInQcReview([['id' => $p->id, 'name' => $p->name, 'quantity' => 1, 'price' => 20]]);
        $order->update(['subtotal' => 20, 'total' => 20]);
        $item = $order->fulfillmentItems()->first();
        $item->update(['status' => 'missing']);

        Http::fake();
        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('proposeAdhocSubstitute', $item->id, 'منتج مؤقت من الفرع', 'TEMP999', 15.0, 1)
            ->call('confirmSubstituteByStaff', $item->id);

        $item->refresh();
        $order->refresh();
        // Pending-proposal fields are cleared once confirmed — the real
        // record moves to the substitutes() history (item is fully
        // resolved here, shortfall was only 1 and fully covered).
        $this->assertNull($item->substitute_product_id);
        $this->assertNull($item->substitute_name);
        $this->assertSame('substituted', $item->status);
        $confirmedSub = $item->substitutes()->sole();
        $this->assertNull($confirmedSub->substitute_product_id);
        $this->assertSame('منتج مؤقت من الفرع', $confirmedSub->substitute_name);
        $this->assertSame('TEMP999', $confirmedSub->substitute_barcode);
        $this->assertTrue($confirmedSub->isAdhoc());
        $this->assertEquals(15.0, (float) $order->subtotal); // 20 + (15-20)*1

        $effective = $order->effective_items;
        $this->assertSame('منتج مؤقت من الفرع (بديل عن: ' . $p->name . ')', $effective[0]['name']);
        $this->assertNull($effective[0]['id']);
    }

    public function test_adhoc_temporary_substitute_rejects_an_empty_name(): void
    {
        $p = $this->product();
        $order = $this->orderInQcReview([['id' => $p->id, 'name' => $p->name, 'quantity' => 1]]);
        $item = $order->fulfillmentItems()->first();
        $item->update(['status' => 'missing']);

        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('proposeAdhocSubstitute', $item->id, '  ', null, 10.0, 1);

        $this->assertSame('missing', $item->refresh()->status);
    }
}
