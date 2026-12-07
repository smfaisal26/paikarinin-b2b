<?php

namespace App\Filament\Resources\VendorTransactions;

use App\Filament\Support\VendorLedgerTable;
use App\Models\VendorTransaction;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/** Vendor-wise sales / commission / payout report. */
class VendorTransactionResource extends Resource
{
    protected static ?string $model = VendorTransaction::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|UnitEnum|null $navigationGroup = 'ভেন্ডর';

    protected static ?string $modelLabel = 'ভেন্ডর হিসাব';

    protected static ?string $pluralModelLabel = 'ভেন্ডর হিসাব ও রিপোর্ট';

    protected static ?int $navigationSort = 2;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasPermission('vendors.finance');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return VendorLedgerTable::configure($table, showVendor: true);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListVendorTransactions::route('/')];
    }
}
