<?php

namespace App\Console\Commands;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Tag;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Migration off the live WooCommerce store, run manually from the server
 * (`php artisan import:woocommerce --limit=100` for a test batch, then again
 * with no --limit for the full catalog). Idempotent — upserts by
 * woo_product_id, so re-running also refreshes already-imported products
 * with anything changed on WooCommerce since. Pulls every published product
 * regardless of stock status (2026-09-27: out-of-stock products were
 * excluded until now — turned out customers expect to still find them,
 * just marked unavailable, not missing entirely). Draft/trashed products
 * are still skipped — they were never publicly visible on the old site.
 */
class ImportWooCommerceProducts extends Command
{
    protected $signature = 'import:woocommerce {--limit=0 : Max products to import this run, 0 = no limit} {--start-page=1 : Resume the product fetch from this page instead of page 1 (categories/tags/brands always re-run — they\'re cheap and idempotent)}';
    protected $description = 'Import published, in-stock products (with categories/tags/brands/images) from the live WooCommerce store';

    private \Illuminate\Http\Client\PendingRequest $client;

    /** @var array<int, int> WooCommerce category id => local Category id */
    private array $categoryMap = [];

    /** @var array<int, int> WooCommerce tag id => local Tag id */
    private array $tagMap = [];

    /** @var array<int, int> WooCommerce brand id => local Brand id */
    private array $brandMap = [];

    public function handle(): int
    {
        $this->client = Http::withBasicAuth(
            config('services.woocommerce.key'),
            config('services.woocommerce.secret'),
        )->baseUrl(rtrim(config('services.woocommerce.url'), '/') . '/wp-json/wc/v3')->timeout(30);

        $this->info('── Categories ──────────────────────────');
        $this->importCategories();

        $this->info('── Tags ─────────────────────────────────');
        $this->importTags();

        $this->info('── Brands ───────────────────────────────');
        $this->importBrands();

        $this->info('── Products ─────────────────────────────');
        $this->importProducts((int) $this->option('limit'));

        $this->info('Done.');
        return self::SUCCESS;
    }

    private function importCategories(): void
    {
        $all = $this->fetchAllPages('/products/categories');

        // Pass 1: create/find every category by name, ignoring hierarchy.
        foreach ($all as $wc) {
            $category = Category::firstOrCreate(
                ['name' => trim($wc['name'])],
                ['slug' => Category::generateUniqueSlug($wc['name'])],
            );

            if (empty($category->image_path) && !empty($wc['image']['src'])) {
                $path = $this->downloadImage($wc['image']['src'], 'categories', $category->slug);
                if ($path) {
                    $category->update(['image_path' => $path]);
                }
            }

            $this->categoryMap[$wc['id']] = $category->id;
        }

        // Pass 2: now that every category has a local id, wire up parents.
        foreach ($all as $wc) {
            if (($wc['parent'] ?? 0) === 0) {
                continue;
            }
            $parentLocalId = $this->categoryMap[$wc['parent']] ?? null;
            if ($parentLocalId === null) {
                continue;
            }
            Category::where('id', $this->categoryMap[$wc['id']])
                ->update(['parent_id' => $parentLocalId]);
        }

        $this->line(count($all) . ' categories processed.');
    }

    private function importTags(): void
    {
        $all = $this->fetchAllPages('/products/tags');

        foreach ($all as $wc) {
            // Leave slug unset — Tag::booted() generates a guaranteed-unique
            // one; passing our own here bypassed that and collided whenever
            // two WooCommerce tags slugified to the same string.
            $tag = Tag::firstOrCreate(
                ['woo_tag_id' => $wc['id']],
                ['name' => trim($wc['name'])],
            );
            $this->tagMap[$wc['id']] = $tag->id;
        }

        $this->line(count($all) . ' tags processed.');
    }

    private function importBrands(): void
    {
        $all = $this->fetchAllPages('/products/brands');

        foreach ($all as $wc) {
            // Same fix as tags — let Brand::booted() generate the slug.
            $brand = Brand::firstOrCreate(
                ['woo_brand_id' => $wc['id']],
                ['name' => trim($wc['name'])],
            );

            if (empty($brand->image_path) && !empty($wc['image']['src'])) {
                $path = $this->downloadImage($wc['image']['src'], 'brands', $brand->slug);
                if ($path) {
                    $brand->update(['image_path' => $path]);
                }
            }

            $this->brandMap[$wc['id']] = $brand->id;
        }

        $this->line(count($all) . ' brands processed.');
    }

    private function importProducts(int $limit): void
    {
        $imported = 0;
        $page = max(1, (int) $this->option('start-page'));
        $perPage = 50;

        while ($limit === 0 || $imported < $limit) {
            $batch = $this->fetchProductPageWithRetries($page, $perPage);
            if ($batch === null) {
                $this->error("Giving up on page {$page} after retries — re-run later with --start-page={$page} to pick up where this left off.");
                break;
            }
            if (empty($batch)) {
                break;
            }

            foreach ($batch as $wc) {
                if ($limit !== 0 && $imported >= $limit) {
                    break 2;
                }

                try {
                    $this->importOneProduct($wc);
                } catch (\Throwable $e) {
                    // One malformed product (a data quirk from WooCommerce)
                    // must not kill a run that's already thousands of
                    // products in — log it and keep going.
                    $this->error("  Skipped product {$wc['id']} ({$wc['slug']}): " . $e->getMessage());
                    continue;
                }
                $imported++;

                if ($imported % 25 === 0) {
                    $this->line("  {$imported} products imported so far...");
                }
            }

            $page++;
        }

        $this->line("{$imported} products imported.");
    }

    /** Retries a transient failure (WooCommerce occasionally 500s under load on deep pagination) a few times before giving up. Returns null only after all attempts fail. */
    private function fetchProductPageWithRetries(int $page, int $perPage): ?array
    {
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $res = $this->client->get('/products', [
                'status' => 'publish',
                'per_page' => $perPage,
                'page' => $page,
            ]);

            if ($res->successful()) {
                return $res->json();
            }

            $this->warn("  Page {$page} failed (attempt {$attempt}/3): " . $res->status());
            if ($attempt < 3) {
                sleep(3);
            }
        }

        return null;
    }

    private function importOneProduct(array $wc): void
    {
        $barcode = $wc['sku'] ?: null;

        $product = Product::updateOrCreate(
            ['woo_product_id' => $wc['id']],
            [
                'name' => trim($wc['name']),
                'sku' => $barcode,
                'barcode' => $barcode,
                'type' => $wc['type'] === 'variable' ? 'variable' : 'simple',
                'description' => $wc['description'] ?: null,
                'short_description' => strip_tags($wc['short_description'] ?? '') ?: null,
                'regular_price' => (float) ($wc['regular_price'] ?: $wc['price'] ?: 0),
                'sale_price' => $wc['sale_price'] !== '' ? (float) $wc['sale_price'] : null,
                'stock_status' => $wc['stock_status'],
                // WooCommerce sends -1 for "not tracking a real count" (e.g.
                // an out-of-stock item with stock management off) — the
                // column is unsigned, and stock_status is already the
                // authoritative availability flag, so any negative count
                // just becomes "unknown" (null) instead of failing the insert.
                'stock_quantity' => $wc['stock_quantity'] !== null && $wc['stock_quantity'] >= 0
                    ? $wc['stock_quantity']
                    : null,
                'brand_id' => $this->resolveBrandId($wc['brands'] ?? []),
                'average_rating' => (float) ($wc['average_rating'] ?? 0),
                'rating_count' => (int) ($wc['rating_count'] ?? 0),
                'total_sales' => (int) ($wc['total_sales'] ?? 0),
            ],
        );

        // Images: only fetch ones we don't already have (re-runs stay cheap).
        if (empty($product->images) && !empty($wc['images'])) {
            $paths = [];
            foreach (array_slice($wc['images'], 0, 5) as $i => $img) {
                if (empty($img['src'])) {
                    continue;
                }
                $name = $product->sku ? ($product->sku . ($i > 0 ? "-{$i}" : '')) : ($product->slug . "-{$i}");
                $path = $this->downloadImage($img['src'], 'products', $name);
                if ($path) {
                    $paths[] = $path;
                }
            }
            if ($paths) {
                $product->update(['images' => $paths]);
            }
        }

        // Categories
        $categoryIds = collect($wc['categories'] ?? [])
            ->map(fn ($c) => $this->categoryMap[$c['id']] ?? null)
            ->filter()
            ->all();
        $product->categories()->sync($categoryIds);

        // Tags
        $tagIds = collect($wc['tags'] ?? [])
            ->map(fn ($t) => $this->tagMap[$t['id']] ?? null)
            ->filter()
            ->all();
        $product->tags()->sync($tagIds);
    }

    private function resolveBrandId(array $wcBrands): ?int
    {
        if (empty($wcBrands)) {
            return null;
        }
        return $this->brandMap[$wcBrands[0]['id']] ?? null;
    }

    /** Fetches every page of a WooCommerce list endpoint (categories/tags/brands — never more than a few hundred rows). */
    private function fetchAllPages(string $endpoint): array
    {
        $all = [];
        $page = 1;
        do {
            $res = $this->client->get($endpoint, ['per_page' => 100, 'page' => $page]);
            if ($res->failed()) {
                $this->error("Failed fetching {$endpoint} page {$page}: " . $res->status());
                break;
            }
            $batch = $res->json();
            $all = array_merge($all, $batch);
            $page++;
        } while (count($batch) === 100);

        return $all;
    }

    /** Downloads a remote image and stores it on the public disk, returning its relative path (or null on failure). */
    private function downloadImage(string $url, string $directory, string $baseName): ?string
    {
        $extension = pathinfo(parse_url($url, PHP_URL_PATH) ?? '', PATHINFO_EXTENSION) ?: 'jpg';
        $path = "{$directory}/" . Str::slug($baseName) . ".{$extension}";

        if (Storage::disk('public')->exists($path)) {
            return $path;
        }

        try {
            $res = Http::timeout(20)->get($url);
            if ($res->failed()) {
                return null;
            }
            Storage::disk('public')->put($path, $res->body());
            return $path;
        } catch (\Throwable $e) {
            $this->warn("  Image download failed for {$url}: " . $e->getMessage());
            return null;
        }
    }
}
