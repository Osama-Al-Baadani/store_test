<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            // Only set for customers copied over from the old WooCommerce
            // store — lets the import command re-run safely without
            // creating duplicates. New signups never get one.
            $table->unsignedBigInteger('woo_customer_id')->nullable()->unique()->after('id');
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn('woo_customer_id');
        });
    }
};
