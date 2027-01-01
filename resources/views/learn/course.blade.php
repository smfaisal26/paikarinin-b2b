<x-app-layout :title="$course->title">
    @include('learn._tabs')
    <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
        <div>
            <a href="{{ route('learn.index') }}" class="text-sm text-gray-500 hover:text-brand-700">← আমার স্কিল</a>
            <h1 class="text-2xl font-bold">{{ $course->title }}</h1>
            <p class="text-sm text-gray-600">
                @if($enrollment->expires_at) মেয়াদ শেষ: {{ $enrollment->expires_at->format('d M Y') }} @else মেয়াদ: আজীবন @endif
            </p>
        </div>
        <div class="card w-full px-5 py-3 sm:w-72">
            <p class="text-xs text-gray-500">শেখার অগ্রগতি</p>
            <p class="text-2xl font-bold text-brand-700">{{ $summary['percent'] }}%</p>
            <div class="mt-1 h-2 w-full overflow-hidden rounded-full bg-gray-100"><div class="h-2 rounded-full bg-brand-600" style="width: {{ $summary['percent'] }}%"></div></div>
            <p class="mt-1 text-xs text-gray-600">{{ $summary['done'] }}/{{ $summary['total'] }} ভিডিও সম্পন্ন</p>
        </div>
    </div>

    @if($enrollment->certificate_code && $enrollment->status === \App\Enums\EnrollmentStatus::Active)
        <div class="mb-4 rounded-lg bg-green-50 px-4 py-3 text-green-800">
            🎉 অভিনন্দন! আপনি কোর্সটি শেষ করেছেন। <a href="{{ route('certificates.show', $enrollment->certificate_code) }}" target="_blank" class="font-semibold underline">সার্টিফিকেট দেখুন / ডাউনলোড করুন</a>
        </div>
    @elseif($enrollment->completed_at)
        <div class="mb-4 rounded-lg bg-green-50 px-4 py-3 text-green-800">🎉 অভিনন্দন! আপনি কোর্সটি শেষ করেছেন।</div>
    @endif

    @if(! $enrollment->canLearn())
        <div class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-amber-800">{{ $enrollment->isExpired() ? 'কোর্সের মেয়াদ শেষ হয়ে গেছে।' : 'কোর্সটি এখনো চালু হয়নি।' }}</div>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="lg:col-span-2">
            <h2 class="mb-2 text-lg font-bold">ক্লাস</h2>
            <div class="space-y-2">
                @forelse($states as $s)
                    @php($day = $s['day'])
                    @php($open = $s['unlocked'] && $enrollment->canLearn())
                    <div class="card flex items-center gap-3 p-3 {{ $open ? '' : 'opacity-60' }}">
                        <span class="rounded-lg bg-brand-50 px-2 py-1 text-xs font-bold text-brand-700">{{ $day->label() }}</span>
                        <div class="min-w-0 flex-1">
                            <p class="font-medium">{{ $day->title }}</p>
                            <p class="text-xs text-gray-500">{{ $s['lessons_done'] }}/{{ $s['lessons_total'] }} ভিডিও @if($s['has_quiz']) · কুইজ: {{ $s['quiz_passed'] ? 'পাস ✅' : 'বাকি' }} @endif @if($day->hasAssignment()) · অ্যাসাইনমেন্ট @endif</p>
                        </div>
                        @if($s['complete'])
                            <span class="text-sm font-semibold text-green-700">✅ সম্পন্ন</span>
                        @elseif(! $s['unlocked'])
                            <span class="text-sm text-gray-500">🔒 লক</span>
                        @endif
                        @if($open)
                            <a href="{{ route('learn.day', [$enrollment, $day]) }}" class="{{ $s['complete'] ? 'btn-outline' : 'btn-primary' }} py-2 text-sm">{{ $s['complete'] ? 'আবার দেখুন' : 'শুরু করুন' }}</a>
                        @endif
                    </div>
                @empty
                    <p class="card p-4 text-sm text-gray-500">ক্লাস শীঘ্রই যোগ হবে।</p>
                @endforelse
            </div>
        </section>

        <aside class="space-y-6">
            @if($files->isNotEmpty() && $enrollment->canLearn())
                <section>
                    <h2 class="mb-2 text-lg font-bold">📎 প্রয়োজনীয় ফাইল</h2>
                    @foreach($files as $file)
                        <a href="{{ route('learn.file', [$enrollment, $file]) }}" class="card mb-2 block p-3 text-sm font-medium hover:text-brand-700">⬇️ {{ $file->title }}</a>
                    @endforeach
                </section>
            @endif
            <section>
                <h2 class="mb-2 text-lg font-bold">📢 নোটিশ</h2>
                @forelse($notices as $notice)
                    <div class="card mb-2 p-3">
                        <p class="font-semibold">{{ $notice->title }}</p>
                        <p class="text-xs text-gray-500">{{ $notice->created_at->format('d M Y') }}</p>
                        @if($notice->body)<p class="mt-1 whitespace-pre-line text-sm text-gray-700">{{ $notice->body }}</p>@endif
                    </div>
                @empty
                    <p class="card p-3 text-sm text-gray-500">কোনো নোটিশ নেই।</p>
                @endforelse
            </section>
        </aside>
    </div>
</x-app-layout>
