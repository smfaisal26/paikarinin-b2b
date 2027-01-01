<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WalletTransaction extends Model
{
    public const TYPES = [
        'referral' => 'রেফারেল কমিশন',
        'course_referral' => 'কোর্স রেফারেল কমিশন',
        'course_reversal' => 'কোর্স বাতিল: কমিশন ফেরত',
        'club_commission' => 'ক্লাব কমিশন',
        'referral_reversal' => 'অর্ডার ডিলিট: কমিশন ফেরত',
        'adjusted' => 'অ্যাডমিন সমন্বয়/পরিশোধ',
    ];

    protected $fillable = ['user_id', 'amount', 'type', 'order_id', 'course_enrollment_id', 'source_user_id', 'level', 'note', 'created_by'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(CourseEnrollment::class, 'course_enrollment_id');
    }

    public function sourceUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'source_user_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }
}
