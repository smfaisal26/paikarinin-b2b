@props(['product'])
@php($quote = app(\App\Services\PricingService::class)->quote($product, auth()->user()))
<a href="{{ route('products.show', $product) }}" class="card group flex flex-col overflow-hidden transition hover:shadow-md">
    <div class="aspect-square overflow-hidden bg-gray-100">
        @if($product->imageUrl())
            <img src="{{ $product->imageUrl() }}" alt="{{ $product->name }}" loading="lazy" class="h-full w-full object-cover">
        @else
            <div class="flex h-full items-center justify-center text-4xl text-gray-300">📦</div>
        @endif
    </div>
    <div class="flex flex-1 flex-col gap-1 p-3">
        <h3 class="line-clamp-2 font-semibold group-hover:text-brand-700">{{ $product->name }}</h3>
        <p class="text-xs text-gray-500">সর্বনিম্ন অর্ডার: {{ $product->moq }} {{ $product->unit }}</p>
        <x-price-box :product="$product" :quote="$quote" compact class="mt-auto pt-2" />
    </div>
</a>
