<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * سجل الرسائل الكامل لكل محادثة — ليس فقط لعرض السجل للموظف، بل أيضاً
     * لفك تكرار استدعاءات الويبهوك المتكررة من Meta عبر wa_message_id
     * (unique عند وجوده؛ nullable لرسائل الموظف/البوت الصادرة التي ما
     * ترجع من Meta بمعرّف وارد).
     */
    public function up(): void
    {
        Schema::create('whatsapp_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained('whatsapp_conversations')->cascadeOnDelete();
            $table->string('direction'); // in | out
            $table->string('sent_by'); // customer | bot | staff
            $table->text('body');
            $table->string('wa_message_id')->nullable()->unique();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['conversation_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_messages');
    }
};
