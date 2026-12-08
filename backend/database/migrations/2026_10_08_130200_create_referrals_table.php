<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('referrals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('referrer_customer_id')->constrained('customers')->cascadeOnDelete();
            // Not a FK to customers — redeemed at signup, before the new
            // customer's own row is necessarily settled, and this is the
            // durable record even if that account is later deleted.
            $table->string('referred_phone');
            $table->string('code_used', 10);
            $table->decimal('referrer_reward', 8, 2)->default(0);
            $table->decimal('referred_reward', 8, 2)->default(0);
            $table->timestamps();

            // One redemption per new phone — a code can be used to bring in
            // many different friends, just not the same phone twice.
            $table->unique('referred_phone');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('referrals');
    }
};
