<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Support\Activity;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Order lifecycle. Used by the website, the API and the admin panel, so every channel
 * applies the same pricing, MOQ, stock and credit-limit rules.
 */
class OrderService
{
    public function __construct(
        private PricingService $pricing,
        private InventoryService $inventory,
    ) {}

    public function shippingCharge(string $area): float
    {
        return (float) Settings::get($area === 'inside_dhaka' ? 'shipping_inside_dhaka' : 'shipping_outside_dhaka', 0);
    }

    /**
     * @param  array<int, array{product_id:int, variant_id?:?int, quantity:int}>  $lines
     * @param  array{shipping_name:string, shipping_phone:string, shipping_address:string, shipping_city?:?string, shipping_area?:string}  $shipping
     */
    public function place(
        User $customer,
        array $lines,
        array $shipping,
        PaymentMethod $method,
        ?User $actor = null,
        string $source = 'web',
        ?string $customerNote = null,
        float $discount = 0,
        ?float $shippingOverride = null,
        ?string $adminNote = null,
    ): Order {
        $actor ??= $customer;
        $byStaff = $actor->isBackoffice();

        if (! $customer->isCustomer() || ! $customer->is_active) {
            throw ValidationException::withMessages(['customer' => 'এই কাস্টমারের অ্যাকাউন্ট সক্রিয় নয়।']);
        }
        if (! $byStaff) {
            if ($actor->id !== $customer->id) {
                throw ValidationException::withMessages(['customer' => 'অনুমতি নেই।']);
            }
            if (! $customer->canViewPrices()) {
                throw ValidationException::withMessages(['customer' => 'অর্ডার করতে আগে ইমেইল ভেরিফাই করুন।']);
            }
            if (! in_array($method, PaymentMethod::enabled(), true)) {
                throw ValidationException::withMessages(['payment_method' => 'এই পেমেন্ট পদ্ধতি এখন চালু নেই।']);
            }
            $discount = 0;
            $shippingOverride = null;
        }

        $qtyByLine = collect($lines)
            ->filter(fn ($l) => (int) ($l['quantity'] ?? 0) > 0)
            ->groupBy(fn ($l) => self::lineKey($l))
            ->map(fn ($g) => (int) $g->sum('quantity'));

        if ($qtyByLine->isEmpty()) {
            throw ValidationException::withMessages(['items' => 'কমপক্ষে একটি পণ্য দিন।']);
        }

        return DB::transaction(function () use ($customer, $qtyByLine, $shipping, $method, $actor, $byStaff, $source, $customerNote, $discount, $shippingOverride, $adminNote) {
            $productIds = $qtyByLine->keys()->map(fn ($k) => (int) explode(':', $k)[0])->unique();
            $products = Product::whereIn('id', $productIds)->lockForUpdate()->with(['groupPrices', 'priceTiers', 'activeVariants', 'vendor'])->get()->keyBy('id');
            $group = $customer->pricingGroup();
            $errors = [];
            $items = [];

            foreach ($qtyByLine as $key => $qty) {
                [$productId, $variantId] = self::parseKey($key);
                $product = $products->get($productId);
                // Staff can sell products hidden from the website ("ওয়েবসাইটে দেখাবে" off); customers cannot.
                if (! $product || ! ($byStaff ? $product->isSellableByStaff() : $product->isAvailable())) {
                    $errors["items.{$key}"] = 'একটি পণ্য আর পাওয়া যাচ্ছে না।';

                    continue;
                }
                $variant = $variantId ? $product->activeVariants->firstWhere('id', $variantId) : null;
                if ($variantId && ! $variant) {
                    $errors["items.{$key}"] = $product->name.': এই ভ্যারিয়েশন আর পাওয়া যাচ্ছে না।';

                    continue;
                }
                if (! $variant && $product->activeVariants->isNotEmpty()) {
                    $errors["items.{$key}"] = $product->name.': ভ্যারিয়েশন (সাইজ/রং) বাছাই করুন।';

                    continue;
                }
                if ($problems = $this->pricing->validateQuantity($product, $qty, $variant)) {
                    $errors["items.{$key}"] = $product->name.($variant ? " ({$variant->name})" : '').': '.implode(', ', $problems);

                    continue;
                }
                $unit = $this->pricing->unitPrice($product, $group, $qty, $variant);
                $items[] = [
                    'product' => $product,
                    'variant' => $variant,
                    'product_id' => $product->id,
                    'variant_id' => $variant?->id,
                    'variant_name' => $variant?->name,
                    'vendor_id' => $product->vendor_id,
                    'commission_percent' => $product->commissionRate(),
                    'product_name' => $product->name,
                    'sku' => $variant?->sku ?: $product->sku,
                    'unit' => $product->unit,
                    'quantity' => $qty,
                    'unit_price' => $unit,
                    'unit_cost' => $product->unitCost($variant, (float) $unit),
                    'line_total' => round($unit * $qty, 2),
                ];
            }

            if ($errors) {
                throw ValidationException::withMessages($errors);
            }

            $area = $shipping['shipping_area'] ?? 'outside_dhaka';
            $subtotal = round(array_sum(array_column($items, 'line_total')), 2);
            $discount = min(max(0, $discount), $subtotal);
            $shippingCharge = $shippingOverride ?? $this->shippingCharge($area);
            $total = round($subtotal - $discount + $shippingCharge, 2);

            $minOrder = (float) Settings::get('min_order_amount', 0);
            if (! $actor->isBackoffice() && $subtotal < $minOrder) {
                throw ValidationException::withMessages(['items' => "সর্বনিম্ন অর্ডার ৳{$minOrder}"]);
            }

            if ($method === PaymentMethod::Credit) {
                $available = $customer->availableCredit();
                if ($total > $available) {
                    throw ValidationException::withMessages([
                        'payment_method' => 'ক্রেডিট লিমিট পার হয়ে যাচ্ছে। ব্যবহারযোগ্য ক্রেডিট: ৳'.number_format($available, 2),
                    ]);
                }
            }

            $order = Order::create([
                'order_number' => 'TMP-'.uniqid(),
                'customer_id' => $customer->id,
                'created_by' => $actor->id,
                'source' => $actor->isBackoffice() ? 'staff' : $source,
                'status' => OrderStatus::Pending,
                'payment_method' => $method,
                'payment_status' => PaymentStatus::Unpaid,
                'subtotal' => $subtotal,
                'discount' => $discount,
                'shipping_charge' => $shippingCharge,
                'total' => $total,
                'paid_amount' => 0,
                'due_amount' => $total,
                'shipping_name' => $shipping['shipping_name'],
                'shipping_phone' => $shipping['shipping_phone'],
                'shipping_address' => $shipping['shipping_address'],
                'shipping_city' => $shipping['shipping_city'] ?? null,
                'shipping_area' => $area,
                'customer_note' => $customerNote,
                'admin_note' => $adminNote,
            ]);
            $order->order_number = 'PK'.now()->format('ymd').str_pad((string) $order->id, 5, '0', STR_PAD_LEFT);
            $order->save();

            foreach ($items as $item) {
                $product = $item['product'];
                $variant = $item['variant'];
                unset($item['product'], $item['variant']);
                $order->items()->create($item);
                if ($product->track_stock) {
                    $this->inventory->move($product, -$item['quantity'], 'order', $order, null, $variant);
                }
            }
            app(VendorService::class)->syncOrder($order);
            app(AdvanceService::class)->apply($order);

            Activity::log('order.created', ($actor->isBackoffice() ? 'কাস্টমারের পক্ষে ' : '')."অর্ডার {$order->order_number} তৈরি (৳{$total})", $order, [
                'customer_id' => $customer->id,
            ]);

            return $order->load('items');
        });
    }

    /**
     * Admin edit of an open order (items, prices, discount, delivery charge, shipping info).
     * Stock is adjusted by the difference, totals and due are recalculated.
     *
     * @param  array<int, array{product_id:int, variant_id?:?int, quantity:int, unit_price:float|string}>  $lines
     * @param  array<string, mixed>  $data  discount, shipping_charge, shipping_* fields, admin_note
     */
    public function update(Order $order, array $lines, array $data): Order
    {
        if (! $order->status->isEditable()) {
            throw ValidationException::withMessages(['status' => "{$order->status->label()} অর্ডার এডিট করা যাবে না।"]);
        }

        $newLines = collect($lines)
            ->filter(fn ($l) => filled($l['product_id'] ?? null) && (int) ($l['quantity'] ?? 0) > 0)
            ->groupBy(fn ($l) => self::lineKey($l))
            ->map(fn ($g) => ['quantity' => (int) $g->sum('quantity'), 'unit_price' => max(0, (float) $g->first()['unit_price'])]);

        if ($newLines->isEmpty()) {
            throw ValidationException::withMessages(['items' => 'কমপক্ষে একটি পণ্য দিন।']);
        }

        return DB::transaction(function () use ($order, $newLines, $data) {
            $order->load('items.product');
            $oldItems = $order->items->keyBy(fn ($i) => self::lineKey($i->only(['product_id', 'variant_id'])));
            $oldQty = $order->items->groupBy(fn ($i) => self::lineKey($i->only(['product_id', 'variant_id'])))->map(fn ($g) => (int) $g->sum('quantity'));
            $keys = $newLines->keys()->merge($oldQty->keys())->unique();
            $ids = fn (int $pos) => $keys->map(fn ($k) => self::parseKey($k)[$pos])->filter()->unique();
            $products = Product::withTrashed()->with('vendor')->whereIn('id', $ids(0))->get()->keyBy('id');
            $variants = ProductVariant::whereIn('id', $ids(1))->get()->keyBy('id');

            $order->items()->delete();
            foreach ($newLines as $key => $line) {
                [$productId, $variantId] = self::parseKey($key);
                $product = $products->get($productId);
                $variant = $variantId ? $variants->get($variantId) : null;
                if (! $product || ($variantId && $variant?->product_id !== $product->id)) {
                    throw ValidationException::withMessages(['items' => 'একটি পণ্য পাওয়া যায়নি।']);
                }
                if (! $variant && ! $oldItems->has($key) && $product->hasVariants()) {
                    throw ValidationException::withMessages(['items' => $product->name.': ভ্যারিয়েশন বাছাই করুন।']);
                }
                $old = $oldItems->get($key);
                $order->items()->create([
                    'product_id' => $product->id,
                    'variant_id' => $variant?->id,
                    'variant_name' => $variant?->name ?? $old?->variant_name,
                    'vendor_id' => $old ? $old->vendor_id : $product->vendor_id,
                    'commission_percent' => $old ? $old->commission_percent : $product->commissionRate(),
                    'product_name' => $product->name,
                    'sku' => $variant?->sku ?: $product->sku,
                    'unit' => $product->unit,
                    'quantity' => $line['quantity'],
                    'unit_price' => round($line['unit_price'], 2),
                    'unit_cost' => $this->editedUnitCost($product, $variant, $old, (float) $line['unit_price']),
                    'line_total' => round($line['unit_price'] * $line['quantity'], 2),
                ]);
            }

            foreach ($keys as $key) {
                [$productId, $variantId] = self::parseKey($key);
                $product = $products->get($productId);
                $diff = (int) ($newLines[$key]['quantity'] ?? 0) - (int) ($oldQty[$key] ?? 0);
                if ($product && $diff !== 0 && $product->track_stock) {
                    $variant = $variantId ? $variants->get($variantId) : null;
                    $this->inventory->move($product, -$diff, 'order_edit', $order, null, $variant);
                }
            }
            app(VendorService::class)->syncOrder($order);

            $old = $order->total;
            $subtotal = round($newLines->sum(fn ($l) => round($l['unit_price'] * $l['quantity'], 2)), 2);
            $discount = min(max(0, (float) ($data['discount'] ?? $order->discount)), $subtotal);
            $shippingCharge = max(0, (float) ($data['shipping_charge'] ?? $order->shipping_charge));

            $order->fill(collect($data)->only(['shipping_name', 'shipping_phone', 'shipping_address', 'shipping_city', 'shipping_area', 'admin_note'])->all());
            $order->subtotal = $subtotal;
            $order->discount = $discount;
            $order->shipping_charge = $shippingCharge;
            $order->total = round($subtotal - $discount + $shippingCharge, 2);
            $order->save();
            $order->refreshPaymentTotals();
            // Edited down: extra paid goes to the balance. Edited up: the customer's balance pays the new due.
            app(AdvanceService::class)->settle($order);
            app(AdvanceService::class)->apply($order);

            Activity::log('order.edited', "অর্ডার {$order->order_number} এডিট (৳{$old} → ৳{$order->total})", $order, [
                'items' => $newLines->all(),
            ]);

            return $order->load('items');
        });
    }

    /** Cost for an edited line: vendor goods follow the (kept) commission, own goods keep the cost frozen at order time. */
    private function editedUnitCost(Product $product, ?ProductVariant $variant, ?OrderItem $old, float $unitPrice): ?float
    {
        $vendorId = $old ? $old->vendor_id : $product->vendor_id;
        if ($vendorId !== null) {
            $commission = $old ? (float) ($old->commission_percent ?? 0) : (float) ($product->commissionRate() ?? 0);

            return round($unitPrice * (100 - $commission) / 100, 2);
        }
        if ($old?->unit_cost !== null && (! $variant || $old->variant_id === $variant->id)) {
            return (float) $old->unit_cost;
        }

        return $product->unitCost($variant, $unitPrice);
    }

    /** "12" or "12:5" (product:variant) so the same product in two variants stays two lines. */
    public static function lineKey(array $line): string
    {
        $variant = $line['variant_id'] ?? null;

        return (int) $line['product_id'].(filled($variant) ? ':'.(int) $variant : '');
    }

    /** @return array{0:int, 1:?int} */
    public static function parseKey(string $key): array
    {
        $parts = explode(':', $key);

        return [(int) $parts[0], isset($parts[1]) ? (int) $parts[1] : null];
    }

    public function changeStatus(Order $order, OrderStatus $to, ?string $note = null): Order
    {
        if (! $order->status->canTransitionTo($to)) {
            throw ValidationException::withMessages([
                'status' => "{$order->status->label()} থেকে {$to->label()} করা যাবে না।",
            ]);
        }

        return DB::transaction(function () use ($order, $to, $note) {
            // Re-read under a lock: admin clicks and courier webhooks can race; the second must not restock/credit twice.
            $fresh = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (! $fresh->status->canTransitionTo($to)) {
                throw ValidationException::withMessages([
                    'status' => "অর্ডারটি এখন {$fresh->status->label()}, {$to->label()} করা যাবে না।",
                ]);
            }
            $order->setRawAttributes($fresh->getAttributes(), true);
            $order->unsetRelation('items');

            $from = $order->status;
            $order->status = $to;
            match ($to) {
                OrderStatus::Confirmed => $order->confirmed_at = now(),
                OrderStatus::Shipped => $order->shipped_at = now(),
                OrderStatus::Delivered => $order->delivered_at = now(),
                OrderStatus::Cancelled => $order->cancelled_at = now(),
                OrderStatus::Returned => $order->returned_at = now(),
                default => null,
            };
            if ($note) {
                $order->admin_note = trim(($order->admin_note ? $order->admin_note."\n" : '').$note);
            }
            $order->save();

            if ($to === OrderStatus::Delivered) {
                app(PointService::class)->awardForOrder($order);
                app(WalletService::class)->creditReferral($order);
                app(VendorService::class)->creditSales($order);
            }

            if ($to->isClosedWithoutSale()) {
                foreach ($order->items as $item) {
                    if ($item->product && $item->product->track_stock) {
                        $variant = $item->variant_id ? ProductVariant::find($item->variant_id) : null;
                        $this->inventory->move($item->product, $item->quantity, $to === OrderStatus::Returned ? 'return' : 'cancel', $order, null, $variant);
                    }
                }
                $order->refreshPaymentTotals();
                app(AdvanceService::class)->settle($order);
                app(VendorService::class)->reverseSales($order);
            }

            Activity::log('order.status', "অর্ডার {$order->order_number}: {$from->label()} → {$to->label()}", $order, [
                'from' => $from->value, 'to' => $to->value, 'note' => $note,
            ]);

            return $order;
        });
    }

    /**
     * Deletes an order (soft delete, the row stays for the books). An open order gets its stock back;
     * a delivered one also gives back the points, referral commission and vendor earnings it created.
     */
    public function delete(Order $order, string $reason): void
    {
        DB::transaction(function () use ($order, $reason) {
            $order = Order::withTrashed()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($order->trashed()) {
                return; // already deleted (double click / two admins)
            }
            $order->load('items');

            if (! $order->status->isClosedWithoutSale()) {
                foreach ($order->items as $item) {
                    if ($item->product && $item->product->track_stock) {
                        $variant = $item->variant_id ? ProductVariant::find($item->variant_id) : null;
                        $this->inventory->move($item->product, $item->quantity, 'cancel', $order, 'অর্ডার ডিলিট', $variant);
                    }
                }
            }
            app(VendorService::class)->reverseSales($order);
            app(PointService::class)->reverseForOrder($order);
            app(WalletService::class)->reverseReferral($order);

            app(AdvanceService::class)->settle($order, owesNothing: true);

            $order->forceFill(['deleted_by' => auth()->id(), 'delete_reason' => mb_substr($reason, 0, 255)])->save();
            $order->delete();

            Activity::log('order.deleted', "অর্ডার {$order->order_number} ডিলিট ({$order->status->label()}, ৳{$order->total}): {$reason}", $order, [
                'status' => $order->status->value, 'total' => (float) $order->total, 'reason' => $reason,
            ]);
        });
    }

    /** Anything paid beyond the order's due goes to the customer's advance balance (usable credit). */
    public function recordPayment(Order $order, float $amount, string $method, ?string $reference = null, ?string $note = null): Payment
    {
        if ($order->isCancelled()) {
            throw ValidationException::withMessages(['amount' => 'বাতিল অর্ডারে পেমেন্ট নেওয়া যাবে না।']);
        }
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'পরিমাণ ০ এর বেশি হতে হবে।']);
        }

        return DB::transaction(function () use ($order, $amount, $method, $reference, $note) {
            Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $payment = $order->payments()->create([
                'customer_id' => $order->customer_id,
                'amount' => $amount,
                'method' => $method,
                'reference' => $reference,
                'received_by' => auth()->id(),
                'note' => $note,
                'paid_at' => now(),
            ]);
            $order->refreshPaymentTotals();

            Activity::log('payment.recorded', "অর্ডার {$order->order_number}: ৳{$amount} পেমেন্ট ({$method})", $order, [
                'payment_id' => $payment->id,
            ]);
            app(AdvanceService::class)->settle($order);

            return $payment;
        });
    }
}
