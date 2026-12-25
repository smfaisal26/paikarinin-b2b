<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>ইনভয়েস {{ $order->order_number }}</title>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; }
        body { font-family: 'Hind Siliguri', sans-serif; color: #111; margin: 0; background: #f3f4f6; }
        .page { max-width: 800px; margin: 20px auto; background: #fff; padding: 32px; }
        .row { display: flex; justify-content: space-between; gap: 16px; flex-wrap: wrap; }
        h1 { margin: 0; color: #047857; font-size: 26px; }
        h2 { margin: 0; font-size: 20px; }
        table { width: 100%; border-collapse: collapse; margin-top: 20px; font-size: 14px; }
        th, td { padding: 8px; border-bottom: 1px solid #e5e7eb; text-align: left; }
        th { background: #f9fafb; }
        .r { text-align: right; }
        .totals { margin-left: auto; width: 280px; margin-top: 12px; font-size: 14px; }
        .totals div { display: flex; justify-content: space-between; padding: 3px 0; }
        .grand { font-weight: 700; font-size: 17px; border-top: 2px solid #111; margin-top: 4px; padding-top: 6px !important; }
        .muted { color: #6b7280; font-size: 13px; }
        .badge { display: inline-block; padding: 2px 10px; border-radius: 99px; font-size: 12px; font-weight: 600; background: #fee2e2; color: #b91c1c; }
        .badge.paid { background: #dcfce7; color: #15803d; }
        .actions { text-align: center; margin: 16px; }
        .actions button { font: inherit; padding: 10px 24px; border: 0; border-radius: 8px; background: #059669; color: #fff; cursor: pointer; }
        .actions .copy { background: #fff; color: #047857; box-shadow: inset 0 0 0 1px #059669; }
        @media print { body { background: #fff; } .page { margin: 0; padding: 0; } .actions { display: none; } }
    </style>
</head>
<body>
    <div class="actions">
        <button onclick="window.print()">🖨️ প্রিন্ট / PDF সেভ</button>
        <button type="button" class="copy" data-url="{{ $order->invoiceUrl() }}" onclick="navigator.clipboard.writeText(this.dataset.url).then(() => { this.textContent = '✅ লিংক কপি হয়েছে' })">🔗 লিংক কপি</button>
    </div>
    <div class="page">
        <div class="row">
            <div>
                <h1>{{ $settings['site_name'] }}</h1>
                <p class="muted">{{ $settings['site_address'] }}<br>{{ $settings['site_phone'] }} {{ $settings['site_email'] ? '· '.$settings['site_email'] : '' }}</p>
            </div>
            <div class="r">
                <h2>ইনভয়েস</h2>
                <p class="muted">নং: <strong>{{ $order->order_number }}</strong><br>তারিখ: {{ $order->created_at->format('d M Y') }}</p>
                <span class="badge {{ $order->payment_status->value === 'paid' ? 'paid' : '' }}">{{ $order->payment_status->label() }}</span>
            </div>
        </div>

        <div class="row" style="margin-top:20px">
            <div>
                <p class="muted">বিল প্রাপক</p>
                <strong>{{ $order->customer->business_name ?: $order->customer->name }}</strong><br>
                {{ $order->customer->name }} · {{ $order->customer->phone }}
            </div>
            <div class="r">
                <p class="muted">ডেলিভারি ঠিকানা</p>
                {{ $order->shipping_name }} · {{ $order->shipping_phone }}<br>
                {{ $order->shipping_address }}{{ $order->shipping_city ? ', '.$order->shipping_city : '' }}
            </div>
        </div>

        <table>
            <thead><tr><th>#</th><th>পণ্য</th><th>SKU</th><th class="r">পরিমাণ</th><th class="r">দর</th><th class="r">মোট</th></tr></thead>
            <tbody>
                @foreach($order->items as $i => $item)
                    <tr><td>{{ $i + 1 }}</td><td>{{ $item->displayName() }}</td><td>{{ $item->sku }}</td><td class="r">{{ $item->quantity }} {{ $item->unit }}</td><td class="r">৳{{ number_format($item->unit_price, 2) }}</td><td class="r">৳{{ number_format($item->line_total, 2) }}</td></tr>
                @endforeach
            </tbody>
        </table>

        <div class="totals">
            <div><span>সাবটোটাল</span><span>৳{{ number_format($order->subtotal, 2) }}</span></div>
            @if($order->discount > 0)<div><span>ছাড়</span><span>-৳{{ number_format($order->discount, 2) }}</span></div>@endif
            <div><span>ডেলিভারি চার্জ</span><span>৳{{ number_format($order->shipping_charge, 2) }}</span></div>
            <div class="grand"><span>সর্বমোট</span><span>৳{{ number_format($order->total, 2) }}</span></div>
            @if(! empty($settings['invoice_shipping_note']))<div style="font-size:11px;color:#b45309"><span>* {{ $settings['invoice_shipping_note'] }}</span></div>@endif
            <div><span>পরিশোধিত</span><span>৳{{ number_format($order->paid_amount, 2) }}</span></div>
            <div style="font-weight:600;color:#b91c1c"><span>{{ $previousDue > 0 ? 'এই ইনভয়েসের বাকি' : 'বাকি' }}</span><span>৳{{ number_format($order->due_amount, 2) }}</span></div>
            @if($previousDue > 0)
                <div style="font-weight:600;color:#b91c1c"><span>আগের বাকি</span><span>৳{{ number_format($previousDue, 2) }}</span></div>
                <div class="grand" style="color:#b91c1c"><span>মোট বাকি</span><span>৳{{ number_format($order->due_amount + $previousDue, 2) }}</span></div>
            @endif
        </div>

        <p class="muted" style="margin-top:12px">পেমেন্ট পদ্ধতি: {{ $order->payment_method->label() }}</p>
        @if($settings['invoice_note'])<p style="margin-top:32px;text-align:center" class="muted">{{ $settings['invoice_note'] }}</p>@endif
    </div>
</body>
</html>
