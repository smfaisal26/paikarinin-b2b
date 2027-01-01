<x-auth-card :title="($onSkillSite ?? false) ? 'ফ্রি অ্যাকাউন্ট খুলুন' : 'পাইকারি অ্যাকাউন্ট খুলুন'">
    <form method="POST" action="{{ route('register') }}">
        @csrf
        <x-field name="name" label="আপনার নাম *" required autofocus />
        <x-field name="phone" label="মোবাইল নম্বর *" type="tel" placeholder="01XXXXXXXXX" required />
        <x-field name="email" label="ইমেইল *" type="email" required autocomplete="email" />
        <x-field name="city" label="জেলা / শহর" />
        <x-field name="reference_phone" label="রেফারেন্স মোবাইল নাম্বার (ঐচ্ছিক)" type="tel" placeholder="যিনি আপনাকে রেফার করেছেন, তার নাম্বার" :value="request('ref')" />
        <x-field name="password" label="পাসওয়ার্ড * (কমপক্ষে ৮ অক্ষর)" type="password" required autocomplete="new-password" />
        <x-field name="password_confirmation" label="পাসওয়ার্ড আবার লিখুন *" type="password" required autocomplete="new-password" />
        <button class="btn-primary w-full">রেজিস্টার করুন</button>
        @unless($onSkillSite ?? false)<p class="mt-3 text-xs text-gray-500">রেজিস্টারের পর ইমেইলে একটি লিংক যাবে। লিংকে ক্লিক করলেই পাইকারি দাম দেখতে পাবেন।</p>@endunless
    </form>
    <p class="mt-5 text-center text-sm">আগেই অ্যাকাউন্ট আছে? <a href="{{ route('login') }}" class="font-semibold text-brand-700">লগইন</a></p>
</x-auth-card>
