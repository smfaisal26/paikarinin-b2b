<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>ভেন্ডর পিকআপ লিস্ট</title>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; }
        body { font-family: 'Hind Siliguri', sans-serif; color: #111; margin: 0; background: #f3f4f6; }
        .page { max-width: 900px; margin: 20px auto; background: #fff; padding: 28px; }
        h1 { margin: 0; color: #800000; font-size: 24px; }
        .muted { color: #6b7280; font-size: 13px; }
        .vendor { margin-top: 22px; border: 1px solid #e5e7eb; border-radius: 8px; padding: 14px; page-break-inside: avoid; }
        .vendor h2 { margin: 0 0 4px; font-size: 18px; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; font-size: 14px; }
        th, td { padding: 6px 8px; border-bottom: 1px solid #e5e7eb; text-align: left; vertical-align: top; }
        th { background: #f9fafb; }
        .r { text-align: right; }
        .sign { display: flex; justify-content: space-between; margin-top: 26px; font-size: 13px; }
        .sign div { border-top: 1px solid #111; padding-top: 4px; width: 40%; text-align: center; }
        .actions { text-align: center; margin: 16px; }
        .actions button { font: inherit; padding: 10px 24px; border: 0; border-radius: 8px; background: #800000; color: #fff; cursor: pointer; }
        @media print { body { background: #fff; } .page { margin: 0; padding: 0; } .actions { display: none; } }
    </style>
</head>
<body>
<div class="actions"><button onclick="window.print()">🖨️ প্রিন্ট / PDF সেভ</button></div>
<div class="page">
    <h1>{{ $siteName }} · ভেন্ডর পিকআপ লিস্ট</h1>
    <p class="muted">তৈরি: {{ now()->format('d M Y, h:i A') }} · {{ $vendorFilter ? 'ভেন্ডর: '.$vendorFilter->name : 'সব ভেন্ডর' }} · শুধু "শিপমেন্টের জন্য প্রস্তুত" এবং এখনো আনা হয়নি এমন মাল</p>

    @forelse ($groups as $g)
        <div class="vendor">
            <h2>{{ $g['vendor']->name }}</h2>
            <div class="muted">
                {{ $g['vendor']->contact_name }} {{ $g['vendor']->phone ? '· '.$g['vendor']->phone : '' }}<br>
                পিকআপ ঠিকানা: <strong>{{ $g['vendor']->pickup_address ?: '—' }}</strong>
            </div>
            <table>
                <thead><tr><th>অর্ডার নং</th><th>পণ্য</th><th>ভ্যারিয়েশন</th><th>SKU</th><th class="r">পরিমাণ</th><th>প্যাকিং নোট</th><th>✔</th></tr></thead>
                <tbody>
                @foreach ($g['rows'] as $part)
                    @foreach ($part->items() as $item)
                        <tr>
                            <td>{{ $loop->first ? $part->order->order_number : '' }}</td>
                            <td>{{ $item->product_name }}</td>
                            <td>{{ $item->variant_name ?: '—' }}</td>
                            <td>{{ $item->sku }}</td>
                            <td class="r"><strong>{{ $item->quantity }} {{ $item->unit }}</strong></td>
                            <td>{{ $loop->first ? ($part->packing_note ?: '—') : '' }}</td>
                            <td>☐</td>
                        </tr>
                    @endforeach
                @endforeach
                </tbody>
            </table>
            <div class="sign"><div>ভেন্ডরের স্বাক্ষর</div><div>পিকআপকারীর স্বাক্ষর</div></div>
        </div>
    @empty
        <p style="margin-top:24px">এখন পিকআপের জন্য কোনো মাল প্রস্তুত নেই।</p>
    @endforelse
</div>
</body>
</html>
