<?php

namespace App\Models;

use App\Services\MeilisearchService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Product extends Model
{
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logExcept(['images'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('product');
    }

    protected $fillable = [
        'name',
        'name_en',
        'slug',
        'sku',
        'woo_product_id',
        'unit',
        'barcode',
        'type',
        'description',
        'description_en',
        'short_description',
        'short_description_en',
        'regular_price',
        'sale_price',
        'stock_status',
        'stock_quantity',
        'low_stock_threshold',
        'brand_id',
        'bundle_qty',
        'images',
        'average_rating',
        'rating_count',
        'total_sales',
        'is_featured',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'images' => 'array',
        'regular_price' => 'float',
        'sale_price' => 'float',
        'stock_quantity' => 'integer',
        'low_stock_threshold' => 'integer',
        'bundle_qty' => 'integer',
        'average_rating' => 'float',
        'rating_count' => 'integer',
        'total_sales' => 'integer',
        'is_featured' => 'boolean',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function (Product $product) {
            if (empty($product->slug)) {
                $product->slug = static::generateUniqueSlug($product->name);
            }
        });

        // Synchronous, not queued — see MeilisearchService's own doc
        // comment for why (a localhost HTTP call is fast enough that a
        // queue just adds the documented stale-worker-class risk for no
        // real benefit here), and every call there is already wrapped
        // against failure so a Meilisearch hiccup can't fail a product
        // save.
        static::saved(fn (Product $product) => (new MeilisearchService())->indexProduct($product));
        static::deleted(fn (Product $product) => (new MeilisearchService())->deleteProduct($product->id));
    }

    public static function generateUniqueSlug(string $name): string
    {
        $base = Str::slug($name);
        $slug = $base;
        $i = 1;
        while (static::where('slug', $slug)->exists()) {
            $slug = "{$base}-" . (++$i);
        }
        return $slug;
    }

    public function categories()
    {
        return $this->belongsToMany(Category::class, 'category_product');
    }

    /** Extra real barcodes beyond the primary `barcode` column — see product_barcodes migration. */
    public function barcodes()
    {
        return $this->hasMany(ProductBarcode::class);
    }

    /** Matches the primary barcode, an alternate one, or the SKU — the one lookup every barcode-scan entry point should share. */
    public static function findByAnyCode(string $code): ?self
    {
        $product = static::matchCode($code);
        if ($product) {
            return $product;
        }

        // UPC-A (12 digits) and EAN-13 (13 digits, leading "0" + the same
        // 12 digits) are the same physical barcode — many camera/laser
        // scanners normalize one to the other depending on symbology
        // settings, so a product saved under one form silently never
        // matched a scan reported in the other (every such mismatch starts
        // with a "0" on one side). Try the equivalent form once before
        // giving up.
        if (ctype_digit($code)) {
            if (strlen($code) === 13 && $code[0] === '0') {
                return static::matchCode(substr($code, 1));
            }
            if (strlen($code) === 12) {
                return static::matchCode('0' . $code);
            }
        }

        return null;
    }

    private static function matchCode(string $code): ?self
    {
        return static::where('barcode', $code)
            ->orWhere('sku', $code)
            ->orWhereHas('barcodes', fn ($q) => $q->where('barcode', $code))
            ->first();
    }

    /** True if $code is already in use as anyone's primary or alternate barcode — guards against aliasing a code onto the wrong product. */
    public static function barcodeIsTaken(string $code): bool
    {
        return static::where('barcode', $code)->exists() || ProductBarcode::where('barcode', $code)->exists();
    }

    public function brand()
    {
        return $this->belongsTo(Brand::class);
    }

    public function variations()
    {
        return $this->hasMany(ProductVariation::class);
    }

    public function mediaLibraryItems()
    {
        return $this->hasMany(MediaLibraryItem::class);
    }

    public function attributeValues()
    {
        return $this->belongsToMany(AttributeValue::class, 'product_attribute_value')
            ->withPivot('attribute_id');
    }

    /** Selected attribute values grouped by attribute_id, e.g. [1 => [3, 4], 2 => [7, 8]] */
    public function selectedAttributeValueIdsByAttribute(): array
    {
        return $this->attributeValues()
            ->get(['attribute_values.id', 'attribute_values.attribute_id'])
            ->groupBy('attribute_id')
            ->map(fn ($values) => $values->pluck('id')->all())
            ->all();
    }

    public function getMainImageUrlAttribute(): ?string
    {
        $path = $this->images[0] ?? null;
        return $path ? Storage::disk('public')->url($path) : null;
    }

    public function tags()
    {
        return $this->belongsToMany(Tag::class, 'product_tag');
    }

    /** Products manually curated to show as "related" to this one. */
    public function relatedProducts()
    {
        return $this->belongsToMany(Product::class, 'product_related', 'product_id', 'related_product_id');
    }

    public function getIsLowStockAttribute(): bool
    {
        if ($this->low_stock_threshold === null || $this->stock_quantity === null) {
            return false;
        }
        return $this->stock_quantity <= $this->low_stock_threshold;
    }

    public function getIsOnSaleAttribute(): bool
    {
        return $this->sale_price !== null && $this->sale_price < $this->regular_price;
    }

    /**
     * Must be called inside DB::transaction() — lockForUpdate() only holds
     * for the enclosing transaction's life. Decrements stock_quantity per
     * item for every product that actually has stock tracked (stock_quantity
     * !== null, same convention as getIsLowStockAttribute() above); untracked
     * products are left alone. Row-locks each product for the transaction's
     * duration, so two concurrent orders for the last unit serialize instead
     * of racing to a negative count — the second one correctly sees the
     * already-depleted stock and comes back as a shortfall.
     *
     * @param  array<array{id:int, quantity:int}>  $items
     * @return array<array{product: Product, requested: int}> items that
     *         couldn't be fully decremented — empty means it all succeeded.
     */
    public static function decrementStockForItems(array $items): array
    {
        $shortfalls = [];
        foreach ($items as $item) {
            $product = static::where('id', $item['id'])->lockForUpdate()->first();
            if (! $product || $product->stock_quantity === null) {
                continue;
            }
            $qty = (int) $item['quantity'];
            if ($product->stock_quantity < $qty) {
                $shortfalls[] = ['product' => $product, 'requested' => $qty];
                continue;
            }
            $product->decrement('stock_quantity', $qty);
            if ($product->stock_quantity <= 0) {
                $product->update(['stock_status' => 'outofstock']);
            }
        }
        return $shortfalls;
    }

    /**
     * Inverse of decrementStockForItems() — for giving stock back (an
     * edited order reduces or removes a line, a cancelled order, etc.).
     * Same tracked/untracked convention (stock_quantity === null is left
     * alone) and same lockForUpdate()-inside-a-transaction requirement.
     * Never fails/returns shortfalls — adding stock back can't conflict.
     *
     * @param  array<array{id:int, quantity:int}>  $items
     */
    public static function restockForItems(array $items): void
    {
        foreach ($items as $item) {
            $product = static::where('id', $item['id'])->lockForUpdate()->first();
            if (! $product || $product->stock_quantity === null) {
                continue;
            }
            $qty = (int) $item['quantity'];
            if ($qty <= 0) {
                continue;
            }
            $product->increment('stock_quantity', $qty);
            if ($product->stock_status === 'outofstock' && $product->stock_quantity > 0) {
                $product->update(['stock_status' => 'instock']);
            }
        }
    }

    public function qtyLimit()
    {
        return $this->hasOne(ProductQtyLimit::class);
    }

    /** Per-branch stock overrides — unused until a second branch is live. */
    public function branchStock()
    {
        return $this->hasMany(ProductBranchStock::class);
    }
}
