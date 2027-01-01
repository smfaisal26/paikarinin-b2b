<?php

namespace App\Http\Controllers\Auth;

use App\Actions\LoginCustomer;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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
        $phone = LoginCustomer::phone($request->input('email'));
        $credentials = $request->validate(['email' => $phone ? ['required'] : ['required', 'email'], 'password' => ['required', 'string']],
            ['email' => 'সঠিক মোবাইল নম্বর বা ইমেইল দিন।', 'email.required' => 'মোবাইল নম্বর বা ইমেইল দিন।']);
        $key = LoginCustomer::throttle($phone ?? $credentials['email'], $request->ip());

        $remember = $request->boolean('remember');
        $loggedIn = $phone
            ? app(LoginCustomer::class)->handle($phone, $credentials['password'], $remember)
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

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }
}
