<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductBarcode extends Model
{
    protected $fillable = ['product_id', 'barcode', 'added_by_user_id'];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
