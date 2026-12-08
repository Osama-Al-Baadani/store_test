<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PhoneOtp extends Model
{
    protected $fillable = [
        'phone',
        'ip_address',
        'user_agent',
        'code',
        'attempts',
        'expires_at',
        'consumed_at',
    ];

    protected $casts = [
        'expires_at'  => 'datetime',
        'consumed_at' => 'datetime',
    ];

    /** The customer account tied to this code's phone number, if any exists
     * (phone_otps has no customer_id — accounts are matched by phone, and
     * customers.phone is unique, so this is always at most one row). */
    public function customer()
    {
        return $this->hasOne(Customer::class, 'phone', 'phone');
    }
}
