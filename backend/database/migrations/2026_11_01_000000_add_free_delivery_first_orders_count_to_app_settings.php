<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('app_settings', function (Blueprint $table) {
            // How many of a customer's first real orders get free delivery,
            // regardless of zone/branch-proximity fees. 0 = feature off.
            $table->unsignedInteger('free_delivery_first_orders_count')->default(5);
        });
    }

    public function down(): void
    {
        Schema::table('app_settings', function (Blueprint $table) {
            $table->dropColumn('free_delivery_first_orders_count');
        });
    }
};
