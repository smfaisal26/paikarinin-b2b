<?php

namespace App\Filament\Resources\VendorPickups;

use App\Enums\OrderStatus;
use App\Filament\Resources\Orders\OrderResource;
use App\Models\Order;
use App\Models\VendorOrder;
use App\Support\Activity;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Textarea;
use Filament\Navigation\NavigationItem;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use UnitEnum;

use function Filament\Support\original_request;

/** Goods to collect from vendors and bring to the warehouse before courier booking. */
class VendorPickupResource extends Resource
{
    protected static ?string $model = VendorOrder::class;

    protected static ?string $slug = 'vendor-pickups';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static string|UnitEnum|null $navigationGroup = 'পিকআপ / ওয়্যারহাউজ';

    protected static ?string $modelLabel = 'ভেন্ডর পিকআপ';

    protected static ?string $pluralModelLabel = 'ভেন্ডর পিকআপ লিস্ট';

    protected static ?string $navigationLabel = 'ভেন্ডর পিকআপ লিস্ট';

    protected static ?int $navigationSort = 1;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasPermission('vendors.pickup');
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

    /** Only parts of live orders (not cancelled / returned / delivered). */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['vendor', 'order:id,order_number,status,courier_consignment_id', 'receiver:id,name'])
            ->whereHas('order', fn (Builder $q) => $q->whereNotIn('status', [OrderStatus::Cancelled->value, OrderStatus::Returned->value, OrderStatus::Delivered->value]));
    }

    public static function waitingCount(): int
    {
        if (! Schema::hasColumn('vendor_orders', 'pickup_status')) {
            return 0;
        }

        return once(fn () => static::getEloquentQuery()->where('status', 'ready')->where('pickup_status', 'pending')->count());
    }

    public static function warehouseReadyCount(): int
    {
        if (! Schema::hasColumn('vendor_orders', 'pickup_status')) {
            return 0;
        }

        return once(fn () => Order::warehouseReady()->count());
    }

    public static function getNavigationItems(): array
    {
        $items = parent::getNavigationItems();
        $items[0]->badge(static::waitingCount() ?: null, 'warning');

        $items[] = NavigationItem::make('কুরিয়ারে পাঠানোর জন্য প্রস্তুত')
            ->group(static::getNavigationGroup())
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->sort(2)
            ->badge(static::warehouseReadyCount() ?: null, 'success')
            ->visible(fn () => OrderResource::canAccess())
            ->url(fn () => OrderResource::getUrl('index', ['tab' => 'warehouse_ready']))
            ->isActiveWhen(fn () => request()->routeIs(OrderResource::getRouteBaseName().'.index') && original_request()->query('tab') === 'warehouse_ready');

        return $items;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('ready_at', 'asc')
            ->columns([
                TextColumn::make('order.order_number')->label('অর্ডার নং')->weight('bold')
                    ->url(fn (VendorOrder $r) => OrderResource::getUrl('view', ['record' => $r->order_id]))
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereHas('order', fn ($o) => $o->where('order_number', 'like', "%{$search}%"))),
                TextColumn::make('vendor.name')->label('ভেন্ডর')->weight('bold')
                    ->description(fn (VendorOrder $r) => $r->vendor?->phone)
                    ->searchable(query: fn (Builder $query, string $search) => $query->whereHas('vendor', fn ($v) => $v->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%"))),
                TextColumn::make('vendor.pickup_address')->label('পিকআপ ঠিকানা')->wrap()->limit(80)->placeholder('—'),
                TextColumn::make('goods')->label('পণ্য ও পরিমাণ')->html()->wrap()
                    ->state(fn (VendorOrder $r) => $r->items()->map(fn ($i) => e($i->product_name.($i->variant_name ? " ({$i->variant_name})" : '')).' × <b>'.e($i->quantity.' '.$i->unit).'</b>')->implode('<br>')),
                TextColumn::make('status')->label('ভেন্ডর স্ট্যাটাস')->badge()
                    ->formatStateUsing(fn (string $state) => VendorOrder::STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => VendorOrder::COLORS[$state] ?? 'gray')
                    ->description(fn (VendorOrder $r) => $r->ready_at?->format('d M, h:i A')),
                TextColumn::make('pickup_status')->label('পিকআপ')->badge()
                    ->formatStateUsing(fn (string $state) => VendorOrder::PICKUP_STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => VendorOrder::PICKUP_COLORS[$state] ?? 'gray')
                    ->description(fn (VendorOrder $r) => $r->received_at ? $r->received_at->format('d M, h:i A').' · '.($r->receiver?->name ?? '') : null),
                TextColumn::make('pickup_issue')->label('কম/নষ্ট নোট')->wrap()->color('danger')->placeholder('—')->toggleable(),
                TextColumn::make('packing_note')->label('প্যাকিং নোট')->wrap()->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('vendor_id')->label('ভেন্ডর')->relationship('vendor', 'name')->searchable()->preload(),
            ])
            ->recordActions([
                static::receiveAction(),
                Action::make('undoReceive')->label('পিকআপ বাতিল')->icon(Heroicon::OutlinedArrowUturnLeft)->color('gray')
                    ->visible(fn (VendorOrder $r) => $r->isReceived() && ! $r->order?->sentToCourier())
                    ->requiresConfirmation()
                    ->modalDescription('ভুল করে "ওয়্যারহাউজে পৌঁছেছে" দিলে এটা ফিরিয়ে "পিকআপ বাকি" করবে।')
                    ->action(function (VendorOrder $record) {
                        $record->update(['pickup_status' => 'pending', 'received_at' => null, 'received_by' => null]);
                        Activity::log('vendor_order.pickup_undo', "পিকআপ বাতিল: {$record->vendor->name}, অর্ডার {$record->order->order_number}", $record->order);
                    }),
                Action::make('print')->label('প্রিন্ট')->icon(Heroicon::OutlinedPrinter)->color('gray')
                    ->url(fn (VendorOrder $r) => route('admin.pickup-list', ['vendor' => $r->vendor_id]))->openUrlInNewTab(),
            ])
            ->toolbarActions([
                BulkAction::make('receiveMany')->label('ওয়্যারহাউজে পৌঁছেছে')->icon(Heroicon::OutlinedCheckCircle)->color('success')
                    ->requiresConfirmation()
                    ->modalDescription('বাছাই করা সব ভেন্ডরের মাল পুরোপুরি ঠিকঠাক এসেছে হিসেবে চিহ্নিত হবে। কম/নষ্ট থাকলে আলাদা করে নোট দিন।')
                    ->deselectRecordsAfterCompletion()
                    ->action(function (Collection $records) {
                        $n = 0;
                        foreach ($records as $record) {
                            if (! $record->isReceived()) {
                                static::markReceived($record, null);
                                $n++;
                            }
                        }
                        Notification::make()->title("{$n}টি পিকআপ ওয়্যারহাউজে পৌঁছেছে")->success()->send();
                    }),
            ]);
    }

    public static function receiveAction(): Action
    {
        return Action::make('receive')->label('ওয়্যারহাউজে পৌঁছেছে')->icon(Heroicon::OutlinedCheckCircle)->color('success')
            ->visible(fn (VendorOrder $r) => ! $r->isReceived() && auth()->user()?->hasPermission('vendors.pickup'))
            ->modalHeading(fn (VendorOrder $r) => "{$r->vendor?->name}: অর্ডার {$r->order?->order_number}")
            ->schema([
                Textarea::make('pickup_issue')->label('কম বা নষ্ট মাল থাকলে লিখুন (না থাকলে ফাঁকা রাখুন)')->rows(2)->maxLength(1000),
            ])
            ->action(fn (VendorOrder $record, array $data) => static::markReceived($record, $data['pickup_issue'] ?? null))
            ->successNotificationTitle('ওয়্যারহাউজে পৌঁছেছে হিসেবে রাখা হয়েছে');
    }

    public static function markReceived(VendorOrder $record, ?string $issue): void
    {
        $issue = filled($issue) ? trim($issue) : null;
        $record->update([
            'pickup_status' => 'received',
            'received_at' => now(),
            'received_by' => auth()->id(),
            'pickup_issue' => $issue,
        ]);
        Activity::log('vendor_order.received', "ওয়্যারহাউজে পৌঁছেছে: {$record->vendor->name}, অর্ডার {$record->order->order_number}".($issue ? " (সমস্যা: {$issue})" : ''), $record->order);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListVendorPickups::route('/')];
    }
}
