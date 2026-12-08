<?php

namespace App\Http\Controllers\Auth;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Vendor;
use App\Support\Activity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/** Public vendor sign-up. Accounts are approved automatically (FAISAL, 2026-12-07); products still need approval. */
class VendorRegisterController extends Controller
{
    public function create(): View
    {
        return view('auth.vendor-register');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        $data = $request->validate([
            'shop_name' => ['required', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'regex:/^(\+?88)?01[3-9]\d{8}$/'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'pickup_address' => ['required', 'string', 'max:1000'],
            'payout_details' => ['nullable', 'string', 'max:500'],
            'password' => ['required', 'confirmed', Password::min(8)],
            'terms' => ['accepted'],
        ]);

        $user = DB::transaction(function () use ($data) {
            $vendor = Vendor::create([
                'name' => $data['shop_name'], 'contact_name' => $data['name'], 'phone' => $data['phone'],
                'email' => $data['email'], 'pickup_address' => $data['pickup_address'],
                'payout_details' => $data['payout_details'] ?? null, 'status' => 'active',
                'note' => 'ওয়েবসাইট থেকে নিজে রেজিস্ট্রেশন',
            ]);
            $user = User::create([
                'name' => $data['name'], 'email' => $data['email'], 'phone' => $data['phone'],
                'password' => $data['password'], 'role' => Role::Vendor, 'vendor_id' => $vendor->id, 'is_active' => true,
            ]);
            $user->forceFill(['email_verified_at' => now()])->save();
            Activity::log('vendor.registered', "নতুন ভেন্ডর রেজিস্ট্রেশন: {$vendor->name}", $vendor);

            return $user;
        });

        Auth::login($user);
        $request->session()->regenerate();

        return redirect('/vendor')->with('status', 'স্বাগতম! এখন আপনার পণ্য যোগ করুন।');
    }
}
