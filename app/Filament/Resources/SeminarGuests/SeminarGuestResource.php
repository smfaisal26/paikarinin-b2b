<?php

namespace App\Filament\Resources\SeminarGuests;

use App\Filament\Concerns\ManagesCourses;
use App\Filament\Support\CopyContactsAction;
use App\Models\Seminar;
use App\Models\SeminarGuest;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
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
                TextColumn::make('phone')->label('মোবাইল')->searchable()->copyable()->copyMessage('কপি হয়েছে')->disabledClick(),
                TextColumn::make('whatsapp')->label('WhatsApp')->searchable()->color('success')
                    ->url(fn (SeminarGuest $record) => $record->whatsappUrl(), shouldOpenInNewTab: true),
                TextColumn::make('address')->label('ঠিকানা')->searchable()->wrap(),
                TextColumn::make('occupation')->label('পেশা')->searchable(),
                TextColumn::make('attendances_max_joined_at')->label('শেষ জয়েন')->max('attendances', 'joined_at')
                    ->dateTime('d M Y, h:i A')->placeholder('জয়েন করেনি')->sortable(),
            ])
            ->filters([
                Filter::make('attendance')->label('সেমিনারে জয়েন')
                    ->schema([
                        Select::make('seminar_id')->label('সেমিনার')
                            ->options(fn () => Seminar::options()),
                        Select::make('status')->label('জয়েন')->options(['joined' => 'জয়েন করেছে', 'missed' => 'জয়েন করেনি']),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $joined = fn (Builder $q) => $q->when($data['seminar_id'] ?? null, fn (Builder $q, $id) => $q->where('seminar_id', $id));

                        return match ($data['status'] ?? null) {
                            'joined' => $query->whereHas('attendances', $joined),
                            'missed' => $query->whereDoesntHave('attendances', $joined),
                            default => $query,
                        };
                    })
                    ->indicateUsing(fn (array $data): ?string => blank($data['status'] ?? null) ? null
                        : ($data['status'] === 'joined' ? 'জয়েন করেছে: ' : 'জয়েন করেনি: ').(Seminar::find($data['seminar_id'] ?? null)?->title ?? 'সব সেমিনার')),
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
            ->toolbarActions([
                CopyContactsAction::make(fn (SeminarGuest $r) => ['name' => $r->name, 'phone' => $r->phone]),
                BulkActionGroup::make([DeleteBulkAction::make()]),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListSeminarGuests::route('/')];
    }
}
