<?php

namespace App\Filament\Resources\Orders\RelationManagers;

use App\Models\Payment;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PaymentsRelationManager extends RelationManager
{
    protected static string $relationship = 'payments';

    protected static ?string $title = 'পেমেন্ট ইতিহাস';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('paid_at')->label('তারিখ')->dateTime('d M y, h:i A'),
            TextColumn::make('amount')->label('পরিমাণ')->money('BDT'),
            TextColumn::make('method')->label('মাধ্যম')->formatStateUsing(fn ($state) => Payment::METHODS[$state] ?? $state),
            TextColumn::make('reference')->label('রেফারেন্স')->placeholder('—'),
            TextColumn::make('receiver.name')->label('গ্রহণ করেছেন')->placeholder('—'),
            TextColumn::make('note')->label('নোট')->placeholder('—')->limit(30),
        ]);
    }
}
