<?php

namespace App\Filament\Vendor\Resources\Orders\Pages;

use App\Filament\Vendor\Resources\Orders\VendorOrderResource;
use Filament\Resources\Pages\ListRecords;

class ListVendorOrders extends ListRecords
{
    protected static string $resource = VendorOrderResource::class;
}
