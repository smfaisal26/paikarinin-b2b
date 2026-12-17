<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductVariant extends Model
{
    protected $fillable = ['product_id', 'name', 'sku', 'price', 'purchase_price', 'stock_qty', 'is_active', 'sort'];

    protected function casts(): array
    {
        return ['price' => 'decimal:2', 'purchase_price' => 'decimal:2', 'stock_qty' => 'integer', 'is_active' => 'boolean', 'product_id' => 'integer'];
    }

    protected static function booted(): void
    {
        // Opening stock typed in the variants form still gets a ledger row.
        static::created(function (self $v) {
            if ($v->stock_qty !== 0) {
                StockMovement::create([
                    'product_id' => $v->product_id, 'variant_id' => $v->id, 'type' => 'purchase',
                    'quantity' => $v->stock_qty, 'balance_after' => $v->stock_qty,
                    'user_id' => auth()->id(), 'note' => 'প্রারম্ভিক স্টক',
                ]);
            }
        });
        static::saved(fn (self $v) => $v->product?->syncVariantStock());
        static::deleted(fn (self $v) => $v->product?->syncVariantStock());
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function label(): string
    {
        return $this->name.($this->sku ? " [{$this->sku}]" : '');
    }
}
