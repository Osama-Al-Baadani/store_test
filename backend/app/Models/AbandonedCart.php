<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AbandonedCart extends Model
{
    protected $fillable = ['name', 'phone', 'cart_items', 'total', 'reminded_at'];

    protected $casts = [
        'cart_items'  => 'array',
        'total'       => 'float',
        'reminded_at' => 'datetime',
    ];

    /**
     * The app/website save this record the moment checkout is submitted
     * (before the order itself exists), and delete it once an order
     * actually succeeds — so a record still sitting here always means
     * something interrupted checkout after that point. The closest Order
     * for the same phone, created at/after this record's last save, is
     * whatever that submission attempt produced (or didn't).
     */
    public function matchingOrder(): ?Order
    {
        return Order::where('customer_phone', $this->phone)
            ->where('created_at', '>=', $this->updated_at)
            ->orderBy('created_at')
            ->first();
    }

    /** Best-effort reason this cart was abandoned, for the "سبب التوقف" note. */
    public function getAbandonReasonAttribute(): string
    {
        $order = $this->matchingOrder();

        if (!$order) {
            // No order at all — this record is only ever saved right as the
            // customer presses "تأكيد الطلب" (after filling in the whole
            // checkout form), so no order existing after that means the
            // submission itself never reached us: closed the app/tab, lost
            // connection, or the request failed silently.
            return 'ضغط "تأكيد الطلب" لكن الطلب لم يصل لنا (انقطاع اتصال أو إغلاق التطبيق/الصفحة)';
        }

        return match ($order->status) {
            'failed'  => 'حاول الدفع بالبطاقة وفشلت العملية (رقم الطلب #' . $order->id . ')',
            'pending' => 'أنشأ الطلب ولم يكمل الدفع على صفحة البطاقة (رقم الطلب #' . $order->id . ')',
            default   => 'الطلب أُكمل فعلياً (رقم الطلب #' . $order->id . ') — يفترض يُحذف هذا السجل تلقائياً',
        };
    }
}
