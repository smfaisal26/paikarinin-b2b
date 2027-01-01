<x-app-layout :title="$day->label().': '.$day->title">
    <div class="mx-auto max-w-4xl">
    <div class="mb-5">
        <a href="{{ route('learn.course', $enrollment) }}" class="text-sm text-gray-500 hover:text-brand-700">← {{ $enrollment->course->title }}</a>
        <h1 class="text-2xl font-bold"><span class="text-brand-700">{{ $day->label() }}</span> · {{ $day->title }}</h1>
        @if($day->description)<p class="mt-1 whitespace-pre-line text-gray-600">{{ $day->description }}</p>@endif
        <p class="mt-2 text-sm text-gray-600">প্রতিটি ভিডিও অন্তত {{ $completePercent }}% দেখলে সম্পন্ন হবে। টেনে সামনে নিলে গোনা হবে না।</p>
    </div>

    <div class="space-y-6">
        @foreach($day->lessons as $lesson)
            @php($p = $progress->get($lesson->id))
            <section class="card overflow-hidden" data-lesson
                     data-youtube="{{ $lesson->youtube_id }}"
                     data-url="{{ route('learn.progress', [$enrollment, $lesson]) }}"
                     data-completed="{{ $p?->completed_at ? 1 : 0 }}">
                <div class="aspect-video bg-black"><div id="player-{{ $lesson->id }}" class="h-full w-full"></div></div>
                <div class="flex flex-wrap items-center gap-3 p-4">
                    <p class="flex-1 font-semibold">{{ $loop->iteration }}. {{ $lesson->title }}</p>
                    <div class="w-40">
                        <div class="h-2 w-full overflow-hidden rounded-full bg-gray-100"><div class="h-2 rounded-full bg-brand-600" data-bar style="width: {{ (int) ($p->percent ?? 0) }}%"></div></div>
                        <p class="mt-1 text-right text-xs text-gray-600" data-label>{{ $p?->completed_at ? '✅ সম্পন্ন' : ((int) ($p->percent ?? 0)).'% দেখা হয়েছে' }}</p>
                    </div>
                </div>
            </section>
        @endforeach

        @if($day->files->isNotEmpty())
            <section>
                <h2 class="mb-2 text-lg font-bold">📎 এই ক্লাসের ফাইল</h2>
                <div class="flex flex-wrap gap-2">
                    @foreach($day->files as $file)
                        <a href="{{ route('learn.file', [$enrollment, $file]) }}" class="btn-outline py-2 text-sm">⬇️ {{ $file->title }}</a>
                    @endforeach
                </div>
            </section>
        @endif

        @if($day->questions->isNotEmpty())
            <section class="card p-4">
                <h2 class="text-lg font-bold">📝 কুইজ</h2>
                <p class="text-sm text-gray-600">পাস মার্ক {{ $day->quiz_pass_percent }}%। @if($day->quiz_required) পাস করলে পরের ক্লাস খুলবে। @endif</p>
                @if($lastAttempt)
                    <p class="mt-2 rounded-lg px-3 py-2 text-sm {{ $lastAttempt->passed ? 'bg-green-50 text-green-800' : 'bg-amber-50 text-amber-800' }}">
                        শেষ চেষ্টা: {{ $lastAttempt->score }}/{{ $lastAttempt->total }} ({{ $lastAttempt->percent }}%) · {{ $lastAttempt->passed ? 'পাস ✅' : 'ফেল, আবার চেষ্টা করুন' }}
                    </p>
                @endif
                @if(! $state['quiz_passed'])
                    <form method="POST" action="{{ route('learn.quiz', [$enrollment, $day]) }}" class="mt-3 space-y-4">
                        @csrf
                        @foreach($day->questions as $q)
                            <fieldset>
                                <legend class="font-medium">{{ $loop->iteration }}. {{ $q->question }}</legend>
                                <div class="mt-1 space-y-1">
                                    @foreach($q->options as $i => $option)
                                        <label class="flex items-center gap-2 rounded-lg px-2 py-1 hover:bg-gray-50">
                                            <input type="radio" name="answers[{{ $q->id }}]" value="{{ $i }}" required>
                                            <span>{{ is_array($option) ? ($option['text'] ?? '') : $option }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            </fieldset>
                        @endforeach
                        <button class="btn-primary">উত্তর জমা দিন</button>
                    </form>
                @endif
            </section>
        @endif

        @if($day->hasAssignment())
            <section class="card p-4">
                <h2 class="text-lg font-bold">📂 অ্যাসাইনমেন্ট: {{ $day->assignment_title }}</h2>
                @if($day->assignment_instructions)<p class="mt-1 whitespace-pre-line text-sm text-gray-700">{{ $day->assignment_instructions }}</p>@endif
                @foreach($submissions as $sub)
                    <div class="mt-3 rounded-lg bg-gray-50 p-3 text-sm">
                        <p class="text-xs text-gray-500">জমা: {{ $sub->created_at->format('d M Y, h:i A') }} · {{ $sub->status === 'reviewed' ? 'দেখা হয়েছে' : 'রিভিউ বাকি' }}@if($sub->marks !== null) · নম্বর: {{ $sub->marks }} @endif</p>
                        @if($sub->body)<p class="mt-1 whitespace-pre-line">{{ $sub->body }}</p>@endif
                        @if($sub->feedback)<p class="mt-1 text-brand-800">মন্তব্য: {{ $sub->feedback }}</p>@endif
                    </div>
                @endforeach
                <form method="POST" action="{{ route('learn.assignment', [$enrollment, $day]) }}" enctype="multipart/form-data" class="mt-3 space-y-3">
                    @csrf
                    <textarea name="body" rows="4" class="input" placeholder="আপনার উত্তর লিখুন...">{{ old('body') }}</textarea>
                    <input type="file" name="file" class="block text-sm">
                    <p class="text-xs text-gray-500">ফাইল (ঐচ্ছিক): PDF, ছবি, Word, Excel, সর্বোচ্চ ১০MB</p>
                    <button class="btn-primary">জমা দিন</button>
                </form>
            </section>
        @endif

        <div class="flex justify-between gap-3">
            <a href="{{ route('learn.course', $enrollment) }}" class="btn-outline">সব ক্লাস</a>
            @if($next)
                @if($next['unlocked'])
                    <a href="{{ route('learn.day', [$enrollment, $next['day']]) }}" class="btn-primary">পরের ক্লাস: {{ $next['day']->label() }} →</a>
                @else
                    <span class="btn-outline cursor-not-allowed opacity-60">🔒 {{ $next['day']->label() }}: এই ক্লাস শেষ করলে খুলবে</span>
                @endif
            @endif
        </div>
    </div>
    </div>

    @push('scripts')
    <script>
    (function () {
        const token = document.querySelector('meta[name="csrf-token"]').content;
        const boxes = Array.from(document.querySelectorAll('[data-lesson]'));
        if (!boxes.length) return;

        function send(box, state, force) {
            const now = Date.now();
            if (!force && now - state.lastSent < 10000) return;
            if (!state.pending.size) return;
            state.lastSent = now;
            const seconds = Array.from(state.pending).slice(0, 900);
            seconds.forEach(s => state.pending.delete(s));
            const retry = () => seconds.forEach(s => state.pending.add(s)); // bad network: count them next time
            const duration = Math.round(state.player.getDuration ? state.player.getDuration() : 0) || null;
            fetch(box.dataset.url, {
                method: 'POST',
                keepalive: true,
                headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token},
                body: JSON.stringify({seconds: seconds, duration: duration}),
            }).then(r => r.ok ? r.json() : null).then(data => {
                if (!data) return retry();
                box.querySelector('[data-bar]').style.width = data.percent + '%';
                box.querySelector('[data-label]').textContent = data.completed ? '✅ সম্পন্ন' : data.percent + '% দেখা হয়েছে';
                if (data.completed && box.dataset.completed !== '1') {
                    box.dataset.completed = '1';
                    if (boxes.every(b => b.dataset.completed === '1')) {
                        setTimeout(() => window.location.reload(), 1500);
                    }
                }
            }).catch(retry);
        }

        window.onYouTubeIframeAPIReady = function () {
            boxes.forEach(function (box) {
                const state = {pending: new Set(), last: -1, lastSent: 0, player: null};
                state.player = new YT.Player(box.querySelector('[id^="player-"]').id, {
                    videoId: box.dataset.youtube,
                    playerVars: {rel: 0, modestbranding: 1, playsinline: 1},
                    events: {
                        onStateChange: function (e) {
                            if (e.data === YT.PlayerState.PAUSED || e.data === YT.PlayerState.ENDED) send(box, state, true);
                        },
                    },
                });
                window.addEventListener('pagehide', () => send(box, state, true));
                setInterval(function () {
                    const p = state.player;
                    if (box.dataset.completed === '1' || !p.getPlayerState || p.getPlayerState() !== YT.PlayerState.PLAYING) return;
                    const sec = Math.floor(p.getCurrentTime());
                    const gap = sec - state.last;
                    if (state.last >= 0 && gap > 1 && gap <= 3) {
                        for (let s = state.last + 1; s < sec; s++) state.pending.add(s);
                    }
                    state.pending.add(sec);
                    state.last = sec;
                    send(box, state, false);
                }, 500);
            });
        };
        const tag = document.createElement('script');
        tag.src = 'https://www.youtube.com/iframe_api';
        document.head.appendChild(tag);
    })();
    </script>
    @endpush
</x-app-layout>
