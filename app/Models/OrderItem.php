<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItem extends Model
{
    protected $fillable = ['order_id', 'product_id', 'variant_id', 'vendor_id', 'commission_percent', 'variant_name', 'product_name', 'sku', 'unit', 'quantity', 'unit_price', 'unit_cost', 'line_total'];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'unit_price' => 'decimal:2', 'unit_cost' => 'decimal:2', 'line_total' => 'decimal:2', 'commission_percent' => 'decimal:2', 'vendor_id' => 'integer', 'variant_id' => 'integer'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class);
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /** Product name with variant, e.g. "T-shirt (লাল / XL)". */
    public function displayName(): string
    {
        return $this->product_name.($this->variant_name ? " ({$this->variant_name})" : '');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }
}
