<?php

namespace App\Actions;

use App\Enums\Role;
use App\Models\SeminarGuest;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/** Logs a customer in by mobile number or email. Used by the login form and by signup with an existing account. */
class LoginCustomer
{
    /** The number as 01XXXXXXXXX, or null if the text is not a mobile number (01712345678@gmail.com is an email). */
    public static function phone(?string $input): ?string
    {
        $phone = SeminarGuest::cleanPhone((string) $input);

        return preg_match('/^01[3-9]\d{8}$/', $phone) ? $phone : null;
    }

    /** Throws when this number or email was tried too often from this address; returns the key to count tries on. */
    public static function throttle(string $id, ?string $ip): string
    {
        $key = $id.'|'.$ip;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['email' => 'অনেকবার চেষ্টা করেছেন। '.RateLimiter::availableIn($key).' সেকেন্ড পর আবার চেষ্টা করুন।']);
        }

        return $key;
    }

    /**
     * Customers only; staff and vendors log in with their email on the login form.
     * Numbers are not unique, so the password decides which account on a number opens.
     */
    public function handle(string $id, string $password, bool $remember = false): bool
    {
        $phone = self::phone($id);
        $user = User::where('role', Role::Customer)->where('is_active', true)
            ->when($phone, fn ($q) => $q->whereIn('phone', [$phone, '88'.$phone, '+88'.$phone]), fn ($q) => $q->where('email', $id))
            ->orderByDesc('last_login_at')->orderBy('id')->get()
            ->first(fn (User $u) => Hash::check($password, $u->password));
        if (! $user) {
            return false;
        }
        Auth::login($user, $remember);
        $user->forceFill(['last_login_at' => now()])->save();

        return true;
    }
}
