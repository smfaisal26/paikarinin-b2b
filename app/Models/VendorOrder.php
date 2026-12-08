<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One vendor's share of a customer order. Holds no customer data. */
class VendorOrder extends Model
{
    public const STATUSES = ['new' => 'নতুন অর্ডার', 'processing' => 'প্রসেসিং', 'ready' => 'শিপমেন্টের জন্য প্রস্তুত'];

    public const COLORS = ['new' => 'info', 'processing' => 'warning', 'ready' => 'success'];

    public const PICKUP_STATUSES = ['pending' => 'পিকআপ বাকি', 'received' => 'ওয়্যারহাউজে পৌঁছেছে'];

    public const PICKUP_COLORS = ['pending' => 'warning', 'received' => 'success'];

    protected $fillable = ['order_id', 'vendor_id', 'status', 'packing_note', 'ready_at', 'pickup_status', 'received_at', 'received_by', 'pickup_issue'];

    protected $attributes = ['status' => 'new', 'pickup_status' => 'pending'];

    protected function casts(): array
    {
        return ['ready_at' => 'datetime', 'received_at' => 'datetime', 'vendor_id' => 'integer', 'order_id' => 'integer'];
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function isReceived(): bool
    {
        return $this->pickup_status === 'received';
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /** Only this vendor's lines of the order. */
    public function items(): Collection
    {
        return OrderItem::where('order_id', $this->order_id)->where('vendor_id', $this->vendor_id)
            ->with('product:id,image')->orderBy('id')->get();
    }

    /** Statuses the vendor may move to next. */
    public function nextStatuses(): array
    {
        return match ($this->status) {
            'new' => ['processing', 'ready'],
            'processing' => ['ready'],
            default => [],
        };
    }
}
