<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\ClubDistribution;
use App\Models\ClubFundEntry;
use App\Models\CourseEnrollment;
use App\Models\User;
use App\Support\Activity;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Club commission. The admin sets a % of the course fee (club_commission_percent); it
 * collects in a fund on every approved paid enrollment. A customer whose direct referrals
 * include club_referral_target paid students is a club member. Once per calendar month
 * the admin splits the fund equally between all club members, into their wallets.
 */
class ClubService
{
    public function __construct(private WalletService $wallet) {}

    public function percent(): float
    {
        return Settings::get('referral_enabled', true) ? max(0, (float) Settings::get('club_commission_percent', 0)) : 0;
    }

    public function target(): int
    {
        return max(1, (int) Settings::get('club_referral_target', 50));
    }

    /** Referred users that count: an approved, paid, not cancelled enrollment (an expired one still counts). */
    public static function paidStudents(Builder $q): Builder
    {
        return $q->whereHas('enrollments', fn (Builder $e) => $e->active()->where('fee', '>', 0));
    }

    public function paidReferrals(User $user): int
    {
        return self::paidStudents($user->referrals()->getQuery())->count();
    }

    public function isMember(User $user): bool
    {
        return $user->isCustomer() && $user->is_active && $this->paidReferrals($user) >= $this->target();
    }

    /** @return Builder<User> */
    public function members(): Builder
    {
        return User::query()->where('role', Role::Customer)->where('is_active', true)
            ->whereHas('referrals', fn (Builder $q) => self::paidStudents($q), '>=', $this->target());
    }

    public function balance(): float
    {
        return round((float) ClubFundEntry::sum('amount'), 2);
    }

    /** Called when an enrollment is approved. Safe to call twice. */
    public function collect(CourseEnrollment $enrollment): void
    {
        $amount = round((float) $enrollment->fee * $this->percent() / 100, 2);
        if ($amount <= 0 || ! Schema::hasTable('club_fund_entries')) {
            return;
        }
        ClubFundEntry::firstOrCreate(['course_enrollment_id' => $enrollment->id, 'type' => 'sale'], ['amount' => $amount]);
    }

    /** Called when an enrollment is cancelled. The fund may go negative if the month was already paid out; later sales refill it. */
    public function refund(CourseEnrollment $enrollment): void
    {
        if (! Schema::hasTable('club_fund_entries')) {
            return;
        }
        $sale = ClubFundEntry::where('course_enrollment_id', $enrollment->id)->where('type', 'sale')->first();
        if ($sale) {
            ClubFundEntry::firstOrCreate(['course_enrollment_id' => $enrollment->id, 'type' => 'cancel'], ['amount' => -1 * (float) $sale->amount]);
        }
    }

    public function paidThisMonth(): bool
    {
        return ClubDistribution::where('month', now()->format('Y-m'))->exists();
    }

    /** What each member gets if the fund is split now; fractions of a paisa stay in the fund. */
    public function share(float $balance, int $members): float
    {
        return $members > 0 && $balance > 0 ? intdiv((int) round($balance * 100), $members) / 100 : 0;
    }

    public function distribute(): ClubDistribution
    {
        try {
            return DB::transaction(function () {
                if ($this->paidThisMonth()) {
                    $this->fail('এই মাসের ক্লাব কমিশন আগেই ভাগ হয়েছে।');
                }
                $members = $this->members()->get();
                if ($members->isEmpty()) {
                    $this->fail('এখনো কোনো ক্লাব মেম্বার নেই।');
                }
                $share = $this->share($this->balance(), $members->count());
                if ($share <= 0) {
                    $this->fail('ক্লাব ফান্ডে ভাগ করার মতো টাকা নেই।');
                }
                $total = round($share * $members->count(), 2);

                // The unique month stops a second payout even if two admins press at once.
                $distribution = ClubDistribution::create([
                    'month' => now()->format('Y-m'), 'total' => $total, 'share' => $share,
                    'members_count' => $members->count(), 'created_by' => auth()->id(),
                ]);
                ClubFundEntry::create(['type' => 'payout', 'amount' => -$total, 'club_distribution_id' => $distribution->id]);
                foreach ($members as $member) {
                    $this->wallet->creditClub($member, $share, 'ক্লাব কমিশন '.now()->format('m/Y'));
                }
                Activity::log('club.distributed', "ক্লাব কমিশন {$distribution->month}: {$members->count()} জন, প্রত্যেকে ৳".number_format($share, 2), $distribution);

                return $distribution;
            });
        } catch (UniqueConstraintViolationException) {
            $this->fail('এই মাসের ক্লাব কমিশন আগেই ভাগ হয়েছে।');
        }
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['club' => $message]);
    }
}
