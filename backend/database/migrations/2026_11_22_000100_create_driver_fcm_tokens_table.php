<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * نفس فكرة customer_fcm_tokens — توكن واحد لكل مندوب (يُستبدل عند
     * تسجيل الدخول من جهاز جديد)، يُستخدم لإشعاره لحظياً عند إسناد طلب
     * جديد له من "لوحة التوصيل" بلوحة التحكم.
     */
    public function up(): void
    {
        Schema::create('driver_fcm_tokens', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained('users')->cascadeOnDelete();
            $table->string('fcm_token');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('driver_fcm_tokens');
    }
};
