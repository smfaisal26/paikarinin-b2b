<x-app-layout title="লার্নিং অ্যান্ড আর্নিং">
    @if($onSkillSite ?? false)
        <section class="ds-hero mb-6">
            <span class="ds-pill">Paikarinin রিসেলার প্রোগ্রাম</span>
            <h1 class="mt-3">ডিজিটাল স্কিল শিখুন,<br>রিসেলার হয়ে আয় শুরু করুন</h1>
            <p class="mt-3">অনলাইনে পণ্য বিক্রি, ফেসবুক পেজ চালানো, কনটেন্ট আর মার্কেটিং: হাতে-কলমে শিখুন। কোর্স শেষে Paikarinin-এর পাইকারি পণ্য নিয়ে নিজের ব্যবসা শুরু করুন।</p>
            <div class="ds-steps">
                <div class="ds-step"><b>১. ভর্তি হন</b><span>আপনার পছন্দের কোর্স বেছে নিন</span></div>
                <div class="ds-step"><b>২. প্রতিদিন শিখুন</b><span>ভিডিও, কুইজ আর অ্যাসাইনমেন্ট</span></div>
                <div class="ds-step"><b>৩. সার্টিফিকেট</b><span>কোর্স শেষে অনলাইন সার্টিফিকেট</span></div>
                <div class="ds-step"><b>৪. আয় শুরু</b><span>রিসেলার হয়ে পাইকারি দামে বিক্রি</span></div>
            </div>
        </section>
    @endif
    @include('learn._tabs')
    <div class="mb-5">
        <h1 class="text-2xl font-bold">🎓 লার্নিং অ্যান্ড আর্নিং (Learning &amp; Earning)</h1>
        <p class="mt-1 text-sm text-gray-600">মাত্র ৯০ দিনের পরিকল্পিত প্রশিক্ষণের মাধ্যমে নিজের আয়ের সুযোগ তৈরি করার যাত্রা শুরু করুন।</p>
    </div>

    @if($courses->isEmpty())
        <div class="card p-10 text-center text-gray-500">শীঘ্রই নতুন কোর্স আসছে!</div>
    @else
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach($courses as $course)
                <a href="{{ route('courses.show', $course) }}" class="card flex flex-col overflow-hidden transition hover:shadow-md">
                    <div class="aspect-video bg-gray-100">
                        @if($course->imageUrl())
                            <img src="{{ $course->imageUrl() }}" alt="{{ $course->title }}" class="h-full w-full object-cover" loading="lazy">
                        @else
                            <div class="flex h-full items-center justify-center text-5xl">🎓</div>
                        @endif
                    </div>
                    <div class="flex flex-1 flex-col p-4">
                        <p class="text-lg font-semibold">{{ $course->title }}</p>
                        @if($course->short_description)<p class="mt-1 text-sm text-gray-600">{{ $course->short_description }}</p>@endif
                        <p class="mt-2 text-xs text-gray-500">{{ $course->days_count }} দিনের ক্লাস · {{ $course->lessons_count }}টি ভিডিও · মেয়াদ {{ $course->durationLabel() }}</p>
                        <p class="mt-auto pt-3 text-xl font-bold text-brand-700">{{ $course->isFree() ? 'ফ্রি' : '৳'.number_format((float) $course->fee) }}</p>
                    </div>
                </a>
            @endforeach
        </div>
    @endif
</x-app-layout>
