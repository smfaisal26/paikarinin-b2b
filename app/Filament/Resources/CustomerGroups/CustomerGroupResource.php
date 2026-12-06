<?php

namespace App\Filament\Resources\CustomerGroups;

use App\Filament\Concerns\AdminOnly;
use App\Models\CustomerGroup;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;
use UnitEnum;

class CustomerGroupResource extends Resource
{
    use AdminOnly;

    protected static ?string $model = CustomerGroup::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = 'কাস্টমার';

    protected static ?string $modelLabel = 'কাস্টমার গ্রুপ';

    protected static ?string $pluralModelLabel = 'কাস্টমার গ্রুপ';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('নাম')->required()->maxLength(100),
            TextInput::make('slug')->label('কোড')->required()->unique(ignoreRecord: true)
                ->default(fn () => Str::lower(Str::random(6)))->alphaDash(),
            TextInput::make('discount_percent')->label('ডিফল্ট ছাড় (%)')->numeric()->minValue(0)->maxValue(100)->default(0)
                ->helperText('কোনো পণ্যে এই গ্রুপের আলাদা দাম না থাকলে বেস দাম থেকে এই % ছাড় হবে।'),
            Textarea::make('description')->label('বিবরণ')->columnSpanFull(),
            Toggle::make('is_default')->label('নতুন কাস্টমারের ডিফল্ট গ্রুপ'),
            Toggle::make('is_active')->label('সক্রিয়')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('নাম')->searchable(),
                TextColumn::make('discount_percent')->label('ছাড় %')->suffix('%'),
                TextColumn::make('users_count')->counts('users')->label('কাস্টমার'),
                IconColumn::make('is_default')->label('ডিফল্ট')->boolean(),
                IconColumn::make('is_active')->label('সক্রিয়')->boolean(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCustomerGroups::route('/'),
            'create' => Pages\CreateCustomerGroup::route('/create'),
            'edit' => Pages\EditCustomerGroup::route('/{record}/edit'),
        ];
    }
}
