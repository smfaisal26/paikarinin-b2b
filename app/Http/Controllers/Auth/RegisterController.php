<?php

namespace App\Http\Controllers\Auth;

use App\Actions\LoginCustomer;
use App\Actions\RegisterCustomer;
use App\Http\Controllers\Controller;
use App\Models\SeminarGuest;
use App\Models\User;
use App\Services\FacebookConversions;
use App\Support\ExpiredForm;
use App\Support\SkillSite;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

class RegisterController extends Controller
{
    public function create(): View
    {
        return view('auth.register');
    }

    /** On the academy: the email or mobile number in the form that already has an account, if any. */
    public static function existingId(Request $request): ?string
    {
        if (! SkillSite::isCurrent($request)) {
            return null;
        }
        $email = mb_strtolower(trim((string) $request->input('email')));
        if ($email !== '' && User::where('email', $email)->exists()) {
            return $email;
        }
        $phone = LoginCustomer::phone($request->input('phone'));

        return $phone && User::findCustomerByPhone($phone) ? $phone : null;
    }

    public static function toLogin(string $id): RedirectResponse
    {
        return redirect()->route('login')->withInput(['email' => $id])
            ->with('status', 'এই '.(str_contains($id, '@') ? 'ইমেইলে' : 'মোবাইল নম্বরে').' আগেই রেজিস্ট্রেশন করা আছে। আগের পাসওয়ার্ড দিয়ে লগইন করলেই এনরোল করতে পারবেন।');
    }

    /** From signup to the payment box: of the course they were looking at, or else the first course. */
    private function toPayment(Request $request): RedirectResponse
    {
        $intended = (string) $request->session()->pull('url.intended');

        return redirect()->to(str_contains($intended, '/skill/') ? $intended : ExpiredForm::homeAfterLogin($request));
    }

    /** Signup with an account that exists: the right password logs in, otherwise on to the login form. */
    private function useExisting(Request $request, string $id): RedirectResponse
    {
        $key = LoginCustomer::throttle($id, $request->ip());
        if (! app(LoginCustomer::class)->handle($id, (string) $request->input('password'))) {
            RateLimiter::hit($key);

            return self::toLogin($id);
        }
        RateLimiter::clear($key);
        $request->session()->regenerate();

        return $this->toPayment($request)->with('status', 'আপনার রেজিস্ট্রেশন আগেই করা ছিল, তাই সেই অ্যাকাউন্টে লগইন হয়েছে।');
    }

    public function store(Request $request, RegisterCustomer $action): RedirectResponse
    {
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        // Bangla digits, spaces and dashes in a mobile number are fine.
        foreach (['phone', 'reference_phone'] as $field) {
            if ($request->filled($field)) {
                $request->merge([$field => SeminarGuest::cleanPhone($request->string($field)->toString())]);
            }
        }
        if ($id = self::existingId($request)) {
            return $this->useExisting($request, $id);
        }
        $user = $action->handle($request->validate(RegisterCustomer::rules()));
        Auth::login($user);
        app(FacebookConversions::class)->track('CompleteRegistration', ['status' => 'registered'], 'reg-'.$user->id, $user, $request);
        $request->session()->regenerate();

        // Course buyers go straight on to pay; only the shop needs a verified account.
        return SkillSite::isCurrent($request) ? $this->toPayment($request) : redirect()->route('verification.notice');
    }
}
