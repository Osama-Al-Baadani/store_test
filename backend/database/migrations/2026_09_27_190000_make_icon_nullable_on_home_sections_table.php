<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The admin form's icon field is optional by design (no icon shown when
// empty), but the column was NOT NULL — Laravel's ConvertEmptyStringsToNull
// middleware turns an emptied field into null before saving, so every
// attempt to clear the icon failed the save outright with a 500.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('home_sections', function (Blueprint $table) {
            $table->string('icon', 20)->nullable()->default(null)->change();
        });
    }

    public function down(): void
    {
        Schema::table('home_sections', function (Blueprint $table) {
            $table->string('icon', 20)->default('📦')->change();
        });
    }
};
