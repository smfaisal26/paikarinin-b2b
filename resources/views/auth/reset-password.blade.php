<x-auth-card title="নতুন পাসওয়ার্ড দিন">
    <form method="POST" action="{{ route('password.update') }}">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <x-field name="email" label="ইমেইল" type="email" :value="$email" required />
        <x-field name="password" label="নতুন পাসওয়ার্ড" type="password" required autocomplete="new-password" />
        <x-field name="password_confirmation" label="আবার লিখুন" type="password" required autocomplete="new-password" />
        <button class="btn-primary w-full">পাসওয়ার্ড সেভ করুন</button>
    </form>
</x-auth-card>
