<?php

namespace Tests\Feature;

use App\Filament\Resources\ProductResource\Pages\ListProducts;
use App\Filament\Resources\ProductResource\Widgets\ProductSalesStat;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Product-level reporting built around Order::productSalesSummary() — the
 * per-product sold count on the product's own page and on the products
 * table. The dedicated report pages (Sales/Products/Returns/Customers)
 * have their own test file: ReportsSectionTest.
 */
class ReportingWidgetsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Gate::before(fn () => true);
        $admin = User::create(['name' => 'Reports', 'email' => 'reports@test.local', 'password' => bcrypt('x')]);
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function product(array $attrs = []): Product
    {
        static $n = 0;
        $n++;
        return Product::create(array_merge([
            'name' => "تقرير منتج $n",
            'slug' => "report-p-$n",
            'regular_price' => 50,
            'stock_status' => 'instock',
            'is_active' => true,
        ], $attrs));
    }

    private function paidOrder(array $items, array $overrides = []): Order
    {
        static $n = 0;
        $n++;
        return Order::create(array_merge([
            'access_key' => 'x' . uniqid(),
            'customer_name' => 'عميل',
            'customer_phone' => '055' . str_pad((string) $n, 7, '0', STR_PAD_LEFT),
            'address' => 'الرياض',
            'city' => 'الرياض',
            'subtotal' => 100,
            'delivery_fee' => 0,
            'total' => 100,
            'status' => 'paid',
            'delivery_status' => 'delivered',
            'payment_method' => 'card',
            'items' => $items,
        ], $overrides));
    }

    public function test_product_table_shows_units_sold(): void
    {
        $p = $this->product(['regular_price' => 20]);
        $this->paidOrder([['id' => $p->id, 'name' => $p->name, 'quantity' => 3, 'price' => 20]]);

        Livewire::test(ListProducts::class)
            ->assertTableColumnStateSet('qty_sold', 3, $p);
    }

    public function test_product_sales_stat_widget_shows_this_products_own_numbers_only(): void
    {
        $p = $this->product(['regular_price' => 15]);
        $other = $this->product(['regular_price' => 15]);
        $this->paidOrder([['id' => $p->id, 'name' => $p->name, 'quantity' => 4, 'price' => 15]]);
        $this->paidOrder([['id' => $other->id, 'name' => $other->name, 'quantity' => 100, 'price' => 15]]);

        $widget = new ProductSalesStat();
        $widget->record = $p;
        $stats = (fn () => $this->getStats())->call($widget);

        $this->assertSame(4, $stats[0]->getValue());
        $this->assertSame('60.00 ر.س', $stats[1]->getValue());
    }

    public function test_product_sales_stat_widget_handles_a_never_sold_product(): void
    {
        $p = $this->product();

        $widget = new ProductSalesStat();
        $widget->record = $p;
        $stats = (fn () => $this->getStats())->call($widget);

        $this->assertSame(0, $stats[0]->getValue());
    }

    /**
     * Regression for the live 2026-11-30 incident: a serializing cache
     * driver (CACHE_STORE=database in production) can hand back
     * __PHP_Incomplete_Class for a cached Collection object if the read
     * ever races a deploy — this crashed /admin/products with a TypeError
     * for hours. productSalesSummary() now caches a plain array (immune to
     * that) and falls back to empty instead of crashing on any value that
     * isn't actually an array, simulating exactly that corrupted read.
     */
    public function test_product_sales_summary_survives_a_corrupted_cache_value(): void
    {
        $p = $this->product();
        $this->paidOrder([['id' => $p->id, 'name' => $p->name, 'quantity' => 1, 'price' => 50]]);

        Cache::put('product_sales_summary:all:all', new \stdClass(), now()->addMinutes(5));

        $result = Order::productSalesSummary();

        $this->assertInstanceOf(\Illuminate\Support\Collection::class, $result);
        $this->assertTrue($result->isEmpty());
    }
}
