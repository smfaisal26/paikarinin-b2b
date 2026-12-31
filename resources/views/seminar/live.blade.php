<x-app-layout title="লাইভ সেমিনার" description="Digital Skill-এর অনলাইন সেমিনারে জয়েন করুন।">
    <div class="mx-auto max-w-md">
        @if($seminar)
            <section class="ds-hero mb-5">
                <span class="ds-pill">{{ $seminar->isOpen() ? '🔴 এখন জয়েন করা যাবে' : 'আসন্ন সেমিনার' }}</span>
                <h1 class="mt-3">{{ $seminar->title }}</h1>
                <div class="mt-4 rounded-2xl bg-amber-100 px-4 py-3 text-center font-bold text-amber-900">
                    <div class="text-xl"><{{ $seminar->starts_at->translatedFormat('l, j F Y') }}</div>
                    <div class="text-2xl">⏰ {{ $seminar->starts_at->translatedFormat('A g:i') }}</div>
                </div>
            </section>
        @endif

        @if($seminar?->isOpen())
            <form method="POST" action="{{ route('seminar.join') }}" class="card p-6">
                @csrf
                <x-field name="phone" label="রেজিস্ট্রেশনের মোবাইল নাম্বার *" type="tel" :value="session('seminar_phone')" required maxlength="20" inputmode="tel" autocomplete="tel" placeholder="01XXXXXXXXX" />
                <button class="btn-primary w-full">সেমিনারে জয়েন করুন</button>
                <p class="mt-3 text-center text-sm text-gray-500">নাম্বার দিলে Google Meet খুলে যাবে।</p>
            </form>
        @else
            <div class="card p-10 text-center">
                @if($seminar)
                    <p class="font-semibold">সেমিনার এখনো শুরু হয়নি</p>
                    <p class="mt-2 text-gray-600">শুরুর {{ \App\Models\Seminar::OPENS_MINUTES_BEFORE }} মিনিট আগে এই পেজেই জয়েন করার বাটন আসবে।</p>
                @else
                    <p class="font-semibold">এখন কোনো সেমিনার নেই</p>
                    <p class="mt-2 text-gray-600">পরের সেমিনারের সময় ঠিক হলে এখানে দেখা যাবে।</p>
                @endif
            </div>
        @endif
        <p class="mt-3 text-center text-sm">রেজিস্ট্রেশন করেননি? <a href="{{ route('seminar.create') }}" class="font-semibold underline">ফ্রি রেজিস্ট্রেশন করুন</a></p>
    </div>
</x-app-layout>
