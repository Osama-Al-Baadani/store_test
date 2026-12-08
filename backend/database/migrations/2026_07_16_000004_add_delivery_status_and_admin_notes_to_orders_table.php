<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // Staff-controlled delivery progress, shown to the customer app in place of
            // the raw WooCommerce status (see CustomerController::getOrder()).
            $table->string('delivery_status')->nullable()->after('status');
            $table->text('admin_notes')->nullable()->after('notes');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['delivery_status', 'admin_notes']);
        });
    }
};
