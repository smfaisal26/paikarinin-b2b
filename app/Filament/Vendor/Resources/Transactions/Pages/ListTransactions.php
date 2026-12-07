<?php

namespace App\Filament\Vendor\Resources\Transactions\Pages;

use App\Filament\Vendor\Resources\Transactions\TransactionResource;
use Filament\Resources\Pages\ListRecords;

class ListTransactions extends ListRecords
{
    protected static string $resource = TransactionResource::class;
}
