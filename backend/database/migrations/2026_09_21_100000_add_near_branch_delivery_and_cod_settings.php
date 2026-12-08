<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('app_settings', function (Blueprint $table) {
            // ── التوصيل القريب من الفرع ──────────────────────────────────────
            $table->boolean('free_delivery_near_branch_enabled')->default(false);
            $table->decimal('branch_lat', 10, 6)->default(24.598000);
            $table->decimal('branch_lng', 10, 6)->default(46.639308);
            $table->decimal('free_delivery_radius_km', 5, 2)->default(5);
            $table->decimal('near_branch_delivery_fee', 8, 2)->default(0);
            // null يعني "لا يوجد حد، رسوم التوصيل القريب تُطبّق دائماً"
            $table->decimal('near_branch_free_threshold', 8, 2)->nullable();

            // ── الدفع عند الاستلام ────────────────────────────────────────────
            $table->boolean('cod_enabled')->default(false);
            $table->boolean('cod_fee_enabled')->default(false);
            $table->decimal('cod_fee_amount', 8, 2)->default(0);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->decimal('cod_fee', 8, 2)->default(0)->after('wallet_amount');
        });
    }

    public function down(): void
    {
        Schema::table('app_settings', function (Blueprint $table) {
            $table->dropColumn([
                'free_delivery_near_branch_enabled',
                'branch_lat',
                'branch_lng',
                'free_delivery_radius_km',
                'near_branch_delivery_fee',
                'near_branch_free_threshold',
                'cod_enabled',
                'cod_fee_enabled',
                'cod_fee_amount',
            ]);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('cod_fee');
        });
    }
};
