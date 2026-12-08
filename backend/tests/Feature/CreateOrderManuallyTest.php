<?php

namespace Tests\Feature;

use App\Filament\Pages\PickOrderItems;
use App\Filament\Resources\OrderResource\Pages\CreateOrder;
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
 * Staff entering an order a customer placed over WhatsApp — some line
 * items are real catalog products, some are one-off items not in the
 * catalog at all. See CLAUDE.md / project memory for why price is trusted
 * from staff here (unlike the app/website flow, where it never is).
 */
class CreateOrderManuallyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Gate::before(fn () => true);
        $admin = User::create(['name' => 'Staff', 'email' => 'staff@test.local', 'password' => bcrypt('x')]);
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
            'is_active' => true,
        ], $attrs));
    }

    private function baseFormData(array $items, array $overrides = []): array
    {
        return array_merge([
            'customer_name'  => 'عميل واتساب',
            'customer_phone' => '0551112222',
            'address'        => 'شارع الملك فهد',
            'city'           => 'الرياض',
            'payment_method' => 'cod',
            'delivery_fee'   => 15,
            'discount'       => 0,
            'items'          => $items,
        ], $overrides);
    }

    public function test_catalog_item_order_decrements_stock_and_pulls_sku_from_product(): void
    {
        $p = $this->product(['sku' => 'SKU-1', 'regular_price' => 80, 'stock_quantity' => 5]);

        Livewire::test(CreateOrder::class)
            ->fillForm($this->baseFormData([
                ['product_id' => $p->id, 'name' => $p->name, 'price' => 80, 'quantity' => 2, 'barcode' => null],
            ]))
            ->call('create')
            ->assertHasNoFormErrors();

        $order = Order::latest('id')->first();
        $this->assertNotNull($order);
        $this->assertSame('whatsapp', $order->source);
        $this->assertSame('confirmed', $order->delivery_status);
        $this->assertSame('cod', $order->status);
        $this->assertNotEmpty($order->access_key);
        $this->assertEquals(160.0, (float) $order->subtotal); // 80 * 2
        $this->assertSame('SKU-1', $order->items[0]['sku']);
        $this->assertSame($p->id, $order->items[0]['id']);
        $this->assertSame(3, $p->refresh()->stock_quantity); // 5 - 2
    }

    public function test_quick_add_by_barcode_appends_a_prefilled_item_row(): void
    {
        $p = $this->product(['barcode' => 'QUICK123', 'regular_price' => 65]);

        $component = Livewire::test(CreateOrder::class)
            ->fillForm(['quick_add_barcode' => 'QUICK123'])
            ->callFormComponentAction('quick_add_barcode', 'addByBarcode');

        $items = collect($component->instance()->form->getRawState()['items'] ?? [])->values();
        $this->assertCount(1, $items);
        $this->assertSame($p->id, $items[0]['product_id']);
        $this->assertSame($p->name, $items[0]['name']);
        $this->assertEquals(65, $items[0]['price']);
        $this->assertSame('QUICK123', $items[0]['barcode']);
    }

    public function test_quick_add_by_barcode_warns_on_an_unknown_code_without_adding_a_product_row(): void
    {
        $component = Livewire::test(CreateOrder::class)
            ->fillForm(['quick_add_barcode' => 'DOES-NOT-EXIST'])
            ->callFormComponentAction('quick_add_barcode', 'addByBarcode');

        $items = collect($component->instance()->form->getRawState()['items'] ?? [])->values();
        // minItems(1) scaffolds one blank row on load — a failed lookup
        // mustn't turn that into (or add) a real product line.
        $this->assertTrue($items->every(fn ($i) => empty($i['product_id'] ?? null)));
    }

    public function test_quick_add_by_barcode_then_saving_creates_a_real_order(): void
    {
        $p = $this->product(['barcode' => 'QUICK999', 'regular_price' => 40, 'stock_quantity' => 10]);

        Livewire::test(CreateOrder::class)
            ->fillForm($this->baseFormData([], ['customer_name' => 'عميل سريع']))
            ->fillForm(['quick_add_barcode' => 'QUICK999'])
            ->callFormComponentAction('quick_add_barcode', 'addByBarcode')
            ->call('create')
            ->assertHasNoFormErrors();

        $order = Order::latest('id')->first();
        $this->assertSame('عميل سريع', $order->customer_name);
        $this->assertCount(1, $order->items);
        $this->assertSame($p->id, $order->items[0]['id']);
        $this->assertSame(9, $p->refresh()->stock_quantity); // 10 - 1 (quick-add defaults quantity to 1)
    }

    public function test_ad_hoc_item_order_touches_no_stock_and_uses_typed_barcode_as_sku(): void
    {
        Livewire::test(CreateOrder::class)
            ->fillForm($this->baseFormData([
                ['product_id' => null, 'name' => 'منتج خارج الكتالوج', 'price' => 25, 'quantity' => 1, 'barcode' => '999111222'],
            ]))
            ->call('create')
            ->assertHasNoFormErrors();

        $order = Order::latest('id')->first();
        $this->assertNull($order->items[0]['id']);
        $this->assertSame('999111222', $order->items[0]['sku']);
        $this->assertSame(0, Product::count()); // nothing created in the catalog
    }

    public function test_insufficient_stock_blocks_order_creation_entirely(): void
    {
        $p = $this->product(['stock_quantity' => 1]);

        Livewire::test(CreateOrder::class)
            ->fillForm($this->baseFormData([
                ['product_id' => $p->id, 'name' => $p->name, 'price' => 50, 'quantity' => 5, 'barcode' => null],
            ]))
            ->call('create');

        $this->assertSame(0, Order::count());
        $this->assertSame(1, $p->refresh()->stock_quantity); // untouched
    }

    public function test_whatsapp_source_label_renders(): void
    {
        $order = Order::create([
            'access_key' => 'x' . uniqid(),
            'customer_name' => 'عميل', 'customer_phone' => '0551234567',
            'address' => 'الرياض', 'city' => 'الرياض',
            'subtotal' => 50, 'delivery_fee' => 0, 'total' => 50,
            'status' => 'cod', 'delivery_status' => 'confirmed',
            'payment_method' => 'cod', 'source' => 'whatsapp',
            'items' => [['id' => null, 'name' => 'منتج', 'quantity' => 1, 'price' => 50, 'sku' => null]],
        ]);

        $this->assertSame('💬 واتساب', $order->source_label);
    }

    public function test_manually_created_order_ad_hoc_item_can_be_confirmed_as_picked_without_a_product(): void
    {
        $order = Order::create([
            'access_key' => 'x' . uniqid(),
            'customer_name' => 'عميل', 'customer_phone' => '0551234567',
            'address' => 'الرياض', 'city' => 'الرياض',
            'subtotal' => 50, 'delivery_fee' => 0, 'total' => 50,
            'status' => 'cod', 'delivery_status' => 'picking',
            'payment_method' => 'cod', 'source' => 'whatsapp',
            'items' => [['id' => null, 'name' => 'منتج خارج الكتالوج', 'quantity' => 1, 'price' => 50, 'sku' => '555666']],
        ]);
        OrderFulfillmentItem::seedForOrder($order);
        $item = $order->fulfillmentItems()->first();
        $this->assertNull($item->product_id);

        Livewire::test(PickOrderItems::class, ['record' => $order->id])
            ->call('confirmItemManually', $item->id, null);

        $item->refresh();
        $this->assertSame(1, $item->picked_qty);
        $this->assertSame('picked', $item->status);
        $this->assertStringContainsString('منتج خارج الكتالوج', $order->refresh()->admin_notes ?? '');
    }
}
