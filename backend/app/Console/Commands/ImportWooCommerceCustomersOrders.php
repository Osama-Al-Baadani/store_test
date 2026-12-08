<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * One-time migration of customers + order history off the live WooCommerce
 * store (`php artisan import:woocommerce-customers-orders --limit=20` for a
 * test batch, then again with no --limit for everything). Read-only against
 * WooCommerce — nothing there is ever modified.
 */
class ImportWooCommerceCustomersOrders extends Command
{
    protected $signature = 'import:woocommerce-customers-orders
        {--limit=0 : Max customers/orders to import this run (each), 0 = no limit}
        {--start-page=1 : Resume from this page instead of page 1}
        {--skip-customers : Only import orders}
        {--skip-orders : Only import customers}';

    protected $description = 'Import customers and order history from the live WooCommerce store';

    private \Illuminate\Http\Client\PendingRequest $client;

    /** @var array<int, int> WooCommerce product id => local Product id */
    private array $productMap = [];

    public function handle(): int
    {
        $this->client = Http::withBasicAuth(
            config('services.woocommerce.key'),
            config('services.woocommerce.secret'),
        )->baseUrl(rtrim(config('services.woocommerce.url'), '/') . '/wp-json/wc/v3')->timeout(30);

        $limit = (int) $this->option('limit');
        $startPage = max(1, (int) $this->option('start-page'));

        if (!$this->option('skip-customers')) {
            $this->info('── Customers ────────────────────────────');
            $this->importCustomers($limit, $startPage);
        }

        if (!$this->option('skip-orders')) {
            $this->info('── Orders ───────────────────────────────');
            $this->productMap = Product::whereNotNull('woo_product_id')->pluck('id', 'woo_product_id')->all();
            $this->importOrders($limit, $startPage);
        }

        $this->info('Done.');
        return self::SUCCESS;
    }

    private function importCustomers(int $limit, int $startPage): void
    {
        $imported = 0;
        $skipped = 0;
        $page = $startPage;

        while ($limit === 0 || $imported < $limit) {
            $batch = $this->fetchPageWithRetries('/customers', $page, 100);
            if ($batch === null) {
                $this->error("Giving up on customers page {$page} after retries — re-run later with --start-page={$page}.");
                break;
            }
            if (empty($batch)) {
                break;
            }

            foreach ($batch as $wc) {
                if ($limit !== 0 && $imported >= $limit) {
                    break 2;
                }

                $phone = $this->normalizePhone($wc['billing']['phone'] ?? $wc['username'] ?? '');
                if (!preg_match('/^05\d{8}$/', $phone)) {
                    $skipped++;
                    continue;
                }

                $firstName = trim($wc['first_name'] ?: ($wc['billing']['first_name'] ?? '')) ?: 'عميل';
                $lastName = trim($wc['last_name'] ?: ($wc['billing']['last_name'] ?? ''));
                $email = $this->realEmail($wc['email'] ?? null);

                Customer::updateOrCreate(
                    ['phone' => $phone],
                    [
                        'first_name' => $firstName,
                        'last_name' => $lastName ?: null,
                        'email' => $email,
                        'woo_customer_id' => $wc['id'],
                    ],
                );

                $imported++;
                if ($imported % 100 === 0) {
                    $this->line("  {$imported} customers imported so far...");
                }
            }

            $page++;
        }

        $this->line("{$imported} customers imported, {$skipped} skipped (no valid phone).");
    }

    private function importOrders(int $limit, int $startPage): void
    {
        $imported = 0;
        $page = $startPage;

        while ($limit === 0 || $imported < $limit) {
            $batch = $this->fetchPageWithRetries('/orders', $page, 50, ['orderby' => 'date', 'order' => 'asc']);
            if ($batch === null) {
                $this->error("Giving up on orders page {$page} after retries — re-run later with --start-page={$page}.");
                break;
            }
            if (empty($batch)) {
                break;
            }

            foreach ($batch as $wc) {
                if ($limit !== 0 && $imported >= $limit) {
                    break 2;
                }

                $this->importOneOrder($wc);
                $imported++;

                if ($imported % 50 === 0) {
                    $this->line("  {$imported} orders imported so far...");
                }
            }

            $page++;
        }

        $this->line("{$imported} orders imported.");
    }

    private function importOneOrder(array $wc): void
    {
        $billing = $wc['billing'] ?? [];
        $phone = $this->normalizePhone($billing['phone'] ?? '');
        $name = trim(($billing['first_name'] ?? '') . ' ' . ($billing['last_name'] ?? '')) ?: 'عميل';

        // address_2 sometimes carries "GPS: lat,lng" appended by the app's
        // old checkout flow — pull it into its own column instead of
        // leaving it mixed into the free-text address.
        $address1 = trim($billing['address_1'] ?? '');
        $address2 = trim($billing['address_2'] ?? '');
        $gps = null;
        if (preg_match('/GPS:\s*([\d.\-]+),\s*([\d.\-]+)/', $address2, $m)) {
            $gps = $m[1] . ',' . $m[2];
            $address2 = trim(str_replace($m[0], '', $address2));
        }
        $address = trim($address1 . ($address2 !== '' ? ' - ' . $address2 : ''));

        [$items, $subtotal] = $this->mapLineItems($wc['line_items'] ?? []);
        [$walletAmount, $codFee] = $this->mapFeeLines($wc['fee_lines'] ?? []);

        $isCod = $this->isCodPayment($wc['payment_method'] ?? '');

        $order = Order::updateOrCreate(
            ['woo_order_id' => (string) $wc['id']],
            [
                'branch_id' => 1,
                'source' => null, // legacy import — never a native app/web order
                'customer_name' => $name,
                'customer_phone' => $phone ?: 'غير معروف',
                'customer_email' => $this->realEmail($billing['email'] ?? null),
                'address' => $address ?: 'غير محدد',
                'city' => $billing['city'] ?? '',
                'subtotal' => $subtotal,
                'delivery_fee' => (float) ($wc['shipping_total'] ?? 0),
                'discount' => (float) ($wc['discount_total'] ?? 0),
                'wallet_amount' => $walletAmount,
                'cod_fee' => $codFee,
                'woo_customer_id' => $wc['customer_id'] ?: null,
                'gps_coordinates' => $gps,
                'total' => (float) ($wc['total'] ?? 0),
                'status' => $this->mapStatus($wc['status'] ?? 'pending', $isCod),
                'delivery_status' => $this->mapDeliveryStatus($wc['status'] ?? 'pending'),
                'payment_method' => $isCod ? 'cod' : 'card',
                'notes' => $wc['customer_note'] ?: null,
                'items' => $items,
            ],
        );

        // Preserve the real order date instead of "now" — Eloquent would
        // otherwise stamp created_at/updated_at at import time, which would
        // sort every historical order as if it just happened today.
        if (!empty($wc['date_created'])) {
            DB::table('orders')->where('id', $order->id)->update([
                'created_at' => $wc['date_created'],
                'updated_at' => $wc['date_modified'] ?: $wc['date_created'],
            ]);
        }
    }

    /** @return array{0: array, 1: float} */
    private function mapLineItems(array $lineItems): array
    {
        $items = [];
        $subtotal = 0.0;

        foreach ($lineItems as $li) {
            $total = (float) ($li['total'] ?? 0);
            $subtotal += $total;
            $quantity = (int) ($li['quantity'] ?? 1);
            $items[] = [
                'id' => $this->productMap[$li['product_id'] ?? 0] ?? null,
                'name' => $li['name'] ?? '',
                'sku' => $li['sku'] ?? null,
                'image' => $li['image']['src'] ?? null,
                'quantity' => $quantity,
                'price' => $quantity > 0 ? round($total / $quantity, 2) : $total,
                'bundle_qty' => null,
            ];
        }

        return [$items, round($subtotal, 2)];
    }

    /** @return array{0: float, 1: float} [walletAmount, codFee] */
    private function mapFeeLines(array $feeLines): array
    {
        $wallet = 0.0;
        $cod = 0.0;

        foreach ($feeLines as $fee) {
            $name = $fee['name'] ?? '';
            $amount = abs((float) ($fee['total'] ?? 0));
            if ($amount <= 0) {
                continue;
            }
            if (str_contains($name, 'محفظة') || str_contains(strtolower($name), 'wallet')) {
                $wallet += $amount;
            } elseif (str_contains($name, 'استلام') || str_contains(strtolower($name), 'cod')) {
                $cod += $amount;
            }
        }

        return [round($wallet, 2), round($cod, 2)];
    }

    private function isCodPayment(string $wcMethod): bool
    {
        return str_contains(strtolower($wcMethod), 'cod');
    }

    /** Payment-status column ("حالة الدفع") — best-effort mapping, historical data only. */
    private function mapStatus(string $wcStatus, bool $isCod): string
    {
        if ($isCod && !in_array($wcStatus, ['cancelled', 'refunded', 'failed'], true)) {
            return 'cod';
        }
        return match ($wcStatus) {
            'processing' => 'paid',
            'completed' => 'delivered',
            'cancelled', 'refunded' => 'cancelled',
            'failed' => 'failed',
            default => 'pending',
        };
    }

    /** Fulfillment-status column ("حالة التسليم") — inverse of Order::toWooStatus(). */
    private function mapDeliveryStatus(string $wcStatus): string
    {
        return match ($wcStatus) {
            'processing' => 'confirmed',
            'on-hold' => 'preparing',
            'completed' => 'delivered',
            'cancelled', 'refunded' => 'cancelled',
            default => 'pending',
        };
    }

    /** The app fills a placeholder "<phone>@customers.storeseco.com" when no real email was given — treat that as no email at all. */
    private function realEmail(?string $email): ?string
    {
        if (empty($email) || str_contains($email, '@customers.storeseco.com')) {
            return null;
        }
        return $email;
    }

    private function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D/', '', $phone) ?? '';
        $digits = preg_replace('/^(00966|966)/', '0', $digits) ?? $digits;
        if ($digits !== '' && !str_starts_with($digits, '0')) {
            $digits = '0' . $digits;
        }
        return $digits;
    }

    private function fetchPageWithRetries(string $endpoint, int $page, int $perPage, array $extra = []): ?array
    {
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $res = $this->client->get($endpoint, array_merge([
                'per_page' => $perPage,
                'page' => $page,
            ], $extra));

            if ($res->successful()) {
                return $res->json();
            }

            $this->warn("  {$endpoint} page {$page} failed (attempt {$attempt}/3): " . $res->status());
            if ($attempt < 3) {
                sleep(3);
            }
        }

        return null;
    }
}
