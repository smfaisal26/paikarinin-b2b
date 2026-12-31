<?php

namespace App\Filament\Resources\SeminarGuests;

use App\Filament\Concerns\ManagesCourses;
use App\Models\SeminarGuest;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Guests from the public seminar form. */
class SeminarGuestResource extends Resource
{
    use ManagesCourses;

    protected static ?string $model = SeminarGuest::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTicket;

    protected static string|UnitEnum|null $navigationGroup = 'কোর্স';

    protected static ?int $navigationSort = 5;

    protected static ?string $modelLabel = 'সেমিনার গেস্ট';

    protected static ?string $pluralModelLabel = 'সেমিনার গেস্ট';

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('রেজিস্ট্রেশন')->dateTime('d M Y, h:i A')->sortable(),
                TextColumn::make('name')->label('নাম')->searchable(),
                TextColumn::make('phone')->label('মোবাইল')->searchable()->copyable(),
                TextColumn::make('whatsapp')->label('WhatsApp')->searchable()->color('success')
                    ->url(fn (SeminarGuest $record) => $record->whatsappUrl(), shouldOpenInNewTab: true),
                TextColumn::make('address')->label('ঠিকানা')->searchable()->wrap(),
                TextColumn::make('occupation')->label('পেশা')->searchable(),
            ])
            ->filters([
                Filter::make('created_at')->label('তারিখ')
                    ->schema([
                        DatePicker::make('from')->label('এই তারিখ থেকে'),
                        DatePicker::make('until')->label('এই তারিখ পর্যন্ত'),
                    ])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn (Builder $q, string $date) => $q->whereDate('created_at', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $q, string $date) => $q->whereDate('created_at', '<=', $date))),
            ])
            ->recordActions([DeleteAction::make()])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListSeminarGuests::route('/')];
    }
}
