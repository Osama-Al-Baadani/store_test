<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per CONFIRMED substitute for a fulfillment item — a single
     * "missing"/"partial_review" line can now be covered by more than one
     * substitute (e.g. three different brands, each covering part of the
     * shortfall), where before only one substitute could ever be recorded
     * per item. OrderFulfillmentItem's own substitute_* columns stay as the
     * single PENDING proposal awaiting confirmation (unchanged — still
     * drives the WhatsApp approval link); once confirmed, that proposal's
     * data is logged here and the pending columns are cleared so another
     * substitute can be proposed for whatever shortfall remains.
     */
    public function up(): void
    {
        Schema::create('order_fulfillment_substitutes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_fulfillment_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('substitute_product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->string('substitute_name')->nullable();
            $table->string('substitute_barcode')->nullable();
            $table->decimal('substitute_price', 10, 2);
            $table->unsignedInteger('substitute_qty');
            // The exact amount this substitute added/subtracted from the
            // order's total at confirmation time — stored so undoing it
            // later is an exact reversal, not a recomputation that could
            // drift if the product's price changed since.
            $table->decimal('price_diff', 10, 2);
            $table->timestamp('confirmed_at')->nullable();
            $table->string('confirmed_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_fulfillment_substitutes');
    }
};
