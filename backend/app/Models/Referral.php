<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Referral extends Model
{
    protected $fillable = [
        'referrer_customer_id',
        'referred_phone',
        'code_used',
        'referrer_reward',
        'referred_reward',
    ];

    protected $casts = [
        'referrer_reward' => 'float',
        'referred_reward' => 'float',
    ];

    public function referrer()
    {
        return $this->belongsTo(Customer::class, 'referrer_customer_id');
    }
}
