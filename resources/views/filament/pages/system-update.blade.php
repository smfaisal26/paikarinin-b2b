<x-filament-panels::page>
    <x-filament::section>
        @if($pending)
            <p style="font-weight:600">{{ count($pending) }}টি ডাটাবেস আপডেট বাকি আছে। উপরের "আপডেট চালান" বাটন চাপুন।</p>
            <ul style="margin-top:.5rem;font-size:.85rem;color:#6b7280">
                @foreach($pending as $m)<li>• {{ $m }}</li>@endforeach
            </ul>
        @else
            <p>✔ সব আপ-টু-ডেট। নতুন ফাইল আপলোডের পর এখানে এসে "আপডেট চালান" চাপলে ক্যাশও নতুন হবে।</p>
        @endif
    </x-filament::section>
</x-filament-panels::page>
