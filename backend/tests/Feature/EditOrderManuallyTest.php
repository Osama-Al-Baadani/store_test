<?php

namespace Tests\Feature;

use App\Filament\Resources\OrderResource\Pages\EditOrder;
use App\Filament\Resources\OrderResource\Pages\ViewOrder;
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
 * Staff editing a manually-created (WhatsApp) order's products/quantities
 * after the fact — e.g. the exact real-world case that prompted this (order
 * #300613, 2026-10-31): a refund applied to the wrong quantity, needing a
 * correction that previously required a raw DB script.
 */
class EditOrderManuallyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Gate::before(fn () => true);
        $admin = User::create(['name' => 'Staff', 'email' => 'staff@test.local', 'password' => bcrypt('x')]);
        // canAccessPanel() requires some role, independent of Gate::before.
        $admin->assignRole(\Spatie\Permission\Models\Role::create(['name' => 'super_admin', 'guard_name' => 'web']));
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
            'regular_price' => 50,
            'stock_status' => 'instock',
            'stock_quantity' => 20,
            'is_active' => true,
        ], $attrs));
    }

    /** Mirrors what CreateOrder actually does — decrements stock for the
     * order's own items at creation — so a test's starting stock_quantity
     * represents real pre-order stock, matching what EditOrder's delta
     * math will be comparing against. */
    private function whatsappOrder(array $items, array $overrides = []): Order
    {
        $order = Order::create(array_merge([
            'access_key' => 'x' . uniqid(),
            'customer_name' => 'عميل واتساب',
            'customer_phone' => '0551112222',
            'address' => 'الرياض',
            'city' => 'الرياض',
            'subtotal' => collect($items)->sum(fn ($i) => $i['price'] * $i['quantity']),
            'delivery_fee' => 0,
            'total' => collect($items)->sum(fn ($i) => $i['price'] * $i['quantity']),
            'status' => 'cod',
            'delivery_status' => 'confirmed',
            'payment_method' => 'cod',
            'source' => 'whatsapp',
            'items' => $items,
        ], $overrides));

        $catalogItems = collect($items)
            ->filter(fn ($i) => $i['id'] !== null)
            ->map(fn ($i) => ['id' => $i['id'], 'quantity' => $i['quantity']])
            ->values()->all();
        if ($catalogItems) {
            Product::decrementStockForItems($catalogItems);
        }

        return $order;
    }

    public function test_increasing_quantity_decrements_additional_stock(): void
    {
        $p = $this->product(['stock_quantity' => 10]);
        $order = $this->whatsappOrder([['id' => $p->id, 'name' => $p->name, 'quantity' => 2, 'price' => 50]]);

        Livewire::test(EditOrder::class, ['record' => $order->id])
            ->fillForm(['items' => [['product_id' => $p->id, 'name' => $p->name, 'price' => 50, 'quantity' => 5, 'barcode' => null]]])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(5, $order->fresh()->items[0]['quantity']);
        $this->assertSame(5, $p->refresh()->stock_quantity); // 10 - (5-2)
        $this->assertEquals(250.0, (float) $order->fresh()->total); // 5 * 50
    }

    public function test_decreasing_quantity_restocks_the_difference(): void
    {
        $p = $this->product(['stock_quantity' => 10]);
        $order = $this->whatsappOrder([['id' => $p->id, 'name' => $p->name, 'quantity' => 5, 'price' => 50]]);

        Livewire::test(EditOrder::class, ['record' => $order->id])
            ->fillForm(['items' => [['product_id' => $p->id, 'name' => $p->name, 'price' => 50, 'quantity' => 2, 'barcode' => null]]])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(8, $p->refresh()->stock_quantity); // 10 - 5 (order) + 3 (restocked diff)
    }

    public function test_removing_an_item_fully_restocks_it(): void
    {
        $p1 = $this->product(['stock_quantity' => 10]);
        $p2 = $this->product(['stock_quantity' => 10]);
        $order = $this->whatsappOrder([
            ['id' => $p1->id, 'name' => $p1->name, 'quantity' => 3, 'price' => 50],
            ['id' => $p2->id, 'name' => $p2->name, 'quantity' => 2, 'price' => 50],
        ]);

        // Only p2 remains.
        Livewire::test(EditOrder::class, ['record' => $order->id])
            ->fillForm(['items' => [['product_id' => $p2->id, 'name' => $p2->name, 'price' => 50, 'quantity' => 2, 'barcode' => null]]])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(10, $p1->refresh()->stock_quantity); // 10 - 3 (order) + 3 (fully restocked) = back to 10
        $this->assertSame(8, $p2->refresh()->stock_quantity); // 10 - 2 (order), untouched by the edit
        $this->assertCount(1, $order->fresh()->items);
    }

    public function test_adding_a_new_item_decrements_its_stock(): void
    {
        $p1 = $this->product(['stock_quantity' => 10]);
        $p2 = $this->product(['stock_quantity' => 10]);
        $order = $this->whatsappOrder([['id' => $p1->id, 'name' => $p1->name, 'quantity' => 1, 'price' => 50]]);

        Livewire::test(EditOrder::class, ['record' => $order->id])
            ->fillForm(['items' => [
                ['product_id' => $p1->id, 'name' => $p1->name, 'price' => 50, 'quantity' => 1, 'barcode' => null],
                ['product_id' => $p2->id, 'name' => $p2->name, 'price' => 50, 'quantity' => 3, 'barcode' => null],
            ]])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(9, $p1->refresh()->stock_quantity); // 10 - 1 (order), unchanged by the edit itself
        $this->assertSame(7, $p2->refresh()->stock_quantity); // 10 - 3 (newly added)
        $this->assertCount(2, $order->fresh()->items);
    }

    public function test_insufficient_stock_for_an_increase_aborts_the_whole_edit(): void
    {
        $p = $this->product(['stock_quantity' => 3]);
        $order = $this->whatsappOrder([['id' => $p->id, 'name' => $p->name, 'quantity' => 2, 'price' => 50]]);

        Livewire::test(EditOrder::class, ['record' => $order->id])
            ->fillForm(['items' => [['product_id' => $p->id, 'name' => $p->name, 'price' => 50, 'quantity' => 10, 'barcode' => null]]])
            ->call('save');

        $this->assertSame(2, $order->fresh()->items[0]['quantity']); // unchanged
        $this->assertSame(1, $p->refresh()->stock_quantity); // 3 - 2 (order), untouched by the failed edit
    }

    public function test_editing_an_order_already_mid_fulfillment_resets_progress_and_reverts_to_picking(): void
    {
        $p = $this->product(['stock_quantity' => 10]);
        $order = $this->whatsappOrder(
            [['id' => $p->id, 'name' => $p->name, 'quantity' => 2, 'price' => 50]],
            ['delivery_status' => 'qc_review']
        );
        OrderFulfillmentItem::seedForOrder($order);
        $order->fulfillmentItems()->update(['status' => 'picked', 'picked_qty' => 2]);
        $order->update(['qc_user_id' => auth()->id(), 'picker_user_id' => auth()->id()]);

        Livewire::test(EditOrder::class, ['record' => $order->id])
            ->fillForm(['items' => [['product_id' => $p->id, 'name' => $p->name, 'price' => 50, 'quantity' => 4, 'barcode' => null]]])
            ->call('save')
            ->assertHasNoFormErrors();

        $order->refresh();
        $this->assertSame('picking', $order->delivery_status);
        $this->assertNull($order->picker_user_id);
        $this->assertNull($order->qc_user_id);

        $freshItem = $order->fulfillmentItems()->first();
        $this->assertSame('pending', $freshItem->status);
        $this->assertSame(0, $freshItem->picked_qty);
        $this->assertStringContainsString('انصفّر', $order->admin_notes ?? '');
    }

    public function test_editing_a_still_unstarted_order_does_not_touch_delivery_status(): void
    {
        $p = $this->product(['stock_quantity' => 10]);
        $order = $this->whatsappOrder([['id' => $p->id, 'name' => $p->name, 'quantity' => 1, 'price' => 50]]);

        Livewire::test(EditOrder::class, ['record' => $order->id])
            ->fillForm(['items' => [['product_id' => $p->id, 'name' => $p->name, 'price' => 50, 'quantity' => 2, 'barcode' => null]]])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('confirmed', $order->fresh()->delivery_status);
    }

    public function test_edit_is_blocked_once_the_order_has_shipped(): void
    {
        $p = $this->product();
        $order = $this->whatsappOrder(
            [['id' => $p->id, 'name' => $p->name, 'quantity' => 1, 'price' => 50]],
            ['delivery_status' => 'shipped']
        );

        // Not asserting auth()->user()->can('update', ...) here — setUp()'s
        // blanket Gate::before(fn () => true) (needed for the rest of this
        // file's Filament/Livewire calls to work at all) would always make
        // that true regardless of policy logic. isEditableByStaff() is the
        // real gate both OrderPolicy::update() and the edit button check,
        // and it's covered directly here plus end-to-end via the button
        // visibility test below.
        $this->assertFalse($order->isEditableByStaff());
    }

    public function test_edit_is_blocked_for_app_and_web_orders(): void
    {
        $p = $this->product();
        $order = $this->whatsappOrder(
            [['id' => $p->id, 'name' => $p->name, 'quantity' => 1, 'price' => 50]],
            ['source' => 'app']
        );

        $this->assertFalse($order->isEditableByStaff());
    }

    public function test_edit_button_visibility_matches_editability(): void
    {
        $p = $this->product();
        $editable = $this->whatsappOrder([['id' => $p->id, 'name' => $p->name, 'quantity' => 1, 'price' => 50]]);
        $shipped = $this->whatsappOrder(
            [['id' => $p->id, 'name' => $p->name, 'quantity' => 1, 'price' => 50]],
            ['delivery_status' => 'shipped']
        );

        $this->get(\App\Filament\Resources\OrderResource::getUrl('view', ['record' => $editable]))
            ->assertOk()->assertSee('تعديل الطلب');

        $this->get(\App\Filament\Resources\OrderResource::getUrl('view', ['record' => $shipped]))
            ->assertOk()->assertDontSee('تعديل الطلب');
    }
}
