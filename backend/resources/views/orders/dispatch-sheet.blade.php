<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>ورقة التوصيل</title>
<style>
  * { margin: 0; padding: 0; box-sizing: border-box; }
  body { font-family: 'Segoe UI', Tahoma, Arial, sans-serif; font-size: 13px; color: #1a1a1a; background: #fff; direction: rtl; }
  .page { max-width: 900px; margin: 0 auto; padding: 24px; }
  h1 { font-size: 20px; font-weight: 700; color: #f59e0b; margin-bottom: 4px; }
  p.sub { font-size: 11px; color: #6b7280; margin-bottom: 16px; }
  table { width: 100%; border-collapse: collapse; }
  thead th { background: #f9fafb; padding: 8px 10px; text-align: right; font-size: 11px; font-weight: 700; color: #6b7280; border-bottom: 2px solid #e5e7eb; }
  tbody td { padding: 10px 10px; border-bottom: 1px solid #f3f4f6; font-size: 12px; vertical-align: top; }
  .status-badge { display: inline-block; padding: 3px 10px; border-radius: 20px; font-size: 11px; font-weight: 600; }
  .status-cod { background: #dbeafe; color: #1e40af; }
  .status-paid { background: #dcfce7; color: #166534; }
  @media print { .no-print { display: none !important; } .page { padding: 10px; } }
  .print-btn { position: fixed; bottom: 24px; left: 24px; background: #f59e0b; color: #fff; border: none; padding: 10px 20px; border-radius: 8px; font-size: 14px; cursor: pointer; font-family: inherit; font-weight: 600; box-shadow: 0 4px 12px rgba(0,0,0,.15); }
</style>
</head>
<body>
<div class="page">
  <h1>ورقة التوصيل</h1>
  <p class="sub">مرتبة بالأقرب من الفرع — {{ now()->format('d/m/Y H:i') }} — ترتيب بالمسافة المباشرة، ليس مساراً فعلياً بعد</p>

  <table>
    <thead>
      <tr>
        <th>#</th>
        <th>العميل</th>
        <th>الجوال</th>
        <th>العنوان</th>
        <th>الدفع</th>
        <th>المسافة</th>
      </tr>
    </thead>
    <tbody>
      @forelse($orders as $order)
        <tr>
          <td>{{ $order->order_number }}</td>
          <td>{{ $order->customer_name }}</td>
          <td dir="ltr">{{ $order->customer_phone }}</td>
          <td>
            {{ $order->address }} — {{ $order->city }}
            @if($order->map_url)
              <br><a href="{{ $order->map_url }}" style="color:#f59e0b;text-decoration:none;font-weight:600">📍 الخريطة</a>
            @endif
          </td>
          <td>
            @if($order->payment_method === 'cod')
              <span class="status-badge status-cod">عند الاستلام — {{ number_format($order->total, 2) }} ر.س</span>
            @else
              <span class="status-badge status-paid">مدفوع</span>
            @endif
          </td>
          <td>{{ $order->distance_km !== null ? number_format($order->distance_km, 1) . ' كم' : '—' }}</td>
        </tr>
      @empty
        <tr><td colspan="6" style="text-align:center;color:#9ca3af;padding:24px">لا توجد طلبات جاهزة للتوصيل حالياً</td></tr>
      @endforelse
    </tbody>
  </table>
</div>

<button class="print-btn no-print" onclick="window.print()">🖨 طباعة</button>
</body>
</html>
