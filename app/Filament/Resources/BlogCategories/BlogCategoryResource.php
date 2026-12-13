<?php

namespace App\Filament\Resources\BlogCategories;

use App\Filament\Concerns\ManagesBlog;
use App\Models\BlogCategory;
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
use UnitEnum;

class BlogCategoryResource extends Resource
{
    use ManagesBlog;

    protected static ?string $model = BlogCategory::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFolder;

    protected static string|UnitEnum|null $navigationGroup = 'ব্লগ';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'ব্লগ ক্যাটাগরি';

    protected static ?string $pluralModelLabel = 'ব্লগ ক্যাটাগরি';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('নাম')->required()->maxLength(255),
            TextInput::make('slug')->label('লিংক (ইংরেজিতে, খালি = অটো)')->unique(ignoreRecord: true)->maxLength(255)
                ->helperText('যেমন business-tips'),
            Textarea::make('description')->label('বিবরণ (গুগলেও দেখাবে)')->rows(2)->maxLength(500)->columnSpanFull(),
            TextInput::make('sort_order')->label('ক্রম')->numeric()->integer()->default(0),
            Toggle::make('is_active')->label('চালু')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('name')->label('নাম')->searchable(),
                TextColumn::make('slug')->label('লিংক')->color('gray'),
                TextColumn::make('posts_count')->counts('posts')->label('পোস্ট'),
                IconColumn::make('is_active')->label('চালু')->boolean(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListBlogCategories::route('/'),
            'create' => Pages\CreateBlogCategory::route('/create'),
            'edit' => Pages\EditBlogCategory::route('/{record}/edit'),
        ];
    }
}
