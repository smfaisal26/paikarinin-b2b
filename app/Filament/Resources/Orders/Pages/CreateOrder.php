<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Enums\PaymentMethod;
use App\Filament\Resources\Orders\OrderResource;
use App\Models\User;
use App\Services\OrderService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateOrder extends CreateRecord
{
    protected static string $resource = OrderResource::class;

    protected static bool $canCreateAnother = false;

    protected function handleRecordCreation(array $data): Model
    {
        return app(OrderService::class)->place(
            customer: User::findOrFail($data['customer_id']),
            lines: $data['items'],
            shipping: collect($data)->only(['shipping_name', 'shipping_phone', 'shipping_address', 'shipping_city', 'shipping_area'])->all(),
            method: PaymentMethod::from($data['payment_method']),
            actor: auth()->user(),
            source: 'staff',
            discount: (float) ($data['discount'] ?? 0),
            shippingOverride: filled($data['shipping_override'] ?? null) ? (float) $data['shipping_override'] : null,
            adminNote: $data['admin_note'] ?? null,
        );
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
