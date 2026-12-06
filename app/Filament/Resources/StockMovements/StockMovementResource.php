<?php

namespace App\Filament\Resources\StockMovements;

use App\Models\StockMovement;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/** Read-only stock ledger. Adjustments are made from the product list ("স্টক সমন্বয়"). */
class StockMovementResource extends Resource
{
    protected static ?string $model = StockMovement::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsUpDown;

    protected static string|UnitEnum|null $navigationGroup = 'ক্যাটালগ';

    protected static ?string $modelLabel = 'স্টক হিসাব';

    protected static ?string $pluralModelLabel = 'স্টক হিসাব';

    protected static ?int $navigationSort = 3;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('তারিখ')->dateTime('d M y, h:i A'),
                TextColumn::make('product.name')->label('পণ্য')->searchable(),
                TextColumn::make('type')->label('ধরন')->badge()->formatStateUsing(fn ($state) => StockMovement::TYPES[$state] ?? $state),
                TextColumn::make('quantity')->label('পরিমাণ')->color(fn ($state) => $state < 0 ? 'danger' : 'success')
                    ->formatStateUsing(fn ($state) => ($state > 0 ? '+' : '').$state),
                TextColumn::make('balance_after')->label('পরের স্টক'),
                TextColumn::make('reference.order_number')->label('অর্ডার')->placeholder('—'),
                TextColumn::make('user.name')->label('করেছেন')->placeholder('সিস্টেম'),
                TextColumn::make('note')->label('নোট')->placeholder('—')->limit(30),
            ])
            ->filters([
                SelectFilter::make('type')->label('ধরন')->options(StockMovement::TYPES),
                SelectFilter::make('product_id')->label('পণ্য')->relationship('product', 'name')->searchable(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListStockMovements::route('/')];
    }
}
