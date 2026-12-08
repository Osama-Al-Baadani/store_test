<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // Captured once, at order-creation time, from the placing
            // device itself (PackageInfo.fromPlatform() in the app) —
            // not derived from app_installs, since that's keyed by device
            // and can drift out of sync with what actually placed this
            // specific order. Both null for web orders (source='web').
            $table->string('app_platform', 20)->nullable()->after('source');
            $table->string('app_version', 20)->nullable()->after('app_platform');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['app_platform', 'app_version']);
        });
    }
};
