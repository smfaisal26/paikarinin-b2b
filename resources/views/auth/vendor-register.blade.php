<x-auth-card title="ভেন্ডর হিসেবে যোগ দিন">
    <p class="mb-4 text-sm text-gray-600">Paikarinin.com-এ আপনার পণ্য বিক্রি করুন। রেজিস্ট্রেশনের সাথে সাথেই ভেন্ডর প্যানেল চালু হবে। আপনার দেওয়া পণ্য অনুমোদনের পর ওয়েবসাইটে দেখাবে।</p>
    <form method="POST" action="{{ route('vendor.register') }}">
        @csrf
        <x-field name="shop_name" label="দোকান / ব্যবসার নাম *" required autofocus />
        <x-field name="name" label="আপনার নাম *" required />
        <x-field name="phone" label="মোবাইল নম্বর *" type="tel" placeholder="01XXXXXXXXX" required />
        <x-field name="email" label="ইমেইল * (লগইনে লাগবে)" type="email" required autocomplete="email" />
        <x-field name="pickup_address" label="পণ্য পিকআপের ঠিকানা *" required />
        <x-field name="payout_details" label="পেমেন্ট নেওয়ার তথ্য (বিকাশ/নগদ/ব্যাংক)" />
        <x-field name="password" label="পাসওয়ার্ড * (কমপক্ষে ৮ অক্ষর)" type="password" required autocomplete="new-password" />
        <x-field name="password_confirmation" label="পাসওয়ার্ড আবার লিখুন *" type="password" required autocomplete="new-password" />
        <label class="mb-4 flex items-start gap-2 text-sm">
            <input type="checkbox" name="terms" value="1" class="mt-1" required @checked(old('terms'))>
            <span>আমি নিশ্চিত করছি যে দেওয়া তথ্য সঠিক এবং Paikarinin-এর কমিশন ও নিয়ম মেনে চলব।</span>
        </label>
        @error('terms')<p class="error">{{ $message }}</p>@enderror
        <button class="btn-primary w-full">ভেন্ডর রেজিস্টার করুন</button>
    </form>
    <p class="mt-5 text-center text-sm">আগেই ভেন্ডর অ্যাকাউন্ট আছে? <a href="{{ url('/vendor/login') }}" class="font-semibold text-brand-700">ভেন্ডর লগইন</a></p>
</x-auth-card>
