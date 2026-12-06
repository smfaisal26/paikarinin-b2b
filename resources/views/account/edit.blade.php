<x-app-layout title="আমার অ্যাকাউন্ট">
    <h1 class="mb-5 text-2xl font-bold">আমার অ্যাকাউন্ট</h1>
    <div class="grid gap-6 lg:grid-cols-3">
        <div class="card p-5">
            <p class="text-sm text-gray-500">অ্যাকাউন্টের অবস্থা</p>
            <ul class="mt-2 space-y-1 text-sm">
                <li>ইমেইল: {!! $user->hasVerifiedEmail() ? '<span class="text-brand-700">✔ ভেরিফাইড</span>' : '<a href="'.route('verification.notice').'" class="text-accent-600 underline">ভেরিফাই বাকি</a>' !!}</li>
                <li>কাস্টমার গ্রুপ: <strong>{{ $user->pricingGroup()?->name ?? '—' }}</strong></li>
                <li>পাইকারি দাম: {{ $user->canViewPrices() ? 'দেখা যাবে' : 'এখনো নয়' }}</li>
            </ul>
        </div>

        <form method="POST" action="{{ route('account.update') }}" class="card p-5 lg:col-span-2">
            @csrf @method('PUT')
            <h2 class="mb-4 font-bold">প্রোফাইল</h2>
            <div class="grid gap-x-4 sm:grid-cols-2">
                <x-field name="name" label="নাম" :value="$user->name" required />
                <x-field name="business_name" label="ব্যবসার নাম" :value="$user->business_name" />
                <x-field name="phone" label="মোবাইল" type="tel" :value="$user->phone" required />
                <x-field name="city" label="জেলা / শহর" :value="$user->city" />
            </div>
            <div class="mb-4">
                <label class="label" for="address">ঠিকানা</label>
                <textarea id="address" name="address" rows="2" class="input">{{ old('address', $user->address) }}</textarea>
            </div>
            <button class="btn-primary">সেভ করুন</button>
        </form>

        <form method="POST" action="{{ route('account.password') }}" class="card p-5 lg:col-start-2 lg:col-span-2">
            @csrf @method('PUT')
            <h2 class="mb-4 font-bold">পাসওয়ার্ড পরিবর্তন</h2>
            <x-field name="current_password" label="বর্তমান পাসওয়ার্ড" type="password" required />
            <div class="grid gap-x-4 sm:grid-cols-2">
                <x-field name="password" label="নতুন পাসওয়ার্ড" type="password" required />
                <x-field name="password_confirmation" label="আবার লিখুন" type="password" required />
            </div>
            <button class="btn-primary">পরিবর্তন করুন</button>
        </form>
    </div>

    @if($user->isCustomer())
        @php($wallet = app(\App\Services\WalletService::class))
        <section class="mt-6 grid gap-6 lg:grid-cols-3">
            <div class="card p-5">
                <p class="text-sm text-gray-500">💰 রেফারেল ওয়ালেট</p>
                <p class="mt-1 text-3xl font-bold text-brand-700">৳{{ number_format((float) $user->wallet_balance, 2) }}</p>
                <p class="mt-3 text-sm text-gray-600">কেউ রেজিস্ট্রেশনের সময় আপনার মোবাইল নাম্বার (<strong>{{ \App\Support\Phone::local($user->phone) ?? $user->phone }}</strong>) রেফারেন্স হিসেবে দিলে, তার প্রতিটি ডেলিভারি হওয়া অর্ডারে প্রতি ৳{{ number_format((float) $settings['referral_per_amount']) }}-এ ৳{{ number_format((float) $settings['referral_reward'], 2) }} আপনার ওয়ালেটে জমা হবে।</p>
                @if(\App\Support\Phone::local($user->phone))
                    <div class="mt-3 flex gap-2">
                        <input id="ref-link" class="input py-2 text-sm" readonly value="{{ route('register', ['ref' => \App\Support\Phone::local($user->phone)]) }}">
                        <button type="button" class="btn-outline shrink-0 px-3 py-2 text-sm" data-copy-input="ref-link" data-copied-label="✔">কপি</button>
                    </div>
                @endif
                <p class="mt-3 text-sm">আপনার রেফারে যোগ দিয়েছেন: <strong>{{ $user->referrals()->count() }}</strong> জন</p>
            </div>
            <div class="card p-5 lg:col-span-2">
                <h2 class="mb-3 font-bold">ওয়ালেটের হিসাব</h2>
                @forelse($user->hasMany(\App\Models\WalletTransaction::class)->latest()->limit(20)->get() as $tx)
                    <div class="flex items-center gap-3 border-t border-gray-100 py-2 text-sm first:border-0">
                        <div class="flex-1"><p class="font-medium">{{ $tx->typeLabel() }}</p><p class="text-xs text-gray-500">{{ $tx->created_at->format('d M Y') }} · {{ $tx->note }}</p></div>
                        <p class="font-bold {{ $tx->amount >= 0 ? 'text-green-700' : 'text-red-600' }}">{{ $tx->amount >= 0 ? '+' : '' }}৳{{ number_format((float) $tx->amount, 2) }}</p>
                    </div>
                @empty
                    <p class="text-sm text-gray-500">এখনো কোনো লেনদেন নেই।</p>
                @endforelse
            </div>
        </section>
    @endif
</x-app-layout>
