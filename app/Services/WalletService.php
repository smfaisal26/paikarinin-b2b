<?php

namespace App\Services;

use App\Models\Order;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Support\Activity;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Referral wallet, 3 layers. When a customer's order is delivered:
 * A (who referred the customer) gets referral_level_1 %, A's referrer (B) gets
 * referral_level_2 %, B's referrer (C) gets referral_level_3 % of the product value
 * (subtotal - discount, shipping excluded). Customers only see their own direct layer.
 */
class WalletService
{
    public const LEVELS = 3;

    /** @return array<int, float> level => percent */
    public function percents(): array
    {
        if (! Settings::get('referral_enabled', true)) {
            return [];
        }

        return collect(range(1, self::LEVELS))
            ->mapWithKeys(fn ($l) => [$l => max(0, (float) Settings::get("referral_level_{$l}", $l === 1 ? 0.5 : 0.25))])
            ->filter(fn ($p) => $p > 0)->all();
    }

    public function referralFor(float $amount, int $level = 1): float
    {
        $pct = $this->percents()[$level] ?? 0;

        return round(max(0, $amount) * $pct / 100, 2);
    }

    /**
     * Called when an order is delivered. Safe to call twice.
     *
     * @return array<int, WalletTransaction>
     */
    public function creditReferral(Order $order): array
    {
        $customer = $order->customer;
        if (! $customer || WalletTransaction::where('order_id', $order->id)->where('type', 'referral')->exists()) {
            return [];
        }
        $base = (float) $order->subtotal - (float) $order->discount;
        $seen = [$customer->id];
        $upline = $customer->referrer;
        $out = [];

        foreach (range(1, self::LEVELS) as $level) {
            if (! $upline || in_array($upline->id, $seen, true)) {
                break; // end of chain, or a loop
            }
            $seen[] = $upline->id;
            $amount = $this->referralFor($base, $level);
            if ($amount > 0 && $upline->is_active) {
                $note = $level === 1 ? "{$customer->name}-এর অর্ডার {$order->order_number}" : 'রেফারেল বোনাস';
                $out[] = $this->record($upline, $amount, 'referral', $note, [
                    'order_id' => $order->id, 'source_user_id' => $customer->id, 'level' => $level,
                ]);
            }
            $upline = $upline->referrer;
        }

        return $out;
    }

    /** Admin adds (+) or removes/pays out (-) money. */
    public function adjust(User $user, float $amount, string $note): WalletTransaction
    {
        $amount = round($amount, 2);
        if ($amount == 0) {
            throw ValidationException::withMessages(['amount' => 'টাকার পরিমাণ ০ হতে পারে না।']);
        }

        return DB::transaction(function () use ($user, $amount, $note) {
            $user = User::whereKey($user->id)->lockForUpdate()->first();
            if ((float) $user->wallet_balance + $amount < 0) {
                throw ValidationException::withMessages(['amount' => 'ওয়ালেটে এত টাকা নেই (আছে ৳'.number_format((float) $user->wallet_balance, 2).')।']);
            }
            $tx = $this->record($user, $amount, 'adjusted', $note);
            Activity::log('wallet.adjusted', "{$user->name}: ওয়ালেট ".($amount > 0 ? '+' : '').'৳'.number_format($amount, 2)." ({$note})", $user);

            return $tx;
        });
    }

    private function record(User $user, float $amount, string $type, string $note, array $extra = []): WalletTransaction
    {
        $tx = WalletTransaction::create([
            'user_id' => $user->id, 'amount' => $amount, 'type' => $type, 'note' => mb_substr($note, 0, 255), 'created_by' => auth()->id(),
        ] + $extra);
        User::whereKey($user->id)->increment('wallet_balance', $amount);

        return $tx;
    }
}
