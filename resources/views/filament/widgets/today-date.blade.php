<x-filament-widgets::widget>
    <x-filament::section>
        {{-- Inline styles: the admin panel uses Filament's prebuilt CSS, not the storefront Tailwind build. --}}
        <div style="display:flex;align-items:center;gap:1rem">
            <div style="display:flex;width:3rem;height:3rem;flex-shrink:0;align-items:center;justify-content:center;border-radius:.75rem;background:#fdf2f2;color:#800000">
                <x-filament::icon icon="heroicon-o-calendar-days" style="width:1.75rem;height:1.75rem" />
            </div>
            <div>
                <p style="font-size:.875rem;color:#6b7280;margin:0">আজ</p>
                <p style="font-size:1.25rem;font-weight:700;margin:0">{{ $day }}, {{ $date }}</p>
            </div>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
