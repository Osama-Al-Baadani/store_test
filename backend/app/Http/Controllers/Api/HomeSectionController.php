<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\HomeSection;
use Illuminate\Http\JsonResponse;

class HomeSectionController extends Controller
{
    public function index(): JsonResponse
    {
        $sections = HomeSection::where('visible', true)
            ->orderBy('sort_order')
            ->get()
            ->map(function ($s) {
                $appBanners = $s->resolvedBanners('app');
                $webBanners = $s->resolvedBanners('web');

                return [
                    'id'             => $s->id,
                    'title'          => $s->title,
                    'title_en'       => $s->title_en,
                    'icon'           => $s->icon,
                    'source_type'    => $s->source_type,
                    'source_id'      => $s->source_id,
                    'source_ids'     => $s->source_ids  ?? [],
                    'product_ids'    => $s->product_ids ?? [],
                    'products_limit'   => $s->products_limit,
                    // Backward-compat single fields — first banner in the
                    // list, for any client not yet updated to read the
                    // full "banners"/"banners_web" arrays below.
                    'banner_url'       => $appBanners[0]['image_url'] ?? '',
                    'banner_link'      => $appBanners[0]['link']      ?? '',
                    'banner_url_web'   => $webBanners[0]['image_url'] ?? '',
                    'banner_link_web'  => $webBanners[0]['link']      ?? '',
                    'banners'          => $appBanners,
                    'banners_web'      => $webBanners,
                ];
            });

        return response()->json(['sections' => $sections]);
    }
}
