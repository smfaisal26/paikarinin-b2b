<?php

namespace App\Filament\Resources\Vendors\RelationManagers;

use App\Enums\Role;
use App\Models\User;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Vendor login accounts. Created only here by admin/staff; vendors log in at /vendor. */
class UsersRelationManager extends RelationManager
{
    protected static string $relationship = 'users';

    protected static ?string $title = 'ভেন্ডর লগইন অ্যাকাউন্ট';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return (bool) auth()->user()?->hasPermission('vendors.manage');
    }

    public function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label('নাম')->required()->maxLength(255),
            TextInput::make('email')->label('ইমেইল (লগইন)')->email()->required()->unique(User::class, 'email', ignoreRecord: true),
            TextInput::make('phone')->label('মোবাইল')->tel(),
            TextInput::make('password')->label('পাসওয়ার্ড')->password()->revealable()->minLength(8)
                ->required(fn (string $operation) => $operation === 'create')->dehydrated(fn ($state) => filled($state)),
            Toggle::make('is_active')->label('সক্রিয়')->default(true),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->description('এই অ্যাকাউন্ট দিয়ে ভেন্ডর '.url('/vendor').' এ লগইন করবে।')
            ->columns([
                TextColumn::make('name')->label('নাম'),
                TextColumn::make('email')->label('ইমেইল'),
                TextColumn::make('phone')->label('মোবাইল')->placeholder('—'),
                IconColumn::make('is_active')->label('সক্রিয়')->boolean(),
                TextColumn::make('last_login_at')->label('শেষ লগইন')->since()->placeholder('—'),
            ])
            ->headerActions([
                CreateAction::make()->label('লগইন অ্যাকাউন্ট তৈরি')
                    ->mutateDataUsing(fn (array $data) => $data + ['role' => Role::Vendor, 'email_verified_at' => now()]),
            ])
            ->recordActions([EditAction::make()]);
    }
}
