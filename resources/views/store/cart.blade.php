<x-app-layout title="কার্ট">
    <h1 class="mb-4 text-2xl font-bold">আপনার কার্ট</h1>
    @if(! $lines)
        <div class="card p-10 text-center text-gray-500">
            কার্ট খালি। <a href="{{ route('products.index') }}" class="font-semibold text-brand-700">পণ্য দেখুন →</a>
        </div>
    @else
        @php($blocked = collect($lines)->contains(fn ($l) => $l['errors']))
        <form method="POST" action="{{ route('cart.update') }}" class="card divide-y divide-gray-100">
            @csrf @method('PATCH')
            @foreach($lines as $line)
                <div class="flex flex-wrap items-center gap-3 p-4">
                    <div class="min-w-0 flex-1">
                        <a href="{{ route('products.show', $line['product']) }}" class="font-semibold hover:text-brand-700">{{ $line['product']->name }}</a>@if($line['variant'])<span class="text-sm text-gray-600"> ({{ $line['variant']->name }})</span>@endif
                        <p class="text-sm text-gray-500">{{ $settings['currency_symbol'] }}{{ number_format($line['unit_price'], 2) }} / {{ $line['product']->unit }} · MOQ {{ $line['product']->moq }}</p>
                        @foreach($line['errors'] as $err)<p class="error">{{ $err }}</p>@endforeach
                    </div>
                    <input type="number" name="qty[{{ $line['key'] }}]" value="{{ $line['quantity'] }}" min="0" step="{{ $line['product']->order_step }}" class="input w-24 text-center">
                    <p class="w-28 text-right font-semibold">{{ $settings['currency_symbol'] }}{{ number_format($line['line_total'], 2) }}</p>
                    <button form="remove-{{ $loop->index }}" class="text-sm text-red-600 hover:underline">সরান</button>
                </div>
            @endforeach
            <div class="flex flex-wrap items-center justify-between gap-3 p-4">
                <button class="btn-outline">কার্ট আপডেট</button>
                <p class="text-lg">সাবটোটাল: <strong>{{ $settings['currency_symbol'] }}{{ number_format($subtotal, 2) }}</strong></p>
            </div>
        </form>
        @foreach($lines as $line)
            <form id="remove-{{ $loop->index }}" method="POST" action="{{ route('cart.remove', $line['product']) }}">@csrf @method('DELETE')<input type="hidden" name="variant_id" value="{{ $line['variant']?->id }}"></form>
        @endforeach
        <div class="mt-4 text-right">
            @if($blocked)
                <p class="mb-2 text-sm text-red-600">উপরের সমস্যাগুলো ঠিক করে তারপর চেকআউট করুন।</p>
            @else
                <a href="{{ route('checkout') }}" class="btn-accent">চেকআউট →</a>
            @endif
        </div>
    @endif
</x-app-layout>
