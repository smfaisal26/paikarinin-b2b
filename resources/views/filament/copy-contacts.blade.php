{{-- Inline styles: the admin panel's ready-made CSS has no utility classes of ours. --}}
<div x-data="{
        copied: null,
        async copy(which) {
            const box = this.$refs[which];
            try {
                await navigator.clipboard.writeText(box.value);
            } catch (e) {
                box.focus();
                box.select();
                if (! document.execCommand('copy')) return;
            }
            this.copied = which;
            setTimeout(() => this.copied = null, 2000);
        },
    }" style="display: grid; gap: 1.25rem">
    @foreach (['all' => 'নাম, মোবাইল ও ইমেইল', 'phones' => 'শুধু মোবাইল নম্বর'] as $key => $label)
        <div style="display: grid; gap: .5rem">
            <div style="display: flex; align-items: center; justify-content: space-between; gap: .75rem">
                <strong>{{ $label }}</strong>
                <x-filament::button size="sm" icon="heroicon-o-clipboard-document" x-on:click="copy('{{ $key }}')">
                    <span x-text="copied === '{{ $key }}' ? 'কপি হয়েছে' : 'কপি করুন'">কপি করুন</span>
                </x-filament::button>
            </div>
            <textarea x-ref="{{ $key }}" readonly rows="{{ $key === 'all' ? 6 : 4 }}" aria-label="{{ $label }}"
                style="width: 100%; padding: .6rem .75rem; border: 1px solid rgba(128, 128, 128, .4); border-radius: .5rem; background: transparent; font-size: .875rem; white-space: pre; overflow: auto">{{ $$key }}</textarea>
        </div>
    @endforeach
</div>
