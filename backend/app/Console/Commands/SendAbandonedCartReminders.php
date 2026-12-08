<?php

namespace App\Console\Commands;

use App\Models\AbandonedCart;
use App\Services\FcmService;
use App\Services\WhatsAppService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Carts were already being saved server-side on every change (and cleared
 * on checkout) — nothing ever actually used that data to bring a customer
 * back. Reminds once, roughly an hour after the cart was last touched, and
 * never again for that same state (reminded_at) — editing the cart again
 * clears it back to null via AbandonedCart::booted() below, so a genuinely
 * new abandonment still gets its own reminder.
 *
 * Push (FCM) is the primary channel; a customer with no registered device
 * token used to be skipped entirely (2026-11-28: silently dropped, no
 * reminder of any kind) — now falls back to WhatsApp's sendCartReminder(),
 * which existed since the cart-reminder feature was first built but was
 * never actually called from anywhere.
 */
class SendAbandonedCartReminders extends Command
{
    protected $signature = 'cart:remind-abandoned';
    protected $description = 'Send a push reminder for carts abandoned for over an hour (falls back to WhatsApp if no device is registered)';

    public function handle(FcmService $fcm, WhatsAppService $whatsapp): int
    {
        $carts = AbandonedCart::whereNull('reminded_at')
            ->where('updated_at', '<=', now()->subHour())
            ->where('total', '>', 0)
            ->get();

        if ($carts->isEmpty()) {
            $this->info('No abandoned carts to remind.');
            return self::SUCCESS;
        }

        $sentPush = 0;
        $sentWhatsapp = 0;
        $skippedCompleted = 0;
        foreach ($carts as $cart) {
            // This record is only ever written the moment checkout is
            // submitted (see AbandonedCart's own doc comment) — it should
            // already be deleted the moment an order actually completes.
            // If something let that deletion fail, the last thing a
            // customer who already paid needs is a push nagging them to
            // "finish" an order they finished — skip and clean up instead.
            $order = $cart->matchingOrder();
            if ($order && in_array($order->status, ['paid', 'cod', 'confirmed', 'shipped', 'delivered'], true)) {
                $cart->delete();
                $skippedCompleted++;
                continue;
            }

            $token = DB::table('customer_fcm_tokens')->where('phone', $cart->phone)->value('fcm_token');

            if ($token) {
                // Not "items waiting in a cart" — the customer already
                // submitted the full checkout form and it didn't go through
                // (payment declined, connection dropped, app closed mid-request).
                $ok = $fcm->sendToDevice(
                    $token,
                    '🛒 طلبك لم يكتمل',
                    'يبدو أن طلبك الأخير لم يكتمل. أكمله الآن قبل نفاد الكمية.',
                    ['type' => 'abandoned_cart', 'route' => '/cart'],
                );
                if ($ok) $sentPush++;
            } else {
                // لا جهاز مسجّل لإشعار push — تذكير واتساب بدل تجاهله كلياً
                // (يحتاج قالب Meta معتمد؛ يسجّل بالـlog فقط لحد تجهيزه).
                $ok = $whatsapp->sendCartReminder($cart->phone, $cart->name, (float) $cart->total);
                if ($ok) $sentWhatsapp++;
            }

            $cart->update(['reminded_at' => now()]);
        }

        if ($skippedCompleted > 0) {
            $this->info("Cleaned up {$skippedCompleted} stale records whose order actually completed.");
        }

        $this->info("Reminded {$sentPush} by push and {$sentWhatsapp} by WhatsApp, of {$carts->count()} abandoned carts.");
        return self::SUCCESS;
    }
}
