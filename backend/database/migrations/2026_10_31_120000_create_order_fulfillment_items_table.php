<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_fulfillment_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            // Position in orders.items JSON — the real correlation key. Not
            // product_id: nothing in OrderController::create() dedupes two
            // request lines sharing the same product_id into one row.
            $table->unsignedSmallInteger('item_index');
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->unsignedInteger('ordered_qty');
            $table->unsignedInteger('picked_qty')->default(0);
            $table->string('status')->default('pending'); // pending|picked|missing|substituted
            $table->foreignId('substitute_product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->decimal('substitute_price', 10, 2)->nullable();
            $table->string('customer_approval_status')->nullable(); // null|pending|approved|rejected
            $table->string('approval_token', 40)->nullable()->unique();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('picked_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['order_id', 'item_index']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_fulfillment_items');
    }
};
