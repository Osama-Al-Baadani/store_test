<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Branch extends Model
{
    protected $fillable = [
        'name', 'city', 'address', 'lat', 'lng',
        'radius_km', 'delivery_fee', 'free_threshold',
        'is_active', 'sort_order',
    ];

    protected $casts = [
        'lat'            => 'float',
        'lng'            => 'float',
        'radius_km'      => 'float',
        'delivery_fee'   => 'float',
        'free_threshold' => 'float',
        'is_active'      => 'boolean',
    ];

    public function stock()
    {
        return $this->hasMany(ProductBranchStock::class);
    }

    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    /** Great-circle distance to a point, in kilometers. */
    public function distanceKmTo(float $lat, float $lng): float
    {
        $earthRadius = 6371;
        $dLat = deg2rad($lat - $this->lat);
        $dLng = deg2rad($lng - $this->lng);
        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($this->lat)) * cos(deg2rad($lat)) * sin($dLng / 2) ** 2;
        return 2 * $earthRadius * asin(sqrt($a));
    }

    /** Nearest active branch to a point — null if none are active. */
    public static function nearestTo(float $lat, float $lng): ?self
    {
        return static::where('is_active', true)->get()
            ->sortBy(fn (self $b) => $b->distanceKmTo($lat, $lng))
            ->first();
    }
}
