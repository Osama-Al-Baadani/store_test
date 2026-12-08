<?php

namespace App\Services;

class ImageThumb
{
    /**
     * Only these widths are ever generated — an open `/thumb/{any}/...`
     * would let a caller force the server to resize+cache an unbounded
     * number of size variants for every image in the catalog.
     */
    public const ALLOWED_WIDTHS = [150, 300, 600];

    /** URL for a resized version of a storage-relative image path, or null if there's no source path. */
    public static function url(?string $storagePath, int $width = 300): ?string
    {
        if (!$storagePath) return null;
        if (!in_array($width, self::ALLOWED_WIDTHS, true)) {
            $width = self::ALLOWED_WIDTHS[1];
        }
        return url("/thumb/{$width}/{$storagePath}");
    }
}
