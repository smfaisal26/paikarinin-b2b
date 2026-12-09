<?php

namespace App\Services;

use App\Enums\ClaimStatus;
use App\Models\Order;
use App\Models\PointTransaction;
use App\Models\Reward;
use App\Models\RewardClaim;
use App\Models\User;
use App\Support\Activity;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Loyalty points: customers earn 1 point per N taka of delivered order value
 * (N = setting "points_per_amount", default 100), then claim gifts with them.
 * A claim reserves points while pending; points are deducted only when admin approves.
 */
class PointService
{
    public function enabled(): bool
    {
        return (bool) Settings::get('points_enabled', true);
    }

    /** Points a given product value earns (shipping excluded). */
    public function pointsFor(float $amount): int
    {
        $per = max(1, (int) Settings::get('points_per_amount', 100));

        return $this->enabled() ? (int) floor(max(0, $amount) / $per) : 0;
    }

    public function pointsForOrder(Order $order): int
    {
        return $this->pointsFor((float) $order->subtotal - (float) $order->discount);
    }

    /** Points held by pending claims. */
    public function reserved(User $user): int
    {
        return (int) RewardClaim::where('user_id', $user->id)->where('status', ClaimStatus::Pending)->sum('points');
    }

    public function available(User $user): int
    {
        return max(0, (int) $user->points_balance - $this->reserved($user));
    }

    /** Called when an order is delivered. Safe to call twice. */
    public function awardForOrder(Order $order): ?PointTransaction
    {
        if (! $order->customer_id || ! $order->customer?->isCustomer()) {
            return null;
        }
        $points = $this->pointsForOrder($order);
        if ($points < 1 || PointTransaction::where('order_id', $order->id)->where('type', 'earned')->exists()) {
            return null;
        }

        return $this->record($order->customer, $points, 'earned', "অর্ডার {$order->order_number}", ['order_id' => $order->id]);
    }

    /** Takes back points earned on an order that is being deleted. Balance may go negative. */
    public function reverseForOrder(Order $order): void
    {
        $earned = PointTransaction::where('order_id', $order->id)->where('type', 'earned')->get();
        if ($earned->isEmpty() || PointTransaction::where('order_id', $order->id)->where('type', 'reversed')->exists()) {
            return;
        }
        foreach ($earned as $tx) {
            if ($tx->user) {
                $this->record($tx->user, -1 * (int) $tx->points, 'reversed', "অর্ডার {$order->order_number} ডিলিট", ['order_id' => $order->id]);
            }
        }
    }

    public function claim(User $user, Reward $reward, ?string $note = null): RewardClaim
    {
        return DB::transaction(function () use ($user, $reward, $note) {
            $user = User::whereKey($user->id)->lockForUpdate()->first();
            $reward = Reward::whereKey($reward->id)->lockForUpdate()->first();

            if (! $this->enabled() || ! $reward?->is_active || ! $reward->inStock()) {
                throw ValidationException::withMessages(['reward' => 'এই গিফটটি এখন পাওয়া যাচ্ছে না।']);
            }
            if (! $user->canViewPrices()) {
                throw ValidationException::withMessages(['reward' => 'গিফট নিতে অ্যাকাউন্ট ভেরিফাইড হতে হবে।']);
            }
            if ($this->available($user) < $reward->points_required) {
                throw ValidationException::withMessages(['reward' => "পর্যাপ্ত পয়েন্ট নেই। লাগবে {$reward->points_required}, আছে {$this->available($user)}।"]);
            }

            $claim = RewardClaim::create([
                'user_id' => $user->id, 'reward_id' => $reward->id, 'reward_title' => $reward->title,
                'points' => $reward->points_required, 'status' => ClaimStatus::Pending,
                'customer_note' => $note ? mb_substr($note, 0, 500) : null,
            ]);
            Activity::log('reward.claimed', "{$user->name} গিফট ক্লেইম করেছে: {$reward->title} ({$reward->points_required} পয়েন্ট)", $claim);

            return $claim;
        });
    }

    public function approve(RewardClaim $claim, ?string $note = null): RewardClaim
    {
        return DB::transaction(function () use ($claim, $note) {
            $claim = RewardClaim::whereKey($claim->id)->lockForUpdate()->first();
            if ($claim->status !== ClaimStatus::Pending) {
                throw ValidationException::withMessages(['claim' => 'এই ক্লেইম আগেই প্রসেস হয়েছে।']);
            }
            $user = User::whereKey($claim->user_id)->lockForUpdate()->first();
            if ($user->points_balance < $claim->points) {
                throw ValidationException::withMessages(['claim' => "কাস্টমারের পয়েন্ট যথেষ্ট নেই (আছে {$user->points_balance})।"]);
            }
            if ($claim->reward_id) {
                $reward = Reward::whereKey($claim->reward_id)->lockForUpdate()->first();
                if ($reward && $reward->stock !== null) {
                    if ($reward->stock < 1) {
                        throw ValidationException::withMessages(['claim' => 'এই গিফটের স্টক শেষ।']);
                    }
                    $reward->decrement('stock');
                }
            }

            $this->record($user, -$claim->points, 'redeemed', "গিফট: {$claim->reward_title}", ['reward_claim_id' => $claim->id]);
            $claim->update(['status' => ClaimStatus::Approved, 'admin_note' => $note, 'processed_by' => auth()->id(), 'processed_at' => now()]);
            Activity::log('reward.approved', "গিফট ক্লেইম অনুমোদন: {$user->name} - {$claim->reward_title} (-{$claim->points} পয়েন্ট)", $claim);

            return $claim;
        });
    }

    public function reject(RewardClaim $claim, ?string $note = null): RewardClaim
    {
        return DB::transaction(function () use ($claim, $note) {
            $claim = RewardClaim::whereKey($claim->id)->lockForUpdate()->first();
            if ($claim->status !== ClaimStatus::Pending) {
                throw ValidationException::withMessages(['claim' => 'এই ক্লেইম আগেই প্রসেস হয়েছে।']);
            }
            $claim->update(['status' => ClaimStatus::Rejected, 'admin_note' => $note, 'processed_by' => auth()->id(), 'processed_at' => now()]);
            Activity::log('reward.rejected', "গিফট ক্লেইম বাতিল: {$claim->reward_title}", $claim);

            return $claim;
        });
    }

    /** Manual add (+) or remove (-) by admin. */
    public function adjust(User $user, int $points, string $note): PointTransaction
    {
        if ($points === 0) {
            throw ValidationException::withMessages(['points' => 'পয়েন্ট ০ হতে পারে না।']);
        }

        return DB::transaction(function () use ($user, $points, $note) {
            $user = User::whereKey($user->id)->lockForUpdate()->first();
            if ($user->points_balance + $points < 0) {
                throw ValidationException::withMessages(['points' => "ব্যালেন্স মাইনাস হবে না (আছে {$user->points_balance})।"]);
            }
            $tx = $this->record($user, $points, 'adjusted', $note);
            Activity::log('points.adjusted', "{$user->name}: পয়েন্ট ".($points > 0 ? '+' : '')."{$points} ({$note})", $user);

            return $tx;
        });
    }

    private function record(User $user, int $points, string $type, string $note, array $extra = []): PointTransaction
    {
        $tx = PointTransaction::create([
            'user_id' => $user->id, 'points' => $points, 'type' => $type, 'note' => $note, 'created_by' => auth()->id(),
        ] + $extra);
        User::whereKey($user->id)->increment('points_balance', $points);
        $user->points_balance += $points;

        return $tx;
    }
}
