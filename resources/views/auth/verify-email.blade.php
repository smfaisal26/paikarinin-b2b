<x-auth-card title="ইমেইল ভেরিফাই করুন">
    <p class="text-gray-700">আপনার ইমেইলে (<strong>{{ auth()->user()->email }}</strong>) একটি ভেরিফিকেশন লিংক পাঠানো হয়েছে। লিংকে ক্লিক করলেই পাইকারি দাম দেখতে পাবেন।</p>
    <p class="mt-2 text-sm text-gray-500">ইমেইল না পেলে Spam ফোল্ডার দেখুন, অথবা নিচের বাটনে আবার পাঠান।</p>
    <form method="POST" action="{{ route('verification.send') }}" class="mt-5">
        @csrf
        <button class="btn-primary w-full">লিংক আবার পাঠান</button>
    </form>
</x-auth-card>
