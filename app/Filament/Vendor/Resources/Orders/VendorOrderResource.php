<?php

namespace App\Filament\Vendor\Resources\Orders;

use App\Enums\OrderStatus;
use App\Models\VendorOrder;
use App\Services\Courier\SteadfastService;
use App\Support\Activity;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Vendor sees only its own lines of each order: order no, product, image, SKU, variation, qty, packing info
 * and courier booking info. Never customer name/phone/address, payment, COD, prices or other vendors' items.
 */
class VendorOrderResource extends Resource
{
    protected static ?string $model = VendorOrder::class;

    protected static ?string $slug = 'orders';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingBag;

    protected static ?string $modelLabel = 'অর্ডার';

    protected static ?string $pluralModelLabel = 'অর্ডার';

    protected static ?int $navigationSort = 1;

    /** Order columns a vendor may ever see. */
    public const ORDER_COLUMNS = ['id', 'order_number', 'status', 'created_at', 'courier', 'courier_consignment_id', 'courier_tracking_code', 'courier_status', 'shipped_at'];

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->where('vendor_id', auth()->user()?->vendor_id ?? 0)
            ->whereHas('order') // hides parts of deleted orders
            ->with(['order' => fn ($q) => $q->select(self::ORDER_COLUMNS)]);
    }

    public static function getNavigationBadge(): ?string
    {
        $n = static::getEloquentQuery()->where('status', 'new')
            ->whereHas('order', fn ($q) => $q->whereNotIn('status', ['cancelled', 'returned']))->count();

        return $n ? (string) $n : null;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function orderStatusLabel(VendorOrder $r): string
    {
        return $r->order?->status->label() ?? '—';
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('অর্ডার')->columnSpan(2)->columns(3)->schema([
                TextEntry::make('order.order_number')->label('অর্ডার নং')->copyable()->weight('bold'),
                TextEntry::make('created_at')->label('তারিখ')->dateTime('d M Y, h:i A'),
                TextEntry::make('status')->label('প্যাকিং স্ট্যাটাস')->badge()
                    ->formatStateUsing(fn (string $state) => VendorOrder::STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => VendorOrder::COLORS[$state] ?? 'gray'),
                TextEntry::make('order_state')->label('অর্ডারের অবস্থা')->badge()
                    ->state(fn (VendorOrder $r) => self::orderStatusLabel($r))
                    ->color(fn (VendorOrder $r) => $r->order?->status->color() ?? 'gray'),
                TextEntry::make('packing_note')->label('প্যাকিং নোট')->placeholder('—')->columnSpan(2),
                TextEntry::make('pickup_status')->label('পিকআপ (মাল তোলা হয়েছে?)')->badge()
                    ->formatStateUsing(fn (?string $state) => VendorOrder::PICKUP_STATUSES[$state] ?? $state)
                    ->color(fn (?string $state) => VendorOrder::PICKUP_COLORS[$state] ?? 'gray'),
                TextEntry::make('received_at')->label('ওয়্যারহাউজে পৌঁছানোর সময়')->dateTime('d M Y, h:i A')->placeholder('—'),
                TextEntry::make('pickup_issue')->label('কম/নষ্ট মালের নোট')->color('danger')->placeholder('—'),
            ]),
            Section::make('কুরিয়ার')->columnSpan(1)->schema([
                TextEntry::make('order.courier')->label('কুরিয়ার')->formatStateUsing(fn ($state) => $state === 'steadfast' ? 'Steadfast' : $state)
                    ->placeholder('এখনো বুকিং হয়নি'),
                TextEntry::make('order.courier_consignment_id')->label('বুকিং আইডি')->copyable()->placeholder('—'),
                TextEntry::make('order.courier_tracking_code')->label('ট্র্যাকিং আইডি')->copyable()->placeholder('—'),
                TextEntry::make('order.courier_status')->label('শিপমেন্ট স্ট্যাটাস')->badge()->placeholder('—')
                    ->formatStateUsing(fn ($state) => SteadfastService::STATUSES[$state] ?? $state),
            ]),
            Section::make('পণ্য (শুধু আপনার)')->columnSpanFull()->schema([
                RepeatableEntry::make('vendor_items')->hiddenLabel()
                    ->state(fn (VendorOrder $record) => $record->items())
                    ->table([
                        TableColumn::make('ছবি'),
                        TableColumn::make('পণ্য'),
                        TableColumn::make('ভ্যারিয়েশন'),
                        TableColumn::make('SKU'),
                        TableColumn::make('পরিমাণ'),
                    ])->schema([
                        ImageEntry::make('product.image')->hiddenLabel()->disk('public')->imageHeight(48),
                        TextEntry::make('product_name')->hiddenLabel(),
                        TextEntry::make('variant_name')->hiddenLabel()->placeholder('—'),
                        TextEntry::make('sku')->hiddenLabel(),
                        TextEntry::make('quantity')->hiddenLabel()->suffix(fn ($record) => ' '.$record->unit)->weight('bold'),
                    ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('order.order_number')->label('অর্ডার নং')->weight('bold')
                    ->searchable(query: fn (Builder $q, string $search) => $q->whereHas('order', fn ($o) => $o->where('order_number', 'like', "%{$search}%"))),
                TextColumn::make('created_at')->label('তারিখ')->dateTime('d M y, h:i A')->sortable(),
                TextColumn::make('qty')->label('মোট পরিমাণ')->state(fn (VendorOrder $r) => (int) $r->items()->sum('quantity')),
                TextColumn::make('status')->label('প্যাকিং')->badge()
                    ->formatStateUsing(fn (string $state) => VendorOrder::STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => VendorOrder::COLORS[$state] ?? 'gray'),
                TextColumn::make('pickup_status')->label('পিকআপ')->badge()
                    ->formatStateUsing(fn (?string $state) => VendorOrder::PICKUP_STATUSES[$state] ?? $state)
                    ->color(fn (?string $state) => VendorOrder::PICKUP_COLORS[$state] ?? 'gray')
                    ->description(fn (VendorOrder $r) => $r->pickup_issue ? 'কম/নষ্ট: '.Str::limit($r->pickup_issue, 40) : null),
                TextColumn::make('order_state')->label('অর্ডার')->badge()
                    ->state(fn (VendorOrder $r) => self::orderStatusLabel($r))
                    ->color(fn (VendorOrder $r) => $r->order?->status->color() ?? 'gray'),
                TextColumn::make('order.courier_tracking_code')->label('ট্র্যাকিং')->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('status')->label('প্যাকিং স্ট্যাটাস')->options(VendorOrder::STATUSES),
                SelectFilter::make('pickup_status')->label('পিকআপ')->options(VendorOrder::PICKUP_STATUSES),
            ])
            ->recordActions([ViewAction::make(), static::statusAction()]);
    }

    public static function statusAction(): Action
    {
        return Action::make('packing')->label('স্ট্যাটাস বদলান')->icon(Heroicon::OutlinedArrowPath)
            ->visible(fn (VendorOrder $record) => $record->nextStatuses() !== [] && ! $record->isReceived()
                && ! in_array($record->order?->status, [OrderStatus::Cancelled, OrderStatus::Returned, OrderStatus::Delivered], true))
            ->fillForm(fn (VendorOrder $record) => ['packing_note' => $record->packing_note])
            ->schema(fn (VendorOrder $record) => [
                Select::make('status')->label('নতুন স্ট্যাটাস')->required()
                    ->options(collect($record->nextStatuses())->mapWithKeys(fn ($s) => [$s => VendorOrder::STATUSES[$s]])),
                Textarea::make('packing_note')->label('প্যাকিং তথ্য (কার্টন সংখ্যা, ওজন ইত্যাদি)')->rows(2)->maxLength(1000),
            ])
            ->action(function (VendorOrder $record, array $data) {
                abort_unless($record->vendor_id === auth()->user()->vendor_id && in_array($data['status'], $record->nextStatuses(), true), 403);
                $from = $record->status;
                $record->update([
                    'status' => $data['status'],
                    'packing_note' => $data['packing_note'] ?? null,
                    'ready_at' => $data['status'] === 'ready' ? now() : $record->ready_at,
                ]);
                Activity::log('vendor_order.status', "ভেন্ডর {$record->vendor->name}: অর্ডার {$record->order->order_number} ".VendorOrder::STATUSES[$from].' → '.VendorOrder::STATUSES[$data['status']], $record->order);
            })
            ->successNotificationTitle('স্ট্যাটাস আপডেট হয়েছে');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListVendorOrders::route('/'),
            'view' => Pages\ViewVendorOrder::route('/{record}'),
        ];
    }
}
