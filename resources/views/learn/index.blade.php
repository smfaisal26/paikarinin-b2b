<x-app-layout title="আমার স্কিল">
    @include('learn._tabs')
    <h1 class="mb-4 text-2xl font-bold">🎓 আমার স্কিল</h1>

    @if($notices->isNotEmpty())
        <section class="mb-6">
            <h2 class="mb-2 text-lg font-bold">📢 নোটিশ</h2>
            @foreach($notices as $notice)
                <div class="card mb-2 p-3">
                    <p class="font-semibold">{{ $notice->title }} <span class="text-xs font-normal text-gray-500">· {{ $notice->created_at->format('d M Y') }}{{ $notice->course ? ' · '.$notice->course->title : '' }}</span></p>
                    @if($notice->body)<p class="mt-1 whitespace-pre-line text-sm text-gray-700">{{ $notice->body }}</p>@endif
                </div>
            @endforeach
        </section>
    @endif

    @forelse($enrollments as $row)
        @php($e = $row['enrollment'])
        @php($sum = $row['summary'])
        <div class="card mb-3 flex flex-wrap items-center gap-4 p-4">
            <div class="min-w-0 flex-1">
                <p class="text-lg font-semibold">{{ $e->course->title }}</p>
                <p class="text-xs text-gray-500">
                    ভর্তি: {{ $e->created_at->format('d M Y') }}
                    @if($e->expires_at) · মেয়াদ শেষ: {{ $e->expires_at->format('d M Y') }} @if(! $e->isExpired())({{ (int) ceil(now()->diffInDays($e->expires_at)) }} দিন বাকি)@endif @endif
                </p>
                @if($e->status === \App\Enums\EnrollmentStatus::Active)
                    <div class="mt-2 h-2 w-full overflow-hidden rounded-full bg-gray-100"><div class="h-2 rounded-full bg-brand-600" style="width: {{ $sum['percent'] }}%"></div></div>
                    <p class="mt-1 text-xs text-gray-600">{{ $sum['done'] }}/{{ $sum['total'] }} ভিডিও সম্পন্ন ({{ $sum['percent'] }}%)@if($e->completed_at) · ✅ কোর্স সম্পন্ন @endif</p>
                @endif
                @if($e->admin_note && $e->status !== \App\Enums\EnrollmentStatus::Active)<p class="mt-1 text-xs text-gray-600">নোট: {{ $e->admin_note }}</p>@endif
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @if($e->isExpired())
                    <span class="inline-block rounded-full bg-gray-100 px-2.5 py-0.5 text-xs font-semibold text-gray-700">মেয়াদ শেষ</span>
                @else
                    <x-status-badge :status="$e->status" />
                @endif
                @if($e->certificate_code && $e->status === \App\Enums\EnrollmentStatus::Active)
                    <a href="{{ route('certificates.show', $e->certificate_code) }}" class="btn-outline py-2 text-sm" target="_blank">🏅 সার্টিফিকেট</a>
                @endif
                @if($e->canLearn())
                    <a href="{{ route('learn.course', $e) }}" class="btn-primary py-2 text-sm">ক্লাসে যান</a>
                @endif
            </div>
        </div>
    @empty
        <div class="card p-10 text-center text-gray-500">
            আপনি এখনো কোনো কোর্সে ভর্তি হননি।
            <div class="mt-3"><a href="{{ route('courses.index') }}" class="btn-primary">কোর্স দেখুন</a></div>
        </div>
    @endforelse
</x-app-layout>
