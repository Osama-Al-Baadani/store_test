<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * نسخة طبق الأصل من CustomerAuthToken، بس مفتاحها user_id (حساب الموظف
 * اللي عليه دور "الموصل") بدل customer_id. توكن بسيط مخصص — مو Sanctum،
 * بنفس أسلوب باقي أنواع المصادقة بهذا المشروع.
 */
class DriverAuthToken extends Model
{
    protected $fillable = ['token', 'user_id', 'last_used_at'];

    protected $casts = [
        'last_used_at' => 'datetime',
    ];

    public static function issue(int $userId): string
    {
        $token = Str::random(64);
        static::create([
            'token'        => $token,
            'user_id'      => $userId,
            'last_used_at' => now(),
        ]);
        return $token;
    }

    /** يرجّع user_id لتوكن صالح، أو null. */
    public static function resolve(?string $token): ?int
    {
        if (!$token) return null;
        $row = static::where('token', $token)->first();
        if (!$row) return null;
        $row->update(['last_used_at' => now()]);
        return (int) $row->user_id;
    }
}
