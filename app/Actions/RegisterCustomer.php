<?php

namespace App\Actions;

use App\Enums\Role;
use App\Models\CustomerGroup;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Validation\Rules\Password;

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
        ];
    }

    public function handle(array $data): User
    {
        $user = User::create([
            ...$data,
            'role' => Role::Customer,
            'customer_group_id' => CustomerGroup::default()?->id,
            'is_active' => true,
        ]);

        event(new Registered($user)); // sends the verification email

        return $user;
    }
}
