<x-auth-card title="মোবাইল নাম্বার ভেরিফাই করুন">
    @php($local = \App\Support\Phone::local($user->phone))
    <p class="text-gray-700">আপনার মোবাইলে (<strong>{{ $local ?: $user->phone }}</strong>) @if($sent) একটি ৬ সংখ্যার কোড SMS করা হয়েছে। কোডটি নিচে লিখে "ভেরিফাই করুন" চাপুন। @else একটি ৬ সংখ্যার কোড পেতে নিচের "কোড পাঠান" চাপুন। @endif</p>

    <form method="POST" action="{{ route('verification.otp') }}" class="mt-5">
        @csrf
        <x-field name="code" label="ভেরিফিকেশন কোড" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required autofocus />
        <button class="btn-primary w-full">ভেরিফাই করুন</button>
    </form>

    <form method="POST" action="{{ route('verification.send') }}" class="mt-5">
        @csrf
        <p class="mt-2 text-sm text-gray-500">কোড পাননি?
            @if ($cooldown > 0)
                {{ $cooldown }} সেকেন্ড পর আবার পাঠাতে পারবেন।
            @endif
        </p>
        <button class="btn-primary w-full mt-2">{{ $sent ? 'কোড আবার পাঠান' : 'কোড পাঠান' }}</button>
    </form>

    <details class="mt-5 text-sm">
        <summary class="text-brand-700 font-semibold">নাম্বার ভুল হয়েছে? বদলান</summary>
        <form method="POST" action="{{ route('verification.phone') }}" class="mt-2">
            @csrf
            <x-field name="phone" label="সঠিক মোবাইল নাম্বার" type="tel" :value="$local" required />
            <button class="btn-primary w-full">নাম্বার বদলে কোড পাঠান</button>
        </form>
    </details>
</x-auth-card>
