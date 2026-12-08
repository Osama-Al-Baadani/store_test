<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Standard Laravel notifications table (the normal `notifications:table`
// stub) — was never created on this server, so anything using the database
// notification channel silently failed. Filament's own export/import
// "your file is ready" notification is exactly that: the export job itself
// completed fine (checked exports.processed_rows — matched total_rows), but
// the job then crashed trying to write its completion notification, which
// is why it never showed up as done in the panel.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
