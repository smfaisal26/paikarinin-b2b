<x-auth-card title="লগইন">
    <form method="POST" action="{{ route('login') }}">
        @csrf
        @if($onSkillSite ?? false)<p class="mb-4 text-sm text-gray-600">Paikarinin.com-এ আগে থেকে অ্যাকাউন্ট থাকলে সেই মোবাইল নম্বর ও পাসওয়ার্ড দিয়েই লগইন করুন।</p>@endif
        <x-field name="email" label="মোবাইল নম্বর বা ইমেইল" required autofocus autocomplete="username" autocapitalize="none" />
        <x-field name="password" label="পাসওয়ার্ড" type="password" required autocomplete="current-password" />
        <div class="mb-4 flex items-center justify-between text-sm">
            <label class="flex items-center gap-2"><input type="checkbox" name="remember" class="rounded"> মনে রাখুন</label>
            <a href="{{ route('password.request') }}" class="text-brand-700 hover:underline">পাসওয়ার্ড ভুলে গেছেন?</a>
        </div>
        <button class="btn-primary w-full">লগইন</button>
    </form>
    <p class="mt-5 text-center text-sm">অ্যাকাউন্ট নেই? <a href="{{ route('register') }}" class="font-semibold text-brand-700">রেজিস্টার করুন</a></p>
</x-auth-card>
