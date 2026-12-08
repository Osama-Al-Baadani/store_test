<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // Snapshotted at order creation (like item prices) — this
            // order's position among the customer's free-first-N-orders
            // perk (e.g. 3), not recomputed later, so it stays correct even
            // if the setting's limit changes afterward. Null when the perk
            // didn't apply to this order (delivery_fee could still be 0 for
            // an unrelated reason — a zone promo, near-branch threshold —
            // which this column intentionally does not claim credit for).
            $table->unsignedTinyInteger('free_delivery_order_number')->nullable()->after('delivery_fee');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('free_delivery_order_number');
        });
    }
};
