<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WhatsAppMessage extends Model
{
    // بدونها Eloquent يخمّن "whats_app_messages" (يفصل WhatsApp لكلمتين عند
    // snake-case)، بينما الهجرة أنشأت الجدول بالاسم الفعلي "whatsapp_messages".
    protected $table = 'whatsapp_messages';

    public $timestamps = false;

    protected $fillable = ['conversation_id', 'direction', 'sent_by', 'body', 'wa_message_id', 'created_at'];

    protected $casts = [
        'created_at' => 'datetime',
    ];

    public function conversation()
    {
        return $this->belongsTo(WhatsAppConversation::class, 'conversation_id');
    }
}
