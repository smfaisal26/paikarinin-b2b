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
</x-app-layout>
