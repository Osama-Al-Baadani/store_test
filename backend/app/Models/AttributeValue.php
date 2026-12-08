<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class AttributeValue extends Model
{
    protected $fillable = [
        'attribute_id',
        'value',
        'slug',
        'color_hex',
        'sort_order',
    ];

    protected $casts = [
        'sort_order' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function (AttributeValue $attributeValue) {
            if (empty($attributeValue->slug)) {
                $base = Str::slug($attributeValue->value);
                $slug = $base;
                $i = 1;
                while (static::where('attribute_id', $attributeValue->attribute_id)->where('slug', $slug)->exists()) {
                    $slug = "{$base}-" . (++$i);
                }
                $attributeValue->slug = $slug;
            }
        });
    }

    public function attribute()
    {
        return $this->belongsTo(Attribute::class);
    }
}
