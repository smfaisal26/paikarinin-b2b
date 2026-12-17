<?php

namespace App\Models;

use App\Enums\Role;
use App\Models\Concerns\LogsBackofficeChanges;
use App\Services\Sms\OtpService;
use App\Support\Phone;
use App\Support\Settings;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements FilamentUser, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, LogsBackofficeChanges, Notifiable;

    protected $fillable = [
        'name', 'email', 'phone', 'password', 'business_name', 'address', 'city',
        'role', 'vendor_id', 'permissions', 'customer_group_id', 'referred_by', 'partner_since', 'credit_limit', 'is_active', 'approved_at', 'last_login_at',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'account_deleted_at' => 'datetime',
            'partner_since' => 'datetime',
            'approved_at' => 'datetime',
            'last_login_at' => 'datetime',
            'points_balance' => 'integer',
            'wallet_balance' => 'decimal:2',
            'password' => 'hashed',
            'role' => Role::class,
            'is_active' => 'boolean',
            'credit_limit' => 'decimal:2',
            'advance_balance' => 'decimal:2',
            'customer_group_id' => 'integer',
            'vendor_id' => 'integer',
            'permissions' => 'array',
        ];
    }

    public function customerGroup(): BelongsTo
    {
        return $this->belongsTo(CustomerGroup::class);
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function isVendor(): bool
    {
        return $this->role === Role::Vendor && $this->vendor_id !== null;
    }

    /** Admins have every permission; staff only what the admin granted. */
    public function hasPermission(string $key): bool
    {
        return $this->isAdmin() || ($this->isStaff() && in_array($key, (array) $this->permissions, true));
    }

    public function referrer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referred_by');
    }

    public function referrals(): HasMany
    {
        return $this->hasMany(User::class, 'referred_by');
    }

    /** Partners (course students) earn referral income on all 3 levels; others only on level 1. */
    public function isPartner(): bool
    {
        return $this->partner_since !== null;
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(CourseEnrollment::class);
    }

    /** Active customer whose mobile number matches (any of 01X.., 8801X.., +8801X..). */
    public static function findCustomerByPhone(?string $phone): ?self
    {
        $local = Phone::local($phone);
        if ($local === null) {
            return null;
        }

        return self::where('role', Role::Customer)->where('is_active', true)
            ->whereIn('phone', [$local, '88'.$local, '+88'.$local])->orderBy('id')->first();
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'customer_id');
    }

    /** Total unpaid amount across all non-cancelled orders. */
    public function outstandingDue(): float
    {
        return round((float) $this->orders()->open()->sum('due_amount'), 2);
    }

    /** Credit limit plus the customer's advance balance (extra money they paid us), minus what they owe. */
    public function availableCredit(): float
    {
        // Balance read fresh: it changes in other requests (payments) while this model may be stale.
        $advance = $this->exists ? (float) static::whereKey($this->id)->value('advance_balance') : (float) $this->advance_balance;

        return max(0, round((float) $this->credit_limit + $advance - $this->outstandingDue(), 2));
    }

    public function isAdmin(): bool
    {
        return $this->role === Role::Admin;
    }

    public function isStaff(): bool
    {
        return $this->role === Role::Staff;
    }

    /** Sends the account verification: an SMS OTP when admin chose mobile verification, else the email link. */
    public function sendEmailVerificationNotification(): void
    {
        if (OtpService::enabled()) {
            try {
                app(OtpService::class)->send($this);
            } catch (ValidationException $e) {
                Log::warning('OTP not sent to user '.$this->id.': '.collect($e->errors())->flatten()->first());
            }

            return;
        }
        parent::sendEmailVerificationNotification();
    }

    /** Customers who can't see prices yet: email not verified, or awaiting admin approval when that is on. */
    public function scopePendingCustomers(Builder $q): Builder
    {
        return $q->where('role', Role::Customer)->where('is_active', true)->where(function ($q) {
            $q->whereNull('email_verified_at');
            if (Settings::get('customer_approval_required', false)) {
                $q->orWhereNull('approved_at');
            }
        });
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
        if ($panel->getId() === 'vendor') {
            return $this->is_active && $this->isVendor() && (bool) $this->vendor?->isActive();
        }

        return $this->is_active && $this->isBackoffice();
    }
}
