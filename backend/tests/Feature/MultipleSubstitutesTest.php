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
 * "اقدر اجيب له مثلا اكثر من ثلاثه منتجات بدائل" — a single missing/
 * oversized-shortfall line item can now be covered by MORE THAN ONE
 * substitute product (no cap, per explicit confirmation), each recorded in
 * OrderFulfillmentItem::substitutes(). This is on top of the existing
 * single-substitute coverage in SubstituteQuantityTest/OrderFulfillmentTest.
 */
class MultipleSubstitutesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Gate::before(fn () => true);
        $admin = User::create(['name' => 'QC', 'email' => 'qc-multisub@test.local', 'password' => bcrypt('x')]);
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function product(array $attrs = []): Product
    {
        static $n = 0;
        $n++;
        return Product::create(array_merge([
            'name' => "منتج تعدد $n",
            'slug' => "multi-p-$n",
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

    public function test_two_substitutes_together_cover_the_shortfall_with_no_refund_needed(): void
    {
        $cat = Category::create(['name' => 'فئة', 'slug' => 'multi-cat-1']);
        $p = $this->product(['regular_price' => 10]);
        $p->categories()->attach($cat->id);
        $subA = $this->product(['regular_price' => 10, 'barcode' => 'MULTI-A']);
        $subA->categories()->attach($cat->id);
        $subB = $this->product(['regular_price' => 12, 'barcode' => 'MULTI-B']);
        $subB->categories()->attach($cat->id);

        // Ordered 3, nothing picked — shortfall is 3.
        $order = $this->orderInQcReview(
            [['id' => $p->id, 'name' => $p->name, 'quantity' => 3, 'price' => 10]],
            ['subtotal' => 30, 'total' => 30]
        );
        $item = $order->fulfillmentItems()->first();
        $item->update(['status' => 'missing']);

        Http::fake();
        // First substitute covers 2 of the 3.
        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('proposeSubstitute', $item->id, $subA->id, 2)
            ->call('confirmSubstituteByStaff', $item->id);

        $item->refresh();
        $this->assertSame('missing', $item->status); // 1 unit still uncovered
        $this->assertSame(1, $item->remainingShortfallQty());

        // Second substitute covers the last unit.
        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('proposeSubstitute', $item->id, $subB->id, 1)
            ->call('confirmSubstituteByStaff', $item->id);

        $item->refresh();
        $order->refresh();
        $this->assertSame('substituted', $item->status); // fully covered now
        $this->assertSame('approved', $item->customer_approval_status);
        $this->assertSame(0, $item->remainingShortfallQty());
        $this->assertCount(2, $item->substitutes);
        $this->assertNull($item->refunded_amount);

        // subtotal = 30 + (10-10)*2 [sub A, same price] + (12-10)*1 [sub B] = 32
        $this->assertEquals(32.0, (float) $order->subtotal);
        $this->assertEquals(32.0, (float) $order->total);

        $effective = $order->effective_items;
        $this->assertCount(2, $effective); // sub A line + sub B line, no kept/refund line
        $this->assertSame(2, $effective[0]['quantity']);
        $this->assertSame(1, $effective[1]['quantity']);

        // Nothing left unresolved — QC can finish.
        Livewire::test(QcOrderReview::class, ['record' => $order->id])->call('finishQc');
        $this->assertSame('ready_for_dispatch', $order->refresh()->delivery_status);
    }

    public function test_three_substitutes_plus_a_kept_portion_fully_resolve_a_partial_review_item(): void
    {
        $cat = Category::create(['name' => 'فئة', 'slug' => 'multi-cat-2']);
        $p = $this->product(['regular_price' => 20]);
        $p->categories()->attach($cat->id);
        $sub1 = $this->product(['regular_price' => 20, 'barcode' => 'TRIO-1']);
        $sub1->categories()->attach($cat->id);
        $sub2 = $this->product(['regular_price' => 22, 'barcode' => 'TRIO-2']);
        $sub2->categories()->attach($cat->id);
        $sub3 = $this->product(['regular_price' => 18, 'barcode' => 'TRIO-3']);
        $sub3->categories()->attach($cat->id);

        // Ordered 7, 2 of the original kept — shortfall 5, covered by 3 different substitutes.
        $order = $this->orderInQcReview(
            [['id' => $p->id, 'name' => $p->name, 'quantity' => 7, 'price' => 20]],
            ['subtotal' => 140, 'total' => 140]
        );
        $item = $order->fulfillmentItems()->first();
        $item->update(['status' => 'partial_review', 'picked_qty' => 2]);

        Http::fake();
        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('scanSubstitute', $item->id, 'TRIO-1', 2)
            ->call('confirmSubstituteByStaff', $item->id);
        $this->assertSame(3, $item->refresh()->remainingShortfallQty());

        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('scanSubstitute', $item->id, 'TRIO-2', 2)
            ->call('confirmSubstituteByStaff', $item->id);
        $this->assertSame(1, $item->refresh()->remainingShortfallQty());

        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('scanSubstitute', $item->id, 'TRIO-3', 1)
            ->call('confirmSubstituteByStaff', $item->id);

        $item->refresh();
        $order->refresh();
        $this->assertSame('substituted', $item->status);
        $this->assertSame(0, $item->remainingShortfallQty());
        $this->assertCount(3, $item->substitutes);

        // subtotal = 140 + (20-20)*2 + (22-20)*2 + (18-20)*1 = 140 + 0 + 4 - 2 = 142
        $this->assertEquals(142.0, (float) $order->subtotal);

        $effective = $order->effective_items;
        $this->assertCount(4, $effective); // kept(2) + 3 substitutes, no refund line
        $this->assertSame(2, $effective[0]['quantity']);
        $this->assertSame(2, $effective[1]['quantity']);
        $this->assertSame(2, $effective[2]['quantity']);
        $this->assertSame(1, $effective[3]['quantity']);
    }

    public function test_undo_resolution_reverses_every_confirmed_substitute_at_once(): void
    {
        $cat = Category::create(['name' => 'فئة', 'slug' => 'multi-cat-3']);
        $p = $this->product(['regular_price' => 10]);
        $p->categories()->attach($cat->id);
        $subA = $this->product(['regular_price' => 15, 'barcode' => 'UNDO-A']);
        $subA->categories()->attach($cat->id);
        $subB = $this->product(['regular_price' => 5, 'barcode' => 'UNDO-B']);
        $subB->categories()->attach($cat->id);

        $order = $this->orderInQcReview(
            [['id' => $p->id, 'name' => $p->name, 'quantity' => 2, 'price' => 10]],
            ['subtotal' => 20, 'total' => 20]
        );
        $item = $order->fulfillmentItems()->first();
        $item->update(['status' => 'missing']);

        Http::fake();
        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('scanSubstitute', $item->id, 'UNDO-A', 1)
            ->call('confirmSubstituteByStaff', $item->id)
            ->call('scanSubstitute', $item->id, 'UNDO-B', 1)
            ->call('confirmSubstituteByStaff', $item->id);

        $item->refresh();
        $order->refresh();
        $this->assertSame('substituted', $item->status);
        // subtotal = 20 + (15-10) + (5-10) = 20 + 5 - 5 = 20 (net zero, but both substitutes are real)
        $this->assertEquals(20.0, (float) $order->subtotal);
        $this->assertCount(2, $item->substitutes);

        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('undoResolution', $item->id);

        $item->refresh();
        $order->refresh();
        $this->assertSame('missing', $item->status);
        $this->assertCount(0, $item->substitutes); // both reversed and deleted, not just the last one
        $this->assertEquals(20.0, (float) $order->subtotal); // net change was 0 either way, but now via zero substitutes
    }

    public function test_mark_as_available_refuses_once_a_substitute_is_already_confirmed(): void
    {
        $cat = Category::create(['name' => 'فئة', 'slug' => 'multi-cat-4']);
        $p = $this->product(['regular_price' => 10]);
        $p->categories()->attach($cat->id);
        $sub = $this->product(['regular_price' => 10, 'barcode' => 'GUARD-1']);
        $sub->categories()->attach($cat->id);

        $order = $this->orderInQcReview(
            [['id' => $p->id, 'name' => $p->name, 'quantity' => 3, 'price' => 10]],
            ['subtotal' => 30, 'total' => 30]
        );
        $item = $order->fulfillmentItems()->first();
        $item->update(['status' => 'missing']);

        Http::fake();
        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('scanSubstitute', $item->id, 'GUARD-1', 2)
            ->call('confirmSubstituteByStaff', $item->id);

        $item->refresh();
        $this->assertSame('missing', $item->status); // 1 unit still open

        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('markAsAvailable', $item->id);

        $item->refresh();
        $this->assertSame('missing', $item->status); // refused, not corrected
        $this->assertCount(1, $item->substitutes); // untouched
    }

    public function test_proposing_a_second_substitute_is_clamped_to_what_still_remains(): void
    {
        $cat = Category::create(['name' => 'فئة', 'slug' => 'multi-cat-5']);
        $p = $this->product(['regular_price' => 10]);
        $p->categories()->attach($cat->id);
        $subA = $this->product(['regular_price' => 10, 'barcode' => 'CLAMP-A']);
        $subA->categories()->attach($cat->id);
        $subB = $this->product(['regular_price' => 10, 'barcode' => 'CLAMP-B']);
        $subB->categories()->attach($cat->id);

        $order = $this->orderInQcReview(
            [['id' => $p->id, 'name' => $p->name, 'quantity' => 5, 'price' => 10]],
            ['subtotal' => 50, 'total' => 50]
        );
        $item = $order->fulfillmentItems()->first();
        $item->update(['status' => 'missing']);

        Http::fake();
        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('scanSubstitute', $item->id, 'CLAMP-A', 3)
            ->call('confirmSubstituteByStaff', $item->id);

        $this->assertSame(2, $item->refresh()->remainingShortfallQty());

        // Asks for 10 of the second substitute, but only 2 are actually still missing.
        Livewire::test(QcOrderReview::class, ['record' => $order->id])
            ->call('scanSubstitute', $item->id, 'CLAMP-B', 10);

        $this->assertSame(2, $item->refresh()->substitute_qty); // clamped to the real remainder, not 10
    }
}
