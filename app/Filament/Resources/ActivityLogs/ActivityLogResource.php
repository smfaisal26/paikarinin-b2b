<?php

namespace App\Filament\Resources\ActivityLogs;

use App\Filament\Concerns\AdminOnly;
use App\Models\ActivityLog;
use App\Models\User;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class ActivityLogResource extends Resource
{
    use AdminOnly;

    protected static ?string $model = ActivityLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|UnitEnum|null $navigationGroup = 'সেটিংস';

    protected static ?string $modelLabel = 'স্টাফ কার্যক্রম';

    protected static ?string $pluralModelLabel = 'স্টাফ কার্যক্রম';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('created_at')->label('সময়')->dateTime('d M Y, h:i:s A'),
            TextEntry::make('user.name')->label('ব্যবহারকারী')->placeholder('সিস্টেম / কাস্টমার'),
            TextEntry::make('description')->label('বিবরণ')->columnSpanFull(),
            TextEntry::make('ip_address')->label('IP'),
            KeyValueEntry::make('properties.new')->label('নতুন মান')->columnSpanFull()
                ->state(fn (ActivityLog $r) => collect($r->properties['new'] ?? [])->map(fn ($v) => is_scalar($v) || $v === null ? (string) $v : json_encode($v, JSON_UNESCAPED_UNICODE))->all()),
            KeyValueEntry::make('properties.old')->label('আগের মান')->columnSpanFull()
                ->state(fn (ActivityLog $r) => collect($r->properties['old'] ?? [])->map(fn ($v) => is_scalar($v) || $v === null ? (string) $v : json_encode($v, JSON_UNESCAPED_UNICODE))->all()),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('সময়')->dateTime('d M y, h:i A')->sortable(),
                TextColumn::make('user.name')->label('ব্যবহারকারী')->placeholder('সিস্টেম / কাস্টমার')->searchable(),
                TextColumn::make('action')->label('কাজ')->badge(),
                TextColumn::make('description')->label('বিবরণ')->wrap()->searchable(),
            ])
            ->filters([
                SelectFilter::make('user_id')->label('স্টাফ')
                    ->options(fn () => User::whereIn('role', ['staff', 'admin'])->pluck('name', 'id')->all()),
                Filter::make('today')->label('আজ')->query(fn (Builder $q) => $q->whereDate('created_at', today())),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListActivityLogs::route('/')];
    }
}
