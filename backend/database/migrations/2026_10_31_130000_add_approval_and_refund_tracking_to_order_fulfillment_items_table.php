<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_fulfillment_items', function (Blueprint $table) {
            // Who actually approved a substitute — the customer via the
            // WhatsApp link, or a staff member standing in for them (the
            // real-world path right now, since the Meta WhatsApp template
            // isn't approved yet so no message actually reaches anyone).
            $table->string('approved_by')->nullable()->after('approved_at'); // customer|staff
            // Set when an item has no viable substitute and its cost is
            // deducted from the order total instead — see
            // QcOrderReview::refundMissingItem().
            $table->decimal('refunded_amount', 10, 2)->nullable()->after('approved_by');
        });
    }

    public function down(): void
    {
        Schema::table('order_fulfillment_items', function (Blueprint $table) {
            $table->dropColumn(['approved_by', 'refunded_amount']);
        });
    }
};
