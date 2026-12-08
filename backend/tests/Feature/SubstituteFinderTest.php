<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Services\SubstituteFinder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SubstituteFinderTest extends TestCase
{
    use RefreshDatabase;

    private function product(array $attrs = []): Product
    {
        static $n = 0;
        $n++;
        return Product::create(array_merge([
            'name' => "منتج $n",
            'slug' => "p-$n",
            'regular_price' => 100,
            'stock_status' => 'instock',
            'is_active' => true,
        ], $attrs));
    }

    private function order(Product $original): Order
    {
        return Order::create([
            'access_key' => 'x',
            'customer_name' => 'عميل',
            'customer_phone' => '0551234567',
            'address' => 'الرياض',
            'city' => 'الرياض',
            'subtotal' => $original->regular_price,
            'delivery_fee' => 0,
            'total' => $original->regular_price,
            'status' => 'cod',
            'payment_method' => 'cod',
            'items' => [['id' => $original->id, 'name' => $original->name, 'quantity' => 1, 'price' => $original->regular_price]],
        ]);
    }

    public function test_suggests_same_category_products_within_price_tolerance(): void
    {
        $cat = Category::create(['name' => 'فئة', 'slug' => 'cat']);
        $original = $this->product(['regular_price' => 100]);
        $original->categories()->attach($cat->id);

        $closeMatch = $this->product(['regular_price' => 110]);
        $closeMatch->categories()->attach($cat->id);

        $tooExpensive = $this->product(['regular_price' => 200]);
        $tooExpensive->categories()->attach($cat->id);

        $wrongCategory = $this->product(['regular_price' => 105]);

        $order = $this->order($original);

        $results = (new SubstituteFinder())->suggest($original, $order);

        $this->assertCount(1, $results);
        $this->assertSame($closeMatch->id, $results->first()->id);
    }

    public function test_excludes_out_of_stock_and_already_ordered_products(): void
    {
        $cat = Category::create(['name' => 'فئة', 'slug' => 'cat2']);
        $original = $this->product(['regular_price' => 100]);
        $original->categories()->attach($cat->id);

        $outOfStock = $this->product(['regular_price' => 100, 'stock_status' => 'outofstock']);
        $outOfStock->categories()->attach($cat->id);

        $zeroQty = $this->product(['regular_price' => 100, 'stock_quantity' => 0]);
        $zeroQty->categories()->attach($cat->id);

        $order = $this->order($original);

        $results = (new SubstituteFinder())->suggest($original, $order);

        $this->assertCount(0, $results);
    }

    public function test_uses_sale_price_as_the_effective_price_when_on_sale(): void
    {
        $cat = Category::create(['name' => 'فئة', 'slug' => 'cat3']);
        // Original is "really" priced at 50 after its own sale.
        $original = $this->product(['regular_price' => 100, 'sale_price' => 50]);
        $original->categories()->attach($cat->id);

        // Regular price 100 looks far off, but its effective (sale) price of 48 is close to 50.
        $onSaleMatch = $this->product(['regular_price' => 100, 'sale_price' => 48]);
        $onSaleMatch->categories()->attach($cat->id);

        $order = $this->order($original);

        $results = (new SubstituteFinder())->suggest($original, $order);

        $this->assertCount(1, $results);
        $this->assertSame($onSaleMatch->id, $results->first()->id);
    }

    public function test_ranks_results_by_closeness_to_original_price(): void
    {
        $cat = Category::create(['name' => 'فئة', 'slug' => 'cat4']);
        $original = $this->product(['regular_price' => 100]);
        $original->categories()->attach($cat->id);

        $farther = $this->product(['regular_price' => 112]);
        $farther->categories()->attach($cat->id);
        $closer = $this->product(['regular_price' => 103]);
        $closer->categories()->attach($cat->id);

        $order = $this->order($original);

        $results = (new SubstituteFinder())->suggest($original, $order);

        $this->assertSame([$closer->id, $farther->id], $results->pluck('id')->all());
    }
}
