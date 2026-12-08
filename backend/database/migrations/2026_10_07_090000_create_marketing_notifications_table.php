<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketing_notifications', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('body');
            // 'all' every customer with a saved FCM token; 'has_ordered'
            // only customers with at least one real order — narrower reach,
            // useful for anything tied to repeat-purchase behavior.
            $table->string('audience')->default('all');
            // Optional in-app route the notification opens (mirrors the
            // existing order/wallet notification payloads' 'route' field).
            $table->string('route')->nullable();
            $table->string('status')->default('pending'); // pending|sending|sent|failed
            $table->unsignedInteger('recipients_count')->nullable();
            $table->unsignedInteger('failed_count')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketing_notifications');
    }
};
