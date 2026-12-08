<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('first_name');
            $table->string('last_name')->nullable();
            // Accounts are created through phone-OTP verification, so this
            // is the real identity column — always normalized to 05XXXXXXXX
            // before it ever reaches this table.
            $table->string('phone', 20)->unique();
            $table->string('email')->nullable();
            $table->decimal('wallet_balance', 10, 2)->default(0);
            // "أول طلب" promo eligibility — flipped true the moment an
            // order is actually placed, so a customer who registered but
            // never ordered still counts as first-time.
            $table->boolean('has_previous_orders')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
