<?php

namespace App\Services\Sms;

use App\Models\User;
use App\Support\Settings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/** Mobile OTP for account verification. Codes live in the cache, hashed, for 10 minutes. */
class OtpService
{
    public const TTL_MINUTES = 10;

    public const RESEND_SECONDS = 60;

    public const MAX_ATTEMPTS = 5;

    public function __construct(private SmsService $sms) {}

    public static function enabled(): bool
    {
        return Settings::get('verification_method', 'email') === 'sms';
    }

    /** Seconds the user must still wait before another code can be sent. */
    public function cooldown(User $user): int
    {
        $until = (int) Cache::get($this->key($user, 'cooldown'), 0);

        return max(0, $until - now()->timestamp);
    }

    /** Has a code been sent that still works? */
    public function hasCode(User $user): bool
    {
        return Cache::has($this->key($user, 'code'));
    }

    public function send(User $user): void
    {
        if ($wait = $this->cooldown($user)) {
            throw ValidationException::withMessages(['code' => "নতুন কোড পেতে {$wait} সেকেন্ড অপেক্ষা করুন।"]);
        }
        $code = (string) random_int(100000, 999999);
        $message = strtr((string) Settings::get('sms_otp_message'), ['{code}' => $code, '{site}' => (string) Settings::get('site_name')]);
        if (! str_contains($message, $code)) {
            $message .= ' '.$code;
        }

        try {
            $this->sms->send((string) $user->phone, $message);
        } catch (\RuntimeException $e) {
            throw ValidationException::withMessages(['code' => $e->getMessage()]);
        }

        Cache::put($this->key($user, 'code'), ['hash' => Hash::make($code), 'attempts' => 0, 'phone' => $user->phone], now()->addMinutes(self::TTL_MINUTES));
        Cache::put($this->key($user, 'cooldown'), now()->addSeconds(self::RESEND_SECONDS)->timestamp, now()->addSeconds(self::RESEND_SECONDS));
    }

    /** Checks the code; on success the account counts as verified. */
    public function verify(User $user, string $code): void
    {
        $entry = Cache::get($this->key($user, 'code'));
        if (! $entry || ($entry['phone'] ?? null) !== $user->phone) {
            throw ValidationException::withMessages(['code' => 'কোডের মেয়াদ শেষ। নতুন কোড পাঠান।']);
        }
        if ($entry['attempts'] >= self::MAX_ATTEMPTS) {
            Cache::forget($this->key($user, 'code'));
            throw ValidationException::withMessages(['code' => 'অনেকবার ভুল কোড দেওয়া হয়েছে। নতুন কোড পাঠান।']);
        }
        if (! Hash::check(trim($code), $entry['hash'])) {
            $entry['attempts']++;
            Cache::put($this->key($user, 'code'), $entry, now()->addMinutes(self::TTL_MINUTES));
            throw ValidationException::withMessages(['code' => 'কোড সঠিক নয়।']);
        }

        Cache::forget($this->key($user, 'code'));
        $user->forceFill(['phone_verified_at' => now()])->save();
        $user->markEmailAsVerified(); // "verified" gate used across web, API and pricing
    }

    private function key(User $user, string $what): string
    {
        return "otp:{$what}:{$user->id}";
    }
}
