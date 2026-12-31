<?php

namespace App\Filament\Resources\Seminars;

use App\Filament\Concerns\ManagesCourses;
use App\Filament\Resources\SeminarAttendances\SeminarAttendanceResource;
use App\Models\Seminar;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/** Seminar date, time and Meet link for the public /live page, and how many joined. */
class SeminarResource extends Resource
{
    use ManagesCourses;

    protected static ?string $model = Seminar::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedVideoCamera;

    protected static string|UnitEnum|null $navigationGroup = 'কোর্স';

    protected static ?int $navigationSort = 6;

    protected static ?string $modelLabel = 'লাইভ সেমিনার';

    protected static ?string $pluralModelLabel = 'লাইভ সেমিনার';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->label('সেমিনারের বিষয়')->required()->maxLength(255)->columnSpanFull(),
            DateTimePicker::make('starts_at')->label('শুরুর তারিখ ও সময়')->seconds(false)->required(),
            TextInput::make('meet_url')->label('Google Meet লিংক')->required()->maxLength(255)
                ->regex('#^https://meet\.google\.com/[A-Za-z0-9\-/?=&_]+$#')
                ->validationMessages(['regex' => 'লিংকটি https://meet.google.com/ দিয়ে শুরু হতে হবে।'])
                ->placeholder('https://meet.google.com/abc-defg-hij'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('starts_at', 'desc')
            ->columns([
                TextColumn::make('starts_at')->label('শুরু')->dateTime('d M Y, h:i A')->sortable(),
                TextColumn::make('title')->label('বিষয়')->searchable()->wrap(),
                TextColumn::make('meet_url')->label('Meet লিংক')->copyable()
                    ->state(fn (Seminar $record) => $record->completed_at ? null : $record->meet_url)->placeholder('কমপ্লিট'),
                TextColumn::make('attendances_count')->label('জয়েন করেছে')->counts('attendances')->badge(),
            ])
            ->recordActions([
                Action::make('joined')->label('কে জয়েন করেছে')->icon(Heroicon::OutlinedUserGroup)
                    ->url(fn (Seminar $record) => SeminarAttendanceResource::getUrl('index', ['filters' => ['seminar_id' => ['value' => $record->id]]])),
                Action::make('complete')->label('কমপ্লিট')->icon(Heroicon::OutlinedCheckCircle)->color('success')
                    ->visible(fn (Seminar $record) => ! $record->completed_at)
                    ->requiresConfirmation()
                    ->modalDescription('সেমিনারটি শেষ হবে, লাইভ পেজে আর দেখাবে না এবং কেউ জয়েন করতে পারবে না। উপস্থিতির তালিকা থাকবে।')
                    ->action(fn (Seminar $record) => $record->update(['completed_at' => now()]))
                    ->successNotificationTitle('সেমিনার কমপ্লিট হয়েছে'),
                Action::make('reopen')->label('আবার চালু')->icon(Heroicon::OutlinedArrowPath)->color('gray')
                    ->visible(fn (Seminar $record) => (bool) $record->completed_at)
                    ->requiresConfirmation()
                    ->action(fn (Seminar $record) => $record->update(['completed_at' => null]))
                    ->successNotificationTitle('সেমিনার আবার চালু হয়েছে'),
                EditAction::make(),
                DeleteAction::make()->modalDescription('এই সেমিনারে কে কে জয়েন করেছে সেই তথ্যও মুছে যাবে।'),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageSeminars::route('/')];
    }
}
