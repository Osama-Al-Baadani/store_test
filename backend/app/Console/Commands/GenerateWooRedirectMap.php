<?php

namespace App\Console\Commands;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * Read-only — makes no writes to our database or the live WooCommerce store.
 * Builds a JSON map from every OLD WordPress/WoodMart URL (product, nested
 * category, brand) to its equivalent on the new site, for the eventual
 * storeseco.com domain cutover. Products and brands cross-reference by the
 * WooCommerce id we already stored during the catalog import
 * (woo_product_id / woo_brand_id); categories have no such column (the
 * import matched/created them by name alone), so they're matched by name
 * instead — safe as a one-time snapshot as long as no category has been
 * renamed since import.
 */
class GenerateWooRedirectMap extends Command
{
    protected $signature = 'generate:woo-redirect-map {--output=storage/app/woo-redirect-map.json}';
    protected $description = 'Build a JSON map of old WooCommerce/WoodMart URLs to their new-site equivalents, for the eventual domain cutover';

    private \Illuminate\Http\Client\PendingRequest $client;

    public function handle(): int
    {
        $this->client = Http::withBasicAuth(
            config('services.woocommerce.key'),
            config('services.woocommerce.secret'),
        )->baseUrl(rtrim(config('services.woocommerce.url'), '/') . '/wp-json/wc/v3')->timeout(30);

        $this->info('── Categories ──────────────────────────');
        $categories = $this->buildCategoryMap();
        $this->info(count($categories) . ' category path(s) mapped');

        $this->info('── Brands ───────────────────────────────');
        $brands = $this->buildBrandMap();
        $this->info(count($brands) . ' brand slug(s) mapped');

        $this->info('── Products ─────────────────────────────');
        $products = $this->buildProductMap();
        $this->info(count($products) . ' product slug(s) mapped');

        $json = json_encode(
            ['products' => $products, 'categories' => $categories, 'brands' => $brands],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT,
        );

        $path = $this->option('output');
        file_put_contents(base_path($path), $json);
        $this->info("Written to {$path}");

        return self::SUCCESS;
    }

    /** @return array<string, int> old nested "/product-category/..." path (no leading/trailing slash) => local Category id */
    private function buildCategoryMap(): array
    {
        $all = $this->fetchAllPages('/products/categories');
        $byId = [];
        foreach ($all as $wc) {
            $byId[$wc['id']] = $wc;
        }

        $localByName = Category::pluck('id', 'name');

        $map = [];
        foreach ($all as $wc) {
            $segments = [];
            $node = $wc;
            $depth = 0;
            while ($node && $depth < 10) {
                array_unshift($segments, $node['slug']);
                $node = $node['parent'] && isset($byId[$node['parent']]) ? $byId[$node['parent']] : null;
                $depth++;
            }
            $path = implode('/', $segments);

            $localId = $localByName[trim($wc['name'])] ?? null;
            if ($localId) {
                $map[$path] = $localId;
            }
        }

        return $map;
    }

    /** @return array<string, int> old brand slug => local Brand id */
    private function buildBrandMap(): array
    {
        $all = $this->fetchAllPages('/products/brands');
        $localByWooId = Brand::whereNotNull('woo_brand_id')->pluck('id', 'woo_brand_id');

        $map = [];
        foreach ($all as $wc) {
            $localId = $localByWooId[$wc['id']] ?? null;
            if ($localId) {
                $map[$wc['slug']] = $localId;
            }
        }

        return $map;
    }

    /** @return array<string, int> old product slug => local Product id */
    private function buildProductMap(): array
    {
        $all = $this->fetchAllPages('/products', ['_fields' => 'id,slug']);
        $localByWooId = Product::whereNotNull('woo_product_id')->pluck('id', 'woo_product_id');

        $map = [];
        foreach ($all as $wc) {
            $localId = $localByWooId[(string) $wc['id']] ?? $localByWooId[$wc['id']] ?? null;
            if ($localId) {
                $map[$wc['slug']] = $localId;
            }
        }

        return $map;
    }

    private function fetchAllPages(string $endpoint, array $extraParams = []): array
    {
        $all = [];
        $page = 1;
        do {
            $res = $this->client->get($endpoint, array_merge(['per_page' => 100, 'page' => $page], $extraParams));
            if ($res->failed()) {
                $this->error("Failed fetching {$endpoint} page {$page}: " . $res->status());
                break;
            }
            $batch = $res->json();
            if (!is_array($batch) || count($batch) === 0) {
                break;
            }
            $all = array_merge($all, $batch);
            $page++;
        } while (count($batch) === 100);

        return $all;
    }
}
