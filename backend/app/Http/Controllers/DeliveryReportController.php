<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

/**
 * تقرير توصيل قابل للطباعة/الحفظ كـPDF (نفس أسلوب PrintOrderController —
 * HTML + زر window.print()، بدون أي مكتبة PDF جديدة). يحتوي معلومات داخلية
 * حساسة (ملاحظات الموظفين، صور المندوب) بخلاف فاتورة العميل العامة —
 * لازم مصادقة حقيقية، نفس نمط DispatchSheetController (auth_unless
 * يدوياً بالكنترولر، مو middleware('auth') — هذا المشروع ما فيه route
 * اسمه login فـredirect الضيف يطيح 500 بدل التحويل).
 */
class DeliveryReportController extends Controller
{
    public function __invoke(int $id): Response
    {
        abort_unless(auth()->check(), 401);

        $order = Order::with(['driver', 'statusLogs'])->findOrFail($id);
        $timeline = $order->deliveryTimeline();

        $pickupPhotoUrl = $order->pickup_photo_path ? Storage::disk('public')->url($order->pickup_photo_path) : null;
        $deliveryPhotoUrl = $order->delivery_photo_path ? Storage::disk('public')->url($order->delivery_photo_path) : null;

        $html = view('orders.delivery-report', compact('order', 'timeline', 'pickupPhotoUrl', 'deliveryPhotoUrl'))->render();

        return response($html)->header('Content-Type', 'text/html; charset=utf-8');
    }
}
