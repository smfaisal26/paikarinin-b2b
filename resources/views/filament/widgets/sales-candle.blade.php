@php
    $tk = fn ($v) => '৳'.number_format($v, 0);
    $short = fn ($v) => $v >= 100000 ? round($v / 100000, 1).'লা' : ($v >= 1000 ? round($v / 1000, 1).'হা' : (string) round($v));
@endphp
<x-filament-widgets::widget>
    <x-filament::section>
        {{-- Inline styles: the admin panel uses Filament's prebuilt CSS, not the storefront Tailwind build. --}}
        <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.5rem;margin-bottom:.5rem">
            <div>
                <p style="font-size:1rem;font-weight:700;margin:0">সেলস ক্যান্ডেল</p>
                <p style="font-size:.8rem;color:#6b7280;margin:0">
                    প্রতিটি ক্যান্ডেল = এক {{ $period === 'month' ? 'মাস' : 'সপ্তাহ (শনি–শুক্র)' }}। শুরু/শেষ দিনের বিক্রি = বডি, সেরা/সবচেয়ে কম দিন = দাগ।
                    <span style="color:#16a34a">সবুজ</span> = বাড়ছে, <span style="color:#dc2626">লাল</span> = কমছে।
                </p>
            </div>
            <div style="display:flex;gap:.25rem">
                @foreach (['week' => 'সাপ্তাহিক', 'month' => 'মাসিক'] as $key => $name)
                    <button type="button" wire:click="setPeriod('{{ $key }}')"
                        style="padding:.3rem .75rem;border-radius:.5rem;font-size:.8rem;border:1px solid {{ $period === $key ? '#800000' : '#d1d5db' }};background:{{ $period === $key ? '#800000' : 'transparent' }};color:{{ $period === $key ? '#fff' : 'inherit' }}">{{ $name }}</button>
                @endforeach
            </div>
        </div>

        <svg viewBox="0 0 {{ $w }} {{ $h }}" style="width:100%;height:auto;display:block" role="img" aria-label="সেলস ক্যান্ডেল চার্ট">
            @foreach ($ticks as $t)
                <line x1="{{ $pad['l'] }}" x2="{{ $w - $pad['r'] }}" y1="{{ $t['y'] }}" y2="{{ $t['y'] }}" stroke="#9ca3af" stroke-opacity=".25" />
                <text x="{{ $pad['l'] - 6 }}" y="{{ $t['y'] + 4 }}" text-anchor="end" font-size="11" fill="#6b7280">{{ $short($t['v']) }}</text>
            @endforeach
            @foreach ($bars as $b)
                @php $c = $b['up'] ? '#16a34a' : '#dc2626'; @endphp
                <g>
                    <title>{{ $b['label'] }} — মোট {{ $tk($b['total']) }} ({{ $b['days'] }} দিন)
শুরু {{ $tk($b['open']) }} · শেষ {{ $tk($b['close']) }}
সর্বোচ্চ {{ $tk($b['high']) }} · সর্বনিম্ন {{ $tk($b['low']) }}</title>
                    <line x1="{{ $b['x'] }}" x2="{{ $b['x'] }}" y1="{{ $b['yHigh'] }}" y2="{{ $b['yLow'] }}" stroke="{{ $c }}" stroke-width="2" />
                    <rect x="{{ $b['x'] - $b['bw'] / 2 }}" y="{{ $b['yTop'] }}" width="{{ $b['bw'] }}" height="{{ $b['bh'] }}" rx="2" fill="{{ $c }}" />
                    <text x="{{ $b['x'] }}" y="{{ $h - 10 }}" text-anchor="middle" font-size="11" fill="#6b7280">{{ $b['label'] }}</text>
                </g>
            @endforeach
        </svg>
        <p style="font-size:.8rem;color:#6b7280;margin:.25rem 0 0">মোট বিক্রি (এই ১২ {{ $period === 'month' ? 'মাসে' : 'সপ্তাহে' }}): <b>{{ $tk($total) }}</b> · ক্যান্ডেলের উপর মাউস রাখলে বিস্তারিত দেখাবে</p>
    </x-filament::section>
</x-filament-widgets::widget>
