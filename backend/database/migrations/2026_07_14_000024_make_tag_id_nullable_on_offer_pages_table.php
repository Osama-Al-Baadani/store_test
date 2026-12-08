<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offer_pages', function (Blueprint $table) {
            $table->unsignedInteger('tag_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('offer_pages', function (Blueprint $table) {
            $table->unsignedInteger('tag_id')->nullable(false)->change();
        });
    }
};
