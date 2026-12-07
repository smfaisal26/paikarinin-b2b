<?php

namespace App\Filament\Resources\Vendors;

use App\Models\Vendor;
use App\Services\VendorService;
use App\Support\Settings;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class VendorResource extends Resource
{
    protected static ?string $model = Vendor::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static string|UnitEnum|null $navigationGroup = 'ভেন্ডর';

    protected static ?string $modelLabel = 'ভেন্ডর';

    protected static ?string $pluralModelLabel = 'ভেন্ডর';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'name';

    public static function canAccess(): bool
    {
        $u = auth()->user();

        return (bool) ($u?->hasPermission('vendors.manage') || $u?->hasPermission('vendors.finance'));
    }

    public static function canCreate(): bool
    {
        return (bool) auth()->user()?->hasPermission('vendors.manage');
    }

    public static function canEdit(Model $record): bool
    {
        return static::canAccess();
    }

    public static function canDelete(Model $record): bool
    {
        return false; // deactivate instead, history must stay
    }

    public static function form(Schema $schema): Schema
    {
        $manage = fn () => ! auth()->user()?->hasPermission('vendors.manage');

        return $schema->columns(3)->components([
            Section::make('ভেন্ডরের তথ্য')->columnSpan(2)->columns(2)->disabled($manage)->schema([
                TextInput::make('name')->label('ভেন্ডর / দোকানের নাম')->required()->maxLength(255),
                TextInput::make('contact_name')->label('যোগাযোগকারীর নাম')->maxLength(255),
                TextInput::make('phone')->label('মোবাইল')->tel()->maxLength(30),
                TextInput::make('email')->label('ইমেইল')->email()->maxLength(255),
                Textarea::make('pickup_address')->label('পিকআপ ঠিকানা')->rows(2)->columnSpanFull(),
                Textarea::make('payout_details')->label('পেমেন্ট তথ্য (বিকাশ/ব্যাংক)')->rows(2)->columnSpanFull(),
                Textarea::make('note')->label('অভ্যন্তরীণ নোট')->rows(2)->columnSpanFull(),
            ]),
            Section::make('স্ট্যাটাস ও কমিশন')->columnSpan(1)->disabled($manage)->schema([
                Select::make('status')->label('স্ট্যাটাস')->options(Vendor::STATUSES)->default('active')->required()
                    ->helperText('নিষ্ক্রিয়/সাসপেন্ড হলে লগইন বন্ধ এবং তার পণ্য ওয়েবসাইটে দেখাবে না।'),
                TextInput::make('commission_percent')->label('কমিশন %')->numeric()->minValue(0)->maxValue(100)->suffix('%')
                    ->placeholder(fn () => (string) Settings::get('vendor_commission_default', 10))
                    ->helperText('খালি রাখলে সেটিংসের ডিফল্ট কমিশন প্রযোজ্য।'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('name')->label('ভেন্ডর')->searchable()->weight('bold')->description(fn (Vendor $r) => $r->phone),
                TextColumn::make('status')->label('স্ট্যাটাস')->badge()
                    ->formatStateUsing(fn (string $state) => Vendor::STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => $state === 'active' ? 'success' : ($state === 'suspended' ? 'danger' : 'gray')),
                TextColumn::make('products_count')->label('পণ্য')->counts('products'),
                TextColumn::make('commission_percent')->label('কমিশন')
                    ->formatStateUsing(fn (Vendor $r) => $r->commissionPercent().'%')->placeholder(fn () => Settings::get('vendor_commission_default', 10).'% (ডিফল্ট)'),
                TextColumn::make('sales_sum')->label('মোট বিক্রি (ডেলিভারি)')->money('BDT')
                    ->state(fn (Vendor $r) => (float) $r->transactions()->whereIn('type', ['sale', 'return'])->sum('amount')),
                TextColumn::make('balance')->label('পাওনা (দিতে হবে)')->money('BDT')->sortable()->weight('bold')
                    ->color(fn ($state) => $state > 0 ? 'warning' : null),
            ])
            ->filters([SelectFilter::make('status')->label('স্ট্যাটাস')->options(Vendor::STATUSES)])
            ->recordActions([
                EditAction::make(),
                static::payoutAction(),
                static::adjustAction(),
            ]);
    }

    public static function payoutAction(): Action
    {
        return Action::make('payout')->label('পেমেন্ট দিন')->icon(Heroicon::OutlinedBanknotes)->color('success')
            ->visible(fn () => auth()->user()?->hasPermission('vendors.finance'))
            ->schema(fn (Vendor $record) => [
                TextInput::make('amount')->label('পরিমাণ (৳)')->numeric()->minValue(1)->required()->default(max(0, (float) $record->balance))
                    ->helperText('বর্তমান পাওনা: ৳'.number_format((float) $record->balance, 2)),
                TextInput::make('reference')->label('ট্রানজেকশন আইডি / রেফারেন্স'),
                Textarea::make('note')->label('নোট')->rows(2),
            ])
            ->action(fn (Vendor $record, array $data) => app(VendorService::class)->payout($record, (float) $data['amount'], $data['reference'] ?? null, $data['note'] ?? null))
            ->successNotificationTitle('পেমেন্ট রেকর্ড হয়েছে');
    }

    public static function adjustAction(): Action
    {
        return Action::make('adjust')->label('সমন্বয়')->icon(Heroicon::OutlinedAdjustmentsHorizontal)->color('gray')
            ->visible(fn () => auth()->user()?->hasPermission('vendors.finance'))
            ->schema([
                TextInput::make('amount')->label('পরিমাণ (৳) — পাওনা কমাতে মাইনাস দিন')->numeric()->required()->notIn([0]),
                Textarea::make('note')->label('কারণ (ভেন্ডর দেখবে)')->required()->rows(2),
            ])
            ->action(fn (Vendor $record, array $data) => app(VendorService::class)->adjust($record, (float) $data['amount'], $data['note']))
            ->successNotificationTitle('সমন্বয় রেকর্ড হয়েছে');
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\UsersRelationManager::class,
            RelationManagers\TransactionsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListVendors::route('/'),
            'create' => Pages\CreateVendor::route('/create'),
            'edit' => Pages\EditVendor::route('/{record}/edit'),
        ];
    }
}
