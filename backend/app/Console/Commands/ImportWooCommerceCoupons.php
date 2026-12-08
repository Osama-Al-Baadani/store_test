<?php

namespace App\Console\Commands;

use App\Models\Category;
use App\Models\Coupon;
use App\Models\Product;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/**
 * One-time migration of coupons off the live WooCommerce store
 * (`php artisan import:woocommerce-coupons --limit=20` for a test batch, then
 * again with no --limit for everything). Idempotent — upserts by code, so
 * re-running also refreshes already-imported coupons with anything changed
 * on WooCommerce since. Read-only against WooCommerce — nothing there is
 * ever modified.
 */
class ImportWooCommerceCoupons extends Command
{
    protected $signature = 'import:woocommerce-coupons
        {--limit=0 : Max coupons to import this run, 0 = no limit}
        {--start-page=1 : Resume from this page instead of page 1}';

    protected $description = 'Import coupons from the live WooCommerce store';

    private \Illuminate\Http\Client\PendingRequest $client;

    /** @var array<int, string> WooCommerce category id => its name — categories
     * have no woo_category_id column (ImportWooCommerceProducts matches them
     * by name too), so coupon category restrictions have to go through the
     * same name lookup rather than a direct id match. */
    private array $wooCategoryNames = [];

    public function handle(): int
    {
        $this->client = Http::withBasicAuth(
            config('services.woocommerce.key'),
            config('services.woocommerce.secret'),
        )->baseUrl(rtrim(config('services.woocommerce.url'), '/') . '/wp-json/wc/v3')->timeout(30);

        $this->wooCategoryNames = collect($this->fetchAllCategories())
            ->mapWithKeys(fn ($c) => [$c['id'] => trim($c['name'])])
            ->all();

        $limit = (int) $this->option('limit');
        $page = max(1, (int) $this->option('start-page'));
        $imported = 0;
        $skipped = 0;

        while ($limit === 0 || $imported < $limit) {
            $batch = $this->fetchPageWithRetries($page);
            if ($batch === null) {
                $this->error("Giving up on page {$page} after retries — re-run later with --start-page={$page}.");
                break;
            }
            if (empty($batch)) {
                break;
            }

            foreach ($batch as $wc) {
                if ($limit !== 0 && $imported >= $limit) {
                    break 2;
                }

                if (empty($wc['code'])) {
                    $skipped++;
                    continue;
                }

                $this->importOneCoupon($wc);
                $imported++;

                if ($imported % 50 === 0) {
                    $this->line("  {$imported} coupons imported so far...");
                }
            }

            $page++;
        }

        $this->line("{$imported} coupons imported, {$skipped} skipped (no code).");
        $this->info('Done.');
        return self::SUCCESS;
    }

    private function importOneCoupon(array $wc): void
    {
        // WooCommerce has two "fixed" flavors (fixed_cart / fixed_product) —
        // this schema only distinguishes percent vs. not, matching how
        // CouponController::validateCode() actually applies the discount
        // (percent-of-subtotal vs. a flat amount capped at the subtotal).
        $type = $wc['discount_type'] === 'percent' ? 'percent' : 'fixed';

        $coupon = Coupon::updateOrCreate(
            ['code' => strtoupper(trim($wc['code']))],
            [
                'description' => $wc['description'] ?: null,
                'type' => $type,
                'amount' => (float) ($wc['amount'] ?? 0),
                'min_order_value' => $wc['minimum_amount'] !== '' ? (float) $wc['minimum_amount'] : null,
                'max_order_value' => $wc['maximum_amount'] !== '' ? (float) $wc['maximum_amount'] : null,
                'usage_limit' => $wc['usage_limit'] ?: null,
                'usage_limit_per_customer' => $wc['usage_limit_per_user'] ?: null,
                'times_used' => (int) ($wc['usage_count'] ?? 0),
                'free_shipping' => (bool) ($wc['free_shipping'] ?? false),
                'exclude_sale_items' => (bool) ($wc['exclude_sale_items'] ?? false),
                'expires_at' => $wc['date_expires'] ?: null,
                // WooCommerce coupons don't have their own status field
                // distinct from "exists as a published post" — every coupon
                // returned by the API is a live one, so it's active here
                // unless it's already expired (isExpired() is checked
                // separately at validation time regardless).
                'is_active' => true,
            ],
        );

        $categoryIds = collect($wc['product_categories'] ?? [])
            ->map(fn ($wooCatId) => $this->wooCategoryNames[$wooCatId] ?? null)
            ->filter()
            ->map(fn ($name) => Category::where('name', $name)->value('id'))
            ->filter()
            ->all();
        if ($categoryIds) {
            $coupon->categories()->sync($categoryIds);
        }

        $productIds = collect($wc['product_ids'] ?? [])
            ->map(fn ($wooProductId) => Product::where('woo_product_id', $wooProductId)->value('id'))
            ->filter()
            ->all();
        if ($productIds) {
            $coupon->products()->sync($productIds);
        }
    }

    /** Every WooCommerce product category, id => name (never more than a few hundred rows). */
    private function fetchAllCategories(): array
    {
        $all = [];
        $page = 1;
        do {
            $res = $this->client->get('/products/categories', ['per_page' => 100, 'page' => $page]);
            if ($res->failed()) {
                $this->error("Failed fetching categories page {$page}: " . $res->status());
                break;
            }
            $batch = $res->json();
            $all = array_merge($all, $batch);
            $page++;
        } while (count($batch) === 100);

        return $all;
    }

    private function fetchPageWithRetries(int $page): ?array
    {
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $res = $this->client->get('/coupons', ['per_page' => 100, 'page' => $page]);

            if ($res->successful()) {
                return $res->json();
            }

            $this->warn("  page {$page} failed (attempt {$attempt}/3): " . $res->status());
            if ($attempt < 3) {
                sleep(3);
            }
        }

        return null;
    }
}
