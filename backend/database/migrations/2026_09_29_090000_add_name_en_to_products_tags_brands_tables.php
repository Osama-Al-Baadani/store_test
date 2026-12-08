<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Extends the same optional-English-name pattern already used for
// categories to products, tags, and brands — nullable, API falls back to
// the Arabic name wherever it's empty, so nothing breaks for records not
// yet translated.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->string('name_en')->nullable()->after('name');
        });
        Schema::table('tags', function (Blueprint $table) {
            $table->string('name_en')->nullable()->after('name');
        });
        Schema::table('brands', function (Blueprint $table) {
            $table->string('name_en')->nullable()->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('name_en');
        });
        Schema::table('tags', function (Blueprint $table) {
            $table->dropColumn('name_en');
        });
        Schema::table('brands', function (Blueprint $table) {
            $table->dropColumn('name_en');
        });
    }
};
