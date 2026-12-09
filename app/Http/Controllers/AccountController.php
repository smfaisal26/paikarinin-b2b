<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class AccountController extends Controller
{
    public function edit(Request $request): View
    {
        return view('account.edit', ['user' => $request->user()->load('customerGroup')]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $user->fill($request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'regex:/^(\+?88)?01[3-9]\d{8}$/'],
            'business_name' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:1000'],
            'city' => ['nullable', 'string', 'max:100'],
        ]));
        if ($user->isDirty('phone')) {
            $user->phone_verified_at = null; // a new number is not OTP-verified
        }
        $user->save();

        return back()->with('status', 'প্রোফাইল আপডেট হয়েছে।');
    }

    public function password(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);
        $request->user()->update(['password' => $data['password']]);

        return back()->with('status', 'পাসওয়ার্ড পরিবর্তন হয়েছে।');
    }
}
