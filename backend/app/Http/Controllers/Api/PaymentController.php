<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Product;
use App\Services\WhatsAppService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PaymentController extends Controller
{
    public function webhook(Request $request)
    {
        $data = $request->all();

        $hmac = $data['hmac'] ?? null;
        $obj  = $data['obj']  ?? null;

        if (!$hmac || !$obj) {
            return response()->json(['message' => 'بيانات غير صحيحة'], 400);
        }

        if (!$this->verifyHmac($obj, $hmac)) {
            Log::warning('PayMob webhook: HMAC غير صحيح', ['ip' => $request->ip()]);
            return response()->json(['message' => 'توقيع غير صحيح'], 401);
        }

        Log::info('PayMob Webhook:', ['transaction_id' => $obj['id'] ?? null]);

        $paymobOrderId   = (string) ($obj['order']['id'] ?? $obj['order'] ?? null);
        $transactionId   = (string) ($obj['id'] ?? null);
        $success         = (bool)   ($obj['success'] ?? false);
        $pending         = (bool)   ($obj['pending'] ?? false);

        if (!$paymobOrderId) {
            return response()->json(['message' => 'بيانات غير مكتملة'], 400);
        }

        $payment = Payment::where('paymob_order_id', $paymobOrderId)->first();
        if (!$payment) {
            return response()->json(['message' => 'العملية غير موجودة'], 404);
        }

        // Idempotency. This used to bail out as soon as *any* transaction
        // had been recorded on the payment — so if the first callback was a
        // declined card (or a 'pending' one) and the customer then paid
        // successfully, the success callback was thrown away and a paid
        // order stayed 'failed'/'pending'. Now: a payment already confirmed
        // paid is final, and the exact same transaction is never applied
        // twice; anything else (a newer attempt) is processed.
        if ($payment->status === 'paid'
            || ($payment->paymob_transaction_id === $transactionId && $payment->status !== 'pending')) {
            return response()->json(['message' => 'تم المعالجة مسبقاً']);
        }

        $status = $success ? 'paid' : ($pending ? 'pending' : 'failed');

        $payment->update([
            'paymob_transaction_id' => $transactionId,
            'status'                => $status,
            'paymob_response'       => $obj,
            'error_message'         => !$success && !$pending
                                        ? ($obj['data']['message'] ?? 'فشل الدفع')
                                        : null,
        ]);

        $order = $payment->order;

        if ($success) {
            // Card orders only "commit" here, not at creation — unlike COD
            // (OrderController::create()), the money is already captured by
            // the time this fires, so a stock shortfall can't reject the
            // order. Decrement what's available and leave a staff-visible
            // note on anything that came up short, rather than silently
            // overselling with no trace. This is a narrower safety net than
            // COD's: two concurrent card checkouts for the last unit can
            // both get charged before either reaches this point, since
            // nothing reserves stock between order creation and payment.
            $shortfalls = DB::transaction(fn () => Product::decrementStockForItems($order->items));
            if ($shortfalls) {
                Log::warning('Paid card order exceeds available stock', [
                    'order_id' => $order->id,
                    'products' => collect($shortfalls)->map(
                        fn ($s) => "{$s['product']->id} (requested {$s['requested']}, had {$s['product']->stock_quantity})"
                    )->all(),
                ]);
                $note = collect($shortfalls)
                    ->map(fn ($s) => "⚠️ نفذ مخزون \"{$s['product']->name}\" وقت الدفع — راجع قبل التحضير")
                    ->implode("\n");
                $order->admin_notes = trim(($order->admin_notes ? $order->admin_notes."\n" : '').$note);
            }

            // Even if the order was already marked failed (an earlier
            // declined attempt, or the app retired it as superseded), real
            // money arrived — it's paid.
            $order->update(['status' => 'paid', 'admin_notes' => $order->admin_notes]);
            // Same "أول طلب" eligibility flag as the COD path in
            // OrderController::create() — a card order only actually
            // qualifies once payment is confirmed here, not at creation.
            Customer::where('phone', $order->customer_phone)
                ->update(['has_previous_orders' => true]);
            // Counted here, not when the PayMob page opened — a declined or
            // abandoned payment shouldn't use up a single-use coupon.
            if ($order->coupon_code) {
                Coupon::where('code', $order->coupon_code)->increment('times_used');
            }
            $order->notifyStaff();
            app(WhatsAppService::class)->sendOrderConfirmation($order->customer_phone, $order->customer_name, $order->order_number);
        } elseif (!$pending && $order->status === 'pending') {
            $order->update(['status' => 'failed']);
        }

        return response()->json(['message' => 'تم']);
    }

    private function verifyHmac(array $obj, string $receivedHmac): bool
    {
        // الحقول التي يستخدمها PayMob لحساب HMAC (بالترتيب الدقيق)
        $fields = [
            'amount_cents', 'created_at', 'currency', 'error_occured',
            'has_parent_transaction', 'id', 'integration_id', 'is_3d_secure',
            'is_auth', 'is_capture', 'is_refunded', 'is_standalone_payment',
            'is_voided', 'order', 'owner', 'pending',
            'source_data.pan', 'source_data.sub_type', 'source_data.type', 'success',
        ];

        $concatenated = '';
        foreach ($fields as $field) {
            if ($field === 'order') {
                $value = is_array($obj['order']) ? ($obj['order']['id'] ?? '') : ($obj['order'] ?? '');
            } elseif (str_contains($field, '.')) {
                [$parent, $child] = explode('.', $field);
                $value = $obj[$parent][$child] ?? '';
            } else {
                $value = $obj[$field] ?? '';
            }

            if (is_bool($value)) {
                $value = $value ? 'true' : 'false';
            }

            $concatenated .= $value;
        }

        $calculated = hash_hmac('sha512', $concatenated, config('services.paymob.hmac_secret'));

        return hash_equals($calculated, $receivedHmac);
    }
}
