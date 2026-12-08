<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\RegisterCustomer;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\AccountDeletionService;
use App\Services\Sms\OtpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(Request $request, RegisterCustomer $action): JsonResponse
    {
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        $data = $request->validate(RegisterCustomer::rules() + ['device_name' => ['nullable', 'string', 'max:100']]);
        $user = $action->handle(collect($data)->except('device_name')->all());

        return response()->json([
            'message' => OtpService::enabled()
                ? 'রেজিস্ট্রেশন সফল। মোবাইলে পাঠানো ৬ সংখ্যার কোড দিয়ে ভেরিফাই করুন।'
                : 'রেজিস্ট্রেশন সফল। ইমেইলে পাঠানো লিংকে ক্লিক করে ভেরিফাই করুন।',
            'verification_method' => OtpService::enabled() ? 'sms' : 'email',
            'token' => $user->createToken($data['device_name'] ?? 'app')->plainTextToken,
            'user' => new UserResource($user),
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $user = User::where('email', strtolower($data['email']))->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => 'ইমেইল বা পাসওয়ার্ড ভুল।']);
        }
        if (! $user->is_active) {
            throw ValidationException::withMessages(['email' => 'আপনার অ্যাকাউন্ট নিষ্ক্রিয় করা হয়েছে।']);
        }

        $user->forceFill(['last_login_at' => now()])->save();

        return response()->json([
            'token' => $user->createToken($data['device_name'] ?? 'app')->plainTextToken,
            'user' => new UserResource($user),
        ]);
    }

    public function me(Request $request): UserResource
    {
        return new UserResource($request->user()->load('customerGroup'));
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'লগআউট হয়েছে']);
    }

    /** Permanently close the account and erase personal details (orders are kept). */
    public function deleteAccount(Request $request, AccountDeletionService $service): JsonResponse
    {
        $request->validate(['password' => ['required', 'string']]);
        $user = $request->user();
        if (! Hash::check($request->input('password'), $user->password)) {
            throw ValidationException::withMessages(['password' => 'পাসওয়ার্ড সঠিক নয়।']);
        }
        if (! $user->isCustomer()) {
            throw ValidationException::withMessages(['password' => 'স্টাফ বা এডমিন অ্যাকাউন্ট এখান থেকে মোছা যায় না।']);
        }
        $service->delete($user);

        return response()->json(['message' => 'আপনার অ্যাকাউন্ট মুছে ফেলা হয়েছে।']);
    }

    /** Resends the account verification: SMS OTP or email link, whichever admin chose. */
    public function resendVerification(Request $request, OtpService $otp): JsonResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return response()->json(['message' => 'অ্যাকাউন্ট আগেই ভেরিফাই করা হয়েছে', 'verification_method' => OtpService::enabled() ? 'sms' : 'email']);
        }
        if (OtpService::enabled()) {
            $otp->send($request->user());

            return response()->json(['message' => 'মোবাইলে নতুন কোড পাঠানো হয়েছে', 'verification_method' => 'sms', 'resend_after' => OtpService::RESEND_SECONDS]);
        }
        $request->user()->sendEmailVerificationNotification();

        return response()->json(['message' => 'ভেরিফিকেশন লিংক আবার পাঠানো হয়েছে', 'verification_method' => 'email']);
    }

    /** Mobile OTP check: POST {code}. On success the account is verified. */
    public function verifyOtp(Request $request, OtpService $otp): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'digits:6']]);
        $user = $request->user();
        if (! $user->hasVerifiedEmail()) {
            $otp->verify($user, $data['code']);
        }

        return response()->json(['message' => 'অ্যাকাউন্ট ভেরিফাই হয়েছে', 'user' => new UserResource($user->fresh()->load('customerGroup'))]);
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $request->validate(['email' => ['required', 'email']]);
        Password::sendResetLink($request->only('email'));

        // Same response either way so emails can't be enumerated.
        return response()->json(['message' => 'ইমেইলটি নিবন্ধিত থাকলে রিসেট লিংক পাঠানো হয়েছে']);
    }
}
