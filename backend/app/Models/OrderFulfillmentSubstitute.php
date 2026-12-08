<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A single CONFIRMED substitute applied against an OrderFulfillmentItem's
 * shortfall — an item can have several of these (see the migration's
 * docblock for why), each covering its own quantity and carrying the exact
 * price_diff it applied to the order at the time, for exact reversal later.
 */
class OrderFulfillmentSubstitute extends Model
{
    protected $fillable = [
        'order_fulfillment_item_id',
        'substitute_product_id',
        'substitute_name',
        'substitute_barcode',
        'substitute_price',
        'substitute_qty',
        'price_diff',
        'confirmed_at',
        'confirmed_by',
    ];

    protected $casts = [
        'substitute_price' => 'decimal:2',
        'substitute_qty'   => 'integer',
        'price_diff'       => 'decimal:2',
        'confirmed_at'     => 'datetime',
    ];

    public function fulfillmentItem()
    {
        return $this->belongsTo(OrderFulfillmentItem::class, 'order_fulfillment_item_id');
    }

    public function substituteProduct()
    {
        return $this->belongsTo(Product::class, 'substitute_product_id');
    }

    /** A QC-entered substitute that isn't a real catalog product (no id, no image). */
    public function isAdhoc(): bool
    {
        return $this->substitute_product_id === null && filled($this->substitute_name);
    }
}
