<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\AuthorizesCustomer;
use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Referral;
use Illuminate\Http\Request;

class ReferralController extends Controller
{
    use AuthorizesCustomer;

    // POST /api/referral/redeem — a new customer enters a friend's code.
    // The customer's own referral_code is already in their profile (toApiArray),
    // so there's no separate "get my code" endpoint needed.
    public function redeem(Request $request)
    {
        $data = $request->validate([
            'phone' => 'required|string|max:20',
            'code'  => 'required|string|max:10',
        ]);

        // Without a login, anyone could "redeem" a referrer's code for any
        // phone number — made-up ones included — and each call credits the
        // referrer's wallet once rewards are switched on. Only the phone's
        // own (OTP-verified) owner can redeem for it now…
        $this->authorizeCustomerPhone($request, $data['phone']);

        // …and only as a genuinely new customer: an existing customer with
        // order history isn't a referral, and redeeming would otherwise
        // hand them (and the referrer) a reward for nothing.
        $local = static::normalizePhoneForAuth($data['phone']);
        $hasOrders = Order::whereIn('status', ['paid', 'shipped', 'delivered', 'confirmed', 'cod'])
            ->where('customer_phone', 'like', "%$local")
            ->exists();
        if ($hasOrders) {
            return response()->json(['message' => 'كود الدعوة للعملاء الجدد فقط'], 422);
        }

        $code = strtoupper(trim($data['code']));
        $referrer = Customer::where('referral_code', $code)->first();
        if (!$referrer) {
            return response()->json(['message' => 'كود الدعوة غير صحيح'], 422);
        }

        if (static::normalizePhoneForAuth($referrer->phone) === $local) {
            return response()->json(['message' => 'لا يمكنك استخدام كود الدعوة الخاص بك'], 422);
        }

        if (Referral::where('referred_phone', $data['phone'])->exists()) {
            return response()->json(['message' => 'سبق استخدام كود دعوة لهذا الرقم'], 422);
        }

        $settings = AppSetting::current();
        // Snapshotted now, not read again later — so a reward amount
        // changed afterward never retroactively changes what an already-
        // recorded referral is worth.
        $referrerReward = (float) ($settings->referral_reward_referrer ?? 0);
        $referredReward = (float) ($settings->referral_reward_referred ?? 0);

        $referral = Referral::create([
            'referrer_customer_id' => $referrer->id,
            'referred_phone'       => $data['phone'],
            'code_used'            => $code,
            'referrer_reward'      => $referrerReward,
            'referred_reward'      => $referredReward,
        ]);

        if ($referrerReward > 0) {
            $referrer->increment('wallet_balance', $referrerReward);
        }
        if ($referredReward > 0) {
            Customer::where('phone', $data['phone'])->increment('wallet_balance', $referredReward);
        }

        return response()->json([
            'ok' => true,
            'referrer_reward' => $referrerReward,
            'referred_reward' => $referredReward,
        ]);
    }
}
