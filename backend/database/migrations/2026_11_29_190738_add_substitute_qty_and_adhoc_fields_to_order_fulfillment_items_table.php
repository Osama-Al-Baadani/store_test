<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_fulfillment_items', function (Blueprint $table) {
            // How many units the substitute actually covers — may be less
            // than the shortfall (ordered_qty - picked_qty) when the
            // substitute itself has limited stock; the rest is auto-refunded.
            // Null means "covers the full shortfall" (the original, simpler
            // all-or-nothing substitution this column didn't exist for yet).
            $table->unsignedInteger('substitute_qty')->nullable()->after('substitute_product_id');
            // An ad-hoc substitute QC found in the branch but that isn't a
            // real catalog product — substitute_product_id stays null and
            // these carry the staff-entered name/barcode instead. Order-only,
            // never written to the products table.
            $table->string('substitute_name')->nullable()->after('substitute_price');
            $table->string('substitute_barcode')->nullable()->after('substitute_name');
        });
    }

    public function down(): void
    {
        Schema::table('order_fulfillment_items', function (Blueprint $table) {
            $table->dropColumn(['substitute_qty', 'substitute_name', 'substitute_barcode']);
        });
    }
};
