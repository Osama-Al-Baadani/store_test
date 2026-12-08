<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('home_departments', function (Blueprint $table) {
            $table->id();
            // Holds either a local Category id or a local Tag id, depending
            // on source_type — 'category' uses the category's own name/image,
            // 'tag' needs its own title/icon/image below since tags have none.
            $table->integer('category_id');
            $table->string('source_type')->default('category');
            $table->string('title')->nullable();
            $table->string('icon')->nullable();
            $table->string('image_path')->nullable();
            $table->string('external_url')->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('visible')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('home_departments');
    }
};
