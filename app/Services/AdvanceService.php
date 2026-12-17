<?php

namespace App\Services;

use App\Models\AdvanceTransaction;
use App\Models\Order;
use App\Models\User;
use App\Support\Activity;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Customer advance balance. Money paid beyond an invoice (or paid on an order that is
 * later cancelled/returned/deleted or edited down) is kept for the customer: it raises
 * their usable credit and is used automatically on their next order.
 *
 * Every move is a Payment row with method "advance" on the order (negative = taken off
 * the order into the balance, positive = balance used on the order), mirrored in
 * advance_transactions. Cash reports skip "advance" rows, so real collections stay true.
 */
class AdvanceService
{
    /** Move whatever is paid beyond what the order now owes into the customer's balance. Idempotent. */
    public function settle(Order $order, bool $owesNothing = false): float
    {
        $paid = (float) $order->payments()->where('status', 'completed')->sum('amount');
        $owes = $owesNothing || $order->isCancelled() || $order->trashed() ? 0.0 : (float) $order->total;
        $excess = round($paid - $owes, 2);
        if ($excess < 0.01) {
            return 0.0;
        }

        $order->payments()->create([
            'customer_id' => $order->customer_id, 'amount' => -$excess, 'method' => 'advance',
            'received_by' => auth()->id(), 'note' => 'বাড়তি টাকা অগ্রিম ব্যালেন্সে জমা', 'paid_at' => now(),
        ]);
        $order->refreshPaymentTotals();
        $this->move($order->customer_id, $excess, 'overpayment', $order, "অর্ডার {$order->order_number} থেকে বাড়তি ৳{$excess}");

        return $excess;
    }

    /** Use the customer's balance to pay this order's due. */
    public function apply(Order $order): float
    {
        if ($order->isCancelled() || (float) $order->due_amount <= 0) {
            return 0.0;
        }
        $customer = User::whereKey($order->customer_id)->lockForUpdate()->first();
        $amount = round(min((float) $customer->advance_balance, (float) $order->due_amount), 2);
        if ($amount < 0.01) {
            return 0.0;
        }

        $order->payments()->create([
            'customer_id' => $order->customer_id, 'amount' => $amount, 'method' => 'advance',
            'received_by' => auth()->id(), 'note' => 'অগ্রিম ব্যালেন্স থেকে', 'paid_at' => now(),
        ]);
        $order->refreshPaymentTotals();
        $this->move($order->customer_id, -$amount, 'applied', $order, "অর্ডার {$order->order_number} এ ব্যবহার");

        return $amount;
    }

    /** Admin: add (deposit) or remove (refund) balance by hand. */
    public function adjust(User $customer, float $amount, string $note): void
    {
        $amount = round($amount, 2);
        if (abs($amount) < 0.01) {
            throw ValidationException::withMessages(['amount' => 'পরিমাণ ০ হতে পারবে না।']);
        }
        DB::transaction(function () use ($customer, $amount, $note) {
            $fresh = User::whereKey($customer->id)->lockForUpdate()->firstOrFail();
            if ($fresh->advance_balance + $amount < -0.001) {
                throw ValidationException::withMessages(['amount' => 'ব্যালেন্স ৳'.number_format((float) $fresh->advance_balance, 2).' এর বেশি কমানো যাবে না।']);
            }
            $this->move($customer->id, $amount, 'adjusted', null, $note);
            $customer->advance_balance = $fresh->fresh()->advance_balance;
        });
    }

    private function move(int $customerId, float $amount, string $type, ?Order $order, string $note): void
    {
        DB::transaction(function () use ($customerId, $amount, $type, $order, $note) {
            $customer = User::whereKey($customerId)->lockForUpdate()->firstOrFail();
            AdvanceTransaction::create([
                'customer_id' => $customerId, 'amount' => $amount, 'type' => $type,
                'order_id' => $order?->id, 'note' => mb_substr($note, 0, 255), 'created_by' => auth()->id(),
            ]);
            $customer->forceFill(['advance_balance' => round((float) $customer->advance_balance + $amount, 2)])->save();
            Activity::log('advance.'.$type, "{$customer->name}: অগ্রিম ব্যালেন্স ".($amount >= 0 ? '+' : '')."৳{$amount} ({$note})", $order ?? $customer, [
                'amount' => $amount, 'balance' => (float) $customer->advance_balance,
            ]);
        });
    }
}
