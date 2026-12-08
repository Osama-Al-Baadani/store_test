<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_qty_limits', function (Blueprint $table) {
            $table->unsignedBigInteger('woo_product_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('product_qty_limits', function (Blueprint $table) {
            $table->unsignedBigInteger('woo_product_id')->nullable(false)->change();
        });
    }
};
