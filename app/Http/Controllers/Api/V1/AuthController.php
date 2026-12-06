<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\RegisterCustomer;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\AccountDeletionService;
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
            'message' => 'রেজিস্ট্রেশন সফল। ইমেইলে পাঠানো লিংকে ক্লিক করে ভেরিফাই করুন।',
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

    public function resendVerification(Request $request): JsonResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return response()->json(['message' => 'ইমেইল আগেই ভেরিফাই করা হয়েছে']);
        }
        $request->user()->sendEmailVerificationNotification();

        return response()->json(['message' => 'ভেরিফিকেশন লিংক আবার পাঠানো হয়েছে']);
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $request->validate(['email' => ['required', 'email']]);
        Password::sendResetLink($request->only('email'));

        // Same response either way so emails can't be enumerated.
        return response()->json(['message' => 'ইমেইলটি নিবন্ধিত থাকলে রিসেট লিংক পাঠানো হয়েছে']);
    }
}
