<?php

namespace Tests\Feature;

use App\Filament\Pages\QcOrderReview;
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

/**
 * Two things the user asked for after using the QC review redesign:
 * undoing a wrong confirmation (refund or substitute approval), and a
 * manual one-off fee QC can type in and have it actually added to the total.
 */
class QcCorrectionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Gate::before(fn () => true);
        $admin = User::create(['name' => 'QC', 'email' => 'qc-corrections@test.local', 'password' => bcrypt('x')]);
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function product(array $attrs = []): Product
    {
        static $n = 0;
        $n++;
        return Product::create(array_merge([
            'name' => "منتج تصحيح $n",
            'slug' => "fix-p-$n",
            'regular_price' => 100,
            'stock_status' => 'instock',
            'is_active' => true,
        ], $attrs));
    }

    private function orderInQcReview(array $items, array $overrides = []): Order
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

    public function test_undo_resolution_reverses_a_refund_and_reopens_the_item(): void
    {
        $p = $this->product(['regular_price' => 40]);
        $order = $this->orderInQcReview(
            [['id' => $p->id, 'name' => $p->name, 'quantity' => 2, 'price' => 40]],
            ['subtotal' => 80, 'total' => 80]
        );
        $item = $order->fulfillmentItems()->first();
        $item->update(['status' => 'missing']);

        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('refundMissingItem', $item->id)
            ->call('undoResolution', $item->id);

        $item->refresh();
        $order->refresh();
        $this->assertSame('missing', $item->status);
        $this->assertNull($item->refunded_amount);
        $this->assertEquals(80.0, (float) $order->subtotal);
        $this->assertEquals(80.0, (float) $order->total);
        $this->assertStringContainsString('تراجع الموظف', $order->admin_notes ?? '');
    }

    public function test_undo_resolution_reverses_an_approved_substitute(): void
    {
        $cat = Category::create(['name' => 'فئة', 'slug' => 'fix-cat-1']);
        $p = $this->product(['regular_price' => 50]);
        $p->categories()->attach($cat->id);
        $sub = $this->product(['regular_price' => 70]);
        $sub->categories()->attach($cat->id);

        $order = $this->orderInQcReview(
            [['id' => $p->id, 'name' => $p->name, 'quantity' => 1, 'price' => 50]],
            ['subtotal' => 50, 'total' => 50]
        );
        $item = $order->fulfillmentItems()->first();
        $item->update(['status' => 'missing']);

        Http::fake();
        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('proposeSubstitute', $item->id, $sub->id)
            ->call('confirmSubstituteByStaff', $item->id);

        $this->assertEquals(70.0, (float) $order->refresh()->total); // 50 + (70-50)

        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('undoResolution', $item->id);

        $item->refresh();
        $order->refresh();
        $this->assertSame('missing', $item->status);
        $this->assertNull($item->substitute_product_id);
        $this->assertNull($item->customer_approval_status);
        $this->assertEquals(50.0, (float) $order->total); // back to original
    }

    public function test_undo_resolution_restores_partial_review_not_missing_when_some_was_picked(): void
    {
        $p = $this->product(['regular_price' => 20]);
        $order = $this->orderInQcReview(
            [['id' => $p->id, 'name' => $p->name, 'quantity' => 5, 'price' => 20]],
            ['subtotal' => 100, 'total' => 100]
        );
        $item = $order->fulfillmentItems()->first();
        $item->update(['status' => 'partial_review', 'picked_qty' => 2]);

        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('refundMissingItem', $item->id)
            ->call('undoResolution', $item->id);

        $this->assertSame('partial_review', $item->refresh()->status);
        $this->assertEquals(100.0, (float) $order->refresh()->total);
    }

    public function test_undo_resolution_is_blocked_once_the_order_passed_qc(): void
    {
        $p = $this->product(['regular_price' => 40]);
        $order = $this->orderInQcReview(
            [['id' => $p->id, 'name' => $p->name, 'quantity' => 1, 'price' => 40]],
            ['subtotal' => 40, 'total' => 40]
        );
        $item = $order->fulfillmentItems()->first();
        $item->update(['status' => 'missing']);

        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('refundMissingItem', $item->id);

        $order->update(['delivery_status' => 'ready_for_dispatch']);

        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('undoResolution', $item->id);

        $this->assertSame('refunded', $item->refresh()->status);
        $this->assertEquals(0.0, (float) $order->refresh()->total);
    }

    public function test_undo_resolution_refuses_an_item_that_was_never_resolved(): void
    {
        $p = $this->product();
        $order = $this->orderInQcReview([['id' => $p->id, 'name' => $p->name, 'quantity' => 1]]);
        $item = $order->fulfillmentItems()->first();
        $item->update(['status' => 'missing']);

        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('undoResolution', $item->id);

        $this->assertSame('missing', $item->refresh()->status);
    }

    public function test_add_manual_fee_increases_total_and_records_label(): void
    {
        $p = $this->product();
        $order = $this->orderInQcReview(
            [['id' => $p->id, 'name' => $p->name, 'quantity' => 1]],
            ['subtotal' => 100, 'total' => 100]
        );

        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('addManualFee', 'رسوم تغليف', 15.0);

        $order->refresh();
        $this->assertEquals(115.0, (float) $order->total);
        $this->assertEquals(15.0, (float) $order->extra_fee);
        $this->assertSame('رسوم تغليف', $order->extra_fee_label);
        $this->assertStringContainsString('رسوم تغليف', $order->admin_notes ?? '');
    }

    public function test_add_manual_fee_rejects_empty_label_or_non_positive_amount(): void
    {
        $p = $this->product();
        $order = $this->orderInQcReview(
            [['id' => $p->id, 'name' => $p->name, 'quantity' => 1]],
            ['subtotal' => 100, 'total' => 100]
        );

        Livewire::test(QcOrderReview::class, ['record' => $order->id])->call('addManualFee', '  ', 15.0);
        Livewire::test(QcOrderReview::class, ['record' => $order->id])->call('addManualFee', 'رسوم', 0);
        Livewire::test(QcOrderReview::class, ['record' => $order->id])->call('addManualFee', 'رسوم', -5);

        $this->assertEquals(100.0, (float) $order->refresh()->total);
        $this->assertEquals(0.0, (float) $order->extra_fee);
    }

    public function test_add_manual_fee_twice_accumulates_amount_and_joins_labels(): void
    {
        $p = $this->product();
        $order = $this->orderInQcReview(
            [['id' => $p->id, 'name' => $p->name, 'quantity' => 1]],
            ['subtotal' => 100, 'total' => 100]
        );

        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('addManualFee', 'رسوم تغليف', 10.0)
            ->call('addManualFee', 'رسوم استعجال', 5.0);

        $order->refresh();
        $this->assertEquals(115.0, (float) $order->total);
        $this->assertEquals(15.0, (float) $order->extra_fee);
        $this->assertSame('رسوم تغليف + رسوم استعجال', $order->extra_fee_label);
    }

    public function test_remove_manual_fee_reverses_it(): void
    {
        $p = $this->product();
        $order = $this->orderInQcReview(
            [['id' => $p->id, 'name' => $p->name, 'quantity' => 1]],
            ['subtotal' => 100, 'total' => 100]
        );

        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('addManualFee', 'رسوم تغليف', 15.0)
            ->call('removeManualFee');

        $order->refresh();
        $this->assertEquals(100.0, (float) $order->total);
        $this->assertEquals(0.0, (float) $order->extra_fee);
        $this->assertNull($order->extra_fee_label);
    }

    public function test_picking_sheet_original_total_accounts_for_a_manual_fee(): void
    {
        $p = Product::create(['name' => 'منتج', 'slug' => 'fee-sheet-item', 'regular_price' => 50, 'is_active' => true]);
        $order = $this->orderInQcReview(
            [['id' => $p->id, 'name' => $p->name, 'quantity' => 1, 'price' => 50]],
            ['subtotal' => 50, 'total' => 50]
        );

        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('addManualFee', 'رسوم تغليف', 10.0);

        // original total must stay 50 (the fee is new, not part of what was ordered),
        // not get inflated to 60 by the naive subtotal-gap reconstruction.
        $this->get("/orders/{$order->id}/picking-sheet")
            ->assertOk()
            ->assertSee(number_format(50, 2), false)
            ->assertSee(number_format(60, 2), false)
            ->assertSee('+10.00', false);
    }
}
