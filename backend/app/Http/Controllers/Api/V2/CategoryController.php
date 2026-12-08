<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Services\ImageThumb;
use Illuminate\Support\Facades\Storage;

class CategoryController extends Controller
{
    // GET /api/v2/categories
    public function index()
    {
        $categories = Category::query()
            ->where('is_active', true)
            ->withCount('products')
            ->orderBy('sort_order')
            ->get();

        return response()->json($categories->map(fn ($category) => [
            'id' => $category->id,
            'name' => $category->name,
            // Null when not yet translated — the client falls back to the
            // Arabic name itself rather than showing a blank category.
            'name_en' => $category->name_en,
            'slug' => $category->slug,
            'parent' => $category->parent_id ?? 0,
            'description' => $category->description,
            'image' => $category->image_path ? [
                'src' => Storage::disk('public')->url($category->image_path),
                'thumbnail' => ImageThumb::url($category->image_path, 150),
            ] : null,
            'count' => $category->products_count,
        ])->values());
    }
}
