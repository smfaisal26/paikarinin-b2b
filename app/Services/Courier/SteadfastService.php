<?php

namespace App\Services\Courier;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Services\OrderService;
use App\Support\Activity;
use App\Support\Settings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Steadfast Courier (portal.packzy.com) integration.
 * API key / secret key are entered by the admin in Admin › সাইট সেটিংস › Steadfast.
 */
class SteadfastService
{
    /** Steadfast delivery_status → Bangla label. */
    public const STATUSES = [
        'in_review' => 'রিভিউতে',
        'pending' => 'পথে আছে',
        'hold' => 'হোল্ড',
        'delivered_approval_pending' => 'ডেলিভারড (অনুমোদন বাকি)',
        'partial_delivered_approval_pending' => 'আংশিক ডেলিভারড (অনুমোদন বাকি)',
        'cancelled_approval_pending' => 'বাতিল (অনুমোদন বাকি)',
        'unknown_approval_pending' => 'অজানা (অনুমোদন বাকি)',
        'delivered' => 'ডেলিভারড',
        'partial_delivered' => 'আংশিক ডেলিভারড',
        'cancelled' => 'বাতিল/রিটার্ন',
        'unknown' => 'অজানা',
        'exceptional' => 'সমস্যা (সাপোর্টে যোগাযোগ করুন)',
    ];

    public function __construct(private OrderService $orders) {}

    public function isConfigured(): bool
    {
        return (bool) Settings::get('steadfast_enabled')
            && filled(Settings::get('steadfast_api_key'))
            && filled(Settings::get('steadfast_secret_key'));
    }

    public function canSend(Order $order): bool
    {
        return $this->isConfigured()
            && ! $order->sentToCourier()
            && in_array($order->status, [OrderStatus::Confirmed, OrderStatus::Processing], true);
    }

    private function client(): PendingRequest
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Steadfast চালু নেই বা API কী দেওয়া হয়নি (সাইট সেটিংস দেখুন)।');
        }

        return Http::baseUrl(rtrim((string) Settings::get('steadfast_base_url'), '/'))
            ->withHeaders([
                'Api-Key' => (string) Settings::get('steadfast_api_key'),
                'Secret-Key' => (string) Settings::get('steadfast_secret_key'),
            ])
            ->acceptJson()
            ->asJson()
            ->timeout(20)
            ->connectTimeout(10);
    }

    private function call(string $method, string $uri, array $data = []): array
    {
        try {
            $response = $this->client()->send($method, $uri, $method === 'GET' ? [] : ['json' => $data]);
        } catch (ConnectionException) {
            throw new RuntimeException('Steadfast সার্ভারে সংযোগ করা যায়নি। পরে আবার চেষ্টা করুন।');
        }

        if ($response->status() === 401) {
            throw new RuntimeException('Steadfast API কী বা সিক্রেট কী ভুল।');
        }

        $json = $response->json() ?? [];
        if ($response->failed() || (isset($json['status']) && (int) $json['status'] >= 400)) {
            $msg = $json['message'] ?? $json['errors'] ?? $response->body();
            throw new RuntimeException('Steadfast: '.(is_array($msg) ? json_encode($msg, JSON_UNESCAPED_UNICODE) : $msg));
        }

        return $json;
    }

    /** Current Steadfast balance, used as a connection test. */
    public function balance(): float
    {
        return (float) ($this->call('GET', '/get_balance')['current_balance'] ?? 0);
    }

    /** Book a parcel for the order. COD amount = what the customer still owes. */
    public function send(Order $order, ?float $codAmount = null, ?string $note = null): Order
    {
        if ($order->sentToCourier()) {
            throw new RuntimeException('এই অর্ডার আগেই কুরিয়ারে পাঠানো হয়েছে।');
        }
        if (! in_array($order->status, [OrderStatus::Confirmed, OrderStatus::Processing], true)) {
            throw new RuntimeException('শুধু কনফার্মড বা প্রস্তুত অর্ডার কুরিয়ারে পাঠানো যাবে।');
        }

        $order->loadMissing('items');
        $cod = round($codAmount ?? (float) $order->due_amount, 2);

        $json = $this->call('POST', '/create_order', array_filter([
            'invoice' => $order->order_number,
            'recipient_name' => mb_substr($order->shipping_name, 0, 100),
            'recipient_phone' => $this->phone($order->shipping_phone),
            'recipient_address' => mb_substr(trim($order->shipping_address.($order->shipping_city ? ', '.$order->shipping_city : '')), 0, 250),
            'cod_amount' => $cod,
            'item_description' => mb_substr($order->items->map(fn ($i) => "{$i->product_name} x{$i->quantity}")->implode(', '), 0, 250),
            'note' => $note,
        ], fn ($v) => $v !== null && $v !== ''));

        $c = $json['consignment'] ?? null;
        if (! $c || empty($c['consignment_id'])) {
            throw new RuntimeException('Steadfast থেকে কনসাইনমেন্ট নম্বর পাওয়া যায়নি: '.json_encode($json, JSON_UNESCAPED_UNICODE));
        }

        return DB::transaction(function () use ($order, $c, $cod) {
            $order->forceFill([
                'courier' => 'steadfast',
                'courier_consignment_id' => (string) $c['consignment_id'],
                'courier_tracking_code' => $c['tracking_code'] ?? null,
                'courier_status' => $c['status'] ?? 'in_review',
                'courier_cod_amount' => $cod,
                'courier_sent_at' => now(),
                'courier_updated_at' => now(),
            ])->save();

            $this->orders->changeStatus($order, OrderStatus::Shipped, "Steadfast-এ পাঠানো হয়েছে (ট্র্যাকিং {$order->courier_tracking_code})");
            Activity::log('courier.sent', "অর্ডার {$order->order_number} Steadfast-এ পাঠানো (COD ৳{$cod})", $order, $c);

            return $order;
        });
    }

    /** Pull the latest status from Steadfast. */
    public function refresh(Order $order): Order
    {
        if (! $order->sentToCourier()) {
            throw new RuntimeException('এই অর্ডার কুরিয়ারে পাঠানো হয়নি।');
        }
        $json = $this->call('GET', '/status_by_cid/'.rawurlencode($order->courier_consignment_id));

        return $this->applyStatus($order, (string) ($json['delivery_status'] ?? ''), null);
    }

    /**
     * Apply a Steadfast status to our order (from refresh or webhook). Idempotent.
     * Final "delivered" marks the order delivered and, if enabled, records the COD collection.
     */
    public function applyStatus(Order $order, string $status, ?float $codCollected): Order
    {
        if ($status === '' || ! array_key_exists($status, self::STATUSES)) {
            return $order;
        }

        return DB::transaction(function () use ($order, $status, $codCollected) {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $changed = $order->courier_status !== $status;
            $order->forceFill(['courier_status' => $status, 'courier_updated_at' => now()])->save();

            if ($changed) {
                Activity::log('courier.status', "অর্ডার {$order->order_number}: Steadfast স্ট্যাটাস → ".self::STATUSES[$status], $order);
            }

            if (in_array($status, ['delivered', 'partial_delivered'], true) && $order->status === OrderStatus::Shipped) {
                $this->orders->changeStatus($order, OrderStatus::Delivered, 'Steadfast: '.self::STATUSES[$status]);

                // Partial delivery without a reported amount (manual refresh): staff record the real collection.
                $collected = $codCollected ?? ($status === 'delivered' ? (float) $order->courier_cod_amount : 0.0);
                $amount = $collected; // more than the due goes to the customer's advance balance
                if (Settings::get('steadfast_auto_cod_payment', true) && $amount > 0) {
                    $this->orders->recordPayment($order->fresh(), $amount, 'courier_cod', $order->courier_consignment_id, 'Steadfast COD (স্বয়ংক্রিয়)');
                }
            }

            // Courier gave up / sent it back: mark the order returned (stock comes back, no due).
            if ($status === 'cancelled' && $order->status === OrderStatus::Shipped) {
                $this->orders->changeStatus($order, OrderStatus::Returned, 'Steadfast: '.self::STATUSES[$status]);
            }

            return $order->fresh();
        });
    }

    /** Steadfast wants an 11-digit local number (01XXXXXXXXX). */
    private function phone(string $phone): string
    {
        $digits = preg_replace('/\D/', '', $phone);

        return str_starts_with($digits, '880') ? substr($digits, 2) : $digits;
    }
}
