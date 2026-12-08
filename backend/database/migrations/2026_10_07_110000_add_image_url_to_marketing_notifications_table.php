<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('marketing_notifications', function (Blueprint $table) {
            $table->string('image_url')->nullable()->after('route');
        });
    }

    public function down(): void
    {
        Schema::table('marketing_notifications', function (Blueprint $table) {
            $table->dropColumn('image_url');
        });
    }
};
