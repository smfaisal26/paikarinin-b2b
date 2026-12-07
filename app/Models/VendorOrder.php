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

    protected $fillable = ['order_id', 'vendor_id', 'status', 'packing_note', 'ready_at'];

    protected function casts(): array
    {
        return ['ready_at' => 'datetime', 'vendor_id' => 'integer', 'order_id' => 'integer'];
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
