<?php

namespace App\Http\Controllers\Api\Concerns;

use App\Models\DriverAuthToken;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * نسخة مطابقة لفكرة AuthorizesCustomer، بس للمندوبين. يتحقق من توكن
 * الدخول المُصدَر بـDriverAuthToken ويرجّع صاحبه (User بدور "الموصل").
 *
 * currentDriver() كمان تنادي Auth::setUser() — عشان OrderResource::
 * applyStatusChange() (تستخدم Auth::id() داخلياً لتسجيل مين غيّر حالة
 * الطلب بسجل OrderStatusLog) تسجّل المندوب الصحيح كمنفّذ، بدون أي
 * حاجة لتعديل تلك الدالة نفسها.
 */
trait AuthorizesDriver
{
    protected function currentDriver(Request $request): User
    {
        $userId = DriverAuthToken::resolve($request->bearerToken());
        if ($userId === null) {
            abort(response()->json(['message' => 'يجب تسجيل الدخول'], 401));
        }

        $user = User::find($userId);
        if (! $user || ! $user->hasRole('الموصل')) {
            abort(response()->json(['message' => 'غير مصرح لك بهذا الإجراء'], 403));
        }

        Auth::setUser($user);
        return $user;
    }
}
