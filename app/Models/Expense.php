<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Expense extends Model
{
    /** Suggested categories; any other text can be typed too. */
    public const CATEGORIES = [
        'দোকান/অফিস ভাড়া', 'কর্মচারী বেতন', 'বিদ্যুৎ বিল', 'ইন্টারনেট ও মোবাইল', 'ডেলিভারি/কুরিয়ার খরচ',
        'পরিবহন', 'প্যাকেজিং', 'বিজ্ঞাপন (ফেসবুক/গুগল)', 'ওয়েবসাইট/সফটওয়্যার', 'খাবার/আপ্যায়ন', 'মেরামত', 'অন্যান্য',
    ];

    public const PAYMENT_METHODS = ['cash' => 'নগদ', 'bkash' => 'বিকাশ', 'nagad' => 'নগদ (মোবাইল)', 'bank' => 'ব্যাংক', 'other' => 'অন্যান্য'];

    protected $fillable = ['expense_date', 'category', 'title', 'amount', 'payment_method', 'note', 'receipt', 'created_by'];

    protected function casts(): array
    {
        return ['expense_date' => 'date', 'amount' => 'decimal:2', 'created_by' => 'integer'];
    }

    protected static function booted(): void
    {
        static::creating(function (self $e) {
            $e->created_by ??= auth()->id();
        });
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Preset categories plus any typed before. */
    public static function categoryOptions(): array
    {
        $used = static::query()->distinct()->orderBy('category')->pluck('category')->all();

        return array_values(array_unique([...self::CATEGORIES, ...$used]));
    }
}
