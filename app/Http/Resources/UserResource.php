<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'points_balance' => (int) $this->points_balance,
            'wallet_balance' => (float) $this->wallet_balance,
            'referred_by' => $this->referred_by,
            'phone' => $this->phone,
            'business_name' => $this->business_name,
            'address' => $this->address,
            'city' => $this->city,
            'role' => $this->role->value,
            'customer_group' => $this->customerGroup?->name,
            'email_verified' => $this->hasVerifiedEmail(), // true = account verified (email link or mobile OTP)
            'phone_verified' => $this->phone_verified_at !== null,
            'can_view_prices' => $this->canViewPrices(),
        ];
    }
}
