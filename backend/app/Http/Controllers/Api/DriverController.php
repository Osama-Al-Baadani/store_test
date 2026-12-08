<?php

namespace App\Http\Controllers\Api;

use App\Filament\Resources\OrderResource;
use App\Http\Controllers\Api\Concerns\AuthorizesDriver;
use App\Http\Controllers\Controller;
use App\Models\DriverAuthToken;
use App\Models\Order;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

/**
 * الـ API الخاص بتطبيق الموصلين (المرحلة الأولى). نفس حساب الموظف
 * الموجود بلوحة التحكم (بريد/كلمة مرور)، شرط دور "الموصل" — بدون
 * نظام حسابات جديد. تحديث حالة الطلب يعيد استخدام
 * OrderResource::applyStatusChange() الموجودة فعلاً (تحدّث الحالة،
 * تسجّل سجل التغييرات، وترسل إشعار للعميل) بدون أي تعديل عليها.
 */
class DriverController extends Controller
{
    use AuthorizesDriver;

    public function login(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email'    => 'required|email',
            'password' => 'required|string',
        ]);
        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first()], 422);
        }

        $user = User::where('email', $request->email)->first();

        if (! $user || ! Hash::check($request->password, $user->password)) {
            return response()->json(['message' => 'بيانات الدخول غير صحيحة'], 401);
        }
        if (! $user->hasRole('الموصل')) {
            return response()->json(['message' => 'هذا الحساب ليس حساب موصّل'], 403);
        }

        return response()->json([
            'token' => DriverAuthToken::issue($user->id),
            'name'  => $user->name,
        ]);
    }

    /** الطلبات المسندة لهذا المندوب ولسى ما وصلت/ما فشلت. */
    public function myOrders(Request $request)
    {
        $driver = $this->currentDriver($request);

        $orders = Order::where('driver_user_id', $driver->id)
            ->whereIn('delivery_status', ['ready_for_dispatch', 'shipped'])
            ->orderBy('delivery_status') // ready_for_dispatch قبل shipped بالترتيب الأبجدي — كافٍ هذي المرحلة
            ->get();

        return response()->json([
            'orders' => $orders->map(fn (Order $o) => $this->transform($o))->values(),
        ]);
    }

    /**
     * تحديث حالة التوصيل: shipped (استلمت الطلب)، delivered (تم التسليم،
     * مع صورة إثبات + مبلغ COD المحصّل إن وجد)، delivery_failed (فشل
     * التسليم + السبب). لا يسمح لمندوب يعدّل طلب مو مسند له.
     */
    public function updateStatus(Request $request, Order $order)
    {
        $driver = $this->currentDriver($request);

        if ($order->driver_user_id !== $driver->id) {
            return response()->json(['message' => 'هذا الطلب غير مسند لك'], 403);
        }

        $validator = Validator::make($request->all(), [
            'status'              => 'required|in:shipped,delivered,delivery_failed',
            'photo'               => 'nullable|image|max:8192',
            'cod_collected_amount' => 'nullable|numeric|min:0',
            'failed_reason'       => 'required_if:status,delivery_failed|nullable|string|max:255',
            'driver_notes'        => 'nullable|string|max:1000',
        ]);
        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first()], 422);
        }

        $updates = [];
        if ($request->hasFile('photo')) {
            $path = $request->file('photo')->store('delivery-photos', 'public');
            $updates['delivery_photo_path'] = $path;
        }
        if ($request->filled('cod_collected_amount')) {
            $updates['cod_collected_amount'] = $request->cod_collected_amount;
        }
        if ($request->status === 'delivery_failed') {
            $updates['delivery_failed_reason'] = $request->failed_reason;
        }
        if ($request->filled('driver_notes')) {
            // تراكمية، مو استبدال — الملاحظة اللي يسجّلها المندوب عند
            // الاستلام ما تصير تنمسح لما يسجّل ملاحظة ثانية عند التسليم.
            $existing = $order->driver_notes;
            $updates['driver_notes'] = $existing ? $existing."\n".$request->driver_notes : $request->driver_notes;
        }
        if ($updates) {
            $order->update($updates);
        }

        OrderResource::applyStatusChange($order, $request->status);

        return response()->json(['message' => 'تم تحديث حالة الطلب', 'order' => $this->transform($order->fresh())]);
    }

    /** صورة الطلب قبل الخروج من الفرع — إثبات أنه خرج كامل وسليم. */
    public function uploadPickupPhoto(Request $request, Order $order)
    {
        $driver = $this->currentDriver($request);

        if ($order->driver_user_id !== $driver->id) {
            return response()->json(['message' => 'هذا الطلب غير مسند لك'], 403);
        }

        $validator = Validator::make($request->all(), ['photo' => 'required|image|max:8192']);
        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first()], 422);
        }

        $path = $request->file('photo')->store('pickup-photos', 'public');
        $order->update(['pickup_photo_path' => $path]);

        return response()->json(['message' => 'تم حفظ الصورة', 'path' => Storage::disk('public')->url($path)]);
    }

    /**
     * تقرير المندوب الشخصي — طلباته المكتملة (تم التسليم/فشل) مع وقت
     * الاستلام والإنهاء والمدة، من OrderStatusLog الموجود فعلاً (نفس
     * بيانات "تقارير التوصيل" بلوحة التحكم، بس مفلترة لهذا المندوب فقط).
     */
    public function history(Request $request)
    {
        $driver = $this->currentDriver($request);

        $orders = Order::where('driver_user_id', $driver->id)
            ->whereIn('delivery_status', ['delivered', 'delivery_failed'])
            ->with('statusLogs')
            ->latest('id')
            ->limit(100)
            ->get()
            ->map(function (Order $order) {
                $logs = $order->statusLogs->sortBy('created_at');
                $shippedAt = $logs->firstWhere('to_status', 'shipped')?->created_at;
                $finishedLog = $logs->last(fn ($log) => in_array($log->to_status, ['delivered', 'delivery_failed'], true));
                $finishedAt = $finishedLog?->created_at;

                // نفس حمولة transform() الكاملة (عنوان، هاتف، عدد المنتجات،
                // تعليمات/ملاحظات، طريقة الدفع...) + حقول التوقيت الخاصة
                // بالتقرير — المندوب يبغى يراجع تفاصيل الطلب كاملة من تقريره
                // مو بس رقمه وحالته.
                return array_merge($this->transform($order), [
                    'status'           => $order->delivery_status,
                    'status_label'     => Order::deliveryStatusOptions()[$order->delivery_status] ?? $order->delivery_status,
                    'shipped_at'       => $shippedAt?->toIso8601String(),
                    'finished_at'      => $finishedAt?->toIso8601String(),
                    'duration_minutes' => ($shippedAt && $finishedAt) ? (int) round($shippedAt->diffInMinutes($finishedAt)) : null,
                ]);
            });

        return response()->json(['history' => $orders->values()]);
    }

    public function registerFcmToken(Request $request)
    {
        $driver = $this->currentDriver($request);

        $validator = Validator::make($request->all(), ['fcm_token' => 'required|string']);
        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first()], 422);
        }

        DB::table('driver_fcm_tokens')->updateOrInsert(
            ['user_id' => $driver->id],
            ['fcm_token' => $request->fcm_token, 'updated_at' => now(), 'created_at' => now()],
        );

        return response()->json(['message' => 'تم']);
    }

    private function transform(Order $order): array
    {
        // إحداثيات خام بجانب map_url الجاهز — التطبيق يحتاجها لترتيب
        // الطلبات بالأقرب فالأقرب من موقع المندوب (خط مستقيم)، ما يصير
        // يستخرجها بنفسه من رابط خرائط جوجل نصياً.
        $lat = null;
        $lng = null;
        if (!empty($order->gps_coordinates) && str_contains($order->gps_coordinates, ',')) {
            [$latStr, $lngStr] = array_map('trim', explode(',', $order->gps_coordinates, 2));
            if (is_numeric($latStr) && is_numeric($lngStr)) {
                $lat = (float) $latStr;
                $lng = (float) $lngStr;
            }
        }

        return [
            'id'               => $order->id,
            'order_number'     => $order->order_number,
            'delivery_status'  => $order->delivery_status,
            'customer_name'    => $order->customer_name,
            'customer_phone'   => $order->customer_phone,
            'address'          => $order->address,
            'city'             => $order->city,
            'map_url'          => $order->map_url,
            'lat'              => $lat,
            'lng'              => $lng,
            'notes'            => $order->notes,
            'driver_instructions' => $order->driver_instructions,
            'driver_notes'     => $order->driver_notes,
            'payment_method'   => $order->payment_method,
            'subtotal'         => (float) $order->subtotal,
            'delivery_fee'     => (float) $order->delivery_fee,
            'discount'         => (float) $order->discount,
            'total'            => (float) $order->total,
            'cod_fee'          => (float) $order->cod_fee,
            'items_count'      => count($order->items ?? []),
            // effective_items (not the raw items column) — resolves any
            // approved substitution/refund/missing-item fulfillment outcome,
            // so the PDF the driver checks against the physical package
            // shows what's actually being delivered, not what was originally
            // ordered before fulfillment touched it.
            'items'            => $order->effective_items,
            'pickup_photo_url'   => $order->pickup_photo_path ? Storage::disk('public')->url($order->pickup_photo_path) : null,
            'delivery_photo_url' => $order->delivery_photo_path ? Storage::disk('public')->url($order->delivery_photo_path) : null,
        ];
    }
}
