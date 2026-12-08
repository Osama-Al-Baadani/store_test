<?php

namespace App\Filament\Pages;

use App\Models\WhatsAppConversation;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Collection;

class WhatsAppSupportBoard extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chat-bubble-left-right';
    protected static \UnitEnum|string|null $navigationGroup = 'المبيعات';
    protected static ?string $navigationLabel = 'محادثات واتساب';
    protected static ?string $title = 'محادثات واتساب';
    protected static ?int $navigationSort = 6;
    protected string $view = 'filament.pages.whatsapp-support-board';

    public ?int $openConversationId = null;
    public string $replyBody = '';
    /** escalated = محوَّلة لموظف، active = لسع يرد عليها البوت. */
    public string $activeTab = 'escalated';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('View:WhatsAppSupportBoard') ?? false;
    }

    /** بحسب التبويب الحالي: محوَّلة (غير مسندة أو مسندة للموظف الحالي)، أو
     * نشطة لسع يرد عليها البوت (للمراقبة/التدخل اليدوي المبكر فقط). */
    public function getConversations(): Collection
    {
        if ($this->activeTab === 'active') {
            return WhatsAppConversation::where('status', 'bot')
                ->orderByDesc('last_message_at')
                ->get();
        }

        return WhatsAppConversation::where('status', 'escalated')
            ->where(fn ($q) => $q->whereNull('assigned_user_id')->orWhere('assigned_user_id', auth()->id()))
            ->orderByDesc('last_message_at')
            ->get();
    }

    /** يفتح/يطوي سجل الرسائل للمعاينة فقط — بدون تدخّل ولا تغيير حالة
     * (يُستخدم بتبويب "نشطة" للمراقبة قبل أي تدخّل). */
    public function toggleView(int $conversationId): void
    {
        $this->openConversationId = $this->openConversationId === $conversationId ? null : $conversationId;
    }

    /** يسند الموظف ويأخذ المحادثة من البوت — يصلح للمحادثة المحوَّلة فعلاً
     * (استلام عادي) وللمحادثة لسع نشطة مع البوت (تدخّل يدوي مبكر، يوقف ردود
     * البوت الآلية فوراً لأن handleInboundMessage يتجاهل أي محادثة escalated). */
    public function claim(int $conversationId): void
    {
        $conversation = WhatsAppConversation::whereIn('status', ['bot', 'escalated'])
            ->where('id', $conversationId)
            ->first();

        if (! $conversation) {
            Notification::make()->title('هذي المحادثة غير متاحة حالياً')->warning()->send();
            return;
        }

        if ($conversation->status === 'escalated' && $conversation->assigned_user_id && $conversation->assigned_user_id !== auth()->id()) {
            Notification::make()->title('هذي المحادثة مُسندة لموظف آخر')->warning()->send();
            return;
        }

        $conversation->update(['status' => 'escalated', 'assigned_user_id' => auth()->id()]);
        $this->activeTab = 'escalated';
        $this->openConversationId = $conversation->id;
    }

    public function reply(int $conversationId): void
    {
        $conversation = WhatsAppConversation::find($conversationId);
        $body = trim($this->replyBody);

        if (! $conversation || $body === '') {
            return;
        }

        app(\App\Services\WhatsAppService::class)->sendText($conversation->phone, $body);

        $conversation->messages()->create([
            'direction' => 'out',
            'sent_by' => 'staff',
            'body' => $body,
            'created_at' => now(),
        ]);
        $conversation->update(['last_message_at' => now()]);

        $this->replyBody = '';
    }

    public function resolve(int $conversationId): void
    {
        WhatsAppConversation::where('id', $conversationId)->update(['status' => 'closed', 'assigned_user_id' => null]);
        $this->openConversationId = null;
        Notification::make()->title('تم إغلاق المحادثة')->success()->send();
    }
}
