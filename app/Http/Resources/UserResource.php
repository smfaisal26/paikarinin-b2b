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
            'phone' => $this->phone,
            'business_name' => $this->business_name,
            'address' => $this->address,
            'city' => $this->city,
            'role' => $this->role->value,
            'customer_group' => $this->customerGroup?->name,
            'email_verified' => $this->hasVerifiedEmail(),
            'can_view_prices' => $this->canViewPrices(),
        ];
    }
}
