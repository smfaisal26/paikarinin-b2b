<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Order extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'order_number', 'customer_id', 'created_by', 'source', 'status', 'payment_method', 'payment_status',
        'subtotal', 'discount', 'shipping_charge', 'total', 'paid_amount', 'due_amount',
        'shipping_name', 'shipping_phone', 'shipping_address', 'shipping_city', 'shipping_area',
        'customer_note', 'admin_note', 'courier', 'courier_consignment_id', 'courier_tracking_code',
        'courier_status', 'courier_cod_amount', 'courier_sent_at', 'courier_updated_at', 'confirmed_at', 'shipped_at', 'delivered_at', 'cancelled_at', 'returned_at',
    ];

    protected function casts(): array
    {
        return [
            'customer_id' => 'integer',
            'status' => OrderStatus::class,
            'payment_status' => PaymentStatus::class,
            'payment_method' => PaymentMethod::class,
            'subtotal' => 'decimal:2',
            'discount' => 'decimal:2',
            'shipping_charge' => 'decimal:2',
            'total' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'due_amount' => 'decimal:2',
            'confirmed_at' => 'datetime',
            'shipped_at' => 'datetime',
            'delivered_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'returned_at' => 'datetime',
            'courier_cod_amount' => 'decimal:2',
            'courier_sent_at' => 'datetime',
            'courier_updated_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'order_number';
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function vendorOrders(): HasMany
    {
        return $this->hasMany(VendorOrder::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->latest('paid_at');
    }

    public function scopeOpen(Builder $q): Builder
    {
        return $q->whereNotIn('status', [OrderStatus::Cancelled, OrderStatus::Returned]);
    }

    /** Vendor parts of this order not yet brought to the warehouse. */
    public function pendingPickupCount(): int
    {
        return $this->vendorOrders()->where('pickup_status', '!=', 'received')->count();
    }

    /** Open orders whose goods are all in the warehouse and that still need a courier booking. */
    public function scopeWarehouseReady(Builder $query): Builder
    {
        return $query->whereIn('status', ['confirmed', 'processing'])
            ->whereNull('courier_consignment_id')
            ->whereHas('vendorOrders')
            ->whereDoesntHave('vendorOrders', fn (Builder $q) => $q->where('pickup_status', '!=', 'received'));
    }

    public function sentToCourier(): bool
    {
        return $this->courier_consignment_id !== null;
    }

    public function trackingUrl(): ?string
    {
        return $this->courier === 'steadfast' && $this->courier_tracking_code
            ? 'https://steadfast.com.bd/t/'.$this->courier_tracking_code
            : null;
    }

    public function isCancelled(): bool
    {
        return $this->status->isClosedWithoutSale();
    }

    /**
     * What the customer still owes on orders placed before this one (cancelled/returned ones owe nothing).
     * Always current: once an older order is paid, its amount drops off this invoice too.
     */
    public function previousDue(): float
    {
        return round((float) static::open()->where('customer_id', $this->customer_id)
            ->where('id', '<', $this->id)->sum('due_amount'), 2);
    }

    /** Unguessable key that opens this order's invoice without login (order numbers are sequential). */
    public function invoiceKey(): string
    {
        return substr(hash_hmac('sha256', 'invoice|'.$this->id.'|'.$this->order_number, (string) config('app.key')), 0, 24);
    }

    /** Invoice link that can be shared: whoever has it sees this invoice, no login needed. */
    public function invoiceUrl(): string
    {
        return route('orders.invoice', ['order' => $this, 'k' => $this->invoiceKey()]);
    }

    /** Recalculate paid/due/payment status from the payments table. */
    public function refreshPaymentTotals(): void
    {
        $paid = (float) $this->payments()->where('status', 'completed')->sum('amount');
        $total = (float) $this->total;
        $this->paid_amount = $paid;
        $this->due_amount = $this->isCancelled() ? 0 : max(0, round($total - $paid, 2));
        $this->payment_status = match (true) {
            $paid <= 0 => PaymentStatus::Unpaid,
            $paid + 0.001 < $total => PaymentStatus::Partial,
            default => PaymentStatus::Paid,
        };
        $this->save();
    }
}
