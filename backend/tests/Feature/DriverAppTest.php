<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * تطبيق الموصلين (المرحلة الأولى، 2026-11-22): تسجيل دخول بحساب الموظف
 * نفسه شرط دور "الموصل"، قائمة الطلبات المسندة فقط، ومنع مندوب من
 * التعديل على طلب مو مسند له.
 */
class DriverAppTest extends TestCase
{
    use RefreshDatabase;

    private function driverUser(string $email = 'driver@test.com'): User
    {
        Role::findOrCreate('الموصل', 'web');
        $user = User::factory()->create(['email' => $email, 'password' => bcrypt('secret123')]);
        $user->assignRole('الموصل');
        return $user;
    }

    private function order(?int $driverId = null, string $status = 'ready_for_dispatch'): Order
    {
        return Order::create([
            'customer_name' => 'عميل', 'customer_phone' => '0551234567',
            'address' => 'الرياض', 'city' => 'الرياض',
            'subtotal' => 100, 'delivery_fee' => 0, 'total' => 100,
            'status' => 'cod', 'payment_method' => 'cod',
            'delivery_status' => $status, 'driver_user_id' => $driverId,
            'items' => [],
        ]);
    }

    public function test_login_succeeds_for_a_user_with_the_driver_role(): void
    {
        $this->driverUser();
        $this->postJson('/api/driver/login', ['email' => 'driver@test.com', 'password' => 'secret123'])
            ->assertOk()
            ->assertJsonStructure(['token', 'name']);
    }

    public function test_login_is_rejected_for_a_user_without_the_driver_role(): void
    {
        $user = User::factory()->create(['email' => 'staff@test.com', 'password' => bcrypt('secret123')]);
        $this->postJson('/api/driver/login', ['email' => 'staff@test.com', 'password' => 'secret123'])
            ->assertStatus(403);
    }

    public function test_login_is_rejected_for_wrong_password(): void
    {
        $this->driverUser();
        $this->postJson('/api/driver/login', ['email' => 'driver@test.com', 'password' => 'wrong'])
            ->assertStatus(401);
    }

    private function tokenFor(User $user): string
    {
        return \App\Models\DriverAuthToken::issue($user->id);
    }

    public function test_my_orders_only_returns_orders_assigned_to_this_driver(): void
    {
        $driver = $this->driverUser();
        $otherDriver = $this->driverUser('other@test.com');

        $mine = $this->order($driver->id);
        $this->order($otherDriver->id); // طلب مندوب ثاني — ما يظهر لي

        $token = $this->tokenFor($driver);
        $response = $this->withHeader('Authorization', "Bearer $token")->getJson('/api/driver/orders')->assertOk();

        $ids = collect($response->json('orders'))->pluck('id');
        $this->assertTrue($ids->contains($mine->id));
        $this->assertCount(1, $ids);
    }

    public function test_driver_cannot_update_an_order_not_assigned_to_them(): void
    {
        $driver = $this->driverUser();
        $otherDriver = $this->driverUser('other2@test.com');
        $order = $this->order($otherDriver->id);

        $token = $this->tokenFor($driver);
        $this->withHeader('Authorization', "Bearer $token")
            ->postJson("/api/driver/orders/{$order->id}/status", ['status' => 'shipped'])
            ->assertStatus(403);
    }

    public function test_driver_can_mark_their_own_order_shipped_then_delivered(): void
    {
        $driver = $this->driverUser();
        $order = $this->order($driver->id);
        $token = $this->tokenFor($driver);

        $this->withHeader('Authorization', "Bearer $token")
            ->postJson("/api/driver/orders/{$order->id}/status", ['status' => 'shipped'])
            ->assertOk();
        $this->assertEquals('shipped', $order->fresh()->delivery_status);

        $this->withHeader('Authorization', "Bearer $token")
            ->postJson("/api/driver/orders/{$order->id}/status", ['status' => 'delivered', 'cod_collected_amount' => 100])
            ->assertOk();

        $fresh = $order->fresh();
        $this->assertEquals('delivered', $fresh->delivery_status);
        $this->assertEquals(100, $fresh->cod_collected_amount);
    }

    public function test_delivery_failed_requires_a_reason(): void
    {
        $driver = $this->driverUser();
        $order = $this->order($driver->id);
        $token = $this->tokenFor($driver);

        $this->withHeader('Authorization', "Bearer $token")
            ->postJson("/api/driver/orders/{$order->id}/status", ['status' => 'delivery_failed'])
            ->assertStatus(422);

        $this->withHeader('Authorization', "Bearer $token")
            ->postJson("/api/driver/orders/{$order->id}/status", ['status' => 'delivery_failed', 'failed_reason' => 'العميل لم يرد'])
            ->assertOk();

        $this->assertEquals('العميل لم يرد', $order->fresh()->delivery_failed_reason);
    }

    public function test_requests_without_a_token_are_rejected(): void
    {
        $order = $this->order();
        $this->postJson("/api/driver/orders/{$order->id}/status", ['status' => 'shipped'])
            ->assertStatus(401);
    }
}
