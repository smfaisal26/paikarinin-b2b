<?php

namespace App\Filament\Resources\Staff;

use App\Enums\Role;
use App\Filament\Concerns\AdminOnly;
use App\Models\User;
use App\Support\Permissions;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class StaffResource extends Resource
{
    use AdminOnly;

    protected static ?string $model = User::class;

    protected static ?string $slug = 'staff';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static string|UnitEnum|null $navigationGroup = 'সেটিংস';

    protected static ?string $modelLabel = 'স্টাফ / অ্যাডমিন';

    protected static ?string $pluralModelLabel = 'স্টাফ ও অ্যাডমিন';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereIn('role', [Role::Staff, Role::Admin]);
    }

    /** Admins can't delete themselves. */
    public static function canDelete(Model $record): bool
    {
        return static::canAccess() && $record->getKey() !== auth()->id();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label('নাম')->required(),
            TextInput::make('email')->label('ইমেইল')->email()->required()->unique(ignoreRecord: true),
            TextInput::make('phone')->label('মোবাইল')->tel(),
            Select::make('role')->label('রোল')->required()->default(Role::Staff->value)
                ->options([Role::Staff->value => Role::Staff->label(), Role::Admin->value => Role::Admin->label()])
                ->disabled(fn (?User $record) => $record?->getKey() === auth()->id())->live(),
            TextInput::make('password')->label('পাসওয়ার্ড')->password()->revealable()
                ->required(fn (string $operation) => $operation === 'create')
                ->dehydrated(fn ($state) => filled($state))->minLength(8),
            Toggle::make('is_active')->label('সক্রিয়')->default(true)
                ->disabled(fn (?User $record) => $record?->getKey() === auth()->id()),
            CheckboxList::make('permissions')->label('স্টাফের অতিরিক্ত অনুমতি (অ্যাডমিনের সব অনুমতি থাকে)')
                ->options(Permissions::ALL)->default(Permissions::keys())->columns(2)->columnSpanFull()
                ->visible(fn ($get) => $get('role') === Role::Staff->value || $get('role') === Role::Staff),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('নাম')->searchable(),
                TextColumn::make('email')->label('ইমেইল')->searchable(),
                TextColumn::make('role')->label('রোল')->badge()->formatStateUsing(fn (Role $state) => $state->label()),
                IconColumn::make('is_active')->label('সক্রিয়')->boolean(),
                TextColumn::make('last_login_at')->label('শেষ লগইন')->since(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListStaff::route('/'),
            'create' => Pages\CreateStaff::route('/create'),
            'edit' => Pages\EditStaff::route('/{record}/edit'),
        ];
    }
}
