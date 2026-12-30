<x-app-layout :seo="\App\Support\Seo::home()">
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
            <div class="flex gap-3 overflow-x-auto pb-2 sm:grid sm:grid-cols-4 lg:grid-cols-6">
                @foreach($categories as $cat)
                    <a href="{{ route('products.index', ['category' => $cat->slug]) }}" class="card shrink-0 px-4 py-3 text-center font-medium hover:border-brand-500 hover:text-brand-700">{{ $cat->name }}</a>
                @endforeach
            </div>
        </section>
    @endif

    @foreach($sections as $section)
        <section class="mt-8">
            <div class="mb-3 flex items-center justify-between">
                <h2 class="text-xl font-bold">{{ $section['heading'] }}</h2>
                <a href="{{ $section['url'] }}" class="text-sm font-medium text-brand-700">সব দেখুন →</a>
            </div>
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                @foreach($section['products'] as $product)<x-product-card :product="$product" />@endforeach
            </div>
            @if($section['hasMore'])
                <div class="mt-4 text-center"><a href="{{ $section['url'] }}" class="btn-outline">আরও দেখুন →</a></div>
            @endif
        </section>
    @endforeach
</x-app-layout>
