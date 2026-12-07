<?php

namespace App\Filament\Support;

use App\Models\VendorTransaction;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Vendor ledger table, shared by admin and vendor panels. */
class VendorLedgerTable
{
    public static function configure(Table $table, bool $showVendor = false): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns(array_values(array_filter([
                TextColumn::make('created_at')->label('তারিখ')->dateTime('d M y, h:i A')->sortable(),
                $showVendor ? TextColumn::make('vendor.name')->label('ভেন্ডর')->searchable() : null,
                TextColumn::make('type')->label('ধরন')->badge()
                    ->formatStateUsing(fn (string $state) => VendorTransaction::TYPES[$state] ?? $state)
                    ->color(fn (string $state) => match ($state) {
                        'sale' => 'success', 'payout' => 'info', 'return' => 'danger', default => 'gray',
                    }),
                TextColumn::make('order.order_number')->label('অর্ডার')->placeholder('—'),
                TextColumn::make('gross')->label('বিক্রি')->money('BDT')->placeholder('—')->summarize(Sum::make()->money('BDT')->label('')),
                TextColumn::make('commission')->label('কমিশন')->money('BDT')->placeholder('—')->summarize(Sum::make()->money('BDT')->label('')),
                TextColumn::make('amount')->label('পরিমাণ')->money('BDT')->weight('bold')
                    ->color(fn ($state) => $state < 0 ? 'danger' : 'success')->summarize(Sum::make()->money('BDT')->label('')),
                TextColumn::make('balance_after')->label('পাওনা ব্যালেন্স')->money('BDT'),
                TextColumn::make('reference')->label('রেফারেন্স')->placeholder('—')->toggleable(),
                TextColumn::make('note')->label('নোট')->placeholder('—')->limit(40)->wrap(),
            ])))
            ->filters(array_values(array_filter([
                $showVendor ? SelectFilter::make('vendor_id')->label('ভেন্ডর')->relationship('vendor', 'name')->searchable()->preload() : null,
                SelectFilter::make('type')->label('ধরন')->options(VendorTransaction::TYPES),
                Filter::make('date')->label('তারিখ')->schema([
                    DatePicker::make('from')->label('শুরু'),
                    DatePicker::make('until')->label('শেষ'),
                ])->query(fn (Builder $q, array $data) => $q
                    ->when($data['from'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
                    ->when($data['until'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '<=', $d))),
            ])));
    }
}
