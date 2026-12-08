<x-app-layout title="চেকআউট">
    <h1 class="mb-4 text-2xl font-bold">চেকআউট</h1>
    <form method="POST" action="{{ route('checkout.place') }}" class="grid gap-6 lg:grid-cols-3">
        @csrf
        <div class="card p-5 lg:col-span-2">
            <h2 class="mb-4 font-bold">ডেলিভারি তথ্য</h2>
            <div class="grid gap-x-4 sm:grid-cols-2">
                <x-field name="shipping_name" label="প্রাপকের নাম / দোকান" :value="$user->business_name ?: $user->name" required />
                <x-field name="shipping_phone" label="মোবাইল" type="tel" :value="$user->phone" required />
                <x-field name="shipping_city" label="জেলা / শহর" :value="$user->city" />
                <div class="mb-4">
                    <label class="label" for="shipping_area">এলাকা</label>
                    <select id="shipping_area" name="shipping_area" class="input" data-shipping='@json($shipping)'>
                        <option value="inside_dhaka" @selected(old('shipping_area') === 'inside_dhaka')>ঢাকার ভেতরে (৳{{ $shipping['inside_dhaka'] }})</option>
                        <option value="outside_dhaka" @selected(old('shipping_area', 'outside_dhaka') === 'outside_dhaka')>ঢাকার বাইরে (৳{{ $shipping['outside_dhaka'] }})</option>
                    </select>
                </div>
            </div>
            <div class="mb-4">
                <label class="label" for="shipping_address">পূর্ণ ঠিকানা *</label>
                <textarea id="shipping_address" name="shipping_address" rows="2" class="input" required>{{ old('shipping_address', $user->address) }}</textarea>
                @error('shipping_address')<p class="error">{{ $message }}</p>@enderror
            </div>
            <div class="mb-4">
                <label class="label" for="customer_note">নোট (ঐচ্ছিক)</label>
                <textarea id="customer_note" name="customer_note" rows="2" class="input">{{ old('customer_note') }}</textarea>
            </div>

            <h2 class="mb-2 mt-2 font-bold">পেমেন্ট পদ্ধতি</h2>
            <div class="space-y-2">
                @foreach($methods as $m)
                    @php($disabled = $m === \App\Enums\PaymentMethod::Credit && $user->availableCredit() <= 0)
                    <label class="flex items-center gap-3 rounded-lg border border-gray-200 p-3 {{ $disabled ? 'opacity-50' : 'cursor-pointer hover:border-brand-500' }}">
                        <input type="radio" name="payment_method" value="{{ $m->value }}" @checked(old('payment_method', 'cod') === $m->value) @disabled($disabled) required>
                        <span>{{ $m->label() }}
                            @if($m === \App\Enums\PaymentMethod::Credit)
                                <span class="block text-xs text-gray-500">ব্যবহারযোগ্য ক্রেডিট: ৳{{ number_format($user->availableCredit(), 2) }}</span>
                            @endif
                        </span>
                    </label>
                @endforeach
                @error('payment_method')<p class="error">{{ $message }}</p>@enderror
            </div>
        </div>

        <div class="card h-fit p-5">
            <h2 class="mb-3 font-bold">অর্ডার সারাংশ</h2>
            <ul class="space-y-2 text-sm">
                @foreach($lines as $line)
                    <li class="flex justify-between gap-2"><span>{{ $line['product']->name }}@if($line['variant']) ({{ $line['variant']->name }})@endif × {{ $line['quantity'] }}</span><span>৳{{ number_format($line['line_total'], 2) }}</span></li>
                @endforeach
            </ul>
            <div class="mt-3 space-y-1 border-t border-gray-100 pt-3">
                <p class="flex justify-between"><span>সাবটোটাল</span><span>৳{{ number_format($subtotal, 2) }}</span></p>
                <p class="flex justify-between"><span>ডেলিভারি চার্জ</span><span data-ship>৳{{ number_format($shipping[old('shipping_area', 'outside_dhaka')], 2) }}</span></p>
                @if(! empty($settings['invoice_shipping_note']))<p class="text-xs" style="color:#b45309">* {{ $settings['invoice_shipping_note'] }}</p>@endif
                <p class="flex justify-between text-lg font-bold"><span>মোট</span><span data-grand data-subtotal="{{ $subtotal }}">৳{{ number_format($subtotal + $shipping[old('shipping_area', 'outside_dhaka')], 2) }}</span></p>
            </div>
            <button class="btn-accent mt-4 w-full">অর্ডার কনফার্ম করুন</button>
        </div>
    </form>
    <script>
        (() => {
            const sel = document.getElementById('shipping_area');
            const rates = JSON.parse(sel.dataset.shipping);
            const grand = document.querySelector('[data-grand]');
            const f = (n) => '৳' + Number(n).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            sel.addEventListener('change', () => {
                document.querySelector('[data-ship]').textContent = f(rates[sel.value]);
                grand.textContent = f(Number(grand.dataset.subtotal) + Number(rates[sel.value]));
            });
        })();
    </script>
</x-app-layout>
