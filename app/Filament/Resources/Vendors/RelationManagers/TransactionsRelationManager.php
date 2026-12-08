<?php

namespace App\Filament\Resources\Vendors\RelationManagers;

use App\Filament\Support\VendorLedgerTable;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;

class TransactionsRelationManager extends RelationManager
{
    protected static string $relationship = 'transactions';

    protected static ?string $title = 'হিসাব (বিক্রি, কমিশন, পেমেন্ট)';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return VendorLedgerTable::configure($table);
    }
}
