<?php

namespace App\Filament\Vendor\Resources\Orders\Pages;

use App\Filament\Vendor\Resources\Orders\VendorOrderResource;
use Filament\Resources\Pages\ViewRecord;

class ViewVendorOrder extends ViewRecord
{
    protected static string $resource = VendorOrderResource::class;

    protected function getHeaderActions(): array
    {
        return [VendorOrderResource::statusAction()->after(fn () => $this->record->refresh())];
    }
}
