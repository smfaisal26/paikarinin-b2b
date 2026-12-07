<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'order_number' => $this->order_number,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'payment_method' => $this->payment_method->value,
            'payment_status' => $this->payment_status->value,
            'subtotal' => (float) $this->subtotal,
            'discount' => (float) $this->discount,
            'shipping_charge' => (float) $this->shipping_charge,
            'total' => (float) $this->total,
            'paid_amount' => (float) $this->paid_amount,
            'due_amount' => (float) $this->due_amount,
            'shipping' => [
                'name' => $this->shipping_name, 'phone' => $this->shipping_phone,
                'address' => $this->shipping_address, 'city' => $this->shipping_city, 'area' => $this->shipping_area,
            ],
            'customer_note' => $this->customer_note,
            'courier' => $this->courier ? [
                'name' => $this->courier,
                'status' => $this->courier_status,
                'tracking_code' => $this->courier_tracking_code,
                'tracking_url' => $this->trackingUrl(),
            ] : null,
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($i) => [
                'product_id' => $i->product_id, 'variant_id' => $i->variant_id, 'variant_name' => $i->variant_name, 'name' => $i->product_name, 'sku' => $i->sku, 'unit' => $i->unit,
                'quantity' => $i->quantity, 'unit_price' => (float) $i->unit_price, 'line_total' => (float) $i->line_total,
            ])),
            'invoice_url' => route('orders.invoice', $this->resource),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
