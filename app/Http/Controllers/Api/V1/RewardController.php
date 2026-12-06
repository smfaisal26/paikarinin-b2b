<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\PointTransaction;
use App\Models\Reward;
use App\Models\RewardClaim;
use App\Models\WalletTransaction;
use App\Services\PointService;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RewardController extends Controller
{
    public function points(Request $request, PointService $points): JsonResponse
    {
        $user = $request->user();

        return response()->json(['data' => [
            'enabled' => $points->enabled(),
            'balance' => (int) $user->points_balance,
            'available' => $points->available($user),
            'reserved' => $points->reserved($user),
            'history' => PointTransaction::where('user_id', $user->id)->latest()->limit(50)->get()
                ->map(fn (PointTransaction $t) => [
                    'id' => $t->id, 'points' => $t->points, 'type' => $t->type, 'type_label' => $t->typeLabel(),
                    'note' => $t->note, 'created_at' => $t->created_at?->toIso8601String(),
                ]),
        ]]);
    }

    public function wallet(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json(['data' => [
            'balance' => (float) $user->wallet_balance,
            'referral_enabled' => (bool) Settings::get('referral_enabled', true),
            'referral_per_amount' => (float) Settings::get('referral_per_amount', 200),
            'referral_reward' => (float) Settings::get('referral_reward', 0.5),
            'referral_code' => $user->phone,
            'referrals_count' => $user->referrals()->count(),
            'history' => WalletTransaction::where('user_id', $user->id)->latest()->limit(50)->get()
                ->map(fn ($t) => [
                    'id' => $t->id, 'amount' => (float) $t->amount, 'type' => $t->type, 'type_label' => $t->typeLabel(),
                    'note' => $t->note, 'created_at' => $t->created_at?->toIso8601String(),
                ]),
        ]]);
    }

    public function index(): JsonResponse
    {
        return response()->json(['data' => Reward::available()->get()->map(fn (Reward $r) => [
            'id' => $r->id, 'title' => $r->title, 'description' => $r->description, 'image' => $r->imageUrl(),
            'points_required' => $r->points_required, 'stock' => $r->stock,
        ])]);
    }

    public function claims(Request $request): JsonResponse
    {
        return response()->json(['data' => RewardClaim::where('user_id', $request->user()->id)->latest()->limit(50)->get()
            ->map(fn (RewardClaim $c) => $this->claimJson($c))]);
    }

    public function claim(Request $request, Reward $reward, PointService $points): JsonResponse
    {
        abort_if($request->user()->isBackoffice(), 403);
        $note = $request->validate(['note' => ['nullable', 'string', 'max:500']])['note'] ?? null;

        return response()->json(['data' => $this->claimJson($points->claim($request->user(), $reward, $note))], 201);
    }

    private function claimJson(RewardClaim $c): array
    {
        return [
            'id' => $c->id, 'reward_id' => $c->reward_id, 'reward_title' => $c->reward_title, 'points' => $c->points,
            'status' => $c->status->value, 'status_label' => $c->status->label(), 'admin_note' => $c->admin_note,
            'created_at' => $c->created_at?->toIso8601String(),
        ];
    }
}
