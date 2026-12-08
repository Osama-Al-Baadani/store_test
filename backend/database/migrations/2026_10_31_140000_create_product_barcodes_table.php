<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Additive to products.barcode (the "primary" one) — a product
        // occasionally ships under a second real barcode (repackaging,
        // supplier change) that was never registered. Rather than
        // overwriting the primary barcode and losing it, a picker who hits
        // a mismatch can register the extra one here so it's recognized
        // from then on, without touching the original.
        Schema::create('product_barcodes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->string('barcode')->unique();
            $table->foreignId('added_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_barcodes');
    }
};
