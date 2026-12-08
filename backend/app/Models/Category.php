<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Category extends Model
{
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('category');
    }

    protected $fillable = [
        'parent_id',
        'name',
        'name_en',
        'slug',
        'image_path',
        'description',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function (Category $category) {
            if (empty($category->slug)) {
                $category->slug = static::generateUniqueSlug($category->name);
            }
        });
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

    public function parent()
    {
        return $this->belongsTo(Category::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(Category::class, 'parent_id');
    }

    public function products()
    {
        return $this->belongsToMany(Product::class, 'category_product');
    }

    /** Full ancestor chain as a readable path, e.g. "المشروبات ← عصائر" — gives a flat
     *  dropdown enough context to tell apart similarly-named categories under different
     *  parents, without relying on visual indentation. */
    public function pathLabel(): string
    {
        $parts = [$this->name];
        $parent = $this->parent;
        while ($parent) {
            array_unshift($parts, $parent->name);
            $parent = $parent->parent;
        }
        return implode(' ← ', $parts);
    }

    /**
     * Resolves an import/export cell value to a Category — accepts either a plain
     * name (matched/created at the top level, same as before this existed) or a
     * "Parent ← Child" path copied straight from pathLabel()/a Select option, which
     * disambiguates same-named categories under different parents and is what staff
     * now see on screen everywhere a category picker shows up.
     */
    public static function resolveByNameOrPath(string $input): Category
    {
        $input = trim($input);
        $segments = array_map('trim', explode('←', $input));

        if (count($segments) === 1) {
            return static::firstOrCreate(['name' => $segments[0]]);
        }

        $parentId = null;
        $category = null;
        foreach ($segments as $segment) {
            $category = static::firstOrCreate(['name' => $segment, 'parent_id' => $parentId]);
            $parentId = $category->id;
        }

        return $category;
    }

    /**
     * Depth-first, hierarchy-ordered [id => indented label] list for Select options,
     * so a long flat list of categories reads as the tree it actually is.
     *
     * @param  array<int>  $excludeIds
     * @return array<int, string>
     */
    public static function treeOptions(array $excludeIds = []): array
    {
        $grouped = static::orderBy('sort_order')->orderBy('name')->get()
            ->groupBy(fn (Category $category) => $category->parent_id ?? 0);

        $options = [];
        $walk = function (int $parentKey, int $depth) use (&$walk, &$options, $grouped, $excludeIds): void {
            foreach ($grouped->get($parentKey, collect()) as $category) {
                if (in_array($category->id, $excludeIds, true)) {
                    continue;
                }
                $options[$category->id] = str_repeat('— ', $depth) . $category->name;
                $walk($category->id, $depth + 1);
            }
        };
        $walk(0, 0);

        return $options;
    }
}
