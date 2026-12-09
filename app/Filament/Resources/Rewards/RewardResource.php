<?php

namespace App\Filament\Resources\Rewards;

use App\Filament\Concerns\AdminOnly;
use App\Models\Reward;
use App\Support\Uploads;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class RewardResource extends Resource
{
    use AdminOnly;

    protected static ?string $model = Reward::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGift;

    protected static string|UnitEnum|null $navigationGroup = 'পয়েন্ট';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'গিফট/অফার';

    protected static ?string $pluralModelLabel = 'গিফট ও অফার';

    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->label('গিফট/অফারের নাম')->required()->maxLength(255)->columnSpanFull(),
            TextInput::make('points_required')->label('কত পয়েন্ট লাগবে')->numeric()->integer()->minValue(1)->required(),
            TextInput::make('stock')->label('কয়টি দেওয়া যাবে (খালি = সীমাহীন)')->numeric()->integer()->minValue(0),
            Textarea::make('description')->label('বিবরণ')->rows(3)->columnSpanFull(),
            FileUpload::make('image')->label('ছবি')->image()->acceptedFileTypes(Uploads::IMAGE_TYPES)->disk('public')->directory('rewards')->imageEditor(),
            TextInput::make('sort_order')->label('ক্রম')->numeric()->integer()->default(0),
            Toggle::make('is_active')->label('কাস্টমারদের দেখাবে')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->columns([
                ImageColumn::make('image')->label('')->disk('public')->square(),
                TextColumn::make('title')->label('নাম')->searchable(),
                TextColumn::make('points_required')->label('পয়েন্ট')->sortable(),
                TextColumn::make('stock')->label('স্টক')->placeholder('সীমাহীন'),
                TextColumn::make('claims_count')->counts('claims')->label('ক্লেইম'),
                IconColumn::make('is_active')->label('চালু')->boolean(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListRewards::route('/'),
            'create' => Pages\CreateReward::route('/create'),
            'edit' => Pages\EditReward::route('/{record}/edit'),
        ];
    }
}
