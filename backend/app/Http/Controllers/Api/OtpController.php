<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerAuthToken;
use App\Models\PhoneOtp;
use App\Services\SmsService;
use Illuminate\Http\Request;

class OtpController extends Controller
{
    private function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D/', '', $phone);
        $digits = preg_replace('/^(00966|966)/', '0', $digits);
        if ($digits !== '' && !str_starts_with($digits, '0')) {
            $digits = '0' . $digits;
        }
        return $digits;
    }

    // POST /api/otp/send
    public function send(Request $request)
    {
        $request->validate(['phone' => 'required|string|max:20']);
        $phone = $this->normalizePhone($request->phone);

        // A malformed number previously sailed straight through to the SMS
        // gateway, which silently rejected it — this endpoint still
        // answered {"ok": true} either way, so the customer saw "sent" and
        // then waited forever for a code that was never actually
        // delivered. Real Saudi mobiles are always exactly 05XXXXXXXX.
        if (!preg_match('/^05\d{8}$/', $phone)) {
            return response()->json(['message' => 'رقم الجوال غير صحيح'], 422);
        }

        // First two requests within any rolling minute go straight through
        // (covers a genuine typo/resend without friction) — the limit only
        // kicks in from the third one, stopping real spam/abuse.
        $recentCount = PhoneOtp::where('phone', $phone)
            ->where('created_at', '>', now()->subSeconds(60))
            ->count();
        if ($recentCount >= 2) {
            return response()->json(['message' => 'يرجى الانتظار قليلاً قبل طلب رمز جديد'], 429);
        }

        $reviewPhone = config('services.app_review.phone');
        $reviewCode  = (string) config('services.app_review.code');
        $isReviewLogin = $reviewPhone
            && preg_match('/^\d{4}$/', $reviewCode)
            && $this->normalizePhone($reviewPhone) === $phone;

        $code = $isReviewLogin ? $reviewCode : (string) random_int(1000, 9999);

        PhoneOtp::create([
            'phone'      => $phone,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'code'       => $code,
            'expires_at' => now()->addMinutes(5),
        ]);

        // English on purpose — an Arabic (Unicode) SMS caps out at 70
        // chars/segment vs 160 for English, so this stays a single, cheaper
        // segment regardless of provider.
        if (! $isReviewLogin) {
            app(SmsService::class)->send(
                $phone,
                "Your storeseco verification code is: $code"
            );
        }

        return response()->json(['ok' => true]);
    }

    // POST /api/otp/verify
    public function verify(Request $request)
    {
        $request->validate([
            'phone' => 'required|string|max:20',
            'code'  => 'required|string|max:10',
        ]);
        $phone = $this->normalizePhone($request->phone);

        $otp = PhoneOtp::where('phone', $phone)
            ->whereNull('consumed_at')
            ->where('expires_at', '>', now())
            ->orderByDesc('id')
            ->first();

        if (!$otp) {
            return response()->json(['message' => 'الرمز منتهي الصلاحية، يرجى طلب رمز جديد'], 422);
        }

        if ($otp->attempts >= 5) {
            return response()->json(['message' => 'محاولات كثيرة جداً، يرجى طلب رمز جديد'], 429);
        }

        if (!hash_equals($otp->code, (string) $request->code)) {
            $otp->increment('attempts');
            return response()->json(['message' => 'رمز التحقق غير صحيح'], 401);
        }

        $otp->update(['consumed_at' => now()]);

        // Local Customer table, not WooCommerce — accounts created through
        // this flow live entirely in this database.
        $existing = Customer::where('phone', $phone)->first();

        if ($existing) {
            $data = $existing->toApiArray();
            $data['auth_token'] = CustomerAuthToken::issue($existing->id, $phone);
            // A customer who quit the flow right after OTP verification
            // (before ever reaching the name step) already has an account
            // here, but an empty name — treat that exactly like a brand
            // new signup so they're sent through the name step again
            // instead of ending up "logged in" with a broken profile.
            $data['is_new'] = empty($existing->first_name);
            return response()->json($data);
        }

        // New customer — create a minimal phone-only account now. Name and
        // address are collected next by the app using the existing
        // update-customer / address endpoints, authenticated with the
        // auth_token returned here.
        $customer = Customer::create([
            'first_name' => '',
            'phone'      => $phone,
            'email'      => "$phone@customers.storeseco.com",
        ])->refresh();

        $data = $customer->toApiArray();
        $data['auth_token'] = CustomerAuthToken::issue($customer->id, $phone);
        $data['is_new']     = true;
        return response()->json($data);
    }
}
