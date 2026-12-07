<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>সার্টিফিকেট {{ $enrollment->certificate_code }} · {{ $settings['site_name'] ?? 'Paikarinin.com' }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        @page { size: A4 landscape; margin: 0; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: 'Hind Siliguri', sans-serif; background: #f3f4f6; color: #1f2937; }
        .bar { text-align: center; padding: 16px; }
        .bar button { background: #800000; color: #fff; border: 0; border-radius: 8px; padding: 10px 20px; font: inherit; font-weight: 600; cursor: pointer; }
        .sheet { width: 297mm; height: 210mm; margin: 0 auto 24px; background: #fff; padding: 14mm; }
        .frame { height: 100%; border: 6px double #800000; padding: 14mm; text-align: center; display: flex; flex-direction: column; justify-content: center; }
        .logo { height: 60px; }
        h1 { font-size: 44px; color: #800000; margin: 10px 0 0; letter-spacing: 1px; }
        .sub { font-size: 18px; color: #6b7280; }
        .name { font-size: 40px; font-weight: 700; margin: 18px 0 6px; border-bottom: 2px solid #e5e7eb; display: inline-block; padding: 0 30px 6px; }
        .course { font-size: 26px; font-weight: 600; color: #520000; margin: 8px 0; }
        .meta { margin-top: 28px; display: flex; justify-content: space-between; font-size: 15px; color: #4b5563; }
        @media print { body { background: #fff; } .bar { display: none; } .sheet { margin: 0; } }
        @media screen and (max-width: 1100px) { .sheet { transform-origin: top left; transform: scale(calc(100vw / 1150)); } }
    </style>
</head>
<body>
    <div class="bar"><button onclick="window.print()">প্রিন্ট / PDF হিসেবে সেভ করুন</button></div>
    <div class="sheet">
        <div class="frame">
            <div><img src="{{ asset('images/logo.png') }}" alt="logo" class="logo"></div>
            <h1>সার্টিফিকেট অব কমপ্লিশন</h1>
            <p class="sub">এই মর্মে প্রত্যয়ন করা যাচ্ছে যে</p>
            <div><span class="name">{{ $enrollment->user?->name }}</span></div>
            <p class="sub">সফলভাবে নিচের কোর্সটি সম্পন্ন করেছেন</p>
            <p class="course">{{ $enrollment->course?->title }}</p>
            <div class="meta">
                <span>তারিখ: {{ ($enrollment->certificate_issued_at ?? $enrollment->completed_at)?->format('d M Y') }}</span>
                <span>সার্টিফিকেট নং: <strong>{{ $enrollment->certificate_code }}</strong></span>
                <span>যাচাই: {{ route('certificates.show', $enrollment->certificate_code) }}</span>
            </div>
        </div>
    </div>
</body>
</html>
