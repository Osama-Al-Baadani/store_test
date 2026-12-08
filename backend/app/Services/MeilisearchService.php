<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Thin HTTP client for the self-hosted Meilisearch instance (localhost-only,
 * not exposed publicly) that powers product search's typo tolerance — the
 * class of search miss ArabicSearch can't fix, like "كتشب" not matching a
 * product named "كاتشب" (an actually-missing letter, not a spelling
 * variant). No Scout/official client package: this environment has no local
 * PHP/Composer to vet a new dependency's lock-file changes outside the
 * server itself, and Meilisearch's HTTP API is simple enough that Laravel's
 * own Http facade covers it without one.
 *
 * Every public method is wrapped against failure — a Meilisearch hiccup
 * must never break saving a product or fail a search outright. Callers
 * check isAvailable() (or just handle an empty/false result) and fall back
 * to the plain SQL search in that case.
 */
class MeilisearchService
{
    private const INDEX = 'products';

    private function client()
    {
        return Http::baseUrl(config('services.meilisearch.host'))
            ->withToken(config('services.meilisearch.key'))
            ->timeout(3);
    }

    public function isAvailable(): bool
    {
        try {
            return $this->client()->timeout(1)->get('/health')->successful();
        } catch (\Throwable) {
            return false;
        }
    }

    /** Creates the index (if missing) and applies the settings search
     * actually depends on — safe to call repeatedly (e.g. from the backfill
     * command), Meilisearch no-ops an unchanged setting. */
    public function configureIndex(): void
    {
        try {
            $this->client()->patch('/indexes/' . self::INDEX . '/settings', [
                'searchableAttributes' => ['name', 'name_en', 'sku'],
                'filterableAttributes' => ['is_active'],
                'displayedAttributes' => ['id'],
                // Arabic words are often short (3-4 letters) relative to the
                // defaults (which assume Latin-script word lengths) — a
                // oneTypo allowance starting at 5 letters would exclude most
                // product-name words from typo tolerance entirely.
                'typoTolerance' => [
                    'enabled' => true,
                    'minWordSizeForTypos' => ['oneTypo' => 3, 'twoTypos' => 6],
                    // Reported live: searching an exact barcode/SKU number
                    // was returning OTHER products whose sku merely differs
                    // by one or two digits — typo tolerance applied to a
                    // numeric identifier does the opposite of what it does
                    // for a name, where a near-miss is still the product
                    // meant. sku carries a product's barcode for most of
                    // the catalog (see ImportWooCommerceProducts), so this
                    // needs to be exact.
                    'disableOnAttributes' => ['sku'],
                ],
            ]);
        } catch (\Throwable $e) {
            Log::warning('Meilisearch configureIndex failed', ['error' => $e->getMessage()]);
        }
    }

    public function indexProduct(Product $product): void
    {
        try {
            $this->client()->post('/indexes/' . self::INDEX . '/documents', [[
                'id' => $product->id,
                'name' => $product->name,
                'name_en' => $product->name_en,
                'sku' => $product->sku,
                'is_active' => (bool) $product->is_active,
            ]]);
        } catch (\Throwable $e) {
            Log::warning('Meilisearch indexProduct failed', ['product_id' => $product->id, 'error' => $e->getMessage()]);
        }
    }

    /** Bulk variant of indexProduct — the backfill command sends the whole
     * catalog in batches rather than one HTTP round-trip per product. */
    public function indexProducts(iterable $products): void
    {
        $documents = [];
        foreach ($products as $product) {
            $documents[] = [
                'id' => $product->id,
                'name' => $product->name,
                'name_en' => $product->name_en,
                'sku' => $product->sku,
                'is_active' => (bool) $product->is_active,
            ];
        }
        if (empty($documents)) {
            return;
        }
        try {
            $this->client()->post('/indexes/' . self::INDEX . '/documents', $documents);
        } catch (\Throwable $e) {
            Log::warning('Meilisearch indexProducts (batch) failed', ['count' => count($documents), 'error' => $e->getMessage()]);
        }
    }

    public function deleteProduct(int $id): void
    {
        try {
            $this->client()->delete('/indexes/' . self::INDEX . "/documents/{$id}");
        } catch (\Throwable $e) {
            Log::warning('Meilisearch deleteProduct failed', ['product_id' => $id, 'error' => $e->getMessage()]);
        }
    }

    /** Ordered list of matching product IDs, or null on any failure —
     * callers must distinguish "found nothing" ([]) from "couldn't search"
     * (null) so they know whether to fall back to the SQL path. */
    public function searchProductIds(string $query, int $limit = 100): ?array
    {
        try {
            $response = $this->client()->post('/indexes/' . self::INDEX . '/search', [
                'q' => $query,
                'filter' => 'is_active = true',
                'limit' => $limit,
                'attributesToRetrieve' => ['id'],
                // الافتراضي (last) يطلب تطابق أغلب كلمات الاستعلام بنفس
                // المنتج — مشكلة حقيقية لما يصير الاستعلام عدة مرادفات
                // ("فرش أرضية سجاد موكيت") بدل كلمة وحدة: يرجع بس المنتجات
                // اللي فيها الكلمة الأكثر تكراراً حرفياً، ويتجاهل البقية.
                // 'any' مو قيمة صالحة بهذي النسخة (400 invalid_search_
                // matching_strategy — جُرِّب فعلياً وتأكد)، القيم الصالحة:
                // last/all/frequency. frequency أذكى من last هنا: يسقط
                // الكلمات الأكثر شيوعاً بالفهرس أول (أقل تمييزاً) بدل
                // الاعتماد على ترتيب الكلمات بالاستعلام فقط.
                'matchingStrategy' => 'frequency',
                // بدون هذا، أي استعلام ضعيف الصلة (مثلاً النموذج يرسل الجملة
                // الطبيعية كاملة بدل كلمة/كلمتين مفصولتين) يرجّع له Meilisearch
                // أفضل تطابق متاح مهما كان ضعيف — حتى لو كان فعلياً عشوائي
                // (تطابق عبر سماحية الأخطاء الإملائية على كلمات وظيفية قصيرة
                // زي "التي"/"على" مع حروف منتج غير ذي صلة إطلاقاً). جُرِّب
                // فعلياً: استعلام جملة كاملة غير موجودة بالكتالوج يرجّع درجات
                // ~0.27 أو أقل، بينما استعلام مُحلَّل صح يرجّع ~0.75 لكل نتائجه
                // — 0.4 يفصل بينهما بهامش واضح بدون ما يقصي نتائج حقيقية.
                'rankingScoreThreshold' => 0.4,
            ]);
            if (! $response->successful()) {
                return null;
            }
            return collect($response->json('hits', []))->pluck('id')->map(fn ($id) => (int) $id)->all();
        } catch (\Throwable $e) {
            Log::warning('Meilisearch search failed', ['query' => $query, 'error' => $e->getMessage()]);
            return null;
        }
    }
}
