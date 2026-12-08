<?php

namespace Tests\Feature;

use App\Filament\Resources\CouponResource\Pages\CreateCoupon;
use App\Filament\Resources\OrderResource\Pages\ViewOrder;
use App\Filament\Resources\ProductResource\Pages\CreateProduct;
use App\Filament\Resources\ProductResource\Pages\EditProduct;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\OrderStatusLog;
use App\Models\Product;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * The staff side of the store, end to end: data entry adds a product and a
 * coupon through the real Filament forms, a customer orders it through the
 * public API, and customer service moves the order along — with the
 * customer seeing each change.
 */
class AdminWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Http::fake();
        Gate::before(fn () => true);
        $admin = User::create(['name' => 'Admin', 'email' => 'admin@test.local', 'password' => bcrypt('x')]);
        $admin->assignRole(Role::create(['name' => 'super_admin', 'guard_name' => 'web']));
        Role::create(['name' => 'موظف طلبات', 'guard_name' => 'web']);
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        // free_delivery_first_orders_count off: this test isn't about delivery-fee
        // rules and its customer is otherwise a brand-new phone that would
        // qualify for the (on-by-default) first-orders-free perk.
        \App\Models\AppSetting::current()->update(['cod_enabled' => true, 'delivery_fee' => 20, 'free_delivery_first_orders_count' => 0]);
    }

    public function test_data_entry_to_customer_order_to_customer_service(): void
    {
        $cat = Category::create(['name' => 'المقاضي', 'slug' => 'groceries', 'is_active' => true]);

        // ── Data entry: new product through the admin form ───────────────────
        Livewire::test(CreateProduct::class)
            ->fillForm([
                'name' => 'زيت زيتون تجريبي 1 لتر',
                'slug' => 'test-olive-oil',
                'type' => 'simple',
                'regular_price' => 45,
                'sale_price' => 39.5,
                'stock_status' => 'instock',
                'categories' => [$cat->id],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $product = Product::where('slug', 'test-olive-oil')->firstOrFail();
        $this->assertEquals(39.5, $product->sale_price);
        $this->assertTrue($product->categories->contains($cat));

        // Visible in the public catalog API the app/website read.
        \App\Models\ApiKey::create(['label' => 't', 'key' => 'ck_t', 'secret_hash' => bcrypt('cs_t'), 'is_active' => true]);
        $this->withBasicAuth('ck_t', 'cs_t')->getJson("/api/v2/products/{$product->id}")
            ->assertOk()->assertJsonPath('name', 'زيت زيتون تجريبي 1 لتر');

        // Price edit is what the next order is charged.
        Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
            ->fillForm(['sale_price' => 37])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertEquals(37, $product->fresh()->sale_price);

        // ── Data entry: coupon ───────────────────────────────────────────────
        Livewire::test(CreateCoupon::class)
            ->fillForm(['code' => 'SAVE5', 'type' => 'fixed', 'amount' => 5, 'is_active' => true])
            ->call('create')
            ->assertHasNoFormErrors();
        $this->assertNotNull(Coupon::where('code', 'SAVE5')->first());

        // ── Customer orders it (COD, with the coupon) ────────────────────────
        $res = $this->withHeaders([])->postJson('/api/paymob-orders/create', [
            'customer_name' => 'عميل', 'customer_phone' => '0551234567', 'address' => 'الرياض', 'city' => 'الرياض',
            'subtotal' => 0, 'delivery_fee' => 0, 'total' => 1, 'payment_method' => 'cod', 'coupon_code' => 'save5',
            'items' => [['id' => $product->id, 'quantity' => 2]],
        ])->assertOk();
        $order = Order::findOrFail($res->json('order_id'));
        $key = $res->json('access_key');
        // 2 × 37 = 74, minus 5 coupon, plus 20 delivery — all server-side.
        $this->assertEquals(74, (float) $order->subtotal);
        $this->assertEquals(5, (float) $order->discount);
        $this->assertEquals(89, (float) $order->total);

        // ── Customer service: confirm → ship → deliver ───────────────────────
        foreach (['confirmed', 'shipped', 'delivered'] as $status) {
            Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
                ->callAction('changeStatus', data: ['delivery_status' => $status, 'note' => "→ $status"])
                ->assertHasNoActionErrors();
            $this->assertSame($status, $order->fresh()->delivery_status);
            // The customer's own view of the order reflects it.
            $this->getJson("/api/paymob-orders/{$order->id}?key=$key")->assertJsonPath('delivery_status', $status);
        }
        $this->assertSame(3, OrderStatusLog::where('order_id', $order->id)->count());

        // A delivered order can no longer be self-cancelled by the customer.
        $this->postJson("/api/paymob-orders/{$order->id}/cancel", [], ['X-Order-Key' => $key])->assertStatus(422);
    }
}
