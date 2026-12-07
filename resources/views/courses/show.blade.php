<x-app-layout :title="$course->title">
    @include('learn._tabs')
    <div class="grid gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2">
            @if($course->imageUrl())
                <img src="{{ $course->imageUrl() }}" alt="{{ $course->title }}" class="mb-4 aspect-video w-full rounded-xl object-cover">
            @endif
            <h1 class="text-2xl font-bold">{{ $course->title }}</h1>
            @if($course->short_description)<p class="mt-1 text-gray-600">{{ $course->short_description }}</p>@endif
            @if($course->description)
                <div class="card mt-4 whitespace-pre-line p-4 text-gray-700">{{ $course->description }}</div>
            @endif

            <h2 class="mb-2 mt-6 text-lg font-bold">ক্লাসের তালিকা</h2>
            <div class="card divide-y divide-gray-100">
                @forelse($course->days as $day)
                    <div class="flex items-center gap-3 p-3">
                        <span class="rounded-lg bg-brand-50 px-2 py-1 text-xs font-bold text-brand-700">{{ $day->label() }}</span>
                        <span class="flex-1">{{ $day->title }}</span>
                        <span class="text-xs text-gray-500">{{ $day->lessons_count }}টি ভিডিও</span>
                    </div>
                @empty
                    <p class="p-4 text-sm text-gray-500">ক্লাস শীঘ্রই যোগ হবে।</p>
                @endforelse
            </div>
        </div>

        <aside>
            <div class="card sticky top-24 p-5">
                <p class="text-3xl font-bold text-brand-700">{{ $course->isFree() ? 'ফ্রি' : '৳'.number_format((float) $course->fee) }}</p>
                <p class="mt-1 text-sm text-gray-600">মেয়াদ: {{ $course->durationLabel() }} · {{ $course->days->count() }} দিনের ক্লাস</p>
                @if($course->makes_partner)
                    <p class="mt-3 rounded-lg bg-green-50 px-3 py-2 text-sm text-green-800">ভর্তি হলে আপনি পার্টনার হবেন: অর্ডার ও কোর্স রেফারেলে ৩ ধাপে কমিশন।</p>
                @endif

                <div class="mt-4">
                    @guest
                        <a href="{{ route('login') }}" class="btn-primary w-full">ভর্তি হতে লগইন করুন</a>
                        <p class="mt-2 text-center text-sm">অ্যাকাউন্ট নেই? <a href="{{ route('register') }}" class="font-semibold text-brand-700">রেজিস্টার করুন</a></p>
                    @else
                        @if($enrollment)
                            @if($enrollment->status === \App\Enums\EnrollmentStatus::Active)
                                <a href="{{ route('learn.course', $enrollment) }}" class="btn-primary w-full">ক্লাসে যান</a>
                            @else
                                <p class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800">আপনার আবেদন জমা আছে। পেমেন্ট যাচাই হলে কোর্স চালু হবে।</p>
                            @endif
                        @elseif(! auth()->user()->isCustomer())
                            <p class="text-sm text-gray-500">শুধু কাস্টমার অ্যাকাউন্ট দিয়ে ভর্তি হওয়া যায়।</p>
                        @elseif(! auth()->user()->hasVerifiedEmail())
                            <p class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800">ভর্তি হতে আগে ইমেইল ভেরিফাই করুন। <a href="{{ route('verification.notice') }}" class="font-semibold underline">বিস্তারিত</a></p>
                        @elseif($course->isFree())
                            <form method="POST" action="{{ route('courses.enroll', $course) }}">@csrf<button class="btn-primary w-full">ফ্রি ভর্তি হন</button></form>
                        @else
                            <form method="POST" action="{{ route('courses.enroll', $course) }}" class="space-y-3">
                                @csrf
                                <div class="rounded-lg bg-gray-50 p-3 text-sm">
                                    <p class="whitespace-pre-line font-semibold">{{ $paymentNumbers }}</p>
                                    <p class="mt-2 text-gray-600">{{ $paymentInstructions }}</p>
                                </div>
                                <div>
                                    <label class="label">কোন মাধ্যমে পাঠিয়েছেন</label>
                                    <select name="payment_method" class="input" required>
                                        @foreach($methods as $key => $label)<option value="{{ $key }}" @selected(old('payment_method') === $key)>{{ $label }}</option>@endforeach
                                    </select>
                                </div>
                                <div>
                                    <label class="label">যে নম্বর থেকে পাঠিয়েছেন</label>
                                    <input name="sender_number" value="{{ old('sender_number') }}" class="input" placeholder="01XXXXXXXXX" required>
                                </div>
                                <div>
                                    <label class="label">ট্রানজেকশন আইডি (TrxID)</label>
                                    <input name="trx_id" value="{{ old('trx_id') }}" class="input" placeholder="যেমন 8N7A6B5C4D" required>
                                </div>
                                <button class="btn-primary w-full">ভর্তির আবেদন করুন (৳{{ number_format((float) $course->fee) }})</button>
                            </form>
                        @endif
                    @endguest
                </div>
            </div>
        </aside>
    </div>
</x-app-layout>
