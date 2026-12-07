<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorOrder;
use App\Models\VendorTransaction;
use App\Support\Activity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/** Vendor share of orders, vendor ledger (payable balance) and vendor notifications. */
class VendorService
{
    /** Create/remove vendor_orders so each vendor with items in the order has exactly one. */
    public function syncOrder(Order $order): void
    {
        $vendorIds = $order->items()->whereNotNull('vendor_id')->distinct()->pluck('vendor_id');
        $order->vendorOrders()->whereNotIn('vendor_id', $vendorIds)->delete();

        foreach ($vendorIds as $vendorId) {
            $vo = VendorOrder::firstOrCreate(['order_id' => $order->id, 'vendor_id' => $vendorId], ['status' => 'new']);
            if ($vo->wasRecentlyCreated) {
                $number = $order->order_number;
                DB::afterCommit(fn () => $this->notifyVendor((int) $vendorId, "নতুন অর্ডার {$number}",
                    "আপনার পণ্যের নতুন অর্ডার এসেছে: {$number}\nভেন্ডর প্যানেলে দেখে প্যাকিং শুরু করুন: ".url('/vendor')));
            }
        }
    }

    /** On delivery: credit each vendor its line totals minus commission. Idempotent. */
    public function creditSales(Order $order): void
    {
        $order->loadMissing('items');
        foreach ($order->items->whereNotNull('vendor_id')->groupBy('vendor_id') as $vendorId => $items) {
            $vendor = Vendor::find($vendorId);
            if (! $vendor || $this->net($vendor, $order) > 0) {
                continue; // already credited
            }
            $gross = round((float) $items->sum('line_total'), 2);
            $commission = round($items->sum(fn ($i) => (float) $i->line_total * (float) ($i->commission_percent ?? $vendor->commissionPercent()) / 100), 2);
            $this->record($vendor, 'sale', round($gross - $commission, 2), $order, "অর্ডার {$order->order_number} ডেলিভারি", $gross, $commission);
        }
    }

    /** Cancelled/returned after being credited: take the sale back. */
    public function reverseSales(Order $order): void
    {
        $vendorIds = VendorTransaction::where('order_id', $order->id)->distinct()->pluck('vendor_id');
        foreach ($vendorIds as $vendorId) {
            $vendor = Vendor::find($vendorId);
            $net = $vendor ? $this->net($vendor, $order) : 0;
            if ($net > 0) {
                $this->record($vendor, 'return', -$net, $order, "অর্ডার {$order->order_number} ফেরত/বাতিল");
            }
        }
    }

    /** Net sale minus return already recorded for this vendor + order. */
    private function net(Vendor $vendor, Order $order): float
    {
        return round((float) VendorTransaction::where('vendor_id', $vendor->id)->where('order_id', $order->id)
            ->whereIn('type', ['sale', 'return'])->sum('amount'), 2);
    }

    public function payout(Vendor $vendor, float $amount, ?string $reference, ?string $note): VendorTransaction
    {
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'পরিমাণ ০-এর বেশি হতে হবে।']);
        }

        return $this->record($vendor, 'payout', -$amount, null, $note ?: 'ভেন্ডরকে পেমেন্ট', reference: $reference);
    }

    public function adjust(Vendor $vendor, float $amount, string $note): VendorTransaction
    {
        if ($amount == 0) {
            throw ValidationException::withMessages(['amount' => 'পরিমাণ ০ হতে পারবে না।']);
        }

        return $this->record($vendor, 'adjustment', $amount, null, $note);
    }

    private function record(Vendor $vendor, string $type, float $amount, ?Order $order, string $note, ?float $gross = null, ?float $commission = null, ?string $reference = null): VendorTransaction
    {
        return DB::transaction(function () use ($vendor, $type, $amount, $order, $note, $gross, $commission, $reference) {
            $locked = Vendor::whereKey($vendor->id)->lockForUpdate()->firstOrFail();
            $locked->balance = round((float) $locked->balance + $amount, 2);
            $locked->saveQuietly();
            $vendor->balance = $locked->balance;

            $tx = VendorTransaction::create([
                'vendor_id' => $vendor->id, 'type' => $type, 'amount' => $amount, 'gross' => $gross,
                'commission' => $commission, 'balance_after' => $locked->balance, 'order_id' => $order?->id,
                'reference' => $reference, 'note' => $note, 'user_id' => auth()->id(),
            ]);
            Activity::log('vendor.'.$type, "ভেন্ডর {$vendor->name}: ".VendorTransaction::TYPES[$type]." ৳{$amount}", $vendor, ['transaction_id' => $tx->id]);

            return $tx;
        });
    }

    public function approve(Product $product): void
    {
        $product->forceFill(['approval_status' => 'approved', 'rejection_reason' => null, 'approved_at' => now(), 'approved_by' => auth()->id()])->save();
        Activity::log('product.approved', "পণ্য \"{$product->name}\" অনুমোদিত", $product);
        if ($product->vendor_id) {
            $this->notifyVendor($product->vendor_id, 'পণ্য অনুমোদিত', "আপনার পণ্য \"{$product->name}\" অনুমোদিত হয়েছে এবং ওয়েবসাইটে দেখা যাচ্ছে।");
        }
    }

    public function reject(Product $product, string $reason): void
    {
        $product->forceFill(['approval_status' => 'rejected', 'rejection_reason' => $reason])->save();
        Activity::log('product.rejected', "পণ্য \"{$product->name}\" বাতিল: {$reason}", $product);
        if ($product->vendor_id) {
            $this->notifyVendor($product->vendor_id, 'পণ্য অনুমোদন হয়নি', "আপনার পণ্য \"{$product->name}\" অনুমোদন হয়নি।\nকারণ: {$reason}\nঠিক করে আবার জমা দিন।");
        }
    }

    /** Email the vendor's active logins after the response; mail failures never break the request. */
    public function notifyVendor(int $vendorId, string $subject, string $body): void
    {
        $emails = User::where('vendor_id', $vendorId)->where('is_active', true)->pluck('email')
            ->merge(Vendor::whereKey($vendorId)->pluck('email'))->filter()->unique()->values()->all();
        if ($emails === []) {
            return;
        }
        $send = fn () => rescue(fn () => Mail::raw($body, fn ($m) => $m->to($emails)->subject('Paikarinin: '.$subject)), report: false);
        app()->runningUnitTests() ? $send() : defer($send);
    }
}
