<x-app-layout :title="'অর্ডার '.$order->order_number">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold">অর্ডার {{ $order->order_number }}</h1>
            <p class="text-sm text-gray-500">{{ $order->created_at->format('d M Y, h:i A') }}</p>
        </div>
        <div class="flex items-center gap-2">
            <x-status-badge :status="$order->status" />
            <x-status-badge :status="$order->payment_status" />
            <a href="{{ route('orders.invoice', $order) }}" target="_blank" class="btn-outline py-2">🧾 ইনভয়েস</a>
        </div>
    </div>
    <div class="grid gap-6 lg:grid-cols-3">
        <div class="card overflow-x-auto lg:col-span-2">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 text-left text-gray-500"><tr><th class="p-3">পণ্য</th><th class="p-3">পরিমাণ</th><th class="p-3 text-right">দর</th><th class="p-3 text-right">মোট</th></tr></thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($order->items as $item)
                        <tr><td class="p-3">{{ $item->displayName() }}</td><td class="p-3">{{ $item->quantity }} {{ $item->unit }}</td><td class="p-3 text-right">৳{{ number_format($item->unit_price, 2) }}</td><td class="p-3 text-right">৳{{ number_format($item->line_total, 2) }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="space-y-4">
            <div class="card space-y-1 p-4 text-sm">
                <p class="flex justify-between"><span>সাবটোটাল</span><span>৳{{ number_format($order->subtotal, 2) }}</span></p>
                @if($order->discount > 0)<p class="flex justify-between"><span>ছাড়</span><span>-৳{{ number_format($order->discount, 2) }}</span></p>@endif
                <p class="flex justify-between"><span>ডেলিভারি</span><span>৳{{ number_format($order->shipping_charge, 2) }}</span></p>
                <p class="flex justify-between border-t border-gray-100 pt-1 text-base font-bold"><span>মোট</span><span>৳{{ number_format($order->total, 2) }}</span></p>
                <p class="flex justify-between"><span>পরিশোধিত</span><span>৳{{ number_format($order->paid_amount, 2) }}</span></p>
                <p class="flex justify-between font-semibold text-red-600"><span>বাকি</span><span>৳{{ number_format($order->due_amount, 2) }}</span></p>
                @if(! empty($settings['invoice_shipping_note']))<p class="text-xs" style="color:#b45309">* {{ $settings['invoice_shipping_note'] }}</p>@endif
                <p class="pt-1 text-gray-500">পেমেন্ট: {{ $order->payment_method->label() }}</p>
                @php($orderPoints = app(\App\Services\PointService::class)->pointsForOrder($order))
                @if($orderPoints > 0 && ! $order->status->isClosedWithoutSale())
                    <p class="text-brand-700">🎁 {{ $order->status === \App\Enums\OrderStatus::Delivered ? 'এই অর্ডারে পেয়েছেন' : 'ডেলিভারির পর পাবেন' }}: {{ number_format($orderPoints) }} পয়েন্ট</p>
                @endif
            </div>
            <div class="card p-4 text-sm">
                <p class="font-semibold">ডেলিভারি</p>
                <p>{{ $order->shipping_name }} · {{ $order->shipping_phone }}</p>
                <p class="text-gray-600">{{ $order->shipping_address }}{{ $order->shipping_city ? ', '.$order->shipping_city : '' }}</p>
                @if($order->trackingUrl())
                    <p class="mt-2">Steadfast: <strong>{{ \App\Services\Courier\SteadfastService::STATUSES[$order->courier_status] ?? $order->courier_status }}</strong></p>
                    <a href="{{ $order->trackingUrl() }}" target="_blank" rel="noopener" class="mt-1 inline-block font-semibold text-brand-700 underline">ট্র্যাক করুন ({{ $order->courier_tracking_code }})</a>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
