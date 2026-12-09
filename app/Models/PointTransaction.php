<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PointTransaction extends Model
{
    public const TYPES = ['earned' => 'অর্ডার থেকে পেয়েছেন', 'redeemed' => 'গিফটে খরচ', 'adjusted' => 'অ্যাডমিন সমন্বয়', 'reversed' => 'অর্ডার ডিলিট: পয়েন্ট ফেরত'];

    protected $fillable = ['user_id', 'points', 'type', 'order_id', 'reward_claim_id', 'note', 'created_by'];

    protected function casts(): array
    {
        return ['points' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function claim(): BelongsTo
    {
        return $this->belongsTo(RewardClaim::class, 'reward_claim_id');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }
}
