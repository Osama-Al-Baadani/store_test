<?php

namespace Tests\Feature;

use App\Filament\Pages\CustomersReport;
use App\Filament\Pages\ProductSalesReport;
use App\Filament\Pages\ReturnsReport;
use App\Filament\Pages\SalesReport;
use App\Models\Category;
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
 * The restructured "التقارير" section — one dedicated page each for
 * sales, products (enhanced ProductSalesReport), returns and customers,
 * replacing the three dashboard-only widgets this used to be.
 */
class ReportsSectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Gate::before(fn () => true);
        $admin = User::create(['name' => 'Reports', 'email' => 'reports-section@test.local', 'password' => bcrypt('x')]);
        $this->actingAs($admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function product(array $attrs = []): Product
    {
        static $n = 0;
        $n++;
        return Product::create(array_merge([
            'name' => "تقرير قسم منتج $n",
            'slug' => "rs-p-$n",
            'regular_price' => 50,
            'stock_status' => 'instock',
            'is_active' => true,
        ], $attrs));
    }

    private function order(array $items, array $overrides = []): Order
    {
        static $n = 0;
        $n++;
        return Order::create(array_merge([
            'access_key' => 'x' . uniqid(),
            'customer_name' => "عميل $n",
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

    // --- SalesReport ---

    public function test_sales_report_kpis_reflect_the_default_30_day_range(): void
    {
        $p = $this->product(['regular_price' => 40]);
        $this->order([['id' => $p->id, 'name' => $p->name, 'quantity' => 1, 'price' => 40]], ['total' => 40, 'payment_method' => 'cod']);
        $this->order([['id' => $p->id, 'name' => $p->name, 'quantity' => 1, 'price' => 40]], ['total' => 60, 'payment_method' => 'card']);

        // outside the default 30-day window
        $old = $this->order([['id' => $p->id, 'name' => $p->name, 'quantity' => 1, 'price' => 40]], ['total' => 1000]);
        $old->created_at = now()->subDays(40);
        $old->save();

        $component = Livewire::test(SalesReport::class);
        $kpis = $component->instance()->getKpis();

        $this->assertSame(2, $kpis['orders']);
        $this->assertEquals(100.0, $kpis['revenue']);
        $this->assertEquals(50.0, $kpis['aov']);
        $this->assertSame(50, $kpis['cod_pct']);
    }

    public function test_sales_report_top_districts_matches_known_riyadh_districts_in_the_address(): void
    {
        $p = $this->product();
        $this->order([['id' => $p->id, 'name' => $p->name, 'quantity' => 1]], [
            'address' => '154، حي الجزيرة، الرياض، منطقة الرياض', 'total' => 30,
        ]);
        $this->order([['id' => $p->id, 'name' => $p->name, 'quantity' => 1]], [
            'address' => 'طريق العروبة، حي الجزيرة، الرياض', 'total' => 30,
        ]);
        $this->order([['id' => $p->id, 'name' => $p->name, 'quantity' => 1]], [
            'address' => 'شارع وادي نيرا، النخيل، حي النخيل، منطقة الرياض', 'total' => 30,
        ]);
        // No known district name appears anywhere in this address — falls
        // into the "غير محدد" bucket instead of silently vanishing.
        $this->order([['id' => $p->id, 'name' => $p->name, 'quantity' => 1]], [
            'address' => 'شارع عام بدون أي تفاصيل معروفة', 'total' => 30,
        ]);

        $districts = Livewire::test(SalesReport::class)->instance()->getTopDistricts();

        $this->assertSame('حي الجزيرة', $districts->first()['district']);
        $this->assertSame(2, $districts->first()['orders_count']);
    }

    // --- ProductSalesReport enhancements ---

    public function test_product_report_flags_low_stock_products(): void
    {
        $low = $this->product(['stock_quantity' => 2, 'low_stock_threshold' => 5]);
        $ok = $this->product(['stock_quantity' => 50, 'low_stock_threshold' => 5]);

        $result = Livewire::test(ProductSalesReport::class)->instance()->getLowStockProducts();

        $this->assertTrue($result->pluck('id')->contains($low->id));
        $this->assertFalse($result->pluck('id')->contains($ok->id));
    }

    public function test_product_report_flags_dead_stock_within_the_range(): void
    {
        $sold = $this->product();
        $this->order([['id' => $sold->id, 'name' => $sold->name, 'quantity' => 1, 'price' => 50]]);
        $neverSold = $this->product();

        $result = Livewire::test(ProductSalesReport::class)->instance()->getDeadStockProducts();

        $this->assertTrue($result->pluck('id')->contains($neverSold->id));
        $this->assertFalse($result->pluck('id')->contains($sold->id));
    }

    public function test_product_report_category_breakdown_sums_per_category(): void
    {
        $cat = Category::create(['name' => 'فئة تقرير', 'slug' => 'rs-cat-1']);
        $p1 = $this->product(['regular_price' => 20]);
        $p1->categories()->attach($cat->id);
        $p2 = $this->product(['regular_price' => 20]);
        $p2->categories()->attach($cat->id);

        $this->order([['id' => $p1->id, 'name' => $p1->name, 'quantity' => 2, 'price' => 20]]);
        $this->order([['id' => $p2->id, 'name' => $p2->name, 'quantity' => 3, 'price' => 20]]);

        $breakdown = Livewire::test(ProductSalesReport::class)->instance()->getCategoryBreakdown();

        $row = $breakdown->firstWhere('name', 'فئة تقرير');
        $this->assertNotNull($row);
        $this->assertSame(5, $row['qty_sold']);
        $this->assertEquals(100.0, $row['revenue']);
    }

    // --- ReturnsReport ---

    public function test_returns_report_kpis_and_rows_within_range(): void
    {
        $p = $this->product(['regular_price' => 20]);
        $order = $this->order([['id' => $p->id, 'name' => $p->name, 'quantity' => 1, 'price' => 20]], ['total' => 20]);
        OrderFulfillmentItem::create([
            'order_id' => $order->id, 'item_index' => 0, 'ordered_qty' => 1, 'picked_qty' => 0,
            'status' => 'refunded', 'refunded_amount' => 20,
        ]);

        // another order, no returns — contributes to the sales denominator only
        $this->order([['id' => $p->id, 'name' => $p->name, 'quantity' => 1, 'price' => 20]], ['total' => 80]);

        $component = Livewire::test(ReturnsReport::class);
        $kpis = $component->instance()->getKpis();
        $rows = $component->instance()->getRows();

        $this->assertEquals(20.0, $kpis['amount']);
        $this->assertSame(1, $kpis['items_count']);
        $this->assertSame(1, $kpis['orders_count']);
        $this->assertEquals(20.0, $kpis['pct_of_sales']); // 20 / (20+80) * 100
        $this->assertSame(1, $rows->count());
        $this->assertSame('refunded', $rows->first()['status']);
    }

    /**
     * A fully-covered substitute (substitute_qty covers the whole
     * shortfall, nothing left to refund) has refunded_amount = null —
     * it was invisible in this report before; per the user's explicit
     * request, a substitution is itself a reportable variance even with
     * zero refund, and it should show the original product's barcode and
     * what it was replaced with.
     */
    public function test_returns_report_includes_a_fully_covered_substitute_with_zero_refund(): void
    {
        $cat = Category::create(['name' => 'فئة', 'slug' => 'rs-returns-cat']);
        $p = $this->product(['regular_price' => 20, 'barcode' => '1111111111']);
        $p->categories()->attach($cat->id);
        $sub = $this->product(['regular_price' => 20, 'name' => 'البديل المعتمد']);
        $sub->categories()->attach($cat->id);

        $order = $this->order([['id' => $p->id, 'name' => $p->name, 'quantity' => 1, 'price' => 20]], ['total' => 20]);
        $fi = OrderFulfillmentItem::create([
            'order_id' => $order->id, 'item_index' => 0, 'product_id' => $p->id, 'ordered_qty' => 1, 'picked_qty' => 0,
            'status' => 'substituted', 'customer_approval_status' => 'approved', 'approved_by' => 'staff',
            'refunded_amount' => null,
        ]);
        $fi->substitutes()->create([
            'substitute_product_id' => $sub->id, 'substitute_qty' => 1, 'substitute_price' => 20, 'price_diff' => 0,
        ]);

        $component = Livewire::test(ReturnsReport::class);
        $rows = $component->instance()->getRows();
        $kpis = $component->instance()->getKpis();

        $this->assertSame(1, $rows->count());
        $this->assertSame(1, $kpis['items_count']);
        $this->assertSame('substituted', $rows->first()['status']);
        $this->assertSame('1111111111', $rows->first()['barcode']);
        $this->assertStringContainsString('البديل المعتمد', $rows->first()['substitute_name']);
        $this->assertEquals(0.0, $rows->first()['amount']); // no money actually refunded
        $this->assertEquals(0.0, $kpis['amount']);
    }

    public function test_returns_report_csv_export_contains_the_visible_rows(): void
    {
        $p = $this->product(['regular_price' => 20, 'barcode' => '2222222222']);
        $order = $this->order([['id' => $p->id, 'name' => $p->name, 'quantity' => 1, 'price' => 20]], ['total' => 20]);
        OrderFulfillmentItem::create([
            'order_id' => $order->id, 'item_index' => 0, 'product_id' => $p->id, 'ordered_qty' => 1, 'picked_qty' => 0,
            'status' => 'refunded', 'refunded_amount' => 20,
        ]);

        $response = Livewire::test(ReturnsReport::class)->instance()->exportCsv();

        // streamDownload's callback echoes straight to php://output — capture
        // it the same way rather than treating the response as a string.
        ob_start();
        $response->getCallback()();
        $csv = ob_get_clean();

        $this->assertStringContainsString('2222222222', $csv);
        $this->assertStringContainsString((string) $order->order_number, $csv);
        $this->assertStringContainsString('غير متوفر — تم رد المبلغ', $csv);
    }

    // --- CustomersReport ---

    public function test_customers_report_distinguishes_new_from_repeat_customers(): void
    {
        $p = $this->product();

        // a repeat customer: one order before the range, one inside it
        $oldOrder = $this->order([['id' => $p->id, 'name' => $p->name, 'quantity' => 1]], ['customer_phone' => '0501111111', 'total' => 10]);
        $oldOrder->created_at = now()->subDays(40);
        $oldOrder->save();
        $this->order([['id' => $p->id, 'name' => $p->name, 'quantity' => 1]], ['customer_phone' => '0501111111', 'total' => 20]);

        // a brand-new customer, only inside the range
        $this->order([['id' => $p->id, 'name' => $p->name, 'quantity' => 1]], ['customer_phone' => '0502222222', 'total' => 30]);

        $kpis = Livewire::test(CustomersReport::class)->instance()->getKpis();

        $this->assertSame(2, $kpis['unique_customers']);
        $this->assertSame(1, $kpis['repeat_customers']);
        $this->assertSame(1, $kpis['new_customers']);
    }

    public function test_customers_report_top_customers_ranks_by_spend(): void
    {
        $p = $this->product();
        $this->order([['id' => $p->id, 'name' => $p->name, 'quantity' => 1]], ['customer_phone' => '0501111111', 'customer_name' => 'كبير الإنفاق', 'total' => 500]);
        $this->order([['id' => $p->id, 'name' => $p->name, 'quantity' => 1]], ['customer_phone' => '0502222222', 'customer_name' => 'صغير الإنفاق', 'total' => 10]);

        $top = Livewire::test(CustomersReport::class)->instance()->getTopCustomers();

        $this->assertSame('كبير الإنفاق', $top->first()['name']);
    }
}
