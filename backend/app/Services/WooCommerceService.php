<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class WooCommerceService
{
    private string $baseUrl;
    private string $key;
    private string $secret;

    public function __construct()
    {
        $this->baseUrl = rtrim(config('services.woocommerce.url'), '/');
        $this->key     = config('services.woocommerce.key');
        $this->secret  = config('services.woocommerce.secret');
    }

    private function wcGet(string $endpoint, array $params = []): array
    {
        $params['consumer_key']    = $this->key;
        $params['consumer_secret'] = $this->secret;
        $url = "{$this->baseUrl}/wp-json/wc/v3/{$endpoint}";

        $response = Http::timeout(10)->get($url, $params);
        if (! $response->successful()) return [];
        return $response->json() ?? [];
    }

    public function searchCategories(string $search, int $perPage = 30): array
    {
        $data = $this->wcGet('products/categories', [
            'search'     => $search,
            'per_page'   => $perPage,
            'hide_empty' => 'true',
        ]);

        return collect($data)
            ->mapWithKeys(fn ($cat) => [
                (string) $cat['id'] => $cat['name'] . ' — ' . ($cat['count'] ?? 0) . ' منتج',
            ])
            ->toArray();
    }

    public function getCategoryLabels(array $ids): array
    {
        if (empty($ids)) return [];
        $result = [];
        foreach ($ids as $id) {
            $data = $this->wcGet("products/categories/{$id}");
            $result[(string) $id] = ! empty($data['name']) ? $data['name'] : "تصنيف #{$id}";
        }
        return $result;
    }

    public function searchTags(string $search, int $perPage = 30): array
    {
        $data = $this->wcGet('products/tags', [
            'search'   => $search,
            'per_page' => $perPage,
        ]);

        return collect($data)
            ->mapWithKeys(fn ($tag) => [
                (string) $tag['id'] => $tag['name'] . ' — ' . ($tag['count'] ?? 0) . ' منتج',
            ])
            ->toArray();
    }

    public function getTagLabels(array $ids): array
    {
        if (empty($ids)) return [];
        $result = [];
        foreach ($ids as $id) {
            $data = $this->wcGet("products/tags/{$id}");
            $result[(string) $id] = ! empty($data['name']) ? $data['name'] : "وسم #{$id}";
        }
        return $result;
    }

    public function searchProducts(string $search, int $perPage = 30): array
    {
        $data = $this->wcGet('products', [
            'search'   => $search,
            'per_page' => $perPage,
            'status'   => 'publish',
        ]);

        return collect($data)
            ->mapWithKeys(fn ($p) => [(string) $p['id'] => $p['name']])
            ->toArray();
    }

    public function getProductLabels(array $ids): array
    {
        if (empty($ids)) return [];
        $data = $this->wcGet('products', [
            'include'  => implode(',', $ids),
            'per_page' => count($ids),
        ]);

        return collect($data)
            ->mapWithKeys(fn ($p) => [(string) $p['id'] => $p['name']])
            ->toArray();
    }

    public function fetchOrders(int $page = 1, int $perPage = 100): array
    {
        return $this->wcGet('orders', [
            'per_page' => $perPage,
            'page'     => $page,
            'orderby'  => 'date',
            'order'    => 'desc',
        ]);
    }

    public function fetchAllOrders(int $maxPages = 20): array
    {
        $all = [];
        for ($page = 1; $page <= $maxPages; $page++) {
            $batch = $this->fetchOrders($page);
            if (empty($batch)) break;
            $all = array_merge($all, $batch);
            if (count($batch) < 100) break;
        }
        return $all;
    }
}
