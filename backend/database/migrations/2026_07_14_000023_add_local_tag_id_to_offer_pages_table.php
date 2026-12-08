<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offer_pages', function (Blueprint $table) {
            $table->foreignId('local_tag_id')->nullable()->after('id')->constrained('tags')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('offer_pages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('local_tag_id');
        });
    }
};
