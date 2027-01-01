<?php

namespace App\Filament\Resources\WalletTransactions;

use App\Filament\Concerns\AdminOnly;
use App\Models\WalletTransaction;
use App\Services\WalletService;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class WalletTransactionResource extends Resource
{
    use AdminOnly;

    protected static ?string $model = WalletTransaction::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedWallet;

    protected static string|UnitEnum|null $navigationGroup = 'পয়েন্ট';

    protected static ?int $navigationSort = 4;

    protected static ?string $modelLabel = 'ওয়ালেটের হিসাব';

    protected static ?string $pluralModelLabel = 'ওয়ালেটের হিসাব';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('তারিখ')->dateTime('d M Y, h:i A')->sortable(),
                TextColumn::make('user.name')->label('কাস্টমার')->searchable(),
                TextColumn::make('type')->label('ধরন')->badge()->formatStateUsing(fn (string $state) => WalletTransaction::TYPES[$state] ?? $state)
                    ->color(fn (string $state) => $state === 'referral' ? 'success' : 'gray'),
                TextColumn::make('amount')->label('টাকা')->formatStateUsing(fn ($state) => ((float) $state > 0 ? '+' : '').'৳'.number_format((float) $state, 2))
                    ->color(fn ($state) => (float) $state >= 0 ? 'success' : 'danger'),
                TextColumn::make('level')->label('ধাপ')->placeholder('—')->badge()
                    ->formatStateUsing(fn ($state) => WalletService::LEVEL_NAMES[(int) $state] ?? $state),
                TextColumn::make('sourceUser.name')->label('যার অর্ডার থেকে')->placeholder('—')->toggleable(),
                TextColumn::make('order.order_number')->label('অর্ডার')->placeholder('—')->toggleable(),
                TextColumn::make('note')->label('বিবরণ')->wrap(),
                TextColumn::make('creator.name')->label('করেছেন')->placeholder('সিস্টেম')->toggleable(),
            ])
            ->filters([SelectFilter::make('type')->label('ধরন')->options(WalletTransaction::TYPES)]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListWalletTransactions::route('/')];
    }
}
