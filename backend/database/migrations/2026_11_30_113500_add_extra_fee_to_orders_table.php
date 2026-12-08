<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // A one-off manual charge QC can add on top of the order (e.g.
            // extra packaging) — separate from delivery_fee/cod_fee since
            // those are system-computed, this one is staff-typed. Additive
            // only to `total`, never `subtotal` (not a product cost).
            // Nullable label, not an enum — whatever the staff typed, same
            // free-text convention as admin_notes elsewhere in this app.
            $table->decimal('extra_fee', 10, 2)->default(0)->after('cod_fee');
            $table->string('extra_fee_label')->nullable()->after('extra_fee');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['extra_fee', 'extra_fee_label']);
        });
    }
};
