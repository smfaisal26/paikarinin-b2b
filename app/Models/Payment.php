<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    protected $fillable = ['order_id', 'customer_id', 'amount', 'method', 'reference', 'status', 'received_by', 'note', 'paid_at'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'paid_at' => 'datetime'];
    }

    public const METHODS = [
        'cash' => 'ক্যাশ', 'bkash' => 'বিকাশ', 'nagad' => 'নগদ', 'rocket' => 'রকেট',
        'bank' => 'ব্যাংক', 'courier_cod' => 'কুরিয়ার COD', 'other' => 'অন্যান্য',
    ];

    /** Internal move to/from the customer's advance balance; not new money, so not in cash reports. */
    public const ADVANCE = 'advance';

    public static function methodLabel(string $method): string
    {
        return match ($method) {
            self::ADVANCE => 'অগ্রিম ব্যালেন্স',
            'advance_deposit' => 'অগ্রিম জমা (হাতে এন্ট্রি)',
            'advance_refund' => 'অগ্রিম ফেরত (হাতে এন্ট্রি)',
            'sslcommerz' => 'অনলাইন',
            'wallet' => 'ওয়ালেট',
            'credit' => 'ক্রেডিট',
            default => self::METHODS[$method] ?? $method,
        };
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}
