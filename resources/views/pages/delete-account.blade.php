<x-app-layout title="অ্যাকাউন্ট মুছুন">
    @php($email = $settings['site_email'] ?: 'support@paikarinin.com')
    @php($phone = $settings['site_phone'] ?: '01619116133')
    <div class="mx-auto max-w-3xl space-y-6">
        <article class="card space-y-4 p-6 text-sm leading-7 text-gray-700">
            <h1 class="text-2xl font-bold text-gray-900">Paikarinin অ্যাকাউন্ট মুছে ফেলা</h1>
            <p>Paikarinin.com ওয়েবসাইট বা Paikarinin অ্যাপের অ্যাকাউন্ট আপনি যেকোনো সময় নিজে মুছে ফেলতে পারেন।</p>

            <h2 class="pt-2 text-lg font-bold text-gray-900">কীভাবে মুছবেন</h2>
            <ul class="space-y-1" style="list-style:decimal;padding-left:1.25rem">
                <li><strong>ওয়েবসাইট থেকে:</strong> paikarinin.com-এ লগইন করে এই পেজে (paikarinin.com/account/delete) আসুন। পাসওয়ার্ড দিয়ে "অ্যাকাউন্ট মুছে ফেলুন" চাপুন।</li>
                <li><strong>অ্যাপ থেকে:</strong> অ্যাপে লগইন করে প্রোফাইল থেকে "অ্যাকাউন্ট মুছুন" অপশন ব্যবহার করুন।</li>
                <li><strong>লগইন করতে না পারলে:</strong> যে ইমেইল বা মোবাইল দিয়ে অ্যাকাউন্ট খুলেছিলেন, সেখান থেকে <a href="mailto:{{ $email }}?subject=Account%20delete" class="font-semibold text-brand-700">{{ $email }}</a>-এ ইমেইল করুন বা {{ $phone }} নাম্বারে ফোন করুন। যাচাইয়ের পর ৭ দিনের মধ্যে অ্যাকাউন্ট মুছে দেওয়া হবে।</li>
            </ul>

            <h2 class="pt-2 text-lg font-bold text-gray-900">যা মুছে যাবে</h2>
            <ul class="space-y-1" style="list-style:disc;padding-left:1.25rem">
                <li>নাম, দোকান বা ব্যবসার নাম, ইমেইল, মোবাইল নাম্বার, ঠিকানা আর পাসওয়ার্ড, সাথে সাথে।</li>
                <li>সব লগইন সেশন, অ্যাপের লগইনসহ। এরপর আর এই অ্যাকাউন্টে ঢোকা যাবে না।</li>
                <li>অব্যবহৃত পয়েন্ট আর রেফারেল ওয়ালেটের টাকা আর ব্যবহার করা যাবে না। দরকার হলে মোছার আগে ওয়ালেটের টাকা তুলে নিন।</li>
            </ul>

            <h2 class="pt-2 text-lg font-bold text-gray-900">যা রেখে দেওয়া হবে</h2>
            <p>অর্ডার, ইনভয়েস আর পেমেন্টের রেকর্ড হিসাব রাখা আর আইনগত কারণে রেখে দেওয়া হয়। এগুলো থেকে আপনার নাম, ইমেইল আর মোবাইল সরিয়ে দেওয়া হয়। তবে পুরনো অর্ডারে ডেলিভারির ঠিকানা আর প্রাপকের নাম ইনভয়েসের অংশ হিসেবে থেকে যায়। বিস্তারিত দেখুন <a href="{{ route('privacy') }}" class="font-semibold text-brand-700">প্রাইভেসি পলিসি</a>-তে।</p>
        </article>

        <section class="card space-y-4 p-6 text-sm">
            @if($user && $user->isCustomer())
                <h2 class="text-lg font-bold text-gray-900">আপনার অ্যাকাউন্ট মুছে ফেলুন</h2>
                <p>লগইন করা আছেন: <strong>{{ $user->name }}</strong> ({{ $user->email }})</p>
                <p style="color:#b91c1c">এটা ফেরানো যাবে না। মুছে ফেলার পর একই ইমেইল দিয়ে নতুন করে রেজিস্ট্রেশন করতে হবে।</p>
                <form method="POST" action="{{ route('account.destroy') }}" class="space-y-4">
                    @csrf @method('DELETE')
                    <x-field name="password" label="পাসওয়ার্ড দিয়ে নিশ্চিত করুন" type="password" required />
                    <label class="flex items-start gap-2"><input type="checkbox" name="confirm" value="1" class="mt-1"> <span>আমি বুঝেছি, আমার অ্যাকাউন্ট স্থায়ীভাবে মুছে যাবে।</span></label>
                    @error('confirm')<p class="error">{{ $message }}</p>@enderror
                    <button class="btn-primary" style="background:#b91c1c">অ্যাকাউন্ট মুছে ফেলুন</button>
                </form>
            @elseif($user)
                <p>স্টাফ বা এডমিন অ্যাকাউন্ট এখান থেকে মোছা যায় না।</p>
            @else
                <h2 class="text-lg font-bold text-gray-900">অ্যাকাউন্ট মুছতে লগইন করুন</h2>
                <p>লগইন করলে এই পেজেই মুছে ফেলার অপশন পাবেন।</p>
                <a href="{{ route('login') }}" class="btn-primary inline-block">লগইন করুন</a>
            @endif
        </section>
    </div>
</x-app-layout>
