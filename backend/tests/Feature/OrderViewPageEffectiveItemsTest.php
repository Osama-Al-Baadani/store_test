<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderFulfillmentItem;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

/**
 * Regression for a real support case (order #300613, 2026-10-31): the
 * order total correctly dropped after QC refunded an unavailable item, but
 * the admin's own order-view page still listed the original items with no
 * indication anything changed — looked like the total "wasn't calculating
 * quantity right" when actually one whole line had been refunded out.
 */
class OrderViewPageEffectiveItemsTest extends TestCase
{
    use RefreshDatabase;

    public function test_order_view_page_shows_a_refunded_items_note_not_the_raw_original(): void
    {
        Gate::before(fn () => true);
        $admin = User::create(['name' => 'Admin', 'email' => 'admin@test.local', 'password' => bcrypt('x')]);
        $admin->assignRole(\Spatie\Permission\Models\Role::create(['name' => 'super_admin', 'guard_name' => 'web']));
        $this->actingAs($admin);

        $p = Product::create(['name' => 'منتج نفدت كميته', 'slug' => 'oos-view', 'regular_price' => 26.7, 'is_active' => true]);

        $order = Order::create([
            'access_key' => 'x' . uniqid(),
            'customer_name' => 'عميل',
            'customer_phone' => '0551234567',
            'address' => 'الرياض',
            'city' => 'الرياض',
            'subtotal' => 58.53,
            'delivery_fee' => 0,
            'total' => 58.53,
            'status' => 'cod',
            'delivery_status' => 'ready_for_dispatch',
            'payment_method' => 'cod',
            'items' => [['id' => $p->id, 'name' => $p->name, 'quantity' => 1, 'price' => 26.7]],
        ]);
        OrderFulfillmentItem::seedForOrder($order);
        $order->fulfillmentItems()->update(['status' => 'refunded', 'refunded_amount' => 26.7]);
        $order->update(['subtotal' => 31.83, 'total' => 31.83]);

        $this->get(\App\Filament\Resources\OrderResource::getUrl('view', ['record' => $order]))
            ->assertOk()
            ->assertSee('منتج نفدت كميته')
            ->assertSee('غير متوفر');
    }
}
