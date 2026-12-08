<?php

namespace Tests\Feature;

use App\Filament\Resources\AbandonedCartResource\Pages\ListAbandonedCarts;
use App\Filament\Resources\OrderResource;
use App\Filament\Resources\OrderResource\Pages\CreateOrder;
use App\Models\AbandonedCart;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * "تحويل إلى طلب" on an abandoned cart — per explicit follow-up feedback,
 * this hands off to the SAME "طلب جديد" form already used for WhatsApp/
 * phone-placed manual orders (OrderResource\Pages\CreateOrder), pre-filled
 * from the cart, rather than creating the order directly. Staff reviews
 * address/payment method themselves there, and it's visibly tagged as
 * having come from an abandoned cart (source = 'abandoned_cart').
 */
class AbandonedCartConversionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Gate::before(fn () => true);
        $admin = User::create(['name' => 'Staff', 'email' => 'cart-convert@test.local', 'password' => bcrypt('x')]);
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function product(array $attrs = []): Product
    {
        static $n = 0;
        $n++;
        return Product::create(array_merge([
            'name' => "منتج سلة $n",
            'slug' => "cart-p-$n",
            'regular_price' => 50,
            'stock_status' => 'instock',
            'is_active' => true,
        ], $attrs));
    }

    public function test_converting_a_cart_redirects_to_order_create_prefilled_with_current_prices(): void
    {
        // Price changed from 50 (captured at abandon time) to 70 since —
        // the prefill must carry the current 70, never the stale one.
        $p = $this->product(['regular_price' => 70, 'stock_quantity' => 10]);
        $cart = AbandonedCart::create([
            'name' => 'عميل مهجور',
            'phone' => '0551112222',
            'total' => 50,
            'cart_items' => [
                ['product_id' => $p->id, 'name' => $p->name, 'sku' => $p->sku, 'qty' => 2, 'price' => 50],
            ],
        ]);

        Livewire::test(ListAbandonedCarts::class)
            ->callTableAction('convertToOrder', $cart)
            ->assertRedirect(OrderResource::getUrl('create'));

        $prefill = session('order_create_prefill');
        $this->assertSame($cart->id, $prefill['abandoned_cart_id']);
        $this->assertSame('عميل مهجور', $prefill['data']['customer_name']);
        $this->assertSame('0551112222', $prefill['data']['customer_phone']);
        $this->assertEquals(70.0, $prefill['data']['items'][0]['price']);
        $this->assertSame(2, $prefill['data']['items'][0]['quantity']);

        // Cart isn't touched until the order is actually created.
        $this->assertDatabaseHas('abandoned_carts', ['id' => $cart->id]);
    }

    public function test_create_order_page_consumes_the_prefill_once_and_tags_the_order_as_from_an_abandoned_cart(): void
    {
        $p = $this->product(['regular_price' => 70, 'stock_quantity' => 10]);
        $cart = AbandonedCart::create([
            'name' => 'عميل مهجور',
            'phone' => '0551112222',
            'total' => 50,
            'cart_items' => [
                ['product_id' => $p->id, 'name' => $p->name, 'sku' => $p->sku, 'qty' => 2, 'price' => 50],
            ],
        ]);

        Livewire::test(ListAbandonedCarts::class)->callTableAction('convertToOrder', $cart);
        $this->assertNotNull(session('order_create_prefill')); // sanity: it was actually set

        $component = Livewire::test(CreateOrder::class);
        $component->assertSchemaStateSet([
            'customer_name' => 'عميل مهجور',
            'customer_phone' => '0551112222',
        ]);

        // One-time handoff — pulled (and cleared) the moment the page loaded.
        $this->assertNull(session('order_create_prefill'));

        $component
            ->fillForm([
                'customer_name' => 'عميل مهجور',
                'customer_phone' => '0551112222',
                'city' => 'الرياض',
                'address' => 'حي النسيم، الرياض',
                'payment_method' => 'cod',
                'delivery_fee' => 15,
                'items' => [
                    ['product_id' => $p->id, 'name' => $p->name, 'price' => 70, 'quantity' => 2, 'barcode' => $p->sku, 'image' => null],
                ],
            ])
            ->call('create');

        $order = Order::where('customer_phone', '0551112222')->first();
        $this->assertNotNull($order);
        $this->assertSame('abandoned_cart', $order->source);
        $this->assertSame('confirmed', $order->delivery_status);
        $this->assertSame('cod', $order->status);
        $this->assertEquals(140.0, (float) $order->subtotal); // 70 * 2, not the stale 50 * 2
        $this->assertEquals(8, $p->refresh()->stock_quantity); // 10 - 2

        $this->assertDatabaseMissing('abandoned_carts', ['id' => $cart->id]);
    }

    public function test_converting_a_cart_warns_and_does_not_touch_it_if_every_product_was_deleted(): void
    {
        $cart = AbandonedCart::create([
            'name' => 'عميل',
            'phone' => '0553334444',
            'total' => 50,
            'cart_items' => [
                ['product_id' => 999999, 'name' => 'منتج محذوف', 'qty' => 1, 'price' => 50],
            ],
        ]);

        Livewire::test(ListAbandonedCarts::class)->callTableAction('convertToOrder', $cart);

        $this->assertNull(session('order_create_prefill'));
        $this->assertDatabaseHas('abandoned_carts', ['id' => $cart->id]);
    }

    public function test_an_ordinary_visit_to_create_order_is_unaffected_by_a_stale_or_missing_prefill(): void
    {
        // No convertToOrder call at all — the everyday "طلب جديد" path must
        // still start blank, not break because fillForm() now checks the session.
        Livewire::test(CreateOrder::class)
            ->assertSchemaStateSet(['payment_method' => 'cod']);
    }

    public function test_a_second_unrelated_visit_to_create_order_does_not_see_the_already_consumed_prefill(): void
    {
        $p = $this->product(['stock_quantity' => 10]);
        $cart = AbandonedCart::create([
            'name' => 'عميل', 'phone' => '0556667777', 'total' => 50,
            'cart_items' => [['product_id' => $p->id, 'name' => $p->name, 'qty' => 1, 'price' => 50]],
        ]);

        Livewire::test(ListAbandonedCarts::class)->callTableAction('convertToOrder', $cart);
        Livewire::test(CreateOrder::class); // consumes it — pulled and cleared

        // A fresh, independent visit afterward (e.g. staff just clicking
        // "طلب جديد" normally) must not somehow still see cart A's data —
        // it should be blank, exactly like test_an_ordinary_visit above.
        Livewire::test(CreateOrder::class)
            ->assertSchemaStateSet(['customer_phone' => null]);
    }

    public function test_converting_a_cart_includes_only_the_products_that_still_exist(): void
    {
        $alive = $this->product(['name' => 'منتج موجود', 'regular_price' => 30]);
        $cart = AbandonedCart::create([
            'name' => 'عميل', 'phone' => '0558889999', 'total' => 80,
            'cart_items' => [
                ['product_id' => $alive->id, 'name' => $alive->name, 'qty' => 1, 'price' => 30],
                ['product_id' => 999999, 'name' => 'منتج محذوف', 'qty' => 1, 'price' => 50],
            ],
        ]);

        Livewire::test(ListAbandonedCarts::class)->callTableAction('convertToOrder', $cart);

        $prefill = session('order_create_prefill');
        $this->assertCount(1, $prefill['data']['items']);
        $this->assertSame($alive->id, $prefill['data']['items'][0]['product_id']);
    }

    public function test_stock_shortfall_during_conversion_leaves_the_abandoned_cart_intact(): void
    {
        $p = $this->product(['stock_quantity' => 1]);
        $cart = AbandonedCart::create([
            'name' => 'عميل', 'phone' => '0551230000', 'total' => 50,
            'cart_items' => [['product_id' => $p->id, 'name' => $p->name, 'qty' => 5, 'price' => 50]],
        ]);

        Livewire::test(ListAbandonedCarts::class)->callTableAction('convertToOrder', $cart);

        Livewire::test(CreateOrder::class)
            ->fillForm([
                'customer_name' => 'عميل',
                'customer_phone' => '0551230000',
                'city' => 'الرياض',
                'address' => 'الرياض',
                'payment_method' => 'cod',
                'delivery_fee' => 0,
                'items' => [
                    ['product_id' => $p->id, 'name' => $p->name, 'price' => 50, 'quantity' => 5, 'barcode' => $p->sku, 'image' => null],
                ],
            ])
            ->call('create');

        $this->assertNull(Order::where('customer_phone', '0551230000')->first());
        $this->assertSame(1, $p->refresh()->stock_quantity); // untouched
        // The abandoned cart is only ever deleted in afterCreate() — no
        // order means it's still there, nothing silently lost.
        $this->assertDatabaseHas('abandoned_carts', ['id' => $cart->id]);
    }

    public function test_order_source_label_shows_abandoned_cart_distinctly_not_as_the_website(): void
    {
        $order = new Order(['source' => 'abandoned_cart']);
        $this->assertSame('🔁 سلة مهجورة', $order->source_label);

        // Regression guard: the generic "anything that isn't 'app'" branch
        // must not swallow this and mislabel it as "🌐 الموقع".
        $this->assertNotSame('🌐 الموقع', $order->source_label);
    }
}
