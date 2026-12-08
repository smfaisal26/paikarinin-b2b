<?php

namespace App\Http\Controllers;

use App\Models\PointTransaction;
use App\Models\Reward;
use App\Models\RewardClaim;
use App\Services\PointService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RewardController extends Controller
{
    public function index(Request $request, PointService $points): View
    {
        $user = $request->user();

        return view('rewards.index', [
            'user' => $user,
            'enabled' => $points->enabled(),
            'perAmount' => max(1, (int) \App\Support\Settings::get('points_per_amount', 100)),
            'available' => $points->available($user),
            'reserved' => $points->reserved($user),
            'rewards' => Reward::available()->get(),
            'claims' => RewardClaim::where('user_id', $user->id)->latest()->limit(20)->get(),
            'history' => PointTransaction::where('user_id', $user->id)->latest()->limit(20)->get(),
        ]);
    }

    public function claim(Request $request, Reward $reward, PointService $points): RedirectResponse
    {
        abort_if($request->user()->isBackoffice(), 403);
        $note = $request->validate(['note' => ['nullable', 'string', 'max:500']])['note'] ?? null;
        $points->claim($request->user(), $reward, $note);

        return back()->with('status', "\"{$reward->title}\" ক্লেইম হয়েছে। অ্যাডমিন অনুমোদন দিলে পয়েন্ট কাটা হবে।");
    }
}
