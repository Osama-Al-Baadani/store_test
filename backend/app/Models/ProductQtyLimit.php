<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductQtyLimit extends Model
{
    protected $fillable = ['product_id', 'woo_product_id', 'product_name', 'max_qty'];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
