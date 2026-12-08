<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>ورقة تجهيز — طلب #{{ $order->order_number }}</title>
<script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"></script>
<style>
  * { margin: 0; padding: 0; box-sizing: border-box; }
  body { font-family: 'Segoe UI', Tahoma, Arial, sans-serif; font-size: 13px; color: #1a1a1a; background: #fff; direction: rtl; }
  .page { max-width: 820px; margin: 0 auto; padding: 24px; }
  .header { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #f59e0b; padding-bottom: 16px; margin-bottom: 16px; }
  .logo-area h1 { font-size: 22px; font-weight: 700; color: #f59e0b; }
  .logo-area p { font-size: 11px; color: #6b7280; margin-top: 2px; }
  .order-meta { text-align: left; }
  .order-meta .order-num { font-size: 18px; font-weight: 700; color: #111; }
  .order-meta .order-date { font-size: 11px; color: #6b7280; margin-top: 4px; }

  .totals { display: flex; gap: 10px; margin-bottom: 20px; }
  .totals .box { flex: 1; border: 1px solid #e5e7eb; border-radius: 10px; padding: 10px 12px; text-align: center; }
  .totals .box .label { font-size: 11px; color: #6b7280; margin-bottom: 4px; }
  .totals .box .value { font-size: 16px; font-weight: 700; color: #111; }
  .totals .box.diff.up .value { color: #DC2626; }
  .totals .box.diff.down .value { color: #16A34A; }

  .item-card { border: 1px solid #e5e7eb; border-radius: 12px; padding: 12px; margin-bottom: 10px; }
  .item-row { display: flex; align-items: center; gap: 10px; }
  .item-row img { width: 48px; height: 48px; object-fit: cover; border-radius: 8px; border: 1px solid #e5e7eb; flex-shrink: 0; }
  .item-row .noimg { width: 48px; height: 48px; border-radius: 8px; border: 1px dashed #d1d5db; flex-shrink: 0; display: flex; align-items: center; justify-content: center; font-size: 9px; color: #9ca3af; text-align: center; }
  .item-main { flex: 1; min-width: 0; }
  .item-name { font-weight: 600; color: #111; }
  .item-sub { font-size: 11px; color: #9ca3af; margin-top: 2px; }
  .item-qty { font-size: 12px; font-weight: 700; color: #111; white-space: nowrap; text-align: center; }
  .checkbox { width: 20px; height: 20px; border: 2px solid #9ca3af; border-radius: 4px; flex-shrink: 0; }
  .item-barcode svg { max-width: 150px; height: 34px; margin-top: 4px; }

  .status-strip { margin-top: 8px; font-size: 11px; font-weight: 700; padding: 4px 8px; border-radius: 6px; display: inline-block; }
  .status-ok { background: #ECFDF5; color: #16A34A; }
  .status-warn { background: #FFFBEB; color: #B45309; }
  .status-bad { background: #FEF2F2; color: #DC2626; }
  .status-pending { background: #F3F4F6; color: #6B7280; }

  .unavailable .item-name, .unavailable .item-sub { text-decoration: line-through; opacity: .55; }
  .unavailable img, .unavailable .noimg { opacity: .4; }

  .substitute-wrap { margin-top: 10px; padding-top: 10px; border-top: 1px dashed #d1d5db; }
  .substitute-label { font-size: 10px; font-weight: 700; color: #1B75BB; margin-bottom: 6px; }
  .substitute-box { background: #F0F7FF; border: 1px solid #BFDBFE; border-radius: 10px; padding: 10px; }

  .refund-note { margin-top: 6px; font-size: 11px; color: #DC2626; }

  table { width: 100%; border-collapse: collapse; }
  .footer { margin-top: 24px; text-align: center; font-size: 11px; color: #9ca3af; border-top: 1px solid #e5e7eb; padding-top: 12px; }
  @media print { .no-print { display: none !important; } .page { padding: 10px; } }
  .print-btn { position: fixed; bottom: 24px; left: 24px; background: #f59e0b; color: #fff; border: none; padding: 10px 20px; border-radius: 8px; font-size: 14px; cursor: pointer; font-family: inherit; font-weight: 600; box-shadow: 0 4px 12px rgba(0,0,0,.15); }
</style>
</head>
<body>
<div class="page">
  <div class="header">
    <div class="logo-area">
      <h1>ورقة تجهيز</h1>
      <p>storeseco.com</p>
    </div>
    <div class="order-meta">
      <div class="order-num">طلب # {{ $order->order_number }}</div>
      <div class="order-date">{{ $order->created_at?->format('d/m/Y H:i') }}</div>
    </div>
  </div>

  <div class="totals">
    <div class="box">
      <div class="label">الإجمالي الأصلي (عند الطلب)</div>
      <div class="value">{{ number_format($originalTotal, 2) }} ر.س</div>
    </div>
    <div class="box">
      <div class="label">الإجمالي الحالي (بعد المراجعة)</div>
      <div class="value">{{ number_format($order->total, 2) }} ر.س</div>
    </div>
    <div class="box diff {{ $difference > 0 ? 'up' : ($difference < 0 ? 'down' : '') }}">
      <div class="label">الفارق</div>
      <div class="value">{{ $difference > 0 ? '+' : '' }}{{ number_format($difference, 2) }} ر.س</div>
    </div>
  </div>

  @if ($order->extra_fee > 0)
    <div class="refund-note" style="margin-bottom:16px">➕ رسوم إضافية يدوية ضمن الإجمالي: {{ $order->extra_fee_label }} — {{ number_format($order->extra_fee, 2) }} ر.س</div>
  @endif

  @foreach($order->fulfillmentItems as $fi)
    @php
      $snapshot = $fi->sourceItem();
      $name = $snapshot['name'] ?? $fi->product?->name ?? '—';
      $sku = $snapshot['sku'] ?? $fi->product?->sku ?? null;
      $image = $fi->product?->main_image_url ?? ($snapshot['image'] ?? null);
      $shortfall = $fi->shortfallQty();
      $substitutedQty = $fi->substitutes->sum('substitute_qty');
      // What's STILL unaccounted for once every confirmed substitute is
      // subtracted — only meaningful once the item is resolved ('refunded'),
      // since that's the only status where some of the shortfall was
      // explicitly refunded on top of zero or more substitutes.
      $remainder = max(0, $shortfall - $substitutedQty);
      $substituteApproved = $fi->status === 'substituted' && $fi->customer_approval_status === 'approved';
      // Fully unavailable with no delivered portion at all — the common
      // case (nothing picked, then refunded or fully substituted).
      $originalFullyUnavailable = $fi->picked_qty === 0 && in_array($fi->status, ['refunded'], true);
      $originalFullyReplaced = $fi->picked_qty === 0 && $substituteApproved && $remainder === 0;
    @endphp
    <div class="item-card {{ ($originalFullyUnavailable || $originalFullyReplaced) ? 'unavailable' : '' }}">
      <div class="item-row">
        <span class="checkbox"></span>
        @if($image)
          <img src="{{ $image }}" alt="">
        @else
          <div class="noimg">بدون صورة</div>
        @endif
        <div class="item-main">
          <div class="item-name">{{ $name }}</div>
          @if($sku)
            <div class="item-sub">SKU: {{ $sku }}</div>
            <div class="item-barcode"><svg class="barcode" data-sku="{{ $sku }}"></svg></div>
          @endif
        </div>
        <div class="item-qty">{{ $fi->ordered_qty }}</div>
      </div>

      @if($fi->status === 'picked')
        <span class="status-strip status-ok">✅ تم تجهيزه بالكامل</span>
      @elseif($fi->status === 'missing' || $fi->status === 'partial_review')
        <span class="status-strip status-pending">
          ⏳ {{ $fi->picked_qty > 0 ? "متوفر {$fi->picked_qty} من {$fi->ordered_qty} — قيد مراجعة الباقي" : 'قيد مراجعة الجودة' }}
        </span>
      @elseif($fi->status === 'partial')
        <span class="status-strip status-warn">⚠️ متوفر {{ $fi->picked_qty }} من {{ $fi->ordered_qty }} — تم رد باقي المبلغ</span>
      @elseif($fi->status === 'refunded')
        <span class="status-strip status-bad">
          @if($fi->picked_qty > 0)
            ❌ متوفر {{ $fi->picked_qty }} فقط — غير متوفر: {{ $remainder }} (تم رد قيمتها)
          @elseif($substitutedQty > 0)
            ❌ غير متوفر: {{ $remainder }} — تم رد قيمتها (البقية مغطاة بالبدائل أعلاه)
          @else
            ❌ غير متوفر — تم رد المبلغ كاملاً
          @endif
        </span>
      @elseif($fi->status === 'substituted' && $fi->customer_approval_status === 'pending')
        <span class="status-strip status-pending">📲 بديل مقترح — بانتظار الموافقة</span>
      @elseif($fi->status === 'substituted' && $fi->customer_approval_status === 'rejected')
        <span class="status-strip status-bad">❌ رفض العميل البديل — قيد إعادة المعالجة</span>
      @endif

      @if($fi->substitutes->isNotEmpty())
        <div class="substitute-wrap">
          <div class="substitute-label">🔁 البديل{{ $fi->substitutes->count() > 1 ? 'ات المعتمدة' : ' المعتمد' }}</div>
          @foreach($fi->substitutes as $sub)
            @php
              $subProduct = $sub->substituteProduct;
              $subName = $subProduct?->name ?? $sub->substitute_name ?? 'بديل';
              $subSku = $subProduct ? ($subProduct->barcode ?: $subProduct->sku) : $sub->substitute_barcode;
              $subImage = $subProduct?->main_image_url;
              $isAdhoc = $sub->isAdhoc();
            @endphp
            <div class="substitute-box" style="margin-bottom: 6px">
              <div class="item-row">
                @if($subImage)
                  <img src="{{ $subImage }}" alt="">
                @else
                  <div class="noimg">بدون صورة</div>
                @endif
                <div class="item-main">
                  <div class="item-name">{{ $subName }}{{ $isAdhoc ? ' (منتج مؤقت — غير مسجّل بالموقع)' : '' }}</div>
                  @if($subSku)
                    <div class="item-sub">{{ $isAdhoc ? 'باركود' : 'SKU' }}: {{ $subSku }}</div>
                  @endif
                  <div class="item-sub">السعر: {{ number_format((float) $sub->substitute_price, 2) }} ر.س</div>
                </div>
                <div class="item-qty">{{ $sub->substitute_qty }}</div>
              </div>
            </div>
          @endforeach
          @if($fi->status === 'refunded' && $remainder > 0)
            <div class="refund-note">❌ {{ $remainder }} وحدة غير متوفرة حتى بالبدائل أعلاه — تم رد قيمتها</div>
          @endif
        </div>
      @endif
    </div>
  @endforeach

  <div class="footer">
    المخازن الاقتصادية • storeseco.com — خانة التعليم اليدوية احتياطية لو تعذّر السكان
  </div>
</div>

<button class="print-btn no-print" onclick="window.print()">🖨 طباعة</button>

<script>
  window.addEventListener('load', () => {
    document.querySelectorAll('svg.barcode').forEach(svg => {
      const sku = svg.getAttribute('data-sku');
      if (!sku) return;
      const isEan13 = /^\d{13}$/.test(sku);
      try {
        JsBarcode(svg, sku, { format: isEan13 ? 'EAN13' : 'CODE128', width: 1.4, height: 32, displayValue: true, fontSize: 9, margin: 2 });
      } catch (e) {
        try { JsBarcode(svg, sku, { format: 'CODE128', width: 1.4, height: 32, displayValue: true, fontSize: 9, margin: 2 }); } catch (_) {}
      }
    });
  });
</script>
</body>
</html>
