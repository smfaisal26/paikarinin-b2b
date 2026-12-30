<x-app-layout :seo="\App\Support\Seo::home()">
    {{-- Inline, so no Vite rebuild is needed on the server. --}}
    @push('head')<style>.home-cats{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:.75rem}@media(min-width:40rem){.home-cats{grid-template-columns:repeat(4,minmax(0,1fr))}}@media(min-width:64rem){.home-cats{grid-template-columns:repeat(6,minmax(0,1fr))}}</style>@endpush
    <section class="overflow-hidden rounded-2xl bg-gradient-to-br from-brand-700 to-brand-500 px-6 py-10 text-white sm:px-10 sm:py-14">
        <h1 class="text-3xl font-bold leading-tight sm:text-4xl">পাইকারি দামে পণ্য কিনুন,<br>ব্যবসা বাড়ান</h1>
        <p class="mt-3 max-w-xl text-brand-50">ভেরিফাইড ব্যবসায়ীদের জন্য পাইকারি মূল্য। যত বেশি অর্ডার, দাম তত কম।</p>
        <div class="mt-6 flex flex-wrap gap-3">
            <a href="{{ route('products.index') }}" class="btn bg-white text-brand-700 hover:bg-brand-50">পণ্য দেখুন</a>
            @guest<a href="{{ route('register') }}" class="btn-accent">ফ্রি অ্যাকাউন্ট খুলুন</a>@endguest
        </div>
    </section>

    @if($categories->isNotEmpty())
        <section class="mt-8">
            <h2 class="mb-3 text-xl font-bold">ক্যাটাগরি</h2>
            <div class="home-cats">
                @foreach($categories as $cat)
                    <a href="{{ route('products.index', ['category' => $cat->slug]) }}" class="card group flex flex-col overflow-hidden text-center transition hover:shadow-md">
                        <div class="aspect-square overflow-hidden bg-brand-50">
                            @if($url = $cat->imageUrl())
                                <img src="{{ $url }}" alt="{{ $cat->name }}" loading="lazy" class="h-full w-full object-cover">
                            @else
                                <div class="flex h-full items-center justify-center text-4xl font-bold text-brand-700" aria-hidden="true">{{ grapheme_substr(trim($cat->name), 0, 1) }}</div>
                            @endif
                        </div>
                        <div class="flex flex-1 items-center justify-center p-2 text-sm font-semibold leading-tight group-hover:text-brand-700">{{ $cat->name }}</div>
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    @foreach(['featured' => 'বিশেষ পণ্য', 'latest' => 'নতুন পণ্য'] as $key => $heading)
        @if($$key->isNotEmpty())
            <section class="mt-8">
                <div class="mb-3 flex items-center justify-between">
                    <h2 class="text-xl font-bold">{{ $heading }}</h2>
                    <a href="{{ route('products.index') }}" class="text-sm font-medium text-brand-700">সব দেখুন →</a>
                </div>
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                    @foreach($$key as $product)<x-product-card :product="$product" />@endforeach
                </div>
            </section>
        @endif
    @endforeach
</x-app-layout>
