<?php

namespace App\Services;

use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Every stock change goes through here so there is always an audit trail. */
class InventoryService
{
    public function move(Product $product, int $quantity, string $type, ?Model $reference = null, ?string $note = null): ?StockMovement
    {
        if ($quantity === 0) {
            return null;
        }
        if (! array_key_exists($type, StockMovement::TYPES)) {
            throw new InvalidArgumentException("Unknown stock movement type [{$type}]");
        }

        return DB::transaction(function () use ($product, $quantity, $type, $reference, $note) {
            $locked = Product::withTrashed()->whereKey($product->getKey())->lockForUpdate()->firstOrFail();
            $locked->stock_qty += $quantity;
            $locked->saveQuietly(); // the movement row is the audit trail
            $product->stock_qty = $locked->stock_qty;

            return StockMovement::create([
                'product_id' => $locked->id,
                'type' => $type,
                'quantity' => $quantity,
                'balance_after' => $locked->stock_qty,
                'reference_type' => $reference?->getMorphClass(),
                'reference_id' => $reference?->getKey(),
                'user_id' => auth()->id(),
                'note' => $note,
            ]);
        });
    }
}
