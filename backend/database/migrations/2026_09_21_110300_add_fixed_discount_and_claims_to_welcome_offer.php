<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // welcome_offer_type needs a third value (fixed_discount) — SQLite
        // has no ALTER COLUMN for enum-style CHECK constraints, so this
        // recreates the column as a plain string, same approach as
        // production's equivalent migration.
        Schema::table('app_settings', function (Blueprint $table) {
            $table->string('welcome_offer_type_tmp')->default('discount')->after('welcome_offer_type');
        });
        DB::statement('UPDATE app_settings SET welcome_offer_type_tmp = welcome_offer_type');
        Schema::table('app_settings', function (Blueprint $table) {
            $table->dropColumn('welcome_offer_type');
        });
        Schema::table('app_settings', function (Blueprint $table) {
            $table->renameColumn('welcome_offer_type_tmp', 'welcome_offer_type');
        });

        Schema::table('app_settings', function (Blueprint $table) {
            $table->float('welcome_offer_discount_amount')->default(20)->after('welcome_offer_discount_percent');
        });

        Schema::create('welcome_offer_claims', function (Blueprint $table) {
            $table->id();
            $table->string('phone', 20)->unique();
            $table->string('coupon_code');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('welcome_offer_claims');
        Schema::table('app_settings', function (Blueprint $table) {
            $table->dropColumn('welcome_offer_discount_amount');
        });
    }
};
