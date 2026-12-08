<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class ApiKey extends Model
{
    protected $fillable = [
        'label',
        'key',
        'secret_hash',
        'last_used_at',
        'is_active',
    ];

    protected $casts = [
        'last_used_at' => 'datetime',
        'is_active' => 'boolean',
    ];

    protected $hidden = [
        'secret_hash',
    ];

    /** Holds the plain-text secret in memory for the request that generated it — never persisted or re-derivable. */
    public ?string $plainSecret = null;

    protected static function booted(): void
    {
        static::creating(function (ApiKey $apiKey) {
            if (empty($apiKey->key)) {
                $apiKey->key = 'ck_' . Str::random(24);
            }
            if (empty($apiKey->secret_hash)) {
                $plain = 'cs_' . Str::random(32);
                $apiKey->plainSecret = $plain;
                $apiKey->secret_hash = Hash::make($plain);
            }
        });
    }
}
