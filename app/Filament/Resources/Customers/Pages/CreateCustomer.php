<?php

namespace App\Filament\Resources\Customers\Pages;

use App\Enums\Role;
use App\Filament\Resources\Customers\CustomerResource;
use Filament\Resources\Pages\CreateRecord;

class CreateCustomer extends CreateRecord
{
    protected static string $resource = CustomerResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        // Customers added by staff/admin are trusted: no email verification needed.
        return $data + ['role' => Role::Customer, 'email_verified_at' => now(), 'approved_at' => now()];
    }
}
