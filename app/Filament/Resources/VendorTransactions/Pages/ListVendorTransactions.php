<?php

namespace App\Filament\Resources\VendorTransactions\Pages;

use App\Filament\Resources\VendorTransactions\VendorTransactionResource;
use Filament\Resources\Pages\ListRecords;

class ListVendorTransactions extends ListRecords
{
    protected static string $resource = VendorTransactionResource::class;
}
