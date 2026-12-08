<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class MediaLibraryItem extends Model
{
    protected $fillable = [
        'disk',
        'path',
        'filename',
        'title',
        'alt_text',
        'caption',
        'description',
        'mime_type',
        'size',
        'width',
        'height',
        'matched_sku',
        'product_id',
        'uploaded_by',
    ];

    protected static function booted(): void
    {
        // Keep the linked product's gallery in sync — otherwise deleting a library
        // item would leave a broken image path inside product.images.
        static::deleting(function (MediaLibraryItem $item) {
            if ($item->product) {
                $item->product->update([
                    'images' => collect($item->product->images ?? [])
                        ->reject(fn ($path) => $path === $item->path)
                        ->values()->all(),
                ]);
            }
            Storage::disk($item->disk)->delete($item->path);
        });
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function uploadedBy()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function getUrlAttribute(): string
    {
        return Storage::disk($this->disk)->url($this->path);
    }

    /**
     * Tries to match this item's filename (minus extension) against a product SKU.
     * On match: links the item to the product and adds its path to the product's
     * image gallery (as the first/main image if the product has none yet).
     */
    public function attemptSkuMatch(): bool
    {
        $sku = pathinfo($this->filename, PATHINFO_FILENAME);
        $this->matched_sku = $sku;

        $product = Product::where('sku', $sku)->first();
        if (! $product) {
            $this->save();
            return false;
        }

        $this->product_id = $product->id;
        $this->save();

        $images = $product->images ?? [];
        if (! in_array($this->path, $images, true)) {
            $images[] = $this->path;
            $product->update(['images' => $images]);
        }

        return true;
    }

    public static function makeFromUploadedPath(string $path, string $disk = 'public'): self
    {
        $filename = basename($path);
        [$width, $height] = @getimagesize(Storage::disk($disk)->path($path)) ?: [null, null];

        $item = static::create([
            'disk' => $disk,
            'path' => $path,
            'filename' => $filename,
            'title' => pathinfo($filename, PATHINFO_FILENAME),
            'mime_type' => Storage::disk($disk)->mimeType($path) ?: null,
            'size' => Storage::disk($disk)->size($path) ?: null,
            'width' => $width,
            'height' => $height,
            'uploaded_by' => Auth::id(),
        ]);
        $item->attemptSkuMatch();

        return $item;
    }
}
