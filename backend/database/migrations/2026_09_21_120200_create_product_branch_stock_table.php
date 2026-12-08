<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Per-branch stock — schema only for now, not yet read or written by
     * any controller. Products keep using their own stock_quantity/
     * stock_status columns (a single shared figure) until a second branch
     * actually goes live; at that point the catalog API and checkout start
     * consulting this table per branch instead.
     */
    public function up(): void
    {
        Schema::create('product_branch_stock', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('stock_quantity')->default(0);
            $table->string('stock_status')->default('instock');
            $table->timestamps();
            $table->unique(['product_id', 'branch_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_branch_stock');
    }
};
