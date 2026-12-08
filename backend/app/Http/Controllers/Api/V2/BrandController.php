<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\Controller;
use App\Models\BrandSetting;

class BrandController extends Controller
{
    // GET /api/v2/brands
    // Only brands curated via "عرض البراندات بالتطبيق" (BrandSetting) show here —
    // importing/adding a Brand alone does not make it appear in the app.
    public function index()
    {
        $settings = BrandSetting::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->with('brand:id,name_en')
            ->get();

        return response()->json($settings->map(fn ($s) => [
            'id' => $s->brand_id,
            'name' => $s->name,
            'name_en' => $s->brand?->name_en,
            'slug' => $s->slug,
            'image' => $s->image_url,
            'count' => $s->product_count,
        ])->values());
    }
}
