<?php

namespace App\Filament\Resources\Products;

use App\Filament\Concerns\StaffCannotDelete;
use App\Models\Product;
use App\Models\StockMovement;
use App\Services\InventoryService;
use App\Support\Settings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use UnitEnum;

class ProductResource extends Resource
{
    use StaffCannotDelete;

    protected static ?string $model = Product::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static string|UnitEnum|null $navigationGroup = 'ক্যাটালগ';

    protected static ?string $modelLabel = 'পণ্য';

    protected static ?string $pluralModelLabel = 'পণ্য';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'name';

    /** Units from admin settings, keeping a product's existing unit selectable. */
    public static function unitOptions(?string $current = null): array
    {
        $units = array_values(array_filter((array) Settings::get('product_units', [])));
        if ($current !== null && $current !== '' && ! in_array($current, $units, true)) {
            $units[] = $current;
        }

        return array_combine($units, $units);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('পণ্যের তথ্য')->columnSpan(2)->columns(2)->schema([
                TextInput::make('name')->label('নাম')->required()->maxLength(255)->columnSpanFull(),
                TextInput::make('sku')->label('SKU')->required()->unique(ignoreRecord: true)->maxLength(100),
                TextInput::make('slug')->label('Slug (খালি রাখলে অটো)')->unique(ignoreRecord: true)->maxLength(255),
                Select::make('category_id')->label('ক্যাটাগরি')->relationship('category', 'name')->searchable()->preload(),
                Select::make('unit')->label('একক')->required()->native(false)
                    ->options(fn (?Product $record): array => self::unitOptions($record?->unit))
                    ->default(fn (): ?string => array_values((array) Settings::get('product_units'))[0] ?? 'পিস')
                    ->helperText('একক যোগ বা বদলাতে: সেটিংস › পণ্যের একক'),
                Textarea::make('short_description')->label('সংক্ষিপ্ত বিবরণ')->rows(2)->columnSpanFull(),
                Textarea::make('description')->label('বিস্তারিত')->rows(6)->columnSpanFull(),
            ]),

            Section::make('স্ট্যাটাস')->columnSpan(1)->schema([
                Toggle::make('is_active')->label('ওয়েবসাইটে দেখাবে')->default(true),
                Toggle::make('is_featured')->label('বিশেষ পণ্য (হোমপেজে)'),
                FileUpload::make('image')->label('প্রধান ছবি')->image()->disk('public')->directory('products')->imageEditor(),
                FileUpload::make('gallery')->label('আরও ছবি')->image()->multiple()->reorderable()->disk('public')->directory('products'),
            ]),

            Section::make('দাম ও অর্ডার নিয়ম')->columnSpan(2)->columns(3)->schema([
                TextInput::make('base_price')->label('বেস পাইকারি দাম')->prefix('৳')->numeric()->minValue(0)->required(),
                TextInput::make('mrp')->label('খুচরা মূল্য (MRP)')->prefix('৳')->numeric()->minValue(0),
                TextInput::make('moq')->label('সর্বনিম্ন অর্ডার (MOQ)')->numeric()->integer()->minValue(1)->default(1)->required(),
                TextInput::make('order_step')->label('অর্ডারের গুণিতক')->numeric()->integer()->minValue(1)->default(1)
                    ->helperText('যেমন 12 দিলে 12, 24, 36… অর্ডার করা যাবে'),
            ]),

            Section::make('স্টক')->columnSpan(1)->schema([
                Toggle::make('track_stock')->label('স্টক হিসাব রাখবে')->default(true)->live(),
                TextInput::make('stock_qty')->label(fn (string $operation) => $operation === 'create' ? 'প্রারম্ভিক স্টক' : 'বর্তমান স্টক')
                    ->numeric()->integer()->minValue(0)->default(0)
                    ->disabled(fn (string $operation) => $operation !== 'create')->dehydrated(fn (string $operation) => $operation === 'create')
                    ->helperText(fn (string $operation) => $operation === 'create' ? null : 'স্টক বদলাতে পণ্য তালিকায় "স্টক সমন্বয়" ব্যবহার করুন')
                    ->visible(fn ($get) => $get('track_stock')),
            ]),

            Section::make('কাস্টমার গ্রুপ অনুযায়ী দাম')->columnSpan(2)
                ->description('কোনো গ্রুপের জন্য নির্দিষ্ট দাম দিলে সেটাই প্রযোজ্য হবে, গ্রুপের % ছাড় নয়।')
                ->collapsible()
                ->schema([
                    Repeater::make('groupPrices')->hiddenLabel()->relationship()->columns(2)->defaultItems(0)
                        ->addActionLabel('গ্রুপ দাম যোগ করুন')
                        ->schema([
                            Select::make('customer_group_id')->label('গ্রুপ')->relationship('customerGroup', 'name')->required()
                                ->disableOptionsWhenSelectedInSiblingRepeaterItems(),
                            TextInput::make('price')->label('দাম')->prefix('৳')->numeric()->minValue(0)->required(),
                        ]),
                ]),

            Section::make('পরিমাণ অনুযায়ী দাম (Quantity Tier)')->columnSpan(2)
                ->description('যেমন: 50+ পিস হলে ৳95, 100+ পিস হলে ৳90। গ্রুপ খালি রাখলে সব গ্রুপে প্রযোজ্য (গ্রুপের % ছাড় সহ)।')
                ->collapsible()
                ->schema([
                    Repeater::make('priceTiers')->hiddenLabel()->relationship()->columns(3)->defaultItems(0)
                        ->addActionLabel('টিয়ার যোগ করুন')
                        ->orderColumn(false)
                        ->schema([
                            TextInput::make('min_qty')->label('ন্যূনতম পরিমাণ')->numeric()->integer()->minValue(1)->required(),
                            TextInput::make('price')->label('প্রতি এককের দাম')->prefix('৳')->numeric()->minValue(0)->required(),
                            Select::make('customer_group_id')->label('গ্রুপ (ঐচ্ছিক)')->relationship('customerGroup', 'name')->placeholder('সব গ্রুপ'),
                        ]),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                ImageColumn::make('image')->disk('public')->label('')->square(),
                TextColumn::make('name')->label('নাম')->searchable()->limit(40),
                TextColumn::make('sku')->label('SKU')->searchable()->toggleable(),
                TextColumn::make('category.name')->label('ক্যাটাগরি')->toggleable(),
                TextColumn::make('base_price')->label('বেস দাম')->money('BDT')->sortable(),
                TextColumn::make('moq')->label('MOQ')->sortable(),
                TextColumn::make('stock_qty')->label('স্টক')->sortable()
                    ->color(fn (Product $r) => $r->track_stock && $r->stock_qty <= 0 ? 'danger' : null),
                IconColumn::make('is_active')->label('সক্রিয়')->boolean(),
            ])
            ->filters([
                Filter::make('low_stock')->label('কম স্টক')->query(fn ($q) => $q->where('track_stock', true)->where('stock_qty', '<=', (int) Settings::get('low_stock_threshold', 10))),
                SelectFilter::make('category_id')->label('ক্যাটাগরি')->relationship('category', 'name'),
                TernaryFilter::make('is_active')->label('সক্রিয়'),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('adjustStock')->label('স্টক সমন্বয়')->icon(Heroicon::OutlinedArrowsUpDown)->color('gray')
                    ->visible(fn (Product $r) => $r->track_stock)
                    ->schema([
                        Select::make('type')->label('ধরন')->required()->default('purchase')
                            ->options(collect(StockMovement::TYPES)->except(['order', 'cancel'])->all()),
                        TextInput::make('quantity')->label('পরিমাণ (কমাতে মাইনাস দিন, যেমন -5)')->numeric()->integer()->required()->notIn([0]),
                        TextInput::make('note')->label('নোট'),
                    ])
                    ->action(fn (Product $r, array $data) => app(InventoryService::class)->move($r, (int) $data['quantity'], $data['type'], null, $data['note'] ?? null))
                    ->successNotificationTitle('স্টক আপডেট হয়েছে'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([DeleteBulkAction::make()])->visible(fn () => auth()->user()?->isAdmin()),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListProducts::route('/'),
            'create' => Pages\CreateProduct::route('/create'),
            'edit' => Pages\EditProduct::route('/{record}/edit'),
        ];
    }
}
