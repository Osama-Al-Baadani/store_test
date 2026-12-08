<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\ArabicSearch;
use App\Services\ImageThumb;
use App\Services\MeilisearchService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ProductController extends Controller
{
    // GET /api/v2/products
    public function index(Request $request)
    {
        $perPage = (int) $request->query('per_page', 20);
        $page = (int) $request->query('page', 1);

        $query = Product::query()->with(['categories', 'brand', 'tags', 'relatedProducts'])->where('is_active', true);

        if ($category = $request->query('category')) {
            $ids = array_filter(explode(',', $category));
            $query->whereHas('categories', fn ($q) => $q->whereIn('categories.id', $ids));
        }

        if ($tag = $request->query('tag')) {
            // Deal-tab configs (offer_pages) still send the WooCommerce tag ID
            // (tag_id) rather than the local tag's own ID, so match either —
            // this lets old, not-yet-relinked offer pages keep working once a
            // local tag is created/tagged with a matching woo_tag_id.
            $ids = array_filter(explode(',', $tag));
            $query->whereHas('tags', fn ($q) => $q->whereIn('tags.id', $ids)->orWhereIn('tags.woo_tag_id', $ids));
        }

        if ($include = $request->query('include')) {
            $ids = array_filter(explode(',', $include));
            $query->whereIn('id', $ids);
        }

        if ($search = $request->query('search')) {
            // Meilisearch's typo tolerance catches what ArabicSearch's fixed
            // substitutions structurally can't — an actually-missing/extra
            // letter, e.g. "كتشب" not matching a product named "كاتشب".
            // searchProductIds() returns null (not []) on any failure —
            // unreachable, not configured, whatever — so a hiccup falls
            // back to the plain SQL search below rather than returning zero
            // results outright.
            $meilisearchIds = (new MeilisearchService())->searchProductIds($search);

            if ($meilisearchIds !== null) {
                if (empty($meilisearchIds)) {
                    // A real "no matches" from the search engine itself —
                    // don't fall through to the SQL path, which might
                    // disagree and return stale results for the same query.
                    $query->whereRaw('0 = 1');
                } else {
                    $query->whereIn('id', $meilisearchIds);
                    $query->orderByRaw('field(id, ' . implode(',', $meilisearchIds) . ')');
                }
            } else {
                // Customers type "ارز" for a product named "أرز ..." (hamza
                // dropped — the easier key to reach), or "ة"/"ه" and "ى"/"ي"
                // interchangeably. A raw LIKE never matched those: different
                // Unicode characters, same word to a person. Normalizing both
                // the stored name and the typed term the same way before
                // comparing fixes this whole class of near-miss — see
                // ArabicSearch's own doc comment for what this doesn't cover.
                $normalizedSearch = ArabicSearch::normalize($search);
                $nameExpr = ArabicSearch::normalizedColumnSql('name');

                $query->where(function ($q) use ($search, $normalizedSearch, $nameExpr) {
                    $q->whereRaw("{$nameExpr} like ?", ["%{$normalizedSearch}%"])
                        ->orWhere('sku', 'like', "%{$search}%");
                });

                // Arabic words sharing a root commonly cover unrelated meanings
                // (بيض "eggs" is a bare substring of أبيض "white" and مبيض
                // "whitener") — a plain substring match alone buries the
                // actually-relevant product under popular-but-unrelated ones
                // that merely contain the term. Rank by closeness of match
                // before anything else; the requested sort still decides order
                // within each relevance tier below.
                $query->orderByRaw(
                    "case
                        when {$nameExpr} = ? then 0
                        when {$nameExpr} like ? then 1
                        when concat(' ', {$nameExpr}, ' ') like ? then 2
                        else 3
                    end",
                    [$normalizedSearch, "{$normalizedSearch}%", "% {$normalizedSearch} %"],
                );
            }
        }

        if ($sku = $request->query('sku')) {
            $query->where('sku', $sku);
        }

        if ($request->query('featured') === 'true') {
            $query->where('is_featured', true);
        }

        if ($request->query('on_sale') === 'true') {
            $query->whereNotNull('sale_price');
        }

        if ($stockStatus = $request->query('stock_status')) {
            $query->where('stock_status', $stockStatus);
        }

        if ($minPrice = $request->query('min_price')) {
            $query->where('regular_price', '>=', $minPrice);
        }

        if ($maxPrice = $request->query('max_price')) {
            $query->where('regular_price', '<=', $maxPrice);
        }

        if ($brandId = $request->query('brand_id')) {
            $query->where('brand_id', $brandId);
        }

        if ($brandSlug = $request->query('pwb-brand') ?? $request->query('brand')) {
            $query->whereHas('brand', fn ($q) => $q->where('slug', $brandSlug));
        }

        // Out-of-stock items still show (so a customer searching for one
        // they know exists can find it) but never lead a listing — sorted
        // after everything else regardless of the requested order, before
        // that order is applied within each group.
        $query->orderByRaw("stock_status = 'outofstock' asc");

        $order = $request->query('order', 'desc') === 'asc' ? 'asc' : 'desc';
        match ($request->query('orderby', 'sort_order')) {
            'popularity' => $query->orderBy('total_sales', $order),
            'date' => $query->orderBy('created_at', $order),
            'price' => $query->orderBy('regular_price', $order),
            default => $query->orderBy('sort_order'),
        };

        $products = $query->forPage($page, $perPage)->get();

        return response()->json($products->map(fn ($product) => self::transform($product)));
    }

    // GET /api/v2/products/{id}
    public function show(int $id)
    {
        $product = Product::with(['categories', 'brand', 'tags', 'relatedProducts', 'variations.attributeValues.attribute'])->findOrFail($id);

        return response()->json(self::transform($product, withVariations: true));
    }

    // public static — reused by AiAssistantController's search_products tool
    // so an AI-found product serializes identically to a normal catalog hit.
    public static function transform(Product $product, bool $withVariations = false): array
    {
        // Bundle deals used to be encoded as a WooCommerce tag slug like "bundle-2" —
        // keep emitting that alongside the real tags so the app's existing
        // Product.fromWooJson bundle-parsing logic keeps working unchanged.
        $tags = $product->tags->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'name_en' => $t->name_en, 'slug' => $t->slug])->values();
        if ($product->bundle_qty) {
            $tags->push(['id' => 0, 'name' => "Bundle {$product->bundle_qty}", 'slug' => "bundle-{$product->bundle_qty}"]);
        }

        $data = [
            'id' => $product->id,
            'name' => $product->name,
            'name_en' => $product->name_en,
            'slug' => $product->slug,
            'sku' => $product->sku,
            'barcode' => $product->barcode,
            'unit' => $product->unit,
            'type' => $product->type,
            'description' => $product->description,
            'description_en' => $product->description_en,
            'short_description' => $product->short_description,
            'short_description_en' => $product->short_description_en,
            'price' => (string) ($product->sale_price ?? $product->regular_price),
            'regular_price' => (string) $product->regular_price,
            'sale_price' => $product->sale_price !== null ? (string) $product->sale_price : null,
            'on_sale' => $product->sale_price !== null && $product->sale_price < $product->regular_price,
            'stock_status' => $product->stock_status,
            'stock_quantity' => $product->stock_quantity,
            'featured' => $product->is_featured,
            'bundle_qty' => $product->bundle_qty,
            'average_rating' => (string) $product->average_rating,
            'rating_count' => $product->rating_count,
            'total_sales' => $product->total_sales,
            // Shared ("send to WhatsApp" etc.) uses this directly — it was
            // hardcoded empty, so every share silently went out with no
            // link at all. Same storefront URL the Google Merchant feed
            // already builds links from (GoogleMerchantFeedController);
            // the website's product route is already id-based, matching
            // this app's own /product/:id, so no slug/id mismatch to
            // bridge.
            'permalink' => rtrim(config('services.storefront.url'), '/') . '/product/' . $product->id,
            'images' => collect($product->images ?? [])
                ->map(fn ($path) => [
                    'src' => Storage::disk('public')->url($path),
                    // Card/grid contexts (home screen, browse, cart) should
                    // use this instead of `src` — same image, ~1/10th the
                    // bytes. `src` stays full-resolution for the product
                    // detail page's own gallery.
                    'thumbnail' => ImageThumb::url($path, 300),
                ])
                ->values(),
            'categories' => $product->categories->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'name_en' => $c->name_en, 'slug' => $c->slug])->values(),
            'tags' => $tags,
            'related_product_ids' => $product->relatedProducts->pluck('id')->values(),
            // Array-shaped like WooCommerce's `brands` field (0 or 1 items) so the
            // app's existing Product.fromWooJson parsing needs no changes.
            'brands' => $product->brand ? [[
                'id' => $product->brand->id,
                'name' => $product->brand->name,
                'name_en' => $product->brand->name_en,
                'slug' => $product->brand->slug,
                'image' => $product->brand->image_url,
            ]] : [],
        ];

        if ($withVariations && $product->type === 'variable') {
            $data['variations'] = $product->variations->map(fn ($variation) => [
                'id' => $variation->id,
                'sku' => $variation->sku,
                'price' => (string) ($variation->sale_price ?? $variation->regular_price),
                'regular_price' => (string) $variation->regular_price,
                'sale_price' => $variation->sale_price !== null ? (string) $variation->sale_price : null,
                'stock_status' => $variation->stock_status,
                'stock_quantity' => $variation->stock_quantity,
                'image' => $variation->image_url,
                'attributes' => $variation->attributeValues->map(fn ($value) => [
                    'attribute' => $value->attribute->name,
                    'value' => $value->value,
                ])->values(),
            ])->values();
        }

        return $data;
    }
}
