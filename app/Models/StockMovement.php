<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class StockMovement extends Model
{
    protected $fillable = ['product_id', 'variant_id', 'type', 'quantity', 'balance_after', 'reference_type', 'reference_id', 'user_id', 'note'];

    public const TYPES = [
        'order' => 'অর্ডার', 'cancel' => 'অর্ডার বাতিল', 'purchase' => 'মাল ক্রয়/আমদানি',
        'adjustment' => 'সমন্বয়', 'return' => 'ফেরত', 'damage' => 'নষ্ট/হারানো', 'order_edit' => 'অর্ডার এডিট',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reference(): MorphTo
    {
        return $this->morphTo();
    }
}
