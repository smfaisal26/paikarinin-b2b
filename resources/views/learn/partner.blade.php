<x-app-layout title="পার্টনার">
    @include('learn._tabs')
    <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold">🤝 পার্টনার</h1>
            @if($user->isPartner())
                <p class="mt-1"><span class="inline-block rounded-full bg-green-100 px-2.5 py-0.5 text-xs font-semibold text-green-800">✅ পার্টনার</span> <span class="text-sm text-gray-600">{{ $user->partner_since->format('d M Y') }} থেকে</span></p>

            @endif
        </div>
        <div class="card px-5 py-3">
            <p class="text-xs text-gray-500">ওয়ালেট ব্যালেন্স</p>
            <p class="text-2xl font-bold text-brand-700">৳{{ number_format((float) $user->wallet_balance, 2) }}</p>
        </div>
    </div>

    <div class="card mb-6 p-4 text-sm">
        <p>আপনার রেফারেল কোড: <strong>{{ \App\Support\Phone::local($user->phone) ?? $user->phone }}</strong> (রেজিস্ট্রেশনের সময় এই মোবাইল নম্বর রেফারেন্স হিসেবে দিতে বলুন)</p>
        <p class="mt-2 text-gray-600">
            আপনার রেফার করা কাস্টমারের অর্ডারে {{ number_format($orderPercents[1] ?? 0, 2) }}%, SKILL - ফি-তে {{ number_format($coursePercents[1] ?? 0, 2) }}% কমিশন।
            @if($user->isPartner()) সাথে রেফারেল বোনাসও পাবেন। @endif
        </p>
    </div>

    @php($members = $team[1] ?? collect())
    @php($bonus = (float) $earnings->except([1])->sum())
    <div class="grid gap-4 md:grid-cols-2">
        <section class="card p-4">
            <p class="text-sm font-semibold">আপনার রেফার করা</p>
            <p class="mt-1 text-2xl font-bold">{{ $members->count() }} জন</p>
            <p class="text-xs text-gray-500">কমিশন: ৳{{ number_format((float) ($earnings[1] ?? 0), 2) }}</p>
            <div class="mt-3 max-h-64 space-y-1 overflow-y-auto">
                @foreach($members as $m)
                    <div class="flex items-center justify-between rounded-lg bg-gray-50 px-2 py-1 text-sm">
                        <span>{{ $m->name }}</span>
                        <span class="text-xs text-gray-500">{{ $m->created_at->format('d M y') }}</span>
                    </div>
                @endforeach
            </div>
        </section>
        @if($user->isPartner() || $bonus != 0)
            <section class="card p-4">
                <p class="text-sm font-semibold">রেফারেল বোনাস</p>
                <p class="mt-1 text-2xl font-bold">৳{{ number_format($bonus, 2) }}</p>
            </section>
        @endif
        @if($club || $clubEarned > 0)
            <section class="card p-4">
                <p class="text-sm font-semibold">🏆 ক্লাব কমিশন</p>
                <p class="mt-1 text-2xl font-bold">৳{{ number_format($clubEarned, 2) }}</p>
                @if($club && $club['member'])
                    <p class="mt-1 text-sm font-semibold text-green-700">✅ আপনি ক্লাব মেম্বার</p>
                @elseif($club)
                    <p class="mt-1 text-sm text-gray-600">ক্লাব মেম্বার হতে {{ $club['target'] }} জন সরাসরি রেফার করা শিক্ষার্থী লাগবে। আপনার হয়েছে {{ $club['count'] }} জন।</p>
                @endif
            </section>
        @endif
    </div>

    <h2 class="mb-2 mt-8 text-lg font-bold">ওয়ালেটের হিসাব</h2>
    @forelse($history as $tx)
        <div class="card mb-2 flex items-center gap-3 p-3">
            <div class="flex-1">
                <p class="font-medium">{{ $tx->typeLabel() }}</p>
                <p class="text-xs text-gray-500">{{ $tx->created_at->format('d M Y') }} · {{ $tx->note }}</p>
            </div>
            <p class="font-bold {{ $tx->amount >= 0 ? 'text-green-700' : 'text-red-600' }}">{{ $tx->amount >= 0 ? '+' : '' }}৳{{ number_format((float) $tx->amount, 2) }}</p>
        </div>
    @empty
        <p class="card p-4 text-sm text-gray-500">এখনো কোনো আয় নেই।</p>
    @endforelse
</x-app-layout>
