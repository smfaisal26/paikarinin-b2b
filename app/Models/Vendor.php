<?php

namespace App\Models;

use App\Models\Concerns\LogsBackofficeChanges;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Vendor extends Model
{
    use LogsBackofficeChanges;

    public const STATUSES = ['active' => 'সক্রিয়', 'inactive' => 'নিষ্ক্রিয়', 'suspended' => 'সাসপেন্ড'];

    protected $fillable = [
        'name', 'contact_name', 'phone', 'email', 'pickup_address', 'payout_details',
        'commission_percent', 'status', 'note',
    ];

    protected function casts(): array
    {
        return ['commission_percent' => 'decimal:2', 'balance' => 'decimal:2'];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function vendorOrders(): HasMany
    {
        return $this->hasMany(VendorOrder::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(VendorTransaction::class)->latest('id');
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /** Commission % Paikarinin keeps; vendor's own rate or the settings default. */
    public function commissionPercent(): float
    {
        return (float) ($this->commission_percent ?? Settings::get('vendor_commission_default', 10));
    }
}
