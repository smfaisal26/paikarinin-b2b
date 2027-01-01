<?php

namespace App\Filament\Resources\SeminarAttendances;

use App\Filament\Concerns\ManagesCourses;
use App\Filament\Support\CopyContactsAction;
use App\Models\Seminar;
use App\Models\SeminarAttendance;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Who joined, listed under each seminar. Rows come from the public /live page. */
class SeminarAttendanceResource extends Resource
{
    use ManagesCourses;

    protected static ?string $model = SeminarAttendance::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static string|UnitEnum|null $navigationGroup = 'কোর্স';

    protected static ?int $navigationSort = 7;

    protected static ?string $modelLabel = 'সেমিনার উপস্থিতি';

    protected static ?string $pluralModelLabel = 'সেমিনার উপস্থিতি';

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['seminar', 'guest']))
            ->defaultSort('joined_at')
            ->defaultGroup(
                Group::make('seminar_id')->label('সেমিনার')->titlePrefixedWithLabel(false)->collapsible()
                    ->getTitleFromRecordUsing(fn (SeminarAttendance $record) => $record->seminar->title)
                    ->getDescriptionFromRecordUsing(fn (SeminarAttendance $record) => $record->seminar->starts_at->format('d M Y, h:i A'))
                    ->orderQueryUsing(fn (Builder $query) => $query
                        ->orderByDesc(Seminar::select('starts_at')->whereColumn('seminars.id', 'seminar_attendances.seminar_id'))
                        ->orderByDesc('seminar_id'))
            )
            ->groupingSettingsHidden()
            ->columns([
                TextColumn::make('guest.name')->label('নাম')->searchable(),
                TextColumn::make('guest.phone')->label('মোবাইল')->searchable()->copyable()->copyMessage('কপি হয়েছে')->disabledClick(),
                TextColumn::make('guest.whatsapp')->label('WhatsApp')->searchable()->color('success')
                    ->url(fn (SeminarAttendance $record) => $record->guest->whatsappUrl(), shouldOpenInNewTab: true),
                TextColumn::make('guest.address')->label('ঠিকানা')->wrap(),
                TextColumn::make('guest.occupation')->label('পেশা'),
                TextColumn::make('joined_at')->label('জয়েনের সময়')->dateTime('d M Y, h:i A')->sortable(),
            ])
            ->filters([
                SelectFilter::make('seminar_id')->label('সেমিনার')->options(fn () => Seminar::options()),
            ])
            ->toolbarActions([
                CopyContactsAction::make(fn (SeminarAttendance $r) => ['name' => $r->guest?->name, 'phone' => $r->guest?->phone]),
            ])
            ->emptyStateHeading('এখনো কেউ জয়েন করেনি');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListSeminarAttendances::route('/')];
    }
}
