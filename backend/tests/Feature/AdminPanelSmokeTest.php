<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Opens every admin page a staff member can reach — each resource's list,
 * create and edit pages, plus the custom pages — and requires a 200. Catches
 * the class of bug where a page only crashes once real data exists (a
 * column formatter choking on null, a relation that isn't loaded, etc.).
 */
class AdminPanelSmokeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        // Permissions themselves are Shield's concern; this test is about
        // whether each page renders at all.
        Gate::before(fn () => true);
        $admin = User::create(['name' => 'Admin', 'email' => 'admin@test.local', 'password' => bcrypt('x')]);
        // canAccessPanel() requires some role.
        $admin->assignRole(\Spatie\Permission\Models\Role::create(['name' => 'super_admin', 'guard_name' => 'web']));
        $this->actingAs($admin);
        $this->seedRecords();
    }

    private function seedRecords(): void
    {
        $parent = Category::create(['name' => 'المقاضي', 'slug' => 'groceries', 'is_active' => true]);
        $cat = Category::create(['name' => 'معلبات', 'slug' => 'canned', 'parent_id' => $parent->id, 'is_active' => true]);
        $p = Product::create(['name' => 'منتج', 'slug' => 'p1', 'regular_price' => 10, 'sale_price' => 8, 'stock_status' => 'instock', 'is_active' => true]);
        $p->categories()->attach($cat->id);
        Product::create(['name' => 'بدون سعر مخفض', 'slug' => 'p2', 'regular_price' => 5, 'stock_status' => 'outofstock', 'is_active' => false]);
        Coupon::create(['code' => 'TEST10', 'type' => 'percent', 'amount' => 10, 'is_active' => true]);
        Customer::create(['first_name' => 'عميل', 'phone' => '0551234567', 'email' => 'c@x.y']);
        Order::create([
            'customer_name' => 'عميل', 'customer_phone' => '0551234567', 'address' => 'الرياض', 'city' => 'الرياض',
            'subtotal' => 8, 'delivery_fee' => 20, 'discount' => 0, 'total' => 28, 'status' => 'cod',
            'payment_method' => 'cod', 'items' => [['id' => $p->id, 'name' => 'منتج', 'quantity' => 1, 'price' => 8]],
        ]);
        // A sparse row too: optional fields left null, as older/imported orders are.
        Order::create([
            'customer_name' => 'قديم', 'customer_phone' => '0500000001', 'address' => 'x', 'city' => 'x',
            'subtotal' => 0, 'delivery_fee' => 0, 'total' => 0, 'status' => 'pending', 'items' => [],
        ]);
    }

    public function test_every_admin_page_renders(): void
    {
        $panel = Filament::getPanel('admin');
        Filament::setCurrentPanel($panel);
        $failures = [];
        $checked = 0;

        foreach ($panel->getResources() as $resource) {
            $pages = $resource::getPages();
            $record = null;
            try {
                $record = $resource::getModel()::query()->first();
            } catch (\Throwable) {
            }

            foreach (['index', 'create', 'edit', 'view'] as $name) {
                if (! isset($pages[$name])) continue;
                if (in_array($name, ['edit', 'view']) && ! $record) continue;
                try {
                    $url = in_array($name, ['edit', 'view'])
                        ? $resource::getUrl($name, ['record' => $record])
                        : $resource::getUrl($name);
                } catch (\Throwable $e) {
                    $failures[] = class_basename($resource) . ":$name url: " . $e->getMessage();
                    continue;
                }
                $res = $this->get($url);
                $checked++;
                if ($res->status() !== 200) {
                    $msg = $res->exception ? get_class($res->exception) . ': ' . $res->exception->getMessage() : '';
                    $failures[] = class_basename($resource) . ":$name → {$res->status()} " . mb_substr($msg, 0, 300);
                }
            }
        }

        // A page keyed on a specific order (e.g. the picker/QC order-review
        // pages, which take a {record} route param) can't be reached with
        // no parameters at all — give every such page a real order to open,
        // same as the resource loop above does for edit/view.
        $anyOrder = Order::query()->first();

        foreach ($panel->getPages() as $page) {
            try {
                $url = $page::getUrl();
            } catch (\Illuminate\Routing\Exceptions\UrlGenerationException $e) {
                if (! $anyOrder) {
                    $failures[] = class_basename($page) . ' url: ' . $e->getMessage();
                    continue;
                }
                try {
                    $url = $page::getUrl(['record' => $anyOrder->id]);
                } catch (\Throwable $e2) {
                    $failures[] = class_basename($page) . ' url: ' . $e2->getMessage();
                    continue;
                }
            } catch (\Throwable $e) {
                $failures[] = class_basename($page) . ' url: ' . $e->getMessage();
                continue;
            }

            try {
                $res = $this->get($url);
            } catch (\Throwable $e) {
                $failures[] = class_basename($page) . ' url: ' . $e->getMessage();
                continue;
            }
            $checked++;
            if ($res->status() !== 200) {
                $msg = $res->exception ? get_class($res->exception) . ': ' . $res->exception->getMessage() : '';
                $failures[] = class_basename($page) . " → {$res->status()} " . mb_substr($msg, 0, 300);
            }
        }

        fwrite(STDERR, "\nadmin pages checked: $checked\n");
        $this->assertSame([], $failures, implode("\n", $failures));
    }
}
