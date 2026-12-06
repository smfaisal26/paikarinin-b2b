<?php

namespace App\Models;

use App\Enums\Role;
use App\Support\Settings;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements FilamentUser, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name', 'email', 'phone', 'password', 'business_name', 'address', 'city',
        'role', 'customer_group_id', 'is_active', 'approved_at', 'last_login_at',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'approved_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'is_active' => 'boolean',
        ];
    }

    public function customerGroup(): BelongsTo
    {
        return $this->belongsTo(CustomerGroup::class);
    }

    public function isAdmin(): bool
    {
        return $this->role === Role::Admin;
    }

    public function isStaff(): bool
    {
        return $this->role === Role::Staff;
    }

    public function isCustomer(): bool
    {
        return $this->role === Role::Customer;
    }

    public function isBackoffice(): bool
    {
        return $this->isAdmin() || $this->isStaff();
    }

    /**
     * Core business rule: only active, email-verified users (and approved customers,
     * when admin turns approval on) can see wholesale prices.
     */
    public function canViewPrices(): bool
    {
        if (! $this->is_active) {
            return false;
        }

        if ($this->isBackoffice()) {
            return true;
        }

        if (! $this->hasVerifiedEmail()) {
            return false;
        }

        if (Settings::get('customer_approval_required', false) && $this->approved_at === null) {
            return false;
        }

        return true;
    }

    /** The group used for pricing; falls back to the default group. */
    public function pricingGroup(): ?CustomerGroup
    {
        return $this->customerGroup ?? once(fn () => CustomerGroup::default());
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_active && $this->isBackoffice();
    }
}
