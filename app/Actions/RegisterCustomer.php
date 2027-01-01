<?php

namespace App\Actions;

use App\Enums\Role;
use App\Models\CustomerGroup;
use App\Models\User;
use App\Support\Phone;
use App\Support\SkillSite;
use Illuminate\Auth\Events\Registered;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/** Shared by web and API registration so both behave identically. */
class RegisterCustomer
{
    public static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['required', 'string', 'regex:/^(\+?88)?01[3-9]\d{8}$/'],
            'business_name' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:1000'],
            'city' => ['nullable', 'string', 'max:100'],
            'password' => ['required', 'confirmed', Password::min(8)],
            'reference_phone' => ['nullable', 'string', 'regex:/^(\+?88)?01[3-9]\d{8}$/', function ($attr, $value, $fail) {
                if (filled($value) && ! User::findCustomerByPhone($value)) {
                    $fail('এই রেফারেন্স নাম্বারে কোনো কাস্টমার অ্যাকাউন্ট পাওয়া যায়নি।');
                }
            }],
        ];
    }

    public function handle(array $data): User
    {
        $referrer = User::findCustomerByPhone($data['reference_phone'] ?? null);
        if ($referrer && Phone::local($referrer->phone) === Phone::local($data['phone'] ?? null)) {
            throw ValidationException::withMessages(['reference_phone' => 'নিজের নাম্বার রেফারেন্স হিসেবে দেওয়া যাবে না।']);
        }
        unset($data['reference_phone']);

        $user = User::create([
            ...$data,
            'referred_by' => $referrer?->id,
            'role' => Role::Customer,
            'customer_group_id' => CustomerGroup::default()?->id,
            'is_active' => true,
        ]);

        // Sends the verification code or email. Not needed on the academy; the shop offers it later.
        if (! SkillSite::isCurrent()) {
            event(new Registered($user));
        }

        return $user;
    }
}
