<x-filament-panels::page>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:1rem">
        @foreach([
            'ক্লাব ফান্ডে জমা' => '৳'.number_format($balance, 2),
            'ক্লাব মেম্বার' => $members.' জন',
            'এখন ভাগ করলে প্রত্যেকে পাবে' => '৳'.number_format($share, 2),
            'কোর্স ফি থেকে ফান্ডে যায়' => $percent.'%',
        ] as $label => $value)
            <x-filament::section>
                <p style="font-size:.85rem;opacity:.7">{{ $label }}</p>
                <p style="font-size:1.5rem;font-weight:700">{{ $value }}</p>
            </x-filament::section>
        @endforeach
    </div>

    @if($percent <= 0)
        <p>ক্লাব কমিশন এখনো ০%, তাই ফান্ডে টাকা জমছে না। <a href="{{ \App\Filament\Pages\ManageSettings::getUrl() }}" style="text-decoration:underline">সাইট সেটিংস › কোর্স ও পার্টনার</a> থেকে বসান।</p>
    @endif
    @if($paid)
        <p>✅ এই মাসের কমিশন ভাগ হয়ে গেছে। এখন যা জমছে, সেটা আগামী মাসে ভাগ করা যাবে।</p>
    @endif

    {{ $this->table }}

    <x-filament::section heading="আগের মাসগুলোর ভাগ">
        @forelse($history as $d)
            <p style="padding:.35rem 0">{{ $d->month }}: মোট ৳{{ number_format((float) $d->total, 2) }}, {{ $d->members_count }} জন, প্রত্যেকে ৳{{ number_format((float) $d->share, 2) }}</p>
        @empty
            <p style="opacity:.7">এখনো ভাগ হয়নি।</p>
        @endforelse
    </x-filament::section>
</x-filament-panels::page>
