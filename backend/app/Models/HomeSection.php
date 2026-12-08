<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class HomeSection extends Model
{
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logExcept(['source_ids', 'product_ids', 'banners_app', 'banners_web'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('home_section');
    }

    protected $fillable = [
        'title',
        'title_en',
        'icon',
        'source_type',
        'source_id',
        'source_ids',
        'product_ids',
        'visible',
        'sort_order',
        'products_limit',
        'banner_url',
        'banner_link',
        'banner_url_web',
        'banner_link_web',
        'banners_app',
        'banners_web',
    ];

    protected $casts = [
        'visible'     => 'boolean',
        'source_ids'  => 'array',
        'product_ids' => 'array',
        'banners_app' => 'array',
        'banners_web' => 'array',
    ];

    /**
     * Resolved {image_url, link} list for a platform, in display order.
     * banners_app/banners_web (repeater-backed) are the only source now —
     * the legacy single-image columns are backfilled into them once by the
     * migration that introduced this and aren't written to anymore.
     */
    public function resolvedBanners(string $platform): array
    {
        $items = $platform === 'web' ? ($this->banners_web ?? []) : ($this->banners_app ?? []);

        return collect($items)
            ->filter(fn ($b) => !empty($b['url']))
            ->map(fn ($b) => [
                'image_url' => Storage::disk('public')->url($b['url']),
                'link'      => $b['link'] ?? null,
            ])
            ->values()
            ->all();
    }

    public function getBannerImageUrlAttribute(): ?string
    {
        return $this->resolvedBanners('app')[0]['image_url'] ?? null;
    }

    public function getBannerImageUrlWebAttribute(): ?string
    {
        return $this->resolvedBanners('web')[0]['image_url'] ?? null;
    }
}
