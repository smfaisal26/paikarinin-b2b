<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Enums\PaymentMethod;
use App\Filament\Resources\Orders\OrderResource;
use App\Models\User;
use App\Services\OrderService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CreateOrder extends CreateRecord
{
    protected static string $resource = OrderResource::class;

    protected static bool $canCreateAnother = false;

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return $this->placeOrder($data);
        } catch (ValidationException $e) {
            // Service errors (MOQ, stock, credit limit) aren't tied to form fields, so show them clearly.
            Notification::make()->title('অর্ডার তৈরি হয়নি')->body(collect($e->errors())->flatten()->implode("\n"))->danger()->persistent()->send();
            $this->halt();
        }
    }

    private function placeOrder(array $data): Model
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
