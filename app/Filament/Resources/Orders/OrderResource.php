<?php

namespace App\Filament\Resources\Orders;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Filament\Resources\VendorPickups\VendorPickupResource;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Models\VendorOrder;
use App\Services\Courier\SteadfastService;
use App\Services\OrderService;
use App\Services\PricingService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Navigation\NavigationItem;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use UnitEnum;

use function Filament\Support\original_request;

class OrderResource extends Resource
{
    protected static ?string $model = Order::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingBag;

    protected static string|UnitEnum|null $navigationGroup = 'অর্ডার';

    protected static ?string $modelLabel = 'অর্ডার';

    protected static ?string $pluralModelLabel = 'অর্ডার';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'order_number';

    public static function getNavigationBadge(): ?string
    {
        $n = Order::where('status', OrderStatus::Pending)->count();

        return $n ? (string) $n : null;
    }

    /** Order count per status, one query per request. */
    public static function statusCounts(): array
    {
        return once(fn () => Order::query()->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status')->map(fn ($c) => (int) $c)->all());
    }

    /** "অর্ডার" menu with every status underneath, in workflow order. */
    public static function getNavigationItems(): array
    {
        $items = parent::getNavigationItems();
        $counts = static::statusCounts();
        $parent = static::getNavigationLabel();
        $isIndex = fn () => original_request()->routeIs(static::getRouteBaseName().'.index');
        $items[0]->activeWhen(fn (): bool => original_request()->routeIs(static::getRouteBaseName().'.*') && blank(original_request()->query('tab')));

        foreach (OrderStatus::cases() as $i => $status) {
            $n = $counts[$status->value] ?? 0;
            $items[] = NavigationItem::make(($i + 1).'. '.$status->label())
                ->key(static::class.'.'.$status->value)
                ->group(static::getNavigationGroup())
                ->parentItem($parent)
                ->sort(static::getNavigationSort())
                ->badge($n ? (string) $n : null, color: $status->color())
                ->url(static::getUrl('index', ['tab' => $status->value]))
                ->activeWhen(fn (): bool => $isIndex() && original_request()->query('tab') === $status->value);
        }

        return $items;
    }

    public static function canEdit(Model $record): bool
    {
        return false; // orders change only through status/payment actions, never free edits
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    /** Staff creates orders on behalf of a customer. */
    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('কাস্টমার')->columnSpan(2)->columns(2)->schema([
                Select::make('customer_id')->label('কাস্টমার')->required()->searchable()->columnSpanFull()
                    ->getSearchResultsUsing(fn (string $search) => User::where('role', 'customer')->where('is_active', true)
                        ->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%")->orWhere('business_name', 'like', "%{$search}%"))
                        ->limit(20)->get()->mapWithKeys(fn (User $u) => [$u->id => "{$u->name} ({$u->phone})".($u->business_name ? " – {$u->business_name}" : '')]))
                    ->getOptionLabelUsing(fn ($value) => User::find($value)?->name)
                    ->live()
                    ->afterStateUpdated(function (Set $set, $state) {
                        $u = User::find($state);
                        $set('shipping_name', $u?->business_name ?: $u?->name);
                        $set('shipping_phone', $u?->phone);
                        $set('shipping_address', $u?->address);
                        $set('shipping_city', $u?->city);
                    })
                    ->helperText(fn (Get $get) => ($u = User::find($get('customer_id')))
                        ? 'বাকি: ৳'.number_format($u->outstandingDue(), 2).' | ক্রেডিট লিমিট: ৳'.number_format((float) $u->credit_limit, 2).' | গ্রুপ: '.($u->pricingGroup()?->name ?? '—')
                        : null),
                TextInput::make('shipping_name')->label('প্রাপকের নাম')->required(),
                TextInput::make('shipping_phone')->label('প্রাপকের মোবাইল')->tel()->required(),
                Textarea::make('shipping_address')->label('ডেলিভারি ঠিকানা')->required()->rows(2)->columnSpanFull(),
                TextInput::make('shipping_city')->label('জেলা / শহর'),
                Select::make('shipping_area')->label('এলাকা')->options(['inside_dhaka' => 'ঢাকার ভেতরে', 'outside_dhaka' => 'ঢাকার বাইরে'])->default('outside_dhaka')->required()
                    ->live()->afterStateUpdated(fn (Set $set, $state) => $set('shipping_override', app(OrderService::class)->shippingCharge((string) $state))),
            ]),
            Section::make('পেমেন্ট')->columnSpan(1)->schema([
                Select::make('payment_method')->label('পেমেন্ট পদ্ধতি')->options(PaymentMethod::options())->default(PaymentMethod::Cod->value)->required(),
                TextInput::make('discount')->label('ছাড় (৳)')->numeric()->minValue(0)->default(0),
                TextInput::make('shipping_override')->label('ডেলিভারি চার্জ (৳)')->numeric()->minValue(0)
                    ->default(fn () => app(OrderService::class)->shippingCharge('outside_dhaka'))
                    ->helperText('এলাকা বদলালে সেটিংস অনুযায়ী বসে যায়, চাইলে নিজে বদলান।'),
                Textarea::make('admin_note')->label('অভ্যন্তরীণ নোট')->rows(2),
            ]),
            Section::make('পণ্য')->columnSpanFull()->schema([
                Repeater::make('items')->hiddenLabel()->minItems(1)->defaultItems(1)->columns(4)->addActionLabel('পণ্য যোগ করুন')
                    ->schema([
                        Select::make('product_id')->label('পণ্য')->required()->searchable()->columnSpan(2)
                            ->getSearchResultsUsing(fn (string $search) => Product::sellableByStaff()->search($search)->limit(30)->get()
                                ->mapWithKeys(fn (Product $p) => [$p->id => "{$p->name} [{$p->sku}] — স্টক {$p->stock_qty}, MOQ {$p->moq}".($p->is_active ? '' : ' (ওয়েবসাইটে লুকানো)')]))
                            ->getOptionLabelUsing(fn ($value) => Product::find($value)?->name)
                            ->live()
                            ->afterStateUpdated(function (Set $set, $state) {
                                $set('quantity', Product::find($state)?->moq ?? 1);
                                $set('variant_id', null);
                            }),
                        Select::make('variant_id')->label('ভ্যারিয়েশন')
                            ->options(fn (Get $get) => ProductVariant::where('product_id', (int) $get('product_id'))->where('is_active', true)->orderBy('sort')->get()
                                ->mapWithKeys(fn (ProductVariant $v) => [$v->id => "{$v->name} (স্টক {$v->stock_qty})"]))
                            ->visible(fn (Get $get) => filled($get('product_id')) && ProductVariant::where('product_id', (int) $get('product_id'))->exists())
                            ->required(fn (Get $get) => ProductVariant::where('product_id', (int) $get('product_id'))->where('is_active', true)->exists())
                            ->live(),
                        TextInput::make('quantity')->label('পরিমাণ')->numeric()->integer()->minValue(1)->required(),
                    ]),
            ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        $money = fn ($state) => '৳'.number_format((float) $state, 2);

        return $schema->columns(3)->components([
            Section::make('অর্ডার')->columnSpan(2)->columns(3)->schema([
                TextEntry::make('order_number')->label('অর্ডার নং')->copyable(),
                TextEntry::make('status')->label('স্ট্যাটাস')->badge()->formatStateUsing(fn (OrderStatus $state) => $state->label())->color(fn (OrderStatus $state) => $state->color()),
                TextEntry::make('created_at')->label('তারিখ')->dateTime('d M Y, h:i A'),
                TextEntry::make('customer.name')->label('কাস্টমার')->url(fn (Order $r) => route('filament.admin.resources.customers.edit', $r->customer_id)),
                TextEntry::make('customer.phone')->label('কাস্টমার মোবাইল'),
                TextEntry::make('creator.name')->label('তৈরি করেছেন')->suffix(fn (Order $r) => $r->source === 'staff' ? ' (স্টাফ)' : ''),
            ]),
            Section::make('পেমেন্ট')->columnSpan(1)->schema([
                TextEntry::make('payment_method')->label('পদ্ধতি')->formatStateUsing(fn (PaymentMethod $state) => $state->label()),
                TextEntry::make('payment_status')->label('অবস্থা')->badge()->formatStateUsing(fn (PaymentStatus $state) => $state->label())->color(fn (PaymentStatus $state) => $state->color()),
                TextEntry::make('total')->label('মোট')->formatStateUsing($money)->weight('bold'),
                TextEntry::make('paid_amount')->label('পরিশোধিত')->formatStateUsing($money),
                TextEntry::make('due_amount')->label('বাকি')->formatStateUsing($money)->color('danger'),
            ]),
            Section::make('পণ্য')->columnSpan(2)->schema([
                RepeatableEntry::make('items')->hiddenLabel()->table([
                    TableColumn::make('পণ্য'),
                    TableColumn::make('ভেন্ডর'),
                    TableColumn::make('পরিমাণ'),
                    TableColumn::make('দর'),
                    TableColumn::make('মোট'),
                ])->schema([
                    TextEntry::make('product_name')->label('পণ্য')->formatStateUsing(fn ($record) => $record->displayName()),
                    TextEntry::make('vendor.name')->label('ভেন্ডর')->placeholder('—'),
                    TextEntry::make('quantity')->label('পরিমাণ')->suffix(fn ($record) => ' '.$record->unit),
                    TextEntry::make('unit_price')->label('দর')->formatStateUsing($money),
                    TextEntry::make('line_total')->label('মোট')->formatStateUsing($money),
                ]),
                Grid::make(3)->schema([
                    TextEntry::make('subtotal')->label('সাবটোটাল')->formatStateUsing($money),
                    TextEntry::make('discount')->label('ছাড়')->formatStateUsing($money),
                    TextEntry::make('shipping_charge')->label('ডেলিভারি চার্জ')->formatStateUsing($money),
                ]),
            ]),
            Section::make('ভেন্ডর প্যাকিং')->columnSpan(1)->visible(fn (Order $r) => $r->vendorOrders()->exists())->schema([
                RepeatableEntry::make('vendorOrders')->hiddenLabel()->schema([
                    TextEntry::make('vendor.name')->hiddenLabel()->weight('bold'),
                    TextEntry::make('status')->hiddenLabel()->badge()
                        ->formatStateUsing(fn (string $state) => VendorOrder::STATUSES[$state] ?? $state)
                        ->color(fn (string $state) => VendorOrder::COLORS[$state] ?? 'gray'),
                    TextEntry::make('packing_note')->hiddenLabel()->placeholder('—'),
                    TextEntry::make('pickup_status')->hiddenLabel()->badge()
                        ->formatStateUsing(fn (?string $state) => VendorOrder::PICKUP_STATUSES[$state] ?? $state)
                        ->color(fn (?string $state) => VendorOrder::PICKUP_COLORS[$state] ?? 'gray'),
                    TextEntry::make('pickup_issue')->hiddenLabel()->color('danger')->prefix('কম/নষ্ট: ')->visible(fn ($state) => filled($state)),
                ]),
            ]),
            Section::make('কুরিয়ার')->columnSpan(1)->visible(fn (Order $r) => $r->sentToCourier())->schema([
                TextEntry::make('courier_status')->label('Steadfast স্ট্যাটাস')->badge()
                    ->formatStateUsing(fn ($state) => SteadfastService::STATUSES[$state] ?? $state),
                TextEntry::make('courier_consignment_id')->label('কনসাইনমেন্ট আইডি')->copyable(),
                TextEntry::make('courier_tracking_code')->label('ট্র্যাকিং কোড')->copyable()
                    ->url(fn (Order $r) => $r->trackingUrl())->openUrlInNewTab(),
                TextEntry::make('courier_cod_amount')->label('COD')->formatStateUsing($money),
                TextEntry::make('courier_updated_at')->label('শেষ আপডেট')->since(),
            ]),
            Section::make('ডেলিভারি')->columnSpan(1)->schema([
                TextEntry::make('shipping_name')->label('প্রাপক'),
                TextEntry::make('shipping_phone')->label('মোবাইল'),
                TextEntry::make('shipping_address')->label('ঠিকানা'),
                TextEntry::make('shipping_city')->label('শহর')->placeholder('—'),
                TextEntry::make('customer_note')->label('কাস্টমারের নোট')->placeholder('—'),
                TextEntry::make('admin_note')->label('অভ্যন্তরীণ নোট')->placeholder('—'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('order_number')->label('অর্ডার নং')->searchable()->weight('bold'),
                TextColumn::make('customer.name')->label('কাস্টমার')->searchable()->description(fn (Order $r) => $r->customer?->phone),
                TextColumn::make('total')->label('মোট')->money('BDT')->sortable(),
                TextColumn::make('due_amount')->label('বাকি')->money('BDT')->sortable()->color(fn ($state) => $state > 0 ? 'danger' : null),
                TextColumn::make('status')->label('স্ট্যাটাস')->badge()->formatStateUsing(fn (OrderStatus $state) => $state->label())->color(fn (OrderStatus $state) => $state->color()),
                TextColumn::make('payment_status')->label('পেমেন্ট')->badge()->formatStateUsing(fn (PaymentStatus $state) => $state->label())->color(fn (PaymentStatus $state) => $state->color()),
                TextColumn::make('courier_status')->label('কুরিয়ার')->badge()->placeholder('—')
                    ->formatStateUsing(fn ($state) => SteadfastService::STATUSES[$state] ?? $state)
                    ->description(fn (Order $r) => $r->courier_tracking_code),
                TextColumn::make('source')->label('মাধ্যম')->badge()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('creator.name')->label('তৈরি করেছেন')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')->label('তারিখ')->dateTime('d M y, h:i A')->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label('স্ট্যাটাস')->options(OrderStatus::options()),
                SelectFilter::make('payment_status')->label('পেমেন্ট')->options(PaymentStatus::options()),
                SelectFilter::make('created_by')->label('তৈরি করেছেন (স্টাফ)')
                    ->options(fn () => User::whereIn('role', ['staff', 'admin'])->pluck('name', 'id')->all()),
                Filter::make('ready_to_ship')->label('কুরিয়ারে পাঠানো বাকি')
                    ->query(fn (Builder $q) => $q->whereIn('status', ['confirmed', 'processing'])->whereNull('courier_consignment_id')),
                Filter::make('has_due')->label('বাকি আছে')->query(fn (Builder $q) => $q->where('due_amount', '>', 0)),
            ])
            ->recordActions([
                ViewAction::make(),
                Action::make('invoice')->label('ইনভয়েস')->icon(Heroicon::OutlinedPrinter)
                    ->url(fn (Order $r) => route('orders.invoice', $r))->openUrlInNewTab(),
                static::deleteOrderAction(),
            ])
            ->toolbarActions([
                BulkAction::make('deleteOrders')->label('ডিলিট')->icon(Heroicon::OutlinedTrash)->color('danger')
                    ->visible(fn () => static::canDeleteOrders())
                    ->requiresConfirmation()->modalHeading('বাছাই করা অর্ডারগুলো ডিলিট করবেন?')
                    ->modalDescription(static::DELETE_WARNING)
                    ->schema([Textarea::make('reason')->label('ডিলিটের কারণ')->required()->maxLength(255)->rows(2)])
                    ->modalSubmitActionLabel('হ্যাঁ, ডিলিট করুন')
                    ->deselectRecordsAfterCompletion()
                    ->action(function (Collection $records, array $data) {
                        abort_unless(static::canDeleteOrders(), 403);
                        foreach ($records as $order) {
                            app(OrderService::class)->delete($order, $data['reason']);
                        }
                        Notification::make()->title($records->count().'টি অর্ডার ডিলিট হয়েছে')->success()->send();
                    }),
                BulkAction::make('sendSteadfast')->label('Steadfast-এ পাঠান')->icon(Heroicon::OutlinedTruck)
                    ->visible(fn () => app(SteadfastService::class)->isConfigured())
                    ->requiresConfirmation()
                    ->modalDescription('শুধু কনফার্মড/প্রস্তুত এবং আগে না পাঠানো অর্ডারগুলো পাঠানো হবে। COD = প্রতিটি অর্ডারের বাকি টাকা। যেসব অর্ডারের ভেন্ডরের মাল এখনো ওয়্যারহাউজে আসেনি সেগুলো বাদ যাবে।')
                    ->deselectRecordsAfterCompletion()
                    ->action(function (Collection $records) {
                        $service = app(SteadfastService::class);
                        $ok = 0;
                        $errors = [];
                        foreach ($records as $order) {
                            if (! $service->canSend($order)) {
                                continue;
                            }
                            if ($order->pendingPickupCount() > 0) {
                                $errors[] = "{$order->order_number}: ভেন্ডরের মাল এখনো ওয়্যারহাউজে আসেনি (অর্ডার খুলে আলাদা করে পাঠান)";

                                continue;
                            }
                            try {
                                $service->send($order);
                                $ok++;
                            } catch (\RuntimeException|ValidationException $e) {
                                $errors[] = "{$order->order_number}: {$e->getMessage()}";
                            }
                        }
                        Notification::make()->title("{$ok}টি অর্ডার Steadfast-এ পাঠানো হয়েছে")
                            ->body($errors ? implode("\n", $errors) : null)
                            ->color($errors ? 'warning' : 'success')->send();
                    }),
            ]);
    }

    public static function getRelations(): array
    {
        return [RelationManagers\PaymentsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListOrders::route('/'),
            'create' => Pages\CreateOrder::route('/create'),
            'view' => Pages\ViewOrder::route('/{record}'),
        ];
    }

    public const DELETE_WARNING = 'অর্ডার লিস্ট, রিপোর্ট আর কাস্টমারের হিসাব থেকে সরে যাবে। স্টক ফেরত যাবে। ডেলিভারি হওয়া অর্ডার হলে তার পয়েন্ট, রেফারেল কমিশন আর ভেন্ডরের আয়ও কেটে নেওয়া হবে। কুরিয়ারে বুক করা থাকলে Steadfast থেকে আলাদা করে বাতিল করুন। রেকর্ড অ্যাক্টিভিটি লগে থাকবে।';

    public static function canDeleteOrders(): bool
    {
        return (bool) auth()->user()?->hasPermission('orders.delete');
    }

    public static function deleteOrderAction(): Action
    {
        return Action::make('deleteOrder')->label('ডিলিট')->icon(Heroicon::OutlinedTrash)->color('danger')
            ->visible(fn () => static::canDeleteOrders())
            ->requiresConfirmation()
            ->modalHeading(fn (Order $record) => "অর্ডার {$record->order_number} ডিলিট করবেন?")
            ->modalDescription(static::DELETE_WARNING)
            ->schema([Textarea::make('reason')->label('ডিলিটের কারণ')->required()->maxLength(255)->rows(2)])
            ->modalSubmitActionLabel('হ্যাঁ, ডিলিট করুন')
            ->action(function (Order $record, array $data) {
                abort_unless(static::canDeleteOrders(), 403);
                app(OrderService::class)->delete($record, $data['reason']);
                Notification::make()->title("অর্ডার {$record->order_number} ডিলিট হয়েছে")->success()->send();
            });
    }

    /** Header actions shared by the view page. */
    public static function statusAction(): Action
    {
        return Action::make('changeStatus')->label('স্ট্যাটাস পরিবর্তন')->icon(Heroicon::OutlinedArrowPath)
            ->visible(fn (Order $record) => $record->status->next() !== [])
            ->schema(fn (Order $record) => [
                Select::make('status')->label('নতুন স্ট্যাটাস')->required()
                    ->options(collect($record->status->next())->mapWithKeys(fn (OrderStatus $s) => [$s->value => $s->label()])),
                Textarea::make('note')->label('নোট (ঐচ্ছিক)')->rows(2),
            ])
            ->action(function (Order $record, array $data, Action $action) {
                try {
                    app(OrderService::class)->changeStatus($record, OrderStatus::from($data['status']), $data['note'] ?? null);
                } catch (ValidationException $e) {
                    Notification::make()->title('স্ট্যাটাস বদলানো যায়নি')->body(collect($e->errors())->flatten()->implode("\n"))->danger()->send();
                    $action->halt();
                }
            })
            ->successNotificationTitle('স্ট্যাটাস আপডেট হয়েছে');
    }

    public static function warehouseReadyCount(): int
    {
        return VendorPickupResource::warehouseReadyCount();
    }

    public static function steadfastSendAction(): Action
    {
        return Action::make('sendSteadfast')->label('Steadfast-এ পাঠান')->icon(Heroicon::OutlinedTruck)->color('primary')
            ->visible(fn (Order $record) => app(SteadfastService::class)->canSend($record) && auth()->user()?->hasPermission('orders.courier'))
            ->schema(fn (Order $record) => [
                TextEntry::make('pickup_warning')->hiddenLabel()->color('danger')
                    ->state(fn () => 'সতর্কতা: এই অর্ডারের '.$record->pendingPickupCount().'টি ভেন্ডরের মাল এখনো ওয়্যারহাউজে আসেনি।')
                    ->visible(fn () => $record->pendingPickupCount() > 0),
                Toggle::make('force')->label('তবুও এখনই পাঠাবো')->accepted()
                    ->visible(fn () => $record->pendingPickupCount() > 0),
                TextInput::make('cod_amount')->label('COD (কুরিয়ার যে টাকা তুলবে)')->numeric()->minValue(0)->required()
                    ->default((float) $record->due_amount),
                Textarea::make('note')->label('কুরিয়ারের জন্য নোট')->rows(2),
            ])
            ->action(function (Order $record, array $data, Action $action) {
                try {
                    app(SteadfastService::class)->send($record, (float) $data['cod_amount'], $data['note'] ?? null);
                } catch (\RuntimeException $e) {
                    Notification::make()->title('পাঠানো যায়নি')->body($e->getMessage())->danger()->send();
                    $action->halt();
                }
            })
            ->successNotificationTitle('Steadfast-এ পাঠানো হয়েছে');
    }

    public static function steadfastRefreshAction(): Action
    {
        return Action::make('refreshSteadfast')->label('কুরিয়ার স্ট্যাটাস আপডেট')->icon(Heroicon::OutlinedArrowPath)->color('gray')
            ->visible(fn (Order $record) => $record->courier === 'steadfast' && app(SteadfastService::class)->isConfigured() && auth()->user()?->hasPermission('orders.courier'))
            ->action(function (Order $record, Action $action) {
                try {
                    $o = app(SteadfastService::class)->refresh($record);
                    Notification::make()->title('Steadfast: '.(SteadfastService::STATUSES[$o->courier_status] ?? $o->courier_status))->success()->send();
                } catch (\RuntimeException $e) {
                    Notification::make()->title('আপডেট হয়নি')->body($e->getMessage())->danger()->send();
                    $action->halt();
                }
            });
    }

    /** Admin edits an open order: items, prices, discount, delivery charge, shipping info. */
    public static function editOrderAction(): Action
    {
        return Action::make('editOrder')->label('অর্ডার এডিট')->icon(Heroicon::OutlinedPencilSquare)->color('warning')
            ->visible(fn (Order $record) => $record->status->isEditable())
            ->modalWidth('5xl')
            ->fillForm(fn (Order $record) => [
                'items' => $record->items->map(fn ($i) => ['product_id' => $i->product_id, 'variant_id' => $i->variant_id, 'quantity' => $i->quantity, 'unit_price' => (float) $i->unit_price])->all(),
                'discount' => (float) $record->discount,
                'shipping_charge' => (float) $record->shipping_charge,
                'shipping_name' => $record->shipping_name,
                'shipping_phone' => $record->shipping_phone,
                'shipping_address' => $record->shipping_address,
                'shipping_city' => $record->shipping_city,
                'shipping_area' => $record->shipping_area,
                'admin_note' => $record->admin_note,
            ])
            ->schema(fn (Order $record) => [
                TextEntry::make('courier_warning')->hiddenLabel()->color('danger')
                    ->state('এই অর্ডার কুরিয়ারে পাঠানো হয়েছে। এখানে বদলালে কুরিয়ারের COD অ্যামাউন্ট নিজে থেকে বদলাবে না — Steadfast প্যানেলেও ঠিক করুন।')
                    ->visible($record->sentToCourier()),
                Repeater::make('items')->label('পণ্য')->minItems(1)->columns(5)->addActionLabel('পণ্য যোগ করুন')
                    ->schema([
                        Select::make('product_id')->label('পণ্য')->required()->searchable()->columnSpan(2)
                            ->getSearchResultsUsing(fn (string $search) => Product::sellableByStaff()->search($search)->limit(30)->get()
                                ->mapWithKeys(fn (Product $p) => [$p->id => "{$p->name} [{$p->sku}] — স্টক {$p->stock_qty}".($p->is_active ? '' : ' (ওয়েবসাইটে লুকানো)')]))
                            ->getOptionLabelUsing(fn ($value) => Product::withTrashed()->find($value)?->name)
                            ->live()
                            ->afterStateUpdated(function (Set $set, $state) use ($record) {
                                $p = Product::with(['groupPrices', 'priceTiers'])->find($state);
                                $qty = max(1, (int) ($p?->moq ?? 1));
                                $set('quantity', $qty);
                                $set('unit_price', $p ? app(PricingService::class)->unitPrice($p, $record->customer?->pricingGroup(), $qty) : null);
                                $set('variant_id', null);
                            }),
                        Select::make('variant_id')->label('ভ্যারিয়েশন')
                            ->options(fn (Get $get) => ProductVariant::where('product_id', (int) $get('product_id'))->where('is_active', true)->orderBy('sort')->get()
                                ->mapWithKeys(fn (ProductVariant $v) => [$v->id => "{$v->name} (স্টক {$v->stock_qty})"]))
                            ->visible(fn (Get $get) => filled($get('product_id')) && ProductVariant::where('product_id', (int) $get('product_id'))->exists())
                            ->required(fn (Get $get) => ProductVariant::where('product_id', (int) $get('product_id'))->where('is_active', true)->exists())
                            ->live()
                            ->afterStateUpdated(function (Get $get, Set $set, $state) use ($record) {
                                $p = Product::with(['groupPrices', 'priceTiers'])->find($get('product_id'));
                                $v = ProductVariant::find($state);
                                if ($p && $v) {
                                    $set('unit_price', app(PricingService::class)->unitPrice($p, $record->customer?->pricingGroup(), max(1, (int) $get('quantity')), $v));
                                }
                            }),
                        TextInput::make('quantity')->label('পরিমাণ')->numeric()->integer()->minValue(1)->required(),
                        TextInput::make('unit_price')->label('দর (৳)')->numeric()->minValue(0)->required(),
                    ]),
                Grid::make(3)->schema([
                    TextInput::make('discount')->label('ছাড় (৳)')->numeric()->minValue(0)->default(0),
                    TextInput::make('shipping_charge')->label('ডেলিভারি চার্জ (৳)')->numeric()->minValue(0)->required(),
                    Select::make('shipping_area')->label('এলাকা')->options(['inside_dhaka' => 'ঢাকার ভেতরে', 'outside_dhaka' => 'ঢাকার বাইরে'])->required(),
                    TextInput::make('shipping_name')->label('প্রাপকের নাম')->required(),
                    TextInput::make('shipping_phone')->label('প্রাপকের মোবাইল')->tel()->required(),
                    TextInput::make('shipping_city')->label('জেলা / শহর'),
                ]),
                Textarea::make('shipping_address')->label('ডেলিভারি ঠিকানা')->required()->rows(2),
                Textarea::make('admin_note')->label('অভ্যন্তরীণ নোট')->rows(2),
            ])
            ->action(function (Order $record, array $data, Action $action) {
                try {
                    app(OrderService::class)->update($record, $data['items'] ?? [], $data);
                } catch (ValidationException $e) {
                    Notification::make()->title('অর্ডার আপডেট হয়নি')->body(collect($e->errors())->flatten()->implode("\n"))->danger()->send();
                    $action->halt();
                }
            })
            ->successNotificationTitle('অর্ডার আপডেট হয়েছে');
    }

    public static function paymentAction(): Action
    {
        return Action::make('recordPayment')->label('পেমেন্ট গ্রহণ')->icon(Heroicon::OutlinedBanknotes)->color('success')
            ->visible(fn (Order $record) => ! $record->isCancelled() && (float) $record->due_amount > 0)
            ->schema(fn (Order $record) => [
                TextInput::make('amount')->label('পরিমাণ (৳)')->numeric()->required()->minValue(1)->default((float) $record->due_amount)
                    ->helperText('বাকির (৳'.number_format((float) $record->due_amount, 2).') চেয়ে বেশি দিলে বাড়তি টাকা কাস্টমারের অগ্রিম ব্যালেন্সে জমা হবে, যা ক্রেডিট লিমিটে যোগ হয় ও পরের অর্ডারে কাটা যায়।'),
                Select::make('method')->label('মাধ্যম')->options(Payment::METHODS)->required()->default('cash'),
                TextInput::make('reference')->label('ট্রানজেকশন আইডি / রেফারেন্স'),
                Textarea::make('note')->label('নোট')->rows(2),
            ])
            ->action(function (Order $record, array $data, Action $action) {
                try {
                    app(OrderService::class)->recordPayment($record, (float) $data['amount'], $data['method'], $data['reference'] ?? null, $data['note'] ?? null);
                } catch (ValidationException $e) {
                    Notification::make()->title('পেমেন্ট যোগ হয়নি')->body(collect($e->errors())->flatten()->implode("\n"))->danger()->send();
                    $action->halt();
                }
            })
            ->successNotificationTitle('পেমেন্ট যোগ হয়েছে');
    }
}
