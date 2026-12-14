<?php

namespace App\Filament\Vendor\Resources\Products;

use App\Filament\Resources\Products\ProductResource as AdminProductResource;
use App\Filament\Support\AiDescriptionAction;
use App\Filament\Support\ProductParts;
use App\Filament\Support\SeoSection;
use App\Models\Category;
use App\Models\Product;
use App\Support\Settings;
use App\Support\Uploads;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Vendor's own products only. New products and content edits wait for admin approval. */
class ProductResource extends Resource
{
    protected static ?string $model = Product::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static ?string $modelLabel = 'পণ্য';

    protected static ?string $pluralModelLabel = 'আমার পণ্য';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('vendor_id', auth()->user()?->vendor_id ?? 0);
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('পণ্যের তথ্য')->columnSpan(2)->columns(2)->schema([
                TextInput::make('name')->label('নাম')->required()->maxLength(255)->columnSpanFull()->live(onBlur: true),
                TextInput::make('sku')->label('SKU')->required()->unique(ignoreRecord: true)->maxLength(100),
                Select::make('category_id')->label('ক্যাটাগরি')->options(fn () => Category::active()->orderBy('name')->pluck('name', 'id'))->searchable(),
                Select::make('unit')->label('একক')->required()->native(false)
                    ->options(fn (?Product $record): array => AdminProductResource::unitOptions($record?->unit))
                    ->default(fn (): ?string => array_values((array) Settings::get('product_units'))[0] ?? 'পিস'),
                Textarea::make('short_description')->label('সংক্ষিপ্ত বিবরণ')->rows(2)->columnSpanFull(),
                Textarea::make('description')->label('বিস্তারিত')->rows(10)->columnSpanFull()
                    ->hintAction(AiDescriptionAction::make()),
            ]),
            Section::make('স্ট্যাটাস')->columnSpan(1)->schema([
                TextEntry::make('approval_status')->label('অনুমোদন')->badge()->visibleOn('edit')
                    ->formatStateUsing(fn (?string $state) => Product::APPROVAL[$state] ?? $state)
                    ->color(fn (?string $state) => ProductParts::approvalColor((string) $state))
                    ->helperText(fn (?Product $record) => $record?->rejection_reason ? 'কারণ: '.$record->rejection_reason : null),
                TextEntry::make('approval_note')->hiddenLabel()->color('gray')
                    ->state('নাম, দাম, ছবি বা বিবরণ বদলালে পণ্যটি আবার অনুমোদনের জন্য যাবে এবং অনুমোদন না হওয়া পর্যন্ত ওয়েবসাইটে দেখাবে না। স্টক বদলাতে অনুমোদন লাগে না।'),
                Toggle::make('is_active')->label('বিক্রি চালু')->default(true),
                FileUpload::make('image')->label('প্রধান ছবি')->image()->acceptedFileTypes(Uploads::IMAGE_TYPES)->disk('public')->directory('products')->imageEditor()->maxSize(4096),
                FileUpload::make('gallery')->label('আরও ছবি')->image()->acceptedFileTypes(Uploads::IMAGE_TYPES)->multiple()->reorderable()->disk('public')->directory('products')->maxSize(4096),
            ]),
            Section::make('দাম ও অর্ডার নিয়ম')->columnSpan(2)->columns(2)->schema([
                TextInput::make('base_price')->label('পাইকারি দাম')->prefix('৳')->numeric()->minValue(0)->required(),
                TextInput::make('mrp')->label('খুচরা মূল্য (MRP)')->prefix('৳')->numeric()->minValue(0),
                TextInput::make('moq')->label('সর্বনিম্ন অর্ডার (MOQ)')->numeric()->integer()->minValue(1)->default(1)->required(),
                TextInput::make('order_step')->label('অর্ডারের গুণিতক')->numeric()->integer()->minValue(1)->default(1),
                TextInput::make('commission_percent')->label('এই পণ্যের কমিশন %')->numeric()->minValue(0)->maxValue(100)->suffix('%')
                    ->placeholder(fn () => (string) auth()->user()->vendor?->commissionPercent())
                    ->helperText(fn () => 'খালি রাখলে আপনার ডিফল্ট কমিশন '.auth()->user()->vendor?->commissionPercent().'% প্রযোজ্য হবে।'),
            ]),
            Section::make('স্টক')->columnSpan(1)->schema([
                Toggle::make('is_stock_out')->label('Stock Out (অর্ডার বন্ধ)')->default(false)
                    ->helperText('চালু করলে এই পণ্যে কেউ অর্ডার করতে পারবে না। স্টক ০ হলেও এটা বন্ধ থাকলে অর্ডার নেওয়া যাবে।'),
                Toggle::make('track_stock')->label('স্টক হিসাব রাখবে')->default(true)->live(),
                TextInput::make('stock_qty')->label(fn (string $operation) => $operation === 'create' ? 'প্রারম্ভিক স্টক' : 'বর্তমান স্টক')
                    ->numeric()->integer()->minValue(0)->default(0)
                    ->disabled(fn (string $operation) => $operation !== 'create')->dehydrated(fn (string $operation) => $operation === 'create')
                    ->helperText(fn (string $operation) => $operation === 'create' ? 'ভ্যারিয়েশন থাকলে স্টক ভ্যারিয়েশনের ঘরে দিন' : 'স্টক বদলাতে তালিকায় "Stock" ব্যবহার করুন')
                    ->visible(fn ($get) => $get('track_stock')),
            ]),
            ProductParts::variantsSection(),

            SeoSection::make(admin: false),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                ImageColumn::make('image')->disk('public')->label('')->square(),
                TextColumn::make('name')->label('নাম')->searchable()->limit(40),
                TextColumn::make('sku')->label('SKU')->searchable(),
                TextColumn::make('base_price')->label('দাম')->money('BDT')->sortable(),
                TextColumn::make('commission_percent')->label('কমিশন')
                    ->state(fn (Product $r) => $r->commissionRate().'%')
                    ->description(fn (Product $r) => $r->commission_percent === null ? 'ডিফল্ট' : null),
                TextColumn::make('stock_qty')->label('স্টক')->sortable()
                    ->color(fn (Product $r) => $r->track_stock && $r->stock_qty <= 0 ? 'danger' : null),
                TextColumn::make('approval_status')->label('অনুমোদন')->badge()
                    ->formatStateUsing(fn (string $state) => Product::APPROVAL[$state] ?? $state)
                    ->color(fn (string $state) => ProductParts::approvalColor($state))
                    ->description(fn (Product $r) => $r->approval_status === 'rejected' ? $r->rejection_reason : null),
                ToggleColumn::make('is_stock_out')->label('Stock Out'),
                IconColumn::make('is_active')->label('চালু')->boolean(),
            ])
            ->filters([SelectFilter::make('approval_status')->label('অনুমোদন')->options(Product::APPROVAL)])
            ->recordActions([EditAction::make(), ProductParts::adjustStockAction()]);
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
