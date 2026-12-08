<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // Per-order secret handed back only to whoever created the order
            // (app/website), so the order-status/confirmation screens can read
            // their own order without a login — and nobody else can read it
            // by guessing the sequential order id. Null on older orders,
            // which then need the owner's bearer token instead.
            $table->string('access_key', 64)->nullable()->after('woo_order_id');
            // Client-generated key, one per checkout attempt — lets a retry
            // after a lost response find the order it already created
            // instead of creating a duplicate.
            $table->string('idempotency_key', 100)->nullable()->index()->after('access_key');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['idempotency_key']);
            $table->dropColumn(['access_key', 'idempotency_key']);
        });
    }
};
