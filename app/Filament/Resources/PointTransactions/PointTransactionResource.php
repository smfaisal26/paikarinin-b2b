<?php

namespace App\Filament\Resources\PointTransactions;

use App\Filament\Concerns\AdminOnly;
use App\Models\PointTransaction;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class PointTransactionResource extends Resource
{
    use AdminOnly;

    protected static ?string $model = PointTransaction::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedStar;

    protected static string|UnitEnum|null $navigationGroup = 'পয়েন্ট';

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'পয়েন্টের হিসাব';

    protected static ?string $pluralModelLabel = 'পয়েন্টের হিসাব';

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
                TextColumn::make('type')->label('ধরন')->badge()->formatStateUsing(fn (string $state) => PointTransaction::TYPES[$state] ?? $state)
                    ->color(fn (string $state) => match ($state) { 'earned' => 'success', 'redeemed' => 'warning', default => 'gray' }),
                TextColumn::make('points')->label('পয়েন্ট')->formatStateUsing(fn (int $state) => ($state > 0 ? '+' : '').$state)
                    ->color(fn (int $state) => $state >= 0 ? 'success' : 'danger'),
                TextColumn::make('note')->label('বিবরণ')->wrap(),
                TextColumn::make('creator.name')->label('করেছেন')->placeholder('সিস্টেম')->toggleable(),
            ])
            ->filters([SelectFilter::make('type')->label('ধরন')->options(PointTransaction::TYPES)]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListPointTransactions::route('/')];
    }
}
