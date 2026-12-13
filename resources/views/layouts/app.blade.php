<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @php($meta = \App\Support\Seo::page($seo ?? [], $title ?? null, $description ?? null))
    <title>{{ $meta['title'] }}</title>
    <meta name="description" content="{{ $meta['description'] }}">
    @if($meta['keywords'])<meta name="keywords" content="{{ $meta['keywords'] }}">@endif
    @if($meta['robots'])<meta name="robots" content="{{ $meta['robots'] }}">@endif
    @if($meta['canonical'])<link rel="canonical" href="{{ $meta['canonical'] }}">@endif
    <meta property="og:site_name" content="{{ $settings['site_name'] }}">
    <meta property="og:locale" content="bn_BD">
    <meta property="og:type" content="{{ $meta['type'] }}">
    <meta property="og:title" content="{{ $meta['title'] }}">
    <meta property="og:description" content="{{ $meta['description'] }}">
    <meta property="og:url" content="{{ $meta['canonical'] ?? request()->fullUrl() }}">
    <meta property="og:image" content="{{ $meta['image'] }}">
    <meta name="twitter:card" content="summary_large_image">
    @if($v = \App\Support\Seo::verificationCode())<meta name="google-site-verification" content="{{ $v }}">@endif
    @foreach($meta['schema'] as $ld)
    <script type="application/ld+json">{!! \App\Support\Seo::json($ld) !!}</script>
    @endforeach
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" type="image/png" href="{{ asset('images/icon-192.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/apple-touch-icon.png') }}">
    <meta name="theme-color" content="#800000">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <x-facebook-pixel />
    @stack('pixel')
    @stack('head')
</head>
<body class="flex min-h-screen flex-col bg-gray-50 text-gray-900 antialiased">
    <header class="sticky top-0 z-30 border-b border-gray-200 bg-white/95 backdrop-blur">
        <div class="mx-auto flex max-w-7xl items-center gap-3 px-4 py-3">
            <a href="{{ route('home') }}" class="shrink-0" aria-label="{{ $settings['site_name'] }}">
                <img src="{{ asset('images/logo.png') }}" alt="{{ $settings['site_name'] }}" class="hidden h-11 w-auto sm:block" width="190" height="48">
                <img src="{{ asset('images/logo.png') }}" alt="{{ $settings['site_name'] }}" class="h-10 w-auto sm:hidden" width="159" height="40">
            </a>
            <x-beta-badge />

            <form action="{{ route('products.index') }}" class="hidden flex-1 md:block">
                <input name="q" value="{{ request('q') }}" placeholder="পণ্য বা SKU খুঁজুন..." class="input py-2">
            </form>

            <nav class="ml-auto hidden items-center gap-2 md:flex">
                <a href="{{ route('products.index') }}" class="px-3 py-2 font-medium hover:text-brand-700">সব পণ্য</a>
                <a href="{{ route('blog.index') }}" class="px-3 py-2 font-medium hover:text-brand-700">ব্লগ</a>
                @if($settings['courses_enabled'] ?? true)
                    <a href="{{ route('courses.index') }}" class="px-2 py-2 text-sm text-gray-600 hover:text-brand-700">🎓 স্কিল শিখুন</a>
                @endif
                @auth
                    @if(auth()->user()->isBackoffice())
                        <a href="/admin" class="px-3 py-2 font-medium hover:text-brand-700">অ্যাডমিন প্যানেল</a>
                    @endif
<a href="{{ route('cart.index') }}" class="relative px-3 py-2 font-medium hover:text-brand-700">🛒 কার্ট @if($n = count(session('cart', [])))<span class="ml-1 rounded-full bg-accent-500 px-1.5 text-xs text-white">{{ $n }}</span>@endif</a>
                    <a href="{{ route('orders.index') }}" class="px-3 py-2 font-medium hover:text-brand-700">আমার অর্ডার</a>
                    @if(auth()->user()->isCustomer())
                        <a href="{{ route('rewards.index') }}" class="px-3 py-2 font-medium hover:text-brand-700">🎁 গিফট <span class="text-sm text-brand-700">({{ number_format(auth()->user()->points_balance) }})</span></a>
                    @endif
                    <a href="{{ route('account.edit') }}" class="px-3 py-2 font-medium hover:text-brand-700">অ্যাকাউন্ট</a>
                    <form method="POST" action="{{ route('logout') }}">@csrf<button class="btn-outline py-2">লগআউট</button></form>
                @else
                    <a href="{{ route('login') }}" class="btn-outline py-2">লগইন</a>
                    <a href="{{ route('register') }}" class="btn-primary py-2">রেজিস্টার</a>
                @endauth
            </nav>

            <button data-toggle="mobile-menu" class="ml-auto rounded-lg p-2 md:hidden" aria-label="মেনু">
                <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
            </button>
        </div>

        <div id="mobile-menu" class="hidden border-t border-gray-100 px-4 pb-4 md:hidden">
            <form action="{{ route('products.index') }}" class="py-3">
                <input name="q" value="{{ request('q') }}" placeholder="পণ্য খুঁজুন..." class="input">
            </form>
            <div class="flex flex-col gap-1">
                <a href="{{ route('products.index') }}" class="rounded-lg px-3 py-2 hover:bg-gray-100">সব পণ্য</a>
                <a href="{{ route('blog.index') }}" class="rounded-lg px-3 py-2 hover:bg-gray-100">ব্লগ</a>
                @if($settings['courses_enabled'] ?? true)
                    <a href="{{ route('courses.index') }}" class="rounded-lg px-3 py-2 text-sm text-gray-600 hover:bg-gray-100">🎓 স্কিল শিখুন</a>
                @endif
                @auth
                    @if(auth()->user()->isBackoffice())
                        <a href="/admin" class="rounded-lg px-3 py-2 hover:bg-gray-100">অ্যাডমিন প্যানেল</a>
                    @endif
                    <a href="{{ route('cart.index') }}" class="rounded-lg px-3 py-2 hover:bg-gray-100">🛒 কার্ট ({{ count(session('cart', [])) }})</a>
                    <a href="{{ route('orders.index') }}" class="rounded-lg px-3 py-2 hover:bg-gray-100">আমার অর্ডার</a>
                    @if(auth()->user()->isCustomer())
                        <a href="{{ route('rewards.index') }}" class="rounded-lg px-3 py-2 hover:bg-gray-100">🎁 গিফট ও পয়েন্ট ({{ number_format(auth()->user()->points_balance) }})</a>
                    @endif
                    <a href="{{ route('account.edit') }}" class="rounded-lg px-3 py-2 hover:bg-gray-100">আমার অ্যাকাউন্ট</a>
                    <form method="POST" action="{{ route('logout') }}">@csrf<button class="w-full rounded-lg px-3 py-2 text-left hover:bg-gray-100">লগআউট</button></form>
                @else
                    <a href="{{ route('login') }}" class="rounded-lg px-3 py-2 hover:bg-gray-100">লগইন</a>
                    <a href="{{ route('register') }}" class="btn-primary mt-2">রেজিস্টার করুন</a>
                @endauth
            </div>
        </div>
    </header>

    @auth
        @if(auth()->user()->isCustomer() && ! auth()->user()->hasVerifiedEmail())
            <div class="bg-amber-50 px-4 py-2 text-center text-sm text-amber-800">
                পাইকারি দাম দেখতে অ্যাকাউন্ট ভেরিফাই করুন। <a href="{{ route('verification.notice') }}" class="font-semibold underline">বিস্তারিত</a>
            </div>
        @endif
    @endauth

    @if($errors->any() && ! request()->routeIs('login', 'register', 'password.*', 'account.*'))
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

    <footer class="border-t border-gray-200 bg-white">
        <div class="mx-auto grid max-w-7xl gap-4 px-4 py-8 text-sm text-gray-600 sm:grid-cols-3">
            <div>
                <img src="{{ asset('images/logo.png') }}" alt="{{ $settings['site_name'] }}" class="h-12 w-auto" width="190" height="48" loading="lazy">
                <p class="mt-1">বাংলাদেশের নির্ভরযোগ্য পাইকারি মার্কেটপ্লেস</p>
            </div>
            <div>
                @if($settings['site_phone'])<p>📞 {{ $settings['site_phone'] }}</p>@endif
                @if($settings['site_email'])<p>✉️ {{ $settings['site_email'] }}</p>@endif
                @if($settings['site_address'])<p>📍 {{ $settings['site_address'] }}</p>@endif
            </div>
            <div class="sm:text-right">
                <p>© {{ date('Y') }} {{ $settings['site_name'] }}</p>
                <p class="mt-1"><a href="{{ route('blog.index') }}" class="hover:text-brand-700">ব্লগ</a></p>
                <p class="mt-1"><a href="{{ route('privacy') }}" class="hover:text-brand-700">প্রাইভেসি পলিসি</a> · <a href="{{ route('account.delete') }}" class="hover:text-brand-700">অ্যাকাউন্ট মুছুন</a></p>
                <p class="mt-1"><a href="{{ route('vendor.register') }}" class="font-semibold hover:text-brand-700">VENDOR REGISTRATION</a></p>
                <p class="mt-1"><a href="{{ url('/vendor/login') }}" class="font-semibold hover:text-brand-700">VENDOR LOGIN</a></p>
                @if($settings['courses_enabled'] ?? true)
                    <p class="mt-1"><a href="{{ route('courses.index') }}" class="hover:text-brand-700">🎓 Digital Skill: স্কিল শিখুন</a></p>
                @endif
            </div>
        </div>
    </footer>
    @stack('scripts')
</body>
</html>
