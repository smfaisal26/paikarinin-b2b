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
 * Referral wallet: when a referred customer's order is delivered, the customer who
 * referred them earns "referral_reward" taka for every full "referral_per_amount" taka
 * of product value (default ৳0.50 per ৳200, shipping excluded).
 */
class WalletService
{
    public function referralFor(float $amount): float
    {
        if (! Settings::get('referral_enabled', true)) {
            return 0.0;
        }
        $per = max(1, (float) Settings::get('referral_per_amount', 200));
        $reward = max(0, (float) Settings::get('referral_reward', 0.5));

        return round(floor(max(0, $amount) / $per) * $reward, 2);
    }

    /** Called when an order is delivered. Safe to call twice. */
    public function creditReferral(Order $order): ?WalletTransaction
    {
        $customer = $order->customer;
        $referrer = $customer?->referrer;
        if (! $referrer || ! $referrer->is_active || $referrer->id === $customer->id) {
            return null;
        }
        $amount = $this->referralFor((float) $order->subtotal - (float) $order->discount);
        if ($amount <= 0 || WalletTransaction::where('order_id', $order->id)->where('type', 'referral')->exists()) {
            return null;
        }

        return $this->record($referrer, $amount, 'referral', "{$customer->name}-এর অর্ডার {$order->order_number}", [
            'order_id' => $order->id, 'source_user_id' => $customer->id,
        ]);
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
