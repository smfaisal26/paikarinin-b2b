<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VendorTransaction extends Model
{
    public const TYPES = ['sale' => 'বিক্রি', 'return' => 'ফেরত/রিফান্ড', 'payout' => 'পেমেন্ট দেওয়া', 'adjustment' => 'সমন্বয়'];

    protected $fillable = ['vendor_id', 'type', 'amount', 'gross', 'commission', 'balance_after', 'order_id', 'reference', 'note', 'user_id'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'gross' => 'decimal:2', 'commission' => 'decimal:2', 'balance_after' => 'decimal:2'];
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
