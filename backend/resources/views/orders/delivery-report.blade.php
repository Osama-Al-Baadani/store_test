<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>تقرير توصيل #{{ $order->order_number }}</title>
<style>
  * { margin: 0; padding: 0; box-sizing: border-box; }
  body { font-family: 'Segoe UI', Tahoma, Arial, sans-serif; font-size: 13px; color: #1a1a1a; background: #fff; direction: rtl; }

  .page { max-width: 800px; margin: 0 auto; padding: 24px; }

  .header { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #0ea5e9; padding-bottom: 16px; margin-bottom: 20px; }
  .logo-area h1 { font-size: 22px; font-weight: 700; color: #0ea5e9; }
  .logo-area p { font-size: 11px; color: #6b7280; margin-top: 2px; }
  .order-meta { text-align: left; }
  .order-meta .order-num { font-size: 18px; font-weight: 700; color: #111; }
  .order-meta .order-date { font-size: 11px; color: #6b7280; margin-top: 4px; }
  .status-badge { display: inline-block; padding: 3px 10px; border-radius: 20px; font-size: 11px; font-weight: 600; margin-top: 6px; }
  .status-success { background: #dcfce7; color: #166534; }
  .status-danger  { background: #fee2e2; color: #991b1b; }
  .status-info    { background: #dbeafe; color: #1e40af; }

  .section { margin-bottom: 18px; }
  .section-title { font-size: 12px; font-weight: 700; color: #6b7280; text-transform: uppercase; letter-spacing: .05em; margin-bottom: 10px; padding-bottom: 4px; border-bottom: 1px solid #e5e7eb; }

  .info-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 8px 20px; }
  .info-item label { font-size: 11px; color: #9ca3af; display: block; }
  .info-item span  { font-size: 13px; color: #111; font-weight: 500; }

  .note-box { background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 8px; padding: 10px 12px; font-size: 12px; white-space: pre-line; margin-top: 4px; }
  .note-box.empty { color: #9ca3af; }

  .photos { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
  .photo-card { border: 1px solid #e5e7eb; border-radius: 8px; overflow: hidden; }
  .photo-card .cap { font-size: 11px; color: #6b7280; padding: 6px 10px; background: #f9fafb; border-top: 1px solid #e5e7eb; }
  .photo-card img { width: 100%; height: 220px; object-fit: cover; display: block; }
  .photo-card.empty { display: flex; align-items: center; justify-content: center; height: 220px; color: #9ca3af; font-size: 12px; }

  table { width: 100%; border-collapse: collapse; }
  thead th { background: #f9fafb; padding: 8px 10px; text-align: right; font-size: 11px; font-weight: 700; color: #6b7280; border-bottom: 2px solid #e5e7eb; }
  tbody td { padding: 8px 10px; border-bottom: 1px solid #f3f4f6; font-size: 12px; }
  tbody tr:last-child td { border-bottom: none; }

  .totals { margin-top: 8px; }
  .totals-row { display: flex; justify-content: space-between; padding: 4px 0; font-size: 12px; }
  .totals-row.grand { font-size: 15px; font-weight: 700; border-top: 2px solid #0ea5e9; padding-top: 8px; margin-top: 4px; }

  .footer { margin-top: 24px; text-align: center; font-size: 11px; color: #9ca3af; border-top: 1px solid #e5e7eb; padding-top: 12px; }

  @media print {
    body { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .no-print { display: none !important; }
    .page { padding: 10px; }
  }

  .print-btn { position: fixed; bottom: 24px; left: 24px; background: #0ea5e9; color: #fff; border: none; padding: 10px 20px; border-radius: 8px; font-size: 14px; cursor: pointer; font-family: inherit; font-weight: 600; box-shadow: 0 4px 12px rgba(0,0,0,.15); }
  .print-btn:hover { background: #0284c7; }
</style>
</head>
<body>
<div class="page">

  <div class="header">
    <div class="logo-area">
      <h1>تقرير توصيل</h1>
      <p>المخازن الاقتصادية — للاستخدام الداخلي فقط</p>
    </div>
    <div class="order-meta">
      <div class="order-num">طلب # {{ $order->order_number }}</div>
      <div class="order-date">{{ $order->created_at?->format('d/m/Y H:i') }}</div>
      @if ($timeline['finished_status'] === 'delivered')
        <span class="status-badge status-success">🎉 تم التسليم</span>
      @elseif ($timeline['finished_status'] === 'delivery_failed')
        <span class="status-badge status-danger">❌ فشل التسليم</span>
      @else
        <span class="status-badge status-info">🚚 قيد التوصيل</span>
      @endif
    </div>
  </div>

  <div class="section">
    <div class="section-title">العميل والعنوان</div>
    <div class="info-grid">
      <div class="info-item"><label>الاسم</label><span>{{ $order->customer_name }}</span></div>
      <div class="info-item"><label>الجوال</label><span dir="ltr">{{ $order->customer_phone }}</span></div>
      <div class="info-item"><label>المدينة</label><span>{{ $order->city }}</span></div>
      <div class="info-item"><label>طريقة الدفع</label><span>{{ $order->payment_method === 'cod' ? '💵 عند الاستلام' : '✅ مدفوع مسبقاً' }}</span></div>
      <div class="info-item" style="grid-column:1/-1"><label>العنوان</label><span>{{ $order->address }}</span></div>
      @if ($order->map_url)
      <div class="info-item" style="grid-column:1/-1">
        <label>الموقع</label>
        <span><a href="{{ $order->map_url }}" style="color:#0ea5e9;text-decoration:none;font-weight:600">📍 عرض على الخريطة</a></span>
      </div>
      @endif
    </div>
  </div>

  <div class="section">
    <div class="section-title">المندوب والتوقيت</div>
    <div class="info-grid">
      <div class="info-item"><label>المندوب</label><span>{{ $order->driver?->name ?? '— لم يُسند بعد —' }}</span></div>
      <div class="info-item"><label>المدة</label>
        <span>
          @if ($timeline['duration_minutes'] !== null)
            {{ intdiv($timeline['duration_minutes'], 60) }} ساعة {{ $timeline['duration_minutes'] % 60 }} دقيقة
          @else
            —
          @endif
        </span>
      </div>
      <div class="info-item"><label>استلم الطلب</label><span>{{ $timeline['shipped_at']?->format('d/m/Y H:i') ?? '—' }}</span></div>
      <div class="info-item"><label>انتهى</label><span>{{ $timeline['finished_at']?->format('d/m/Y H:i') ?? '—' }}</span></div>
      @if ($order->payment_method === 'cod')
      <div class="info-item"><label>المبلغ المحصَّل (COD)</label><span>{{ $order->cod_collected_amount !== null ? number_format($order->cod_collected_amount, 2).' ر.س' : '—' }}</span></div>
      @endif
      @if ($order->delivery_failed_reason)
      <div class="info-item" style="grid-column:1/-1"><label>سبب فشل التسليم</label><span>{{ $order->delivery_failed_reason }}</span></div>
      @endif
    </div>
  </div>

  <div class="section">
    <div class="section-title">الملاحظات</div>
    <div class="info-grid">
      <div class="info-item" style="grid-column:1/-1">
        <label>ملاحظة العميل (عند الطلب)</label>
        <div class="note-box {{ $order->notes ? '' : 'empty' }}">{{ $order->notes ?: 'لا يوجد' }}</div>
      </div>
      <div class="info-item" style="grid-column:1/-1">
        <label>تعليمات للمندوب</label>
        <div class="note-box {{ $order->driver_instructions ? '' : 'empty' }}">{{ $order->driver_instructions ?: 'لا يوجد' }}</div>
      </div>
      <div class="info-item" style="grid-column:1/-1">
        <label>ملاحظة المندوب</label>
        <div class="note-box {{ $order->driver_notes ? '' : 'empty' }}">{{ $order->driver_notes ?: 'لا يوجد' }}</div>
      </div>
      <div class="info-item" style="grid-column:1/-1">
        <label>ملاحظة بخصوص العميل (داخلية)</label>
        <div class="note-box {{ $order->customer_handling_note ? '' : 'empty' }}">{{ $order->customer_handling_note ?: 'لا يوجد' }}</div>
      </div>
    </div>
  </div>

  <div class="section">
    <div class="section-title">صور المندوب</div>
    <div class="photos">
      @if ($pickupPhotoUrl)
        <div class="photo-card">
          <img src="{{ $pickupPhotoUrl }}" alt="صورة الاستلام من الفرع">
          <div class="cap">صورة الاستلام من الفرع</div>
        </div>
      @else
        <div class="photo-card empty">لا توجد صورة استلام</div>
      @endif
      @if ($deliveryPhotoUrl)
        <div class="photo-card">
          <img src="{{ $deliveryPhotoUrl }}" alt="صورة التسليم للعميل">
          <div class="cap">صورة التسليم للعميل</div>
        </div>
      @else
        <div class="photo-card empty">لا توجد صورة تسليم</div>
      @endif
    </div>
  </div>

  <div class="section">
    <div class="section-title">المنتجات</div>
    <table>
      <thead>
        <tr>
          <th>المنتج</th>
          <th style="width:80px">الكمية</th>
          <th style="width:100px">السعر</th>
          <th style="width:110px">الإجمالي</th>
        </tr>
      </thead>
      <tbody>
        @foreach($order->effective_items ?? [] as $item)
        <tr>
          <td>
            {{ $item['name'] ?? '—' }}
            @if(!empty($item['sku']))<br><span style="font-size:11px;color:#9ca3af">SKU: {{ $item['sku'] }}</span>@endif
          </td>
          <td>{{ $item['quantity'] ?? 1 }}</td>
          <td>{{ number_format(($item['price'] ?? 0), 2) }} ر.س</td>
          <td>{{ number_format(($item['price'] ?? 0) * ($item['quantity'] ?? 1), 2) }} ر.س</td>
        </tr>
        @endforeach
      </tbody>
    </table>
    <div class="totals">
      <div class="totals-row"><span>المجموع الفرعي</span><span>{{ number_format($order->subtotal, 2) }} ر.س</span></div>
      <div class="totals-row"><span>رسوم التوصيل</span><span>{{ number_format($order->delivery_fee, 2) }} ر.س</span></div>
      @if($order->discount > 0)
      <div class="totals-row"><span>الخصم</span><span>- {{ number_format($order->discount, 2) }} ر.س</span></div>
      @endif
      <div class="totals-row grand"><span>الإجمالي</span><span>{{ number_format($order->total, 2) }} ر.س</span></div>
    </div>
  </div>

  <div class="footer">
    تقرير داخلي — المخازن الاقتصادية • تم إنشاؤه {{ now()->format('d/m/Y H:i') }}
  </div>
</div>

<button class="print-btn no-print" onclick="window.print()">🖨 طباعة / حفظ PDF</button>
</body>
</html>
