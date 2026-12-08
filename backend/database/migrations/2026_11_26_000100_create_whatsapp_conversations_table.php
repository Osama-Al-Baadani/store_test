<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * محادثة واحدة لكل رقم واتساب — هوية العميل هنا هي الرقم نفسه (توثّقه
     * Meta بالويبهوك، غير قابل للتزييف من نص الرسالة)، لا حاجة لـcustomer_id
     * إلزامي لأن FAQ/السياسات ما تحتاج حساب عميل أصلاً.
     */
    public function up(): void
    {
        Schema::create('whatsapp_conversations', function (Blueprint $table) {
            $table->id();
            $table->string('phone')->unique();
            $table->string('status')->default('bot'); // bot | escalated | closed
            $table->foreignId('assigned_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_conversations');
    }
};
