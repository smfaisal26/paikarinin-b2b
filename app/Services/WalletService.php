<?php

namespace App\Services;

use App\Models\CourseEnrollment;
use App\Models\Order;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Support\Activity;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Referral wallet, 5 layers (A-E). When a customer's order is delivered:
 * A (who referred the customer) gets referral_level_1 %, A's referrer (B) gets
 * referral_level_2 %, and so on up to E (referral_level_5 %), of the product value
 * (subtotal - discount, shipping excluded). Customers only see their own direct layer.
 *
 * Only partners (course students) earn on levels B to E; a non-partner upline is
 * skipped at those levels and the chain continues above them. Course fees are shared
 * the same way, using the course_referral_level_* percentages.
 */
class WalletService
{
    public const LEVELS = 5;

    /** Names shown to the admin. */
    public const LEVEL_NAMES = [1 => 'A', 2 => 'B', 3 => 'C', 4 => 'D', 5 => 'E'];

    /** @return array<int, float> level => percent */
    public function percents(string $prefix = 'referral_level_'): array
    {
        if (! Settings::get('referral_enabled', true)) {
            return [];
        }

        return collect(range(1, self::LEVELS))
            ->mapWithKeys(fn ($l) => [$l => max(0, (float) Settings::get("{$prefix}{$l}", 0))])
            ->filter(fn ($p) => $p > 0)->all();
    }

    public function referralFor(float $amount, int $level = 1, string $prefix = 'referral_level_'): float
    {
        $pct = $this->percents($prefix)[$level] ?? 0;

        return round(max(0, $amount) * $pct / 100, 2);
    }

    /**
     * Walks up to LEVELS referrers above $buyer. Level 1 is paid to anyone; levels 2 and up only to partners.
     *
     * @param  callable(User $upline, int $level): ?WalletTransaction  $pay
     * @return array<int, WalletTransaction>
     */
    private function payUpline(User $buyer, callable $pay): array
    {
        $seen = [$buyer->id];
        $upline = $buyer->referrer;
        $out = [];

        foreach (range(1, self::LEVELS) as $level) {
            if (! $upline || in_array($upline->id, $seen, true)) {
                break; // end of chain, or a loop
            }
            $seen[] = $upline->id;
            if ($upline->is_active && ($level === 1 || $upline->isPartner())) {
                if ($tx = $pay($upline, $level)) {
                    $out[] = $tx;
                }
            }
            $upline = $upline->referrer;
        }

        return $out;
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

        return $this->payUpline($customer, function (User $upline, int $level) use ($base, $customer, $order) {
            $amount = $this->referralFor($base, $level);
            if ($amount <= 0) {
                return null;
            }
            $note = $level === 1 ? "{$customer->name}-এর অর্ডার {$order->order_number}" : 'রেফারেল বোনাস';

            return $this->record($upline, $amount, 'referral', $note, [
                'order_id' => $order->id, 'source_user_id' => $customer->id, 'level' => $level,
            ]);
        });
    }

    /**
     * Called when a paid course enrollment is approved. Safe to call twice.
     *
     * @return array<int, WalletTransaction>
     */
    public function creditCourseReferral(CourseEnrollment $enrollment): array
    {
        $student = $enrollment->user;
        $fee = (float) $enrollment->fee;
        if (! $student || $fee <= 0 || WalletTransaction::where('course_enrollment_id', $enrollment->id)->where('type', 'course_referral')->exists()) {
            return [];
        }
        $title = $enrollment->course?->title ?? 'কোর্স';

        return $this->payUpline($student, function (User $upline, int $level) use ($fee, $student, $enrollment, $title) {
            $amount = $this->referralFor($fee, $level, 'course_referral_level_');
            if ($amount <= 0) {
                return null;
            }
            $note = $level === 1 ? "{$student->name}: কোর্স \"{$title}\"" : 'রেফারেল বোনাস (কোর্স)';

            return $this->record($upline, $amount, 'course_referral', $note, [
                'course_enrollment_id' => $enrollment->id, 'source_user_id' => $student->id, 'level' => $level,
            ]);
        });
    }

    /** Takes back course commissions when an approved enrollment is cancelled/refunded. Balance may go negative. */
    public function reverseCourseReferral(CourseEnrollment $enrollment): void
    {
        if (WalletTransaction::where('course_enrollment_id', $enrollment->id)->where('type', 'course_reversal')->exists()) {
            return;
        }
        $credits = WalletTransaction::where('course_enrollment_id', $enrollment->id)->where('type', 'course_referral')->get();
        foreach ($credits as $tx) {
            $this->record($tx->user, -1 * (float) $tx->amount, 'course_reversal', 'কোর্স ভর্তি বাতিল', [
                'course_enrollment_id' => $enrollment->id, 'source_user_id' => $tx->source_user_id, 'level' => $tx->level,
            ]);
        }
    }

    /** Takes back order referral commissions when the order is deleted. Balance may go negative. */
    public function reverseReferral(Order $order): void
    {
        if (WalletTransaction::where('order_id', $order->id)->where('type', 'referral_reversal')->exists()) {
            return;
        }
        foreach (WalletTransaction::where('order_id', $order->id)->where('type', 'referral')->get() as $tx) {
            if ($tx->user) {
                $this->record($tx->user, -1 * (float) $tx->amount, 'referral_reversal', "অর্ডার {$order->order_number} ডিলিট", [
                    'order_id' => $order->id, 'source_user_id' => $tx->source_user_id, 'level' => $tx->level,
                ]);
            }
        }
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

    /** One member's share of the monthly club fund. */
    public function creditClub(User $user, float $amount, string $note): WalletTransaction
    {
        return $this->record($user, $amount, 'club_commission', $note);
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
