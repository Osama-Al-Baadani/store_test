<?php

namespace App\Http\Controllers\Api\Concerns;

use App\Models\CustomerAuthToken;
use Illuminate\Http\Request;

/**
 * Every wallet/profile/address/order-history endpoint used to trust
 * whatever customer_id or phone the caller put in the URL/body, with
 * nothing to verify they actually own it — any id could be substituted
 * to read or mutate another customer's data. These helpers resolve the
 * bearer token issued at OTP verification and require it to match.
 */
trait AuthorizesCustomer
{
    protected function authorizeCustomer(Request $request, int $expectedCustomerId): void
    {
        $resolvedId = CustomerAuthToken::resolve($request->bearerToken());

        if ($resolvedId === null) {
            abort(response()->json(['message' => 'يجب تسجيل الدخول'], 401));
        }
        if ($resolvedId !== $expectedCustomerId) {
            abort(response()->json(['message' => 'غير مصرح لك بهذا الإجراء'], 403));
        }
    }

    /** Same idea, keyed by phone — used for the addresses table (no customer_id column). */
    protected function authorizeCustomerPhone(Request $request, ?string $phone): void
    {
        $token = $request->bearerToken();
        $row = $token ? CustomerAuthToken::where('token', $token)->first() : null;

        if (!$row) {
            abort(response()->json(['message' => 'يجب تسجيل الدخول'], 401));
        }
        $row->update(['last_used_at' => now()]);

        $normalizedPhone = static::normalizePhoneForAuth($phone);
        if ($normalizedPhone === '' || static::normalizePhoneForAuth($row->phone) !== $normalizedPhone) {
            abort(response()->json(['message' => 'غير مصرح لك بهذا الإجراء'], 403));
        }
    }

    /**
     * Read/cancel access to one order: either the order's own access_key
     * (handed only to whoever created it — sent as the X-Order-Key header
     * or ?key=), or the bearer token of the customer whose phone is on
     * the order. There used to be a "lenient" mode here that let any
     * request with no token at all straight through, for app builds older
     * than the token rollout — but no released build ever talked to this
     * backend, and it left every order/customer readable by anyone who
     * incremented an id in the URL. That fallback is gone.
     */
    protected function authorizeOrderAccess(Request $request, \App\Models\Order $order): void
    {
        $key = (string) ($request->header('X-Order-Key') ?? $request->query('key', ''));
        if ($key !== '' && $order->access_key && hash_equals($order->access_key, $key)) {
            return;
        }
        $this->authorizeCustomerPhone($request, $order->customer_phone);
    }

    /**
     * Digits only, without the country/trunk prefix — "0551234567",
     * "+966551234567" and "966 55 123 4567" are the same customer. Now that
     * a mismatch is a hard 403 instead of a lenient pass, a formatting
     * difference between the order/address row and the OTP phone must not
     * read as "someone else's number".
     */
    protected static function normalizePhoneForAuth(?string $phone): string
    {
        $digits = preg_replace('/\D/', '', (string) $phone);
        return preg_replace('/^(00966|966|0)/', '', $digits);
    }

    /** Phone of the customer the bearer token belongs to, or null — never aborts. */
    protected function verifiedPhone(Request $request): ?string
    {
        $token = $request->bearerToken();
        if (!$token) return null;
        return CustomerAuthToken::where('token', $token)->value('phone');
    }

    /**
     * Resolves a customer_id ONLY when the caller's own token proves it —
     * used wherever an unverified claim must never grant money (wallet
     * discount, account linkage). No token, no match, no proof → null,
     * and the caller proceeds as a guest instead of being blocked, so
     * checkout itself never fails over this.
     */
    protected function verifiedCustomerId(Request $request, $claimedCustomerId): ?int
    {
        if (!$claimedCustomerId) return null;
        $resolvedId = CustomerAuthToken::resolve($request->bearerToken());
        return ($resolvedId !== null && $resolvedId === (int) $claimedCustomerId) ? $resolvedId : null;
    }
}
