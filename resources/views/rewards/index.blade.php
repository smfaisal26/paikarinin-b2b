<x-app-layout title="গিফট ও পয়েন্ট">
    <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold">🎁 গিফট ও পয়েন্ট</h1>
            <p class="mt-1 text-sm text-gray-600">প্রতি ৳{{ number_format($perAmount) }} কেনাকাটায় ১ পয়েন্ট (অর্ডার ডেলিভারি হলে যোগ হয়)।</p>
        </div>
        <div class="card flex gap-6 px-5 py-3">
            <div><p class="text-xs text-gray-500">মোট পয়েন্ট</p><p class="text-2xl font-bold text-brand-700">{{ number_format($user->points_balance) }}</p></div>
            <div><p class="text-xs text-gray-500">ব্যবহারযোগ্য</p><p class="text-2xl font-bold">{{ number_format($available) }}</p></div>
        </div>
    </div>

    @if($reserved > 0)
        <p class="mb-4 rounded-lg bg-amber-50 px-4 py-2 text-sm text-amber-800">{{ number_format($reserved) }} পয়েন্ট অপেক্ষমাণ ক্লেইমে আটকে আছে। অনুমোদন হলে কাটা হবে, বাতিল হলে আবার ব্যবহার করতে পারবেন।</p>
    @endif
    @error('reward')<p class="mb-4 rounded-lg bg-red-50 px-4 py-2 text-sm text-red-700">{{ $message }}</p>@enderror

    @if(! $enabled)
        <div class="card p-10 text-center text-gray-500">পয়েন্ট সিস্টেম এখন বন্ধ আছে।</div>
    @elseif($rewards->isEmpty())
        <div class="card p-10 text-center text-gray-500">এখন কোনো গিফট বা অফার নেই। শীঘ্রই আসছে!</div>
    @else
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
            @foreach($rewards as $reward)
                @php($canClaim = $available >= $reward->points_required && $user->canViewPrices() && ! $user->isBackoffice())
                <div class="card flex flex-col overflow-hidden">
                    <div class="aspect-square overflow-hidden bg-gray-100">
                        @if($reward->imageUrl())
                            <img src="{{ $reward->imageUrl() }}" alt="{{ $reward->title }}" class="h-full w-full object-cover" loading="lazy">
                        @else
                            <div class="flex h-full items-center justify-center text-5xl">🎁</div>
                        @endif
                    </div>
                    <div class="flex flex-1 flex-col p-3">
                        <p class="font-semibold">{{ $reward->title }}</p>
                        @if($reward->description)<p class="mt-1 text-sm text-gray-600">{{ $reward->description }}</p>@endif
                        <p class="mt-2 font-bold text-brand-700">{{ number_format($reward->points_required) }} পয়েন্ট</p>
                        @if($reward->stock !== null)<p class="text-xs text-gray-500">বাকি আছে: {{ $reward->stock }}টি</p>@endif
                        <form method="POST" action="{{ route('rewards.claim', $reward) }}" class="mt-auto pt-3"
                              onsubmit="return confirm('{{ number_format($reward->points_required) }} পয়েন্ট দিয়ে এই গিফট ক্লেইম করবেন?')">
                            @csrf
                            <button class="{{ $canClaim ? 'btn-primary' : 'btn-outline' }} w-full py-2 text-sm" @disabled(! $canClaim)>
                                {{ $canClaim ? 'ক্লেইম করুন' : 'আরও '.number_format(max(0, $reward->points_required - $available)).' পয়েন্ট লাগবে' }}
                            </button>
                        </form>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    <div class="mt-8 grid gap-6 lg:grid-cols-2">
        <section>
            <h2 class="mb-3 text-lg font-bold">আমার ক্লেইম</h2>
            @forelse($claims as $claim)
                <div class="card mb-2 flex items-center gap-3 p-3">
                    <div class="flex-1">
                        <p class="font-medium">{{ $claim->reward_title }}</p>
                        <p class="text-xs text-gray-500">{{ $claim->created_at->format('d M Y') }} · {{ number_format($claim->points) }} পয়েন্ট</p>
                        @if($claim->admin_note)<p class="text-xs text-gray-600">নোট: {{ $claim->admin_note }}</p>@endif
                    </div>
                    <x-status-badge :status="$claim->status" />
                </div>
            @empty
                <p class="card p-4 text-sm text-gray-500">এখনো কোনো ক্লেইম নেই।</p>
            @endforelse
        </section>
        <section>
            <h2 class="mb-3 text-lg font-bold">পয়েন্টের হিসাব</h2>
            @forelse($history as $tx)
                <div class="card mb-2 flex items-center gap-3 p-3">
                    <div class="flex-1">
                        <p class="font-medium">{{ $tx->typeLabel() }}</p>
                        <p class="text-xs text-gray-500">{{ $tx->created_at->format('d M Y') }} · {{ $tx->note }}</p>
                    </div>
                    <p class="font-bold {{ $tx->points >= 0 ? 'text-green-700' : 'text-red-600' }}">{{ $tx->points >= 0 ? '+' : '' }}{{ number_format($tx->points) }}</p>
                </div>
            @empty
                <p class="card p-4 text-sm text-gray-500">অর্ডার ডেলিভারি হলে এখানে পয়েন্ট যোগ হবে।</p>
            @endforelse
        </section>
    </div>
</x-app-layout>
