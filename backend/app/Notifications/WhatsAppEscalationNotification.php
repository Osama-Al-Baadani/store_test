<?php

namespace App\Notifications;

use App\Models\WhatsAppConversation;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

class WhatsAppEscalationNotification extends Notification
{
    public function __construct(
        private readonly WhatsAppConversation $conversation,
        private readonly string $reason,
    ) {
    }

    public function via(object $notifiable): array
    {
        return [WebPushChannel::class];
    }

    public function toWebPush(object $notifiable, $notification): WebPushMessage
    {
        return (new WebPushMessage())
            ->title('محادثة واتساب تحتاج موظف')
            ->icon('/pwa/icon-192.png')
            ->body($this->conversation->phone . ' — ' . $this->reason)
            ->data(['url' => '/admin/whatsapp-support-board'])
            ->options(['TTL' => 3600]);
    }
}
