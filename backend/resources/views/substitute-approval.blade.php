<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>موافقة على بديل منتج</title>
<style>
  * { margin: 0; padding: 0; box-sizing: border-box; }
  body { font-family: 'Segoe UI', Tahoma, Arial, sans-serif; background: #f9fafb; direction: rtl; color: #1a1a1a; }
  .page { max-width: 480px; margin: 0 auto; padding: 24px 16px; }
  .card { background: #fff; border-radius: 16px; padding: 20px; box-shadow: 0 1px 3px rgba(0,0,0,.08); }
  h1 { font-size: 18px; font-weight: 700; margin-bottom: 4px; }
  p.sub { font-size: 13px; color: #6b7280; margin-bottom: 20px; }
  .compare { display: flex; align-items: center; gap: 12px; margin-bottom: 20px; }
  .item { flex: 1; text-align: center; padding: 14px 8px; border-radius: 12px; background: #f9fafb; }
  .item .label { font-size: 11px; color: #9ca3af; margin-bottom: 6px; }
  .item .name { font-size: 14px; font-weight: 600; }
  .item .price { font-size: 13px; color: #6b7280; margin-top: 4px; }
  .arrow { font-size: 20px; color: #9ca3af; }
  form { display: flex; gap: 10px; }
  button { flex: 1; padding: 14px; border-radius: 12px; font-size: 15px; font-weight: 700; border: none; cursor: pointer; }
  .approve { background: #16a34a; color: #fff; }
  .reject { background: #f3f4f6; color: #374151; }
  .result { text-align: center; padding: 20px 0; }
  .result .icon { font-size: 40px; margin-bottom: 8px; }
</style>
</head>
<body>
<div class="page">
  <div class="card">
    @if ($done)
      <div class="result">
        <div class="icon">{{ $item->customer_approval_status === 'approved' ? '✅' : '❌' }}</div>
        <h1>
          {{ $item->customer_approval_status === 'approved' ? 'تمت الموافقة على البديل' : 'تم رفض البديل' }}
        </h1>
        <p class="sub">سيتابع فريقنا طلبك #{{ $order->order_number }} بناءً على اختيارك. شكراً لك.</p>
      </div>
    @else
      @php($sourceItem = $item->sourceItem())
      <h1>طلب #{{ $order->order_number }} — تعذّر توفير منتج</h1>
      <p class="sub">أحد المنتجات في طلبك غير متوفر حالياً، نقترح البديل التالي. هل توافق؟</p>

      <div class="compare">
        <div class="item">
          <div class="label">المنتج الأصلي</div>
          <div class="name">{{ $sourceItem['name'] ?? $item->product?->name }}</div>
          <div class="price">{{ number_format($sourceItem['price'] ?? 0, 2) }} ر.س</div>
        </div>
        <div class="arrow">⇄</div>
        <div class="item">
          <div class="label">البديل المقترح</div>
          <div class="name">{{ $item->substituteProduct?->name }}</div>
          <div class="price">{{ number_format($item->substitute_price ?? 0, 2) }} ر.س</div>
        </div>
      </div>

      <form method="POST" action="{{ route('substitute-approval.respond', $item->approval_token) }}">
        @csrf
        <button type="submit" name="decision" value="approved" class="approve">✅ موافق</button>
        <button type="submit" name="decision" value="rejected" class="reject">❌ رفض</button>
      </form>
    @endif
  </div>
</div>
</body>
</html>
