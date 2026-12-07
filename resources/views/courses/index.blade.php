<x-app-layout title="কোর্স">
    @include('learn._tabs')
    <div class="mb-5">
        <h1 class="text-2xl font-bold">📚 আমাদের কোর্স</h1>
        <p class="mt-1 text-sm text-gray-600">কোর্সে ভর্তি হলে আপনি <strong>পার্টনার</strong> হবেন এবং ৩ ধাপে রেফারেল কমিশন পাবেন।</p>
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
