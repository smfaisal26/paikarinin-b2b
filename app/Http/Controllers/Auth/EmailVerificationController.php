<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Sms\OtpService;
use App\Support\Phone;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Account verification: email link, or mobile OTP when admin turned that on. */
class EmailVerificationController extends Controller
{
    private const DONE = 'অ্যাকাউন্ট ভেরিফাই হয়েছে! এখন পাইকারি দাম দেখতে ও কোর্সে ভর্তি হতে পারবেন।';

    public function notice(Request $request, OtpService $otp)
    {
        $user = $request->user();
        if ($user->hasVerifiedEmail()) {
            return redirect()->route('home');
        }

        return OtpService::enabled()
            ? view('auth.verify-phone', ['user' => $user, 'cooldown' => $otp->cooldown($user), 'sent' => $otp->hasCode($user)])
            : view('auth.verify-email');
    }

    public function verify(EmailVerificationRequest $request): RedirectResponse
    {
        $request->fulfill();

        return redirect()->intended(route('home'))->with('status', self::DONE);
    }

    public function resend(Request $request, OtpService $otp): RedirectResponse
    {
        $user = $request->user();
        if ($user->hasVerifiedEmail()) {
            return redirect()->route('home');
        }
        if (OtpService::enabled()) {
            $otp->send($user); // validation errors go back to the form

            return back()->with('status', 'আপনার মোবাইলে নতুন কোড পাঠানো হয়েছে।');
        }
        $user->sendEmailVerificationNotification();

        return back()->with('status', 'নতুন ভেরিফিকেশন লিংক ইমেইলে পাঠানো হয়েছে।');
    }

    public function verifyOtp(Request $request, OtpService $otp): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'digits:6']], ['code.digits' => '৬ সংখ্যার কোড দিন।']);
        $user = $request->user();
        if (! $user->hasVerifiedEmail()) {
            $otp->verify($user, $data['code']);
        }

        return redirect()->intended(route('home'))->with('status', self::DONE);
    }

    /** Wrong number typed at signup: fix it and get a fresh code (only before verification). */
    public function changePhone(Request $request, OtpService $otp): RedirectResponse
    {
        $user = $request->user();
        abort_if($user->hasVerifiedEmail(), 403);
        $data = $request->validate(['phone' => ['required', 'string', 'regex:/^(\+?88)?01[3-9]\d{8}$/']], ['phone.regex' => 'সঠিক মোবাইল নাম্বার দিন (01XXXXXXXXX)।']);
        $phone = Phone::local($data['phone']);
        if (User::where('id', '!=', $user->id)->whereNotNull('phone_verified_at')->get(['id', 'phone'])->contains(fn ($u) => Phone::local($u->phone) === $phone)) {
            throw ValidationException::withMessages(['phone' => 'এই নাম্বার দিয়ে আগেই অন্য অ্যাকাউন্ট ভেরিফাই করা আছে।']);
        }
        $user->update(['phone' => $phone]);
        $otp->send($user);

        return back()->with('status', 'নাম্বার বদলানো হয়েছে, নতুন নাম্বারে কোড পাঠানো হয়েছে।');
    }
}
