@php
    $tk = fn ($v) => ($v < 0 ? '-' : '').'৳'.number_format(abs((float) $v), 0);
    $fmt = fn ($v, $type) => match ($type) {
        'money' => $v === null ? '—' : $tk($v),
        'int' => number_format((float) $v),
        'pct' => $v.'%',
        default => e((string) $v),
    };
    $box = 'border:1px solid rgba(156,163,175,.35);border-radius:.75rem;padding:1rem';
    $th = 'text-align:left;padding:.5rem .6rem;font-weight:600;font-size:.8rem;color:#6b7280;border-bottom:1px solid rgba(156,163,175,.35);white-space:nowrap';
    $td = 'padding:.45rem .6rem;border-bottom:1px solid rgba(156,163,175,.18);font-size:.875rem';
@endphp
<x-filament-panels::page>
    {{-- Inline styles: the admin panel uses Filament's prebuilt CSS, not the storefront Tailwind build. --}}
    <style>
        @media print {
            .fi-sidebar, .fi-topbar, .pk-no-print { display: none !important; }
            .fi-main { padding: 0 !important; max-width: none !important; }
        }
        .pk-input { border:1px solid rgba(156,163,175,.5); border-radius:.5rem; padding:.4rem .6rem; background:transparent; color:inherit; font-size:.875rem }
        .pk-input option { color:#111 }
        .pk-chip { padding:.3rem .7rem; border-radius:999px; font-size:.8rem; border:1px solid rgba(156,163,175,.5); background:transparent; color:inherit; cursor:pointer }
        .pk-chip:hover { border-color:#800000; color:#800000 }
    </style>

    <div class="pk-no-print" style="{{ $box }};display:flex;flex-direction:column;gap:.75rem">
        <div style="display:flex;flex-wrap:wrap;gap:.75rem;align-items:flex-end">
            <label style="display:flex;flex-direction:column;gap:.25rem;font-size:.8rem;min-width:16rem">
                রিপোর্ট
                <select wire:model.live="report" class="pk-input">
                    @foreach ($reports as $key => $name)
                        <option value="{{ $key }}">{{ $name }}</option>
                    @endforeach
                </select>
            </label>
            <label style="display:flex;flex-direction:column;gap:.25rem;font-size:.8rem">
                শুরু
                <input type="date" wire:model.live="from" class="pk-input">
            </label>
            <label style="display:flex;flex-direction:column;gap:.25rem;font-size:.8rem">
                শেষ
                <input type="date" wire:model.live="to" class="pk-input">
            </label>
            <div style="display:flex;gap:.5rem;margin-left:auto">
                <x-filament::button color="gray" icon="heroicon-o-printer" x-on:click="window.print()">প্রিন্ট</x-filament::button>
                <x-filament::button icon="heroicon-o-arrow-down-tray" wire:click="downloadCsv">Excel (CSV)</x-filament::button>
            </div>
        </div>
        <div style="display:flex;flex-wrap:wrap;gap:.4rem">
            @foreach (['today' => 'আজ', 'yesterday' => 'গতকাল', '7' => 'গত ৭ দিন', 'month' => 'এই মাস', 'last_month' => 'গত মাস', 'year' => 'এই বছর'] as $key => $name)
                <button type="button" class="pk-chip" wire:click="setRange('{{ $key }}')">{{ $name }}</button>
            @endforeach
        </div>
    </div>

    <div style="{{ $box }}" wire:loading.class="opacity-50">
        <div style="display:flex;flex-wrap:wrap;justify-content:space-between;gap:.5rem;margin-bottom:.75rem">
            <p style="font-size:1.05rem;font-weight:700;margin:0">{{ $reports[$report] ?? '' }}</p>
            <p style="font-size:.85rem;color:#6b7280;margin:0">
                @if (in_array($report, ['dues', 'stock'], true))
                    আজ পর্যন্ত ({{ now()->format('d/m/Y') }})
                @else
                    {{ $d['from']->format('d/m/Y') }} — {{ $d['to']->format('d/m/Y') }}
                @endif
            </p>
        </div>

        @if ($d['type'] === 'pl')
            @php $s = $d['summary']; @endphp
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(9rem,1fr));gap:.75rem;margin-bottom:1rem">
                @foreach ([['অর্ডার', number_format($s['orders'])], ['বিক্রি হওয়া পিস', number_format($s['qty'])], ['নিট বিক্রি', $tk($s['net_sales'])], ['নিট লাভ', $tk($s['net_profit'])], ['মার্জিন', $s['margin'].'%'], ['ডেলিভারি হওয়া অর্ডারের বাকি', $tk($s['due'])]] as [$label, $value])
                    <div style="{{ $box }};padding:.75rem">
                        <p style="font-size:.75rem;color:#6b7280;margin:0">{{ $label }}</p>
                        <p style="font-size:1.2rem;font-weight:700;margin:0">{{ $value }}</p>
                    </div>
                @endforeach
            </div>
            <table style="width:100%;border-collapse:collapse;max-width:40rem">
                @foreach ($this->plLines($s) as [$label, $value, $strong])
                    <tr>
                        <td style="{{ $td }};{{ $strong ? 'font-weight:700' : '' }}">{{ $label }}</td>
                        <td style="{{ $td }};text-align:right;{{ $strong ? 'font-weight:700' : '' }};{{ $strong && $value < 0 ? 'color:#dc2626' : '' }}">{{ $tk($value) }}</td>
                    </tr>
                @endforeach
                @foreach ($d['expenses'] as $e)
                    <tr>
                        <td style="{{ $td }};padding-left:1.5rem;color:#6b7280">খরচ: {{ $e['category'] }}</td>
                        <td style="{{ $td }};text-align:right;color:#6b7280">{{ $tk($e['amount']) }}</td>
                    </tr>
                @endforeach
            </table>
            <p style="font-size:.8rem;color:#6b7280;margin:.75rem 0 0">
                ডেলিভারি চার্জ (৳{{ number_format($s['shipping'], 0) }}) লাভে ধরা হয়নি; কুরিয়ার খরচ এক্সপেন্সে লিখলে সেটা বাদ যাবে।
                শুধু ডেলিভারি সম্পন্ন অর্ডার ধরা হয়েছে, ডেলিভারির তারিখ অনুযায়ী। ডেলিভারির অপেক্ষায় থাকা অর্ডার লাভে আসবে ডেলিভারি হলে।
            </p>
            @if ($s['missing_cost'] > 0)
                <p style="font-size:.85rem;color:#dc2626;margin:.5rem 0 0">
                    সতর্কতা: {{ $s['missing_cost'] }}টি বিক্রির লাইনে পণ্যের ক্রয়মূল্য দেওয়া নেই, তাই লাভ আসলের চেয়ে বেশি দেখাচ্ছে। পণ্য এডিট করে "আমার ক্রয়মূল্য" দিন।
                </p>
            @endif
        @else
            <div style="overflow-x:auto">
                <table style="width:100%;border-collapse:collapse">
                    <thead>
                        <tr>
                            <th style="{{ $th }}">#</th>
                            @foreach ($d['columns'] as $key => [$label, $type])
                                <th style="{{ $th }};{{ $type === 'text' ? '' : 'text-align:right' }}">{{ $label }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($d['rows'] as $i => $row)
                            <tr>
                                <td style="{{ $td }};color:#9ca3af">{{ $i + 1 }}</td>
                                @foreach ($d['columns'] as $key => [$label, $type])
                                    <td style="{{ $td }};{{ $type === 'text' ? '' : 'text-align:right;white-space:nowrap' }};{{ $type === 'money' && ($row[$key] ?? 0) < 0 ? 'color:#dc2626' : '' }}">{!! $fmt($row[$key] ?? null, $type) !!}</td>
                                @endforeach
                            </tr>
                        @empty
                            <tr><td colspan="{{ count($d['columns']) + 1 }}" style="{{ $td }};text-align:center;color:#6b7280;padding:2rem">এই সময়ে কোনো তথ্য নেই</td></tr>
                        @endforelse
                    </tbody>
                    @if (count($d['rows']))
                        <tfoot>
                            <tr>
                                <td style="{{ $td }};font-weight:700">মোট</td>
                                @foreach ($d['columns'] as $key => [$label, $type])
                                    <td style="{{ $td }};font-weight:700;{{ $type === 'text' ? '' : 'text-align:right;white-space:nowrap' }}">{!! array_key_exists($key, $d['totals']) ? $fmt($d['totals'][$key], $type) : '' !!}</td>
                                @endforeach
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        @endif
    </div>
</x-filament-panels::page>
