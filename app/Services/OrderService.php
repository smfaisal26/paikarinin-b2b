<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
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
     * @param  array<int, array{product_id:int, quantity:int}>  $lines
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

        $qtyByProduct = collect($lines)
            ->filter(fn ($l) => (int) ($l['quantity'] ?? 0) > 0)
            ->groupBy(fn ($l) => (int) $l['product_id'])
            ->map(fn ($g) => (int) $g->sum('quantity'));

        if ($qtyByProduct->isEmpty()) {
            throw ValidationException::withMessages(['items' => 'কমপক্ষে একটি পণ্য দিন।']);
        }

        return DB::transaction(function () use ($customer, $qtyByProduct, $shipping, $method, $actor, $source, $customerNote, $discount, $shippingOverride, $adminNote) {
            $products = Product::whereIn('id', $qtyByProduct->keys())->lockForUpdate()->with(['groupPrices', 'priceTiers'])->get()->keyBy('id');
            $group = $customer->pricingGroup();
            $errors = [];
            $items = [];

            foreach ($qtyByProduct as $productId => $qty) {
                $product = $products->get($productId);
                if (! $product || ! $product->is_active) {
                    $errors["items.{$productId}"] = 'একটি পণ্য আর পাওয়া যাচ্ছে না।';

                    continue;
                }
                if ($problems = $this->pricing->validateQuantity($product, $qty)) {
                    $errors["items.{$productId}"] = $product->name.': '.implode(', ', $problems);

                    continue;
                }
                $unit = $this->pricing->unitPrice($product, $group, $qty);
                $items[] = [
                    'product' => $product,
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'sku' => $product->sku,
                    'unit' => $product->unit,
                    'quantity' => $qty,
                    'unit_price' => $unit,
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
                unset($item['product']);
                $order->items()->create($item);
                if ($product->track_stock) {
                    $this->inventory->move($product, -$item['quantity'], 'order', $order);
                }
            }

            Activity::log('order.created', ($actor->isBackoffice() ? 'কাস্টমারের পক্ষে ' : '')."অর্ডার {$order->order_number} তৈরি (৳{$total})", $order, [
                'customer_id' => $customer->id,
            ]);

            return $order->load('items');
        });
    }

    public function changeStatus(Order $order, OrderStatus $to, ?string $note = null): Order
    {
        if (! $order->status->canTransitionTo($to)) {
            throw ValidationException::withMessages([
                'status' => "{$order->status->label()} থেকে {$to->label()} করা যাবে না।",
            ]);
        }

        return DB::transaction(function () use ($order, $to, $note) {
            $from = $order->status;
            $order->status = $to;
            match ($to) {
                OrderStatus::Confirmed => $order->confirmed_at = now(),
                OrderStatus::Shipped => $order->shipped_at = now(),
                OrderStatus::Delivered => $order->delivered_at = now(),
                OrderStatus::Cancelled => $order->cancelled_at = now(),
                default => null,
            };
            if ($note) {
                $order->admin_note = trim(($order->admin_note ? $order->admin_note."\n" : '').$note);
            }
            $order->save();

            if ($to === OrderStatus::Delivered) {
                app(PointService::class)->awardForOrder($order);
            }

            if ($to === OrderStatus::Cancelled) {
                foreach ($order->items as $item) {
                    if ($item->product && $item->product->track_stock) {
                        $this->inventory->move($item->product, $item->quantity, 'cancel', $order);
                    }
                }
                $order->refreshPaymentTotals();
            }

            Activity::log('order.status', "অর্ডার {$order->order_number}: {$from->label()} → {$to->label()}", $order, [
                'from' => $from->value, 'to' => $to->value, 'note' => $note,
            ]);

            return $order;
        });
    }

    public function recordPayment(Order $order, float $amount, string $method, ?string $reference = null, ?string $note = null): Payment
    {
        if ($order->isCancelled()) {
            throw ValidationException::withMessages(['amount' => 'বাতিল অর্ডারে পেমেন্ট নেওয়া যাবে না।']);
        }
        if ($amount <= 0 || $amount > (float) $order->due_amount + 0.001) {
            throw ValidationException::withMessages(['amount' => 'পরিমাণ ০ থেকে বাকি (৳'.number_format((float) $order->due_amount, 2).') এর মধ্যে হতে হবে।']);
        }

        return DB::transaction(function () use ($order, $amount, $method, $reference, $note) {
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

            return $payment;
        });
    }
}
