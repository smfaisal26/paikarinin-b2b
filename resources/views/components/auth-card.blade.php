@props(['title'])
<x-app-layout :title="$title">
    <div class="mx-auto max-w-md">
        <div class="card p-6 sm:p-8">
            <h1 class="mb-5 text-2xl font-bold">{{ $title }}</h1>
            @if(($onSkillSite ?? false) && request()->routeIs('login', 'register'))
                <p class="-mt-3 mb-4 rounded-lg bg-brand-50 px-3 py-2 text-sm text-brand-800">Paikarinin.com-এ অ্যাকাউন্ট থাকলে সেটা দিয়েই লগইন করুন, নতুন অ্যাকাউন্ট লাগবে না।</p>
            @endif
            {{ $slot }}
        </div>
    </div>
</x-app-layout>
