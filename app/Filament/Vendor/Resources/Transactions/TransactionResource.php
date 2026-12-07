<?php

namespace App\Filament\Vendor\Resources\Transactions;

use App\Filament\Support\VendorLedgerTable;
use App\Models\VendorTransaction;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Vendor's own sales, commission, payments and adjustments. */
class TransactionResource extends Resource
{
    protected static ?string $model = VendorTransaction::class;

    protected static ?string $slug = 'account';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?string $modelLabel = 'হিসাব';

    protected static ?string $pluralModelLabel = 'হিসাব ও পেমেন্ট';

    protected static ?int $navigationSort = 3;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('vendor_id', auth()->user()?->vendor_id ?? 0)
            ->with(['order' => fn ($q) => $q->select(['id', 'order_number'])]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return VendorLedgerTable::configure($table);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListTransactions::route('/')];
    }
}
