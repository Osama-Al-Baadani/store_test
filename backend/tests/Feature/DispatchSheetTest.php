<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DispatchSheetTest extends TestCase
{
    use RefreshDatabase;

    private function readyOrder(string $name, ?string $gps, float $total = 100): Order
    {
        $p = Product::create(['name' => $name, 'slug' => str()->slug($name) . '-' . uniqid(), 'regular_price' => $total, 'is_active' => true]);
        return Order::create([
            'access_key' => 'x' . uniqid(),
            'customer_name' => $name,
            'customer_phone' => '0551234567',
            'address' => 'عنوان',
            'city' => 'الرياض',
            'gps_coordinates' => $gps,
            'subtotal' => $total,
            'delivery_fee' => 0,
            'total' => $total,
            'status' => 'cod',
            'delivery_status' => 'ready_for_dispatch',
            'payment_method' => 'cod',
            'items' => [['id' => $p->id, 'name' => $p->name, 'quantity' => 1]],
        ]);
    }

    public function test_guest_is_rejected(): void
    {
        $this->get('/orders/dispatch-sheet')->assertStatus(401);
    }

    public function test_orders_are_sorted_nearest_branch_first(): void
    {
        $admin = User::create(['name' => 'Admin', 'email' => 'dispatch@test.local', 'password' => bcrypt('x')]);
        $this->actingAs($admin);

        Branch::create(['name' => 'الفرع الرئيسي', 'city' => 'الرياض', 'lat' => 24.7136, 'lng' => 46.6753, 'is_active' => true]);

        // ~600m from the branch.
        $near = $this->readyOrder('قريب', '24.7180,46.6753');
        // ~55km from the branch.
        $far = $this->readyOrder('بعيد', '25.2000,46.6753');

        $response = $this->get('/orders/dispatch-sheet')->assertOk();
        $html = $response->getContent();

        $this->assertTrue(strpos($html, 'قريب') < strpos($html, 'بعيد'));
    }

    public function test_an_order_with_unparseable_gps_does_not_crash_and_sorts_last(): void
    {
        $admin = User::create(['name' => 'Admin', 'email' => 'dispatch2@test.local', 'password' => bcrypt('x')]);
        $this->actingAs($admin);

        Branch::create(['name' => 'الفرع الرئيسي', 'city' => 'الرياض', 'lat' => 24.7136, 'lng' => 46.6753, 'is_active' => true]);

        $good = $this->readyOrder('جيد', '24.7180,46.6753');
        $bad = $this->readyOrder('تالف', 'ليس إحداثيات');

        $response = $this->get('/orders/dispatch-sheet')->assertOk();
        $html = $response->getContent();

        $this->assertTrue(strpos($html, 'جيد') < strpos($html, 'تالف'));
    }
}
