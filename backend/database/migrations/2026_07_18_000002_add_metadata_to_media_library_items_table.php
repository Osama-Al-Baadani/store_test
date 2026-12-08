<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('media_library_items', function (Blueprint $table) {
            $table->string('title')->nullable()->after('filename');
            $table->string('alt_text')->nullable()->after('title');
            $table->text('caption')->nullable()->after('alt_text');
            $table->text('description')->nullable()->after('caption');
            $table->unsignedInteger('width')->nullable()->after('size');
            $table->unsignedInteger('height')->nullable()->after('width');
            $table->foreignId('uploaded_by')->nullable()->after('product_id')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('media_library_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('uploaded_by');
            $table->dropColumn(['title', 'alt_text', 'caption', 'description', 'width', 'height']);
        });
    }
};
