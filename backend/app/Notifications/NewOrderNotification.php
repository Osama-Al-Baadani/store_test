<?php

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

class NewOrderNotification extends Notification
{
    public function __construct(private readonly Order $order)
    {
    }

    public function via(object $notifiable): array
    {
        return [WebPushChannel::class];
    }

    public function toWebPush(object $notifiable, $notification): WebPushMessage
    {
        return (new WebPushMessage())
            ->title('طلب جديد #' . $this->order->id)
            ->icon('/pwa/icon-192.png')
            ->body($this->order->customer_name . ' — ' . number_format((float) $this->order->total, 2) . ' ر.س')
            ->data(['url' => '/admin/orders/' . $this->order->id])
            ->options(['TTL' => 3600]);
    }
}
