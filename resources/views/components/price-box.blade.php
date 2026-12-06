@props(['product', 'quote', 'compact' => false])
@if($quote['price_visible'])
    <div {{ $attributes }}>
        <p class="{{ $compact ? 'text-lg' : 'text-2xl' }} font-bold text-brand-700">
            {{ $quote['currency'] }}{{ number_format($quote['unit_price'], 2) }}
            <span class="text-sm font-normal text-gray-500">/ {{ $product->unit }}</span>
        </p>
        @if($quote['mrp'] && $quote['mrp'] > $quote['unit_price'])
            <p class="text-xs text-gray-500">MRP <span class="line-through">{{ $quote['currency'] }}{{ number_format($quote['mrp'], 2) }}</span></p>
        @endif
    </div>
@else
    <div {{ $attributes->merge(['class' => 'flex items-center gap-1.5 text-sm font-medium text-accent-600']) }}>
        <svg class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
        {{ $quote['price_message'] }}
    </div>
@endif
