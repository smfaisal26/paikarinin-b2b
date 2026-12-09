<x-app-layout :title="$product->name" :description="$product->short_description">
    <nav class="mb-4 text-sm text-gray-500">
        <a href="{{ route('home') }}" class="hover:text-brand-700">হোম</a> /
        @if($product->category)
            <a href="{{ route('products.index', ['category' => $product->category->slug]) }}" class="hover:text-brand-700">{{ $product->category->name }}</a> /
        @endif
        <span class="text-gray-800">{{ $product->name }}</span>
    </nav>

    <div class="grid gap-6 md:grid-cols-2">
        @php($images = $product->imageUrls())
        <div>
            <div class="card aspect-square overflow-hidden">
                @if($images)
                    <img src="{{ $images[0] }}" alt="{{ $product->name }}" class="h-full w-full object-cover" data-main-image>
                @else
                    <div class="flex h-full items-center justify-center text-7xl text-gray-300">📦</div>
                @endif
            </div>
            @if(count($images) > 1)
                <div class="mt-3 flex gap-2 overflow-x-auto pb-1">
                    @foreach($images as $i => $url)
                        <button type="button" data-thumb="{{ $url }}" class="h-16 w-16 shrink-0 overflow-hidden rounded-lg border-2 {{ $i === 0 ? 'border-brand-600' : 'border-transparent' }}" aria-label="ছবি {{ $i + 1 }}">
                            <img src="{{ $url }}" alt="" class="h-full w-full object-cover" loading="lazy">
                        </button>
                    @endforeach
                </div>
            @endif
            @auth
                @if($images)
                    <a href="{{ route('products.images', $product) }}" class="btn-outline mt-3 w-full">⬇️ সব ছবি ডাউনলোড ({{ count($images) }}টি)</a>
                @endif
            @endauth
        </div>

        <div>
            <h1 class="text-2xl font-bold sm:text-3xl">{{ $product->name }}</h1>
            <p class="mt-1 text-sm text-gray-500">SKU: {{ $product->sku }}</p>
            <p class="mt-1 text-sm {{ $product->inStock() ? 'text-brand-700' : 'text-red-600' }}">{{ $product->is_stock_out ? 'স্টক আউট' : ($product->inStock() ? 'স্টকে আছে' : ($product->canOrder() ? 'স্টক শেষ, তবে অর্ডার করা যাবে' : 'স্টক শেষ')) }}</p>
            @if($product->short_description)<p class="mt-3 text-gray-700">{{ $product->short_description }}</p>@endif

            <div class="card mt-5 p-4">
                @if($quote['price_visible'])
                    <div data-quote-url="{{ route('products.quote', $product) }}" data-currency="{{ $quote['currency'] }}">
                        <p class="text-sm text-gray-500">আপনার পাইকারি মূল্য @if($quote['customer_group'])<span class="rounded bg-brand-50 px-1.5 py-0.5 text-brand-700">{{ $quote['customer_group'] }}</span>@endif</p>
                        <p class="text-3xl font-bold text-brand-700"><span data-unit>{{ $quote['currency'] }}{{ number_format($quote['unit_price'], 2) }}</span> <span class="text-base font-normal text-gray-500">/ {{ $product->unit }}</span></p>
                        @if($quote['mrp'])<p class="text-sm text-gray-500">MRP <span class="line-through">{{ $quote['currency'] }}{{ number_format($quote['mrp'], 2) }}</span></p>@endif

                        @if(count($quote['tiers']) > 1)
                            <table class="mt-4 w-full text-sm">
                                <thead><tr class="text-left text-gray-500"><th class="py-1 pl-2">পরিমাণ</th><th class="py-1">প্রতি {{ $product->unit }}</th></tr></thead>
                                <tbody>
                                    @foreach($quote['tiers'] as $tier)
                                        <tr data-tier="{{ $tier['min_qty'] }}" class="border-t border-gray-100"><td class="py-1.5 pl-2">{{ $tier['min_qty'] }}+</td><td>{{ $quote['currency'] }}{{ number_format($tier['unit_price'], 2) }}</td></tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @endif

                        <form method="POST" action="{{ route('cart.add', $product) }}">
                        @csrf
                        @if($product->activeVariants->isNotEmpty())
                            <label class="label mt-4" for="variant_id">ভ্যারিয়েশন (সাইজ/রং) বাছাই করুন</label>
                            <select name="variant_id" id="variant_id" class="input h-11 w-full" required data-quote-base="{{ route('products.quote', $product) }}">
                                <option value="">— বাছাই করুন —</option>
                                @foreach($product->activeVariants as $v)
                                    <option value="{{ $v->id }}" @selected(old('variant_id') == $v->id) @disabled(! $product->canOrder($v))>{{ $v->name }}@if($product->track_stock && $v->stock_qty <= 0) (স্টক নেই{{ $product->canOrder($v) ? ', অর্ডার করা যাবে' : '' }})@endif</option>
                                @endforeach
                            </select>
                            @error('variant_id')<p class="error">{{ $message }}</p>@enderror
                            <script>
                                document.getElementById('variant_id').addEventListener('change', function () {
                                    const box = this.closest('[data-quote-url]');
                                    box.dataset.quoteUrl = this.dataset.quoteBase + (this.value ? '/' + this.value : '');
                                    box.querySelector('input[name=qty]').dispatchEvent(new Event('input'));
                                });
                            </script>
                        @endif
                        <label class="label mt-4">পরিমাণ (সর্বনিম্ন {{ $product->moq }} {{ $product->unit }}@if($product->order_step > 1), {{ $product->order_step }}-এর গুণিতক@endif)</label>
                        <div class="flex items-center gap-2">
                            <button type="button" data-step="-1" class="btn-outline h-11 w-11 p-0 text-xl">−</button>
                            <input type="number" name="qty" value="{{ $product->moq }}" min="{{ $product->moq }}" step="{{ $product->order_step }}" class="input h-11 w-28 text-center">
                            <button type="button" data-step="1" class="btn-outline h-11 w-11 p-0 text-xl">+</button>
                        </div>
                        <p data-errors class="error hidden"></p>
                        <p class="mt-3 text-lg">মোট: <span data-total class="font-bold">{{ $quote['currency'] }}{{ number_format($quote['total'], 2) }}</span></p>
                        @error('qty')<p class="error">{{ $message }}</p>@enderror
                        <button class="btn-accent mt-4 w-full" @disabled(! $product->canOrder())>কার্টে যোগ করুন</button>
                        </form>
                    </div>
                @else
                    <x-price-box :product="$product" :quote="$quote" class="text-base" />
                    <p class="mt-2 text-sm text-gray-500">সর্বনিম্ন অর্ডার: {{ $product->moq }} {{ $product->unit }}</p>
                    <div class="mt-4 flex gap-2">
                        @guest
                            <a href="{{ route('login') }}" class="btn-primary flex-1">লগইন</a>
                            <a href="{{ route('register') }}" class="btn-outline flex-1">রেজিস্টার</a>
                        @else
                            @if(! auth()->user()->hasVerifiedEmail())
                                <a href="{{ route('verification.notice') }}" class="btn-primary flex-1">অ্যাকাউন্ট ভেরিফাই করুন</a>
                            @endif
                        @endguest
                    </div>
                @endif
            </div>
        </div>
    </div>

    @if($product->description)
        <section class="card mt-6 p-5">
            <div class="mb-2 flex items-center justify-between gap-3">
                <h2 class="text-lg font-bold">বিস্তারিত</h2>
                @auth
                    <button type="button" class="btn-outline px-3 py-1.5 text-sm" data-copy-target="product-description" data-copied-label="✔ কপি হয়েছে">📋 কপি করুন</button>
                @endauth
            </div>
            <div id="product-description" class="prose max-w-none text-gray-700">{!! nl2br(e($product->description)) !!}</div>
        </section>
    @endif

    @php($fbView = array_filter([
        'content_ids' => [$product->sku], 'content_type' => 'product', 'content_name' => $product->name,
        'value' => $quote['price_visible'] ? (float) $quote['unit_price'] : null,
        'currency' => $quote['price_visible'] ? 'BDT' : null,
    ], fn ($v) => $v !== null))
    @push('pixel')
        <script>window.fbq && fbq('track', 'ViewContent', {!! json_encode($fbView, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!});</script>
    @endpush
</x-app-layout>
