<?php

namespace App\Services;

use App\Models\CustomerGroup;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Support\Settings;

/**
 * Single source of truth for "what does this user pay for this product at this quantity".
 *
 * Rules (all editable from admin, no code changes):
 *  1. Group base price  = fixed group price for the product, if set;
 *                         otherwise product base price minus the group's discount %.
 *  2. Quantity tiers     = group-specific tier price as-is, or a general tier
 *                         (no group) minus the group's discount %.
 *  3. Unit price         = lowest of the group base price and every tier whose min_qty <= qty.
 */
class PricingService
{
    public function visibilityReason(?User $user): ?string
    {
        if ($user === null) {
            return 'guest';
        }
        if ($user->canViewPrices()) {
            return null;
        }
        if (! $user->is_active) {
            return 'inactive';
        }
        if (! $user->hasVerifiedEmail()) {
            return 'unverified';
        }

        return 'pending_approval';
    }

    public function hiddenMessage(string $reason): string
    {
        return match ($reason) {
            'guest' => Settings::get('guest_price_message'),
            'unverified' => Settings::get('unverified_price_message'),
            'pending_approval' => Settings::get('pending_approval_message'),
            default => 'আপনার অ্যাকাউন্ট নিষ্ক্রিয়',
        };
    }

    /** Unit price for a quantity. Caller must check visibility first. */
    public function unitPrice(Product $product, ?CustomerGroup $group, int $qty, ?ProductVariant $variant = null): float
    {
        $discount = $group ? (float) $group->discount_percent : 0.0;
        $applyDiscount = fn (float $p) => round($p * (1 - $discount / 100), 2);

        // A variant with its own price uses that price (with the group's % discount), no tiers.
        if ($variant !== null && $variant->price !== null) {
            return $applyDiscount((float) $variant->price);
        }

        $groupPrice = $group
            ? $product->groupPrices->firstWhere('customer_group_id', $group->id)?->price
            : null;

        $candidates = [$groupPrice !== null ? (float) $groupPrice : $applyDiscount((float) $product->base_price)];

        foreach ($product->priceTiers as $tier) {
            if ($tier->min_qty > $qty) {
                continue;
            }
            if ($tier->customer_group_id === null) {
                $candidates[] = $applyDiscount((float) $tier->price);
            } elseif ($group && $tier->customer_group_id === $group->id) {
                $candidates[] = (float) $tier->price;
            }
        }

        return min($candidates);
    }

    /** Price-break table for display: [[min_qty, unit_price], ...] for the user's group. */
    public function tierTable(Product $product, ?CustomerGroup $group): array
    {
        $breaks = $product->priceTiers
            ->filter(fn ($t) => $t->customer_group_id === null || ($group && $t->customer_group_id === $group->id))
            ->pluck('min_qty')
            ->push(max(1, $product->moq))
            ->filter(fn ($q) => $q >= $product->moq)
            ->unique()->sort()->values();

        $rows = [];
        $last = null;
        foreach ($breaks as $qty) {
            $price = $this->unitPrice($product, $group, $qty);
            if ($price !== $last) {
                $rows[] = ['min_qty' => $qty, 'unit_price' => $price];
                $last = $price;
            }
        }

        return $rows;
    }

    /** Validate a quantity against MOQ, order step and stock. Returns error messages. */
    public function validateQuantity(Product $product, int $qty, ?ProductVariant $variant = null): array
    {
        $errors = [];
        if ($product->is_stock_out) {
            return ['এই পণ্যটি এখন স্টক আউট, অর্ডার নেওয়া হচ্ছে না'];
        }
        if ($qty < $product->moq) {
            $errors[] = "সর্বনিম্ন অর্ডার {$product->moq} {$product->unit}";
        }
        if ($product->order_step > 1 && $qty % $product->order_step !== 0) {
            $errors[] = "পরিমাণ {$product->order_step}-এর গুণিতক হতে হবে";
        }
        $stock = $variant ? $variant->stock_qty : $product->stock_qty;
        if ($product->track_stock && $qty > $stock && ! Product::backorderAllowed()) {
            $errors[] = "স্টকে আছে মাত্র {$stock} {$product->unit}";
        }

        return $errors;
    }

    /** Full quote used by the web UI and the API. */
    public function quote(Product $product, ?User $user, ?int $qty = null, ?ProductVariant $variant = null): array
    {
        $product->loadMissing(['groupPrices', 'priceTiers']);
        $qty ??= max(1, $product->moq);
        $reason = $this->visibilityReason($user);

        if ($reason !== null) {
            return [
                'price_visible' => false,
                'price_message' => $this->hiddenMessage($reason),
                'hidden_reason' => $reason,
                'moq' => $product->moq,
                'order_step' => $product->order_step,
            ];
        }

        $group = $user->pricingGroup();
        $unit = $this->unitPrice($product, $group, $qty, $variant);

        return [
            'price_visible' => true,
            'currency' => Settings::get('currency_symbol', '৳'),
            'customer_group' => $group?->name,
            'quantity' => $qty,
            'unit_price' => $unit,
            'total' => round($unit * $qty, 2),
            'mrp' => $product->mrp !== null ? (float) $product->mrp : null,
            'moq' => $product->moq,
            'order_step' => $product->order_step,
            'tiers' => $variant?->price !== null ? [['min_qty' => max(1, $product->moq), 'unit_price' => $unit]] : $this->tierTable($product, $group),
            'quantity_errors' => $this->validateQuantity($product, $qty, $variant),
        ];
    }
}
