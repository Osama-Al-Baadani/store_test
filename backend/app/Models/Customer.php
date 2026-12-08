<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Customer extends Model
{
    protected $fillable = [
        'first_name',
        'last_name',
        'phone',
        'email',
        'wallet_balance',
        'has_previous_orders',
        'woo_customer_id',
        'referral_code',
    ];

    protected static function booted(): void
    {
        static::creating(function (Customer $customer) {
            if (empty($customer->referral_code)) {
                $customer->referral_code = static::generateUniqueReferralCode();
            }
        });
    }

    /** 6 uppercase alphanumeric chars, excluding visually-ambiguous ones (0/O, 1/I/L). */
    public static function generateUniqueReferralCode(): string
    {
        $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
        do {
            $code = collect(range(1, 6))->map(fn () => $alphabet[random_int(0, strlen($alphabet) - 1)])->join('');
        } while (static::where('referral_code', $code)->exists());
        return $code;
    }

    public function referralsMade()
    {
        return $this->hasMany(Referral::class, 'referrer_customer_id');
    }

    protected $casts = [
        'wallet_balance'       => 'float',
        'has_previous_orders'  => 'boolean',
    ];

    public function addresses()
    {
        return $this->hasMany(CustomerAddress::class, 'phone', 'phone');
    }

    /**
     * Orders placed through the native (app/web) checkout flow. Scoped to
     * `source` not null because orders.woo_customer_id is overloaded — on
     * older WooCommerce-tracked orders it's a WooCommerce customer id in a
     * completely different id space, not this table's id.
     */
    public function orders()
    {
        return $this->hasMany(Order::class, 'woo_customer_id')->whereNotNull('source');
    }

    /**
     * Shaped to match what the Flutter app already expects from the old
     * WooCommerce customer object (id, first_name, billing.phone, etc.) so
     * the client-side parsing code needs no changes beyond dropping the
     * WooCommerce-only fields it never actually used.
     */
    public function toApiArray(): array
    {
        return [
            'id'                   => $this->id,
            'first_name'           => $this->first_name,
            'last_name'            => $this->last_name ?? '',
            'email'                => $this->email,
            'billing'              => ['phone' => $this->phone, 'email' => $this->email],
            'balance'               => $this->wallet_balance,
            'has_previous_orders'  => $this->has_previous_orders,
            'referral_code'        => $this->referral_code,
        ];
    }
}
