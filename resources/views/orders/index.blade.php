<x-app-layout title="আমার অর্ডার">
    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
        <h1 class="text-2xl font-bold">আমার অর্ডার</h1>
        <div class="card px-4 py-2 text-sm">
            মোট বাকি: <strong class="text-red-600">৳{{ number_format($due, 2) }}</strong>
            @if($user->credit_limit > 0) · ক্রেডিট লিমিট: ৳{{ number_format($user->credit_limit, 2) }}@endif
            @if($user->advance_balance > 0) · অগ্রিম জমা: ৳{{ number_format($user->advance_balance, 2) }} (পরের অর্ডারে কাটা যাবে)@endif
        </div>
    </div>
    @if($orders->isEmpty())
        <div class="card p-10 text-center text-gray-500">এখনো কোনো অর্ডার নেই।</div>
    @else
        <div class="space-y-3">
            @foreach($orders as $order)
                <a href="{{ route('orders.show', $order) }}" class="card flex flex-wrap items-center gap-3 p-4 hover:border-brand-500">
                    <div class="flex-1">
                        <p class="font-semibold">{{ $order->order_number }}</p>
                        <p class="text-sm text-gray-500">{{ $order->created_at->format('d M Y, h:i A') }}</p>
                    </div>
                    <x-status-badge :status="$order->status" />
                    <x-status-badge :status="$order->payment_status" />
                    <p class="w-32 text-right font-bold">৳{{ number_format($order->total, 2) }}</p>
                </a>
            @endforeach
        </div>
        <div class="mt-6">{{ $orders->links() }}</div>
    @endif
</x-app-layout>
