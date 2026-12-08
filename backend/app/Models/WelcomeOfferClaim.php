<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One row per phone number that has ever claimed a welcome-offer coupon —
 * the unique constraint on `phone` is what actually prevents repeat
 * claims (enforced at the DB level, not just in application code, so a
 * race between two simultaneous requests can't both succeed).
 */
class WelcomeOfferClaim extends Model
{
    protected $fillable = ['phone', 'coupon_code'];
}
