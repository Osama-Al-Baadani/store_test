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
 * Edge cases for the partial-substitute-quantity + ad-hoc temporary
 * substitute feature, on top of the main scenarios already covered in
 * OrderFulfillmentTest. Separate file to keep it navigable — this is a
 * genuinely new sub-feature (substitute_qty/substitute_name/
 * substitute_barcode on OrderFulfillmentItem), not just more coverage of
 * what was already there.
 */
class SubstituteQuantityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Gate::before(fn () => true);
        $admin = User::create(['name' => 'QC', 'email' => 'qc-edge@test.local', 'password' => bcrypt('x')]);
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function product(array $attrs = []): Product
    {
        static $n = 0;
        $n++;
        return Product::create(array_merge([
            'name' => "منتج حافة $n",
            'slug' => "edge-p-$n",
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

    public function test_proposing_a_catalog_substitute_on_a_fully_picked_item_is_rejected(): void
    {
        $cat = Category::create(['name' => 'فئة', 'slug' => 'edge-cat-1']);
        $p = $this->product();
        $p->categories()->attach($cat->id);
        $sub = $this->product();
        $sub->categories()->attach($cat->id);

        $order = $this->orderInQcReview([['id' => $p->id, 'name' => $p->name, 'quantity' => 1]]);
        $item = $order->fulfillmentItems()->first();
        $item->update(['status' => 'picked', 'picked_qty' => 1]); // nothing missing

        Http::fake();
        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('proposeSubstitute', $item->id, $sub->id);

        $item->refresh();
        $this->assertSame('picked', $item->status);
        $this->assertNull($item->substitute_product_id);
    }

    public function test_proposing_an_adhoc_substitute_on_a_fully_picked_item_is_rejected(): void
    {
        $p = $this->product();
        $order = $this->orderInQcReview([['id' => $p->id, 'name' => $p->name, 'quantity' => 1]]);
        $item = $order->fulfillmentItems()->first();
        $item->update(['status' => 'picked', 'picked_qty' => 1]);

        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('proposeAdhocSubstitute', $item->id, 'بديل مؤقت', null, 10.0, 1);

        $item->refresh();
        $this->assertSame('picked', $item->status);
        $this->assertNull($item->substitute_name);
    }

    public function test_substitute_fully_covering_a_partial_review_shortfall_leaves_no_refund(): void
    {
        $cat = Category::create(['name' => 'فئة', 'slug' => 'edge-cat-2']);
        $p = $this->product(['regular_price' => 20]);
        $p->categories()->attach($cat->id);
        $sub = $this->product(['regular_price' => 20]);
        $sub->categories()->attach($cat->id);

        // Ordered 5, 3 of the original picked — shortfall is 2.
        $order = $this->orderInQcReview(
            [['id' => $p->id, 'name' => $p->name, 'quantity' => 5, 'price' => 20]],
            ['subtotal' => 100, 'total' => 100]
        );
        $item = $order->fulfillmentItems()->first();
        $item->update(['status' => 'partial_review', 'picked_qty' => 3]);

        Http::fake();
        // Substitute covers the full shortfall (no qty passed = defaults to shortfall).
        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('proposeSubstitute', $item->id, $sub->id)
            ->call('confirmSubstituteByStaff', $item->id);

        $item->refresh();
        $order->refresh();
        $this->assertSame('substituted', $item->status); // fully covered — terminal, no refund needed
        $this->assertSame(2, $item->substitutes()->sole()->substitute_qty);
        $this->assertNull($item->refunded_amount); // nothing left over to refund
        $this->assertEquals(100.0, (float) $order->subtotal); // same price, same qty covered — no change

        $effective = $order->effective_items;
        $this->assertCount(2, $effective); // kept (3 original) + substitute (2) — no refunded line
        $this->assertSame(3, $effective[0]['quantity']);
        $this->assertSame(2, $effective[1]['quantity']);
    }

    public function test_scan_substitute_honors_an_explicit_quantity_below_the_shortfall(): void
    {
        $p = $this->product(['barcode' => 'ORIGBC1', 'regular_price' => 10]);
        $subProduct = $this->product(['barcode' => 'SUBBC1', 'regular_price' => 10]);

        $order = $this->orderInQcReview(
            [['id' => $p->id, 'name' => $p->name, 'quantity' => 4, 'price' => 10]],
            ['subtotal' => 40, 'total' => 40]
        );
        $item = $order->fulfillmentItems()->first();
        $item->update(['status' => 'missing']); // shortfall = 4

        Http::fake();
        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('scanSubstitute', $item->id, 'SUBBC1', 1) // only 1 of the 4 covered
            ->call('confirmSubstituteByStaff', $item->id);

        $item->refresh();
        $order->refresh();
        $this->assertSame(1, $item->substitutes()->sole()->substitute_qty);
        // The remaining 3 are NOT auto-refunded — the item reopens so staff
        // can propose another substitute for them instead, same reason this
        // feature exists at all.
        $this->assertSame('missing', $item->status);
        $this->assertNull($item->refunded_amount);
        $this->assertEquals(40.0, (float) $order->subtotal); // same price, nothing refunded yet

        // Staff decides there's no more substitute coming — refunds what's left explicitly.
        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('refundMissingItem', $item->id);

        $item->refresh();
        $order->refresh();
        $this->assertSame('refunded', $item->status);
        $this->assertEquals(30.0, (float) $item->refunded_amount); // 3 units * 10
        $this->assertEquals(10.0, (float) $order->subtotal); // 40 + 0 (same price) - 30
    }

    public function test_effective_items_three_way_split_kept_substitute_and_refunded(): void
    {
        $cat = Category::create(['name' => 'فئة', 'slug' => 'edge-cat-3']);
        $p = $this->product(['regular_price' => 10]);
        $p->categories()->attach($cat->id);
        $sub = $this->product(['regular_price' => 12]);
        $sub->categories()->attach($cat->id);

        // Ordered 5: 2 kept from original, substitute covers 2 more, 1 unit refunded.
        $order = $this->orderInQcReview(
            [['id' => $p->id, 'name' => $p->name, 'quantity' => 5, 'price' => 10]],
            ['subtotal' => 50, 'total' => 50]
        );
        $item = $order->fulfillmentItems()->first();
        $item->update(['status' => 'partial_review', 'picked_qty' => 2]);

        Http::fake();
        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('proposeSubstitute', $item->id, $sub->id, 2)
            ->call('confirmSubstituteByStaff', $item->id);

        // The substitute only covers 2 of the 3 missing — the item reopens
        // (remainingShortfallQty() === 1) instead of auto-refunding the
        // last unit; staff decides there's no second substitute coming and
        // refunds it explicitly, same two-step flow as any other remainder.
        $item->refresh();
        $this->assertSame('partial_review', $item->status); // picked_qty > 0, so it reopens here not to 'missing'
        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('refundMissingItem', $item->id);

        $order->refresh();
        $effective = $order->effective_items;

        $this->assertCount(3, $effective);
        $this->assertSame(2, $effective[0]['quantity']); // kept original
        $this->assertSame($p->name, $effective[0]['name']);
        $this->assertSame(2, $effective[1]['quantity']); // substitute
        $this->assertStringContainsString($sub->name, $effective[1]['name']);
        $this->assertEquals(12.0, (float) $effective[1]['price']);
        $this->assertSame(1, $effective[2]['quantity']); // refunded remainder
        $this->assertEquals(0.0, (float) $effective[2]['price']);
        $this->assertStringContainsString('غير متوفر', $effective[2]['name']);
    }

    public function test_effective_items_for_a_refunded_partial_review_keeps_the_delivered_portion(): void
    {
        $p = $this->product(['regular_price' => 10]);
        $order = $this->orderInQcReview(
            [['id' => $p->id, 'name' => $p->name, 'quantity' => 5, 'price' => 10]],
            ['subtotal' => 50, 'total' => 50]
        );
        $item = $order->fulfillmentItems()->first();
        $item->update(['status' => 'partial_review', 'picked_qty' => 3]);

        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('refundMissingItem', $item->id);

        $order->refresh();
        $effective = $order->effective_items;

        $this->assertCount(2, $effective);
        $this->assertSame(3, $effective[0]['quantity']);
        $this->assertSame($p->name, $effective[0]['name']); // unchanged, still being delivered
        $this->assertSame(2, $effective[1]['quantity']);
        $this->assertStringContainsString('غير متوفر', $effective[1]['name']);
    }

    public function test_finish_qc_is_blocked_by_an_unresolved_partial_review_item(): void
    {
        $p = $this->product();
        $order = $this->orderInQcReview([['id' => $p->id, 'name' => $p->name, 'quantity' => 5]]);
        $item = $order->fulfillmentItems()->first();
        $item->update(['status' => 'partial_review', 'picked_qty' => 2]);

        Livewire::test(QcOrderReview::class, ['record' => $order->id])->call('finishQc');

        $this->assertSame('qc_review', $order->refresh()->delivery_status);
    }

    public function test_refunding_a_rejected_substitute_refunds_the_shortfall(): void
    {
        $cat = Category::create(['name' => 'فئة', 'slug' => 'edge-cat-4']);
        $p = $this->product(['regular_price' => 15]);
        $p->categories()->attach($cat->id);
        $sub = $this->product(['regular_price' => 15]);
        $sub->categories()->attach($cat->id);

        $order = $this->orderInQcReview(
            [['id' => $p->id, 'name' => $p->name, 'quantity' => 2, 'price' => 15]],
            ['subtotal' => 30, 'total' => 30]
        );
        $item = $order->fulfillmentItems()->first();
        $item->update(['status' => 'missing']);

        Http::fake();
        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('proposeSubstitute', $item->id, $sub->id);
        $item->update(['customer_approval_status' => 'rejected']);

        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('refundMissingItem', $item->id);

        $item->refresh();
        $order->refresh();
        $this->assertSame('refunded', $item->status);
        $this->assertEquals(30.0, (float) $item->refunded_amount);
        $this->assertEquals(0.0, (float) $order->subtotal);
    }

    /**
     * Regression guard for a real scoping bug caught and fixed while
     * building unresolvedCount(): an ungrouped ->orWhere() after the
     * relation's own order_id constraint would OR across ALL orders, not
     * just this one — this proves a second order's pending substitute
     * doesn't leak into the first order's count.
     */
    public function test_unresolved_count_does_not_leak_across_orders(): void
    {
        $cat = Category::create(['name' => 'فئة', 'slug' => 'edge-cat-5']);
        $p1 = $this->product();
        $p1->categories()->attach($cat->id);
        $sub1 = $this->product();
        $sub1->categories()->attach($cat->id);
        $p2 = $this->product();

        $orderA = $this->orderInQcReview([['id' => $p1->id, 'name' => $p1->name, 'quantity' => 1]]);
        $itemA = $orderA->fulfillmentItems()->first();
        $itemA->update(['status' => 'missing']);

        $orderB = $this->orderInQcReview([['id' => $p2->id, 'name' => $p2->name, 'quantity' => 1]]);
        $itemB = $orderB->fulfillmentItems()->first();
        $itemB->update(['status' => 'picked', 'picked_qty' => 1]); // fully resolved

        Http::fake();
        Livewire::test(QcOrderReview::class, ['record' => $orderA->id])
            ->call('proposeSubstitute', $itemA->id, $sub1->id); // orderA now has a 'substituted'/'pending' row

        // orderB has nothing unresolved of its own — must read 0, not 1.
        $component = Livewire::test(QcOrderReview::class, ['record' => $orderB->id]);
        $this->assertSame(0, $component->instance()->unresolvedCount());
    }
}
