<?php

namespace App\Http\Controllers\Auth;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\SeminarGuest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        // The "email" box also takes the mobile number the customer signed up with.
        $phone = SeminarGuest::cleanPhone($request->string('email')->toString());
        $phone = preg_match('/^01[3-9]\d{8}$/', $phone) ? $phone : null; // not 01712345678@gmail.com
        $credentials = $request->validate(['email' => $phone ? ['required'] : ['required', 'email'], 'password' => ['required', 'string']],
            ['email' => 'সঠিক মোবাইল নম্বর বা ইমেইল দিন।', 'email.required' => 'মোবাইল নম্বর বা ইমেইল দিন।']);
        $key = ($phone ?? $credentials['email']).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['email' => 'অনেকবার চেষ্টা করেছেন। '.RateLimiter::availableIn($key).' সেকেন্ড পর আবার চেষ্টা করুন।']);
        }

        $remember = $request->boolean('remember');
        $loggedIn = $phone
            ? $this->loginByPhone($phone, $credentials['password'], $remember)
            : Auth::attempt($credentials + ['is_active' => true], $remember);
        if (! $loggedIn) {
            RateLimiter::hit($key);
            throw ValidationException::withMessages(['email' => 'মোবাইল নম্বর/ইমেইল বা পাসওয়ার্ড ভুল, অথবা অ্যাকাউন্ট নিষ্ক্রিয়।']);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();
        $user = $request->user();
        $user->forceFill(['last_login_at' => now()])->save();

        if ($user->isBackoffice()) {
            return redirect()->intended('/admin');
        }
        if ($user->isVendor()) {
            return redirect()->intended('/vendor');
        }

        return redirect()->intended(route('home'));
    }

    /**
     * Customers only; staff and vendors use their email. Numbers are not unique,
     * so the password decides which of the accounts on this number opens.
     */
    private function loginByPhone(string $phone, string $password, bool $remember): bool
    {
        $user = User::where('role', Role::Customer)->where('is_active', true)
            ->whereIn('phone', [$phone, '88'.$phone, '+88'.$phone])
            ->orderByDesc('last_login_at')->orderBy('id')->get()
            ->first(fn (User $u) => Hash::check($password, $u->password));
        if (! $user) {
            return false;
        }
        Auth::login($user, $remember);

        return true;
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }
}
