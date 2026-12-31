<x-app-layout title="রেজিস্ট্রেশন সম্পন্ন">
    <div class="mx-auto max-w-md">
        <div class="card p-10 text-center">
            <p class="text-5xl">✅</p>
            <h1 class="mt-3 text-2xl font-bold">রেজিস্ট্রেশন সম্পন্ন হয়েছে</h1>
            <p class="mt-2 text-gray-600">ধন্যবাদ! সেমিনারের সময় ও Google Meet লিংক আপনার WhatsApp নাম্বারে জানানো হবে।</p>
            @if($isLive)
                <a href="{{ route('seminar.live') }}" class="btn-accent mt-6 w-full">🔴 সেমিনার চলছে, এখনই জয়েন করুন</a>
            @endif
            <p class="mt-6 font-semibold">আমাদের ফেইজবুক গ্রুপে যুক্ত থাকুন</p>
            <a href="https://www.facebook.com/groups/digitalskill27/" target="_blank" rel="noopener" class="btn-primary mt-3 w-full">ফেইজবুক গ্রুপে যোগ দিন</a>
        </div>
    </div>
</x-app-layout>
