<?php

namespace App\Jobs;

use App\Models\Customer;
use App\Models\MarketingNotification;
use App\Models\Order;
use App\Services\FcmService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

/**
 * Sends one marketing notification to every token matching its audience.
 * Queued (not run inline from the admin request) because a broadcast to a
 * real customer base can mean thousands of individual FCM calls —
 * ecostore-queue (pm2) already runs the worker this needs.
 */
class SendMarketingNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout = 600;

    public function __construct(private readonly int $notificationId)
    {
    }

    public function handle(FcmService $fcm): void
    {
        $notification = MarketingNotification::find($this->notificationId);
        if (!$notification) return;

        $notification->update(['status' => 'sending']);

        $phones = $notification->audience === 'has_ordered'
            ? Order::whereIn('status', ['paid', 'shipped', 'delivered', 'confirmed', 'cod'])
                ->distinct()->pluck('customer_phone')
            : Customer::pluck('phone');

        $tokens = DB::table('customer_fcm_tokens')
            ->whereIn('phone', $phones)
            ->pluck('fcm_token')
            ->unique()
            ->values()
            ->all();

        if (empty($tokens)) {
            $notification->update([
                'status' => 'sent',
                'recipients_count' => 0,
                'failed_count' => 0,
                'sent_at' => now(),
            ]);
            return;
        }

        [$sent, $failed] = $fcm->sendToDevices(
            $tokens,
            $notification->title,
            $notification->body,
            [
                'type' => 'marketing',
                'route' => $notification->route ?? '/',
            ],
            $notification->image_url,
        );

        $notification->update([
            'status' => 'sent',
            'recipients_count' => $sent,
            'failed_count' => $failed,
            'sent_at' => now(),
        ]);
    }
}
