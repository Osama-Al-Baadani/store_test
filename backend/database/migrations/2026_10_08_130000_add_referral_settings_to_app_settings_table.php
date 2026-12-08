<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('app_settings', function (Blueprint $table) {
            // Master switch — the app only shows the "ادعُ صديق" screen at
            // all when this is on. Off by default: there's no reward policy
            // decided yet, so there's nothing to show a customer.
            $table->boolean('referral_enabled')->default(false);
            // SAR credited to the referrer's wallet once their code is used
            // on a friend's first real order. 0 = tracked but unrewarded —
            // the point of building this now is that turning on a real
            // reward later is just raising this number here, no app update.
            $table->decimal('referral_reward_referrer', 8, 2)->default(0);
            // Same, for the new customer who used someone else's code.
            $table->decimal('referral_reward_referred', 8, 2)->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('app_settings', function (Blueprint $table) {
            $table->dropColumn(['referral_enabled', 'referral_reward_referrer', 'referral_reward_referred']);
        });
    }
};
