<?php

namespace App\Filament\Resources\Categories;

use App\Filament\Concerns\StaffCannotDelete;
use App\Models\Category;
use App\Support\Uploads;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class CategoryResource extends Resource
{
    use StaffCannotDelete;

    protected static ?string $model = Category::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|UnitEnum|null $navigationGroup = 'ক্যাটালগ';

    protected static ?string $modelLabel = 'ক্যাটাগরি';

    protected static ?string $pluralModelLabel = 'ক্যাটাগরি';

    protected static ?int $navigationSort = 2;

    /** The list also carries the fixed "নতুন পণ্য" row, which only has a home page switch. */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScope('real');
    }

    public static function canEdit(Model $record): bool
    {
        return ! $record->isLatestRow() && parent::canEdit($record);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('নাম')->required()->maxLength(255),
            TextInput::make('slug')->label('Slug (খালি রাখলে অটো)')->unique(ignoreRecord: true)->maxLength(255),
            Select::make('parent_id')->label('প্যারেন্ট ক্যাটাগরি')->relationship('parent', 'name')->searchable()->preload(),
            TextInput::make('sort_order')->label('ক্রম')->numeric()->default(0),
            FileUpload::make('image')->label('ছবি')->image()->acceptedFileTypes(Uploads::IMAGE_TYPES)->disk('public')->directory('categories'),
            Toggle::make('is_active')->label('সক্রিয়')->default(true)
                ->helperText('বন্ধ করলে পুরো ওয়েবসাইট থেকে ক্যাটাগরি সরে যাবে।'),
            Toggle::make('show_on_home')->label('হোম পেইজে সেকশন দেখাবে')->default(true)
                ->helperText('চালু থাকলে হোম পেইজে এই ক্যাটাগরির পণ্যের আলাদা সেকশন থাকবে (পণ্য থাকলে)।'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort(fn (Builder $query) => $query->orderByRaw('kind is null')->orderBy('sort_order')->orderBy('id'))
            ->columns([
                ImageColumn::make('image')->disk('public')->label('')->square(),
                TextColumn::make('name')->label('নাম')->searchable()
                    ->description(fn (Category $record) => $record->isLatestRow() ? 'সব ক্যাটাগরির নতুন পণ্য, অটো' : null),
                TextColumn::make('parent.name')->label('প্যারেন্ট'),
                TextColumn::make('products_count')->counts('products')->label('পণ্য')
                    ->formatStateUsing(fn ($state, Category $record) => $record->isLatestRow() ? 'সব' : $state),
                TextColumn::make('sort_order')->label('ক্রম')->sortable(),
                IconColumn::make('is_active')->label('সক্রিয়')->boolean()
                    ->state(fn (Category $record) => $record->isLatestRow() || $record->is_active),
                ToggleColumn::make('show_on_home')->label('হোম পেইজে'),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCategories::route('/'),
            'create' => Pages\CreateCategory::route('/create'),
            'edit' => Pages\EditCategory::route('/{record}/edit'),
        ];
    }
}
