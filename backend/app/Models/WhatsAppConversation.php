<?php

namespace App\Models;

use App\Notifications\WhatsAppEscalationNotification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;

class WhatsAppConversation extends Model
{
    // بدونها Eloquent يخمّن "whats_app_conversations" (يفصل WhatsApp لكلمتين
    // عند snake-case)، بينما الهجرة أنشأت الجدول بالاسم الفعلي
    // "whatsapp_conversations".
    protected $table = 'whatsapp_conversations';

    protected $fillable = ['phone', 'status', 'assigned_user_id', 'last_message_at'];

    protected $casts = [
        'last_message_at' => 'datetime',
    ];

    /** أعلى عدد ردود آلية (ذكاء اصطناعي) مسموح بها لنفس المحادثة باليوم —
     * تجاوزه يحوّل تلقائياً لموظف بدل استدعاء OpenAI أكثر، نفس فلسفة حارس
     * التكلفة المطبّق على مساعد الموقع. */
    public const DAILY_AI_REPLY_CAP = 20;

    public function messages()
    {
        return $this->hasMany(WhatsAppMessage::class, 'conversation_id');
    }

    public function todaysAiReplyCount(): int
    {
        return $this->messages()
            ->where('sent_by', 'bot')
            ->where('created_at', '>=', now()->startOfDay())
            ->count();
    }

    public function hasReachedDailyAiCap(): bool
    {
        return $this->todaysAiReplyCount() >= self::DAILY_AI_REPLY_CAP;
    }

    /**
     * ينبّه الموظفين القادرين على التعامل مع محادثات واتساب — نفس نمط
     * Order::notifyStaff() بالضبط: فلترة أسماء الأدوار الموجودة فعلاً قبل
     * User::role() لتجنّب RoleDoesNotExist لو اسم الدور تغيّر/مو موجود
     * بهذي البيئة.
     */
    public function notifyStaff(string $reason): void
    {
        $roleNames = Role::whereIn('name', ['super_admin', 'قسم الطلبات'])->pluck('name')->all();
        if (empty($roleNames)) {
            return;
        }

        $staff = User::role($roleNames)->get();
        if ($staff->isNotEmpty()) {
            Notification::send($staff, new WhatsAppEscalationNotification($this, $reason));
        }
    }
}
