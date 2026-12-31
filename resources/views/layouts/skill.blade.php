@php($shop = \App\Support\SkillSite::shopUrl())
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ isset($title) ? $title.' | ' : '' }}Digital Skill - {{ $settings['site_name'] }}</title>
    <meta name="description" content="{{ $description ?? 'ডিজিটাল স্কিল শিখুন, নিজের আয় শুরু করুন। Paikarinin-এর প্রশিক্ষণ প্ল্যাটফর্ম।' }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" type="image/png" href="{{ asset('images/icon-192.png') }}">
    <meta name="theme-color" content="#312e81">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        /* Academy palette: the shop's brand colour variables, swapped for indigo. */
        :root {
            --color-brand-50: #eef2ff; --color-brand-100: #e0e7ff; --color-brand-500: #6366f1;
            --color-brand-600: #4f46e5; --color-brand-700: #4338ca; --color-brand-800: #3730a3;
        }
        body { background: #f5f7fb; }
        .ds-top { background: #1e1b4b; color: #e0e7ff; }
        .ds-top a:hover { color: #fff; }
        .ds-logo { display: flex; align-items: center; gap: .6rem; }
        .ds-logo-mark { width: 2.5rem; height: 2.5rem; border-radius: .75rem; display: grid; place-items: center; color: #fff; font-size: 1.3rem;
            background: linear-gradient(135deg, #6366f1, #a855f7); box-shadow: 0 4px 14px rgba(99, 102, 241, .35); }
        .ds-logo-name { font-weight: 700; font-size: 1.25rem; line-height: 1.1; color: #1e1b4b; letter-spacing: .01em; }
        .ds-logo-sub { font-size: .72rem; color: #6b7280; }
        .ds-nav a.active { color: #4338ca; }
        .ds-footer { background: #1e1b4b; color: #c7d2fe; }
        .ds-footer a:hover { color: #fff; }
        .ds-hero { position: relative; overflow: hidden; border-radius: 1.25rem; padding: 2.5rem 1.75rem; color: #fff;
            background: radial-gradient(circle at 85% 15%, rgba(168, 85, 247, .55), transparent 45%), linear-gradient(135deg, #312e81, #4f46e5 60%, #6366f1); }
        .ds-hero h1 { font-size: clamp(1.6rem, 4vw, 2.4rem); font-weight: 700; line-height: 1.25; }
        .ds-hero p { color: #e0e7ff; max-width: 40rem; }
        .ds-pill { display: inline-block; border-radius: 999px; padding: .25rem .8rem; font-size: .8rem; background: rgba(255, 255, 255, .15); }
        .ds-steps { display: grid; gap: .75rem; margin-top: 1.5rem; grid-template-columns: repeat(auto-fit, minmax(10rem, 1fr)); }
        .ds-step { border-radius: .9rem; padding: .9rem 1rem; background: rgba(255, 255, 255, .1); }
        .ds-step b { display: block; font-size: 1.05rem; }
        .ds-step span { font-size: .85rem; color: #c7d2fe; }
    </style>
    <x-facebook-pixel />
    @stack('pixel')
</head>
<body class="flex min-h-screen flex-col text-gray-900 antialiased">
    <div class="ds-top hidden text-sm md:block">
        <div class="mx-auto flex max-w-7xl items-center gap-3 px-4 py-1.5">
            <span>Paikarinin-এর স্কিল ট্রেনিং প্ল্যাটফর্ম</span>
            <a href="{{ $shop }}" class="ml-auto">🛒 পাইকারি পণ্য: Paikarinin.com →</a>
        </div>
    </div>
    <header class="sticky top-0 z-30 border-b border-gray-200 bg-white/95 backdrop-blur">
        <div class="mx-auto flex max-w-7xl items-center gap-3 px-4 py-3">
            <a href="{{ route('courses.index') }}" class="ds-logo shrink-0" aria-label="Digital Skill">
                <span class="ds-logo-mark">🎓</span>
                <span><span class="ds-logo-name block">Digital Skill</span><span class="ds-logo-sub block">by Paikarinin</span></span>
            </a>
            <x-beta-badge />

            <nav class="ds-nav ml-auto hidden items-center gap-2 md:flex">
                <a href="{{ route('courses.index') }}" class="px-3 py-2 font-medium hover:text-brand-700 {{ request()->routeIs('courses.*') ? 'active' : '' }}">সব স্কিল</a>
                @auth
                    @if(auth()->user()->isCustomer())
                        <a href="{{ route('learn.index') }}" class="px-3 py-2 font-medium hover:text-brand-700 {{ request()->routeIs('learn.*') ? 'active' : '' }}">আমার স্কিল</a>
                        <a href="{{ route('partner.index') }}" class="px-3 py-2 font-medium hover:text-brand-700 {{ request()->routeIs('partner.*') ? 'active' : '' }}">পার্টনার</a>
                    @endif
                    <a href="{{ route('account.edit') }}" class="px-3 py-2 font-medium hover:text-brand-700">অ্যাকাউন্ট</a>
                    <form method="POST" action="{{ route('logout') }}">@csrf<button class="btn-outline py-2">লগআউট</button></form>
                @else
                    <a href="{{ route('login') }}" class="btn-outline py-2">লগইন</a>
                    <a href="{{ route('register') }}" class="btn-primary py-2">ফ্রি অ্যাকাউন্ট খুলুন</a>
                @endauth
            </nav>

            <button data-toggle="mobile-menu" class="ml-auto rounded-lg p-2 md:hidden" aria-label="মেনু">
                <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
            </button>
        </div>

        <div id="mobile-menu" class="hidden border-t border-gray-100 px-4 pb-4 md:hidden">
            <div class="flex flex-col gap-1 pt-2">
                <a href="{{ route('courses.index') }}" class="rounded-lg px-3 py-2 hover:bg-gray-100">📚 সব স্কিল</a>
                @auth
                    @if(auth()->user()->isCustomer())
                        <a href="{{ route('learn.index') }}" class="rounded-lg px-3 py-2 hover:bg-gray-100">🎓 আমার স্কিল</a>
                        <a href="{{ route('partner.index') }}" class="rounded-lg px-3 py-2 hover:bg-gray-100">🤝 পার্টনার</a>
                    @endif
                    <a href="{{ route('account.edit') }}" class="rounded-lg px-3 py-2 hover:bg-gray-100">আমার অ্যাকাউন্ট</a>
                    <a href="{{ $shop }}" class="rounded-lg px-3 py-2 hover:bg-gray-100">🛒 পাইকারি শপ (Paikarinin.com)</a>
                    <form method="POST" action="{{ route('logout') }}">@csrf<button class="w-full rounded-lg px-3 py-2 text-left hover:bg-gray-100">লগআউট</button></form>
                @else
                    <a href="{{ $shop }}" class="rounded-lg px-3 py-2 hover:bg-gray-100">🛒 পাইকারি শপ (Paikarinin.com)</a>
                    <a href="{{ route('login') }}" class="rounded-lg px-3 py-2 hover:bg-gray-100">লগইন</a>
                    <a href="{{ route('register') }}" class="btn-primary mt-2">ফ্রি অ্যাকাউন্ট খুলুন</a>
                @endauth
            </div>
        </div>
    </header>

    @auth
        @if(auth()->user()->isCustomer() && ! auth()->user()->hasVerifiedEmail())
            <div class="bg-amber-50 px-4 py-2 text-center text-sm text-amber-800">
                কোর্সে ভর্তি হতে অ্যাকাউন্ট ভেরিফাই করুন। <a href="{{ route('verification.notice') }}" class="font-semibold underline">বিস্তারিত</a>
            </div>
        @endif
    @endauth

    @if($errors->any() && ! request()->routeIs('login', 'register', 'password.*', 'account.*', 'seminar.*'))
        <div class="mx-auto mt-4 w-full max-w-7xl px-4">
            <div class="rounded-lg bg-red-50 px-4 py-3 text-red-700">@foreach($errors->all() as $e)<p>{{ $e }}</p>@endforeach</div>
        </div>
    @endif

    @if(session('status'))
        <div class="mx-auto mt-4 w-full max-w-7xl px-4">
            <div class="rounded-lg bg-brand-50 px-4 py-3 text-brand-800">{{ session('status') }}</div>
        </div>
    @endif

    <main class="mx-auto w-full max-w-7xl flex-1 px-4 py-6">
        {{ $slot }}
    </main>

    <footer class="ds-footer">
        <div class="mx-auto grid max-w-7xl gap-4 px-4 py-8 text-sm sm:grid-cols-3">
            <div>
                <p class="text-lg font-semibold text-white">🎓 Digital Skill</p>
                <p class="mt-1">শিখুন, কাজে লাগান, আয় করুন।</p>
            </div>
            <div>
                @if($settings['site_phone'])<p>📞 {{ $settings['site_phone'] }}</p>@endif
                @if($settings['site_email'])<p>✉️ {{ $settings['site_email'] }}</p>@endif
            </div>
            <div class="sm:text-right">
                <p><a href="{{ $shop }}" class="font-semibold">🛒 পাইকারি শপ: Paikarinin.com</a></p>
                <p class="mt-1"><a href="{{ route('privacy') }}">প্রাইভেসি পলিসি</a></p>
                <p class="mt-1">© {{ date('Y') }} {{ $settings['site_name'] }}</p>
            </div>
        </div>
    </footer>
    @stack('scripts')
</body>
</html>
