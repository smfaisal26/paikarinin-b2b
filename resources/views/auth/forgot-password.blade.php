<x-auth-card title="পাসওয়ার্ড রিসেট">
    <p class="mb-4 text-sm text-gray-600">আপনার ইমেইল দিন, রিসেট লিংক পাঠানো হবে।</p>
    <form method="POST" action="{{ route('password.email') }}">
        @csrf
        <x-field name="email" label="ইমেইল" type="email" required autofocus />
        <button class="btn-primary w-full">রিসেট লিংক পাঠান</button>
    </form>
</x-auth-card>
