<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdvanceTransaction extends Model
{
    protected $fillable = ['customer_id', 'amount', 'type', 'order_id', 'note', 'created_by'];

    public const TYPES = ['overpayment' => 'বাড়তি পেমেন্ট জমা', 'applied' => 'অর্ডারে ব্যবহার', 'adjusted' => 'সমন্বয়'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class)->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
