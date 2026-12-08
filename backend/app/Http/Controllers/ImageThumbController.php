<?php

namespace App\Http\Controllers;

use App\Services\ImageThumb;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * GET /thumb/{width}/{path} — a resized version of a storage/app/public
 * image, generated once and cached on disk from then on. Product/category/
 * banner images were being served at their full original resolution (a
 * 1000x1000 product photo, ~190KB, for what's displayed as a small card) —
 * every card on the home screen downloading that was the real cause behind
 * "images take ~2s to show on first open", not server load (checked: the
 * server sits at ~99% idle around the clock).
 */
class ImageThumbController extends Controller
{
    public function show(Request $request, int $width, string $path)
    {
        if (!in_array($width, ImageThumb::ALLOWED_WIDTHS, true)) {
            abort(404);
        }

        $disk = Storage::disk('public');
        $thumbPath = "thumbs/{$width}/{$path}";

        if (!$disk->exists($thumbPath)) {
            if (!$disk->exists($path)) {
                abort(404);
            }
            if (!$this->generate($disk->path($path), $disk->path($thumbPath), $width)) {
                // A format GD here can't decode (seen once: .avif — this
                // server's GD build has no AVIF support) — a broken card
                // image is worse than an un-resized one, so fall back to
                // serving the original untouched rather than 404ing.
                return response($disk->get($path), 200, [
                    'Content-Type' => $disk->mimeType($path) ?: 'image/jpeg',
                    'Cache-Control' => 'public, max-age=31536000, immutable',
                ]);
            }
        }

        return response($disk->get($thumbPath), 200, [
            'Content-Type' => $disk->mimeType($thumbPath) ?: 'image/webp',
            // Thumbnails are content-addressed by their own path (a changed
            // source image is a product-image re-upload, which gets a new
            // filename) — never need revalidating once a client has one.
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }

    /** @return bool false if the source format couldn't be decoded — caller falls back to the original. */
    private function generate(string $sourcePath, string $destPath, int $width): bool
    {
        $info = @getimagesize($sourcePath);
        if (!$info) return false;

        $source = match ($info['mime']) {
            'image/jpeg' => imagecreatefromjpeg($sourcePath),
            'image/png'  => imagecreatefrompng($sourcePath),
            'image/webp' => imagecreatefromwebp($sourcePath),
            'image/gif'  => imagecreatefromgif($sourcePath),
            default => null,
        };
        if (!$source) return false;

        [$origWidth, $origHeight] = [imagesx($source), imagesy($source)];
        // Never upscale a source image that's already smaller than the
        // requested thumbnail width — would make a small image blurrier
        // and bigger in bytes for no benefit.
        $targetWidth = min($width, $origWidth);
        $targetHeight = (int) round($origHeight * ($targetWidth / $origWidth));

        $resized = imagecreatetruecolor($targetWidth, $targetHeight);
        // Preserve transparency instead of flattening it to black — matters
        // for PNG product cutouts and any image with an alpha channel.
        imagealphablending($resized, false);
        imagesavealpha($resized, true);
        imagecopyresampled(
            $resized, $source,
            0, 0, 0, 0,
            $targetWidth, $targetHeight, $origWidth, $origHeight,
        );

        if (!is_dir(dirname($destPath))) {
            mkdir(dirname($destPath), 0755, true);
        }
        imagewebp($resized, $destPath, 80);

        imagedestroy($source);
        imagedestroy($resized);
        return true;
    }
}
