<?php

namespace App\Filament\Resources\Orders;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use App\Services\OrderService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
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
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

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
                Select::make('shipping_area')->label('এলাকা')->options(['inside_dhaka' => 'ঢাকার ভেতরে', 'outside_dhaka' => 'ঢাকার বাইরে'])->default('outside_dhaka')->required(),
            ]),
            Section::make('পেমেন্ট')->columnSpan(1)->schema([
                Select::make('payment_method')->label('পেমেন্ট পদ্ধতি')->options(PaymentMethod::options())->default(PaymentMethod::Cod->value)->required(),
                TextInput::make('discount')->label('ছাড় (৳)')->numeric()->minValue(0)->default(0),
                TextInput::make('shipping_override')->label('ডেলিভারি চার্জ (খালি = সেটিংস অনুযায়ী)')->numeric()->minValue(0),
                Textarea::make('admin_note')->label('অভ্যন্তরীণ নোট')->rows(2),
            ]),
            Section::make('পণ্য')->columnSpanFull()->schema([
                Repeater::make('items')->hiddenLabel()->minItems(1)->defaultItems(1)->columns(3)->addActionLabel('পণ্য যোগ করুন')
                    ->schema([
                        Select::make('product_id')->label('পণ্য')->required()->searchable()->columnSpan(2)
                            ->getSearchResultsUsing(fn (string $search) => Product::active()->search($search)->limit(30)->get()
                                ->mapWithKeys(fn (Product $p) => [$p->id => "{$p->name} [{$p->sku}] — স্টক {$p->stock_qty}, MOQ {$p->moq}"]))
                            ->getOptionLabelUsing(fn ($value) => Product::find($value)?->name)
                            ->live()
                            ->afterStateUpdated(fn (Set $set, $state) => $set('quantity', Product::find($state)?->moq ?? 1)),
                        TextInput::make('quantity')->label('পরিমাণ')->numeric()->integer()->minValue(1)->required(),
                    ]),
            ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        $money = fn ($v) => '৳'.number_format((float) $v, 2);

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
                    TableColumn::make('পরিমাণ'),
                    TableColumn::make('দর'),
                    TableColumn::make('মোট'),
                ])->schema([
                    TextEntry::make('product_name'),
                    TextEntry::make('quantity')->suffix(fn ($record) => ' '.$record->unit),
                    TextEntry::make('unit_price')->formatStateUsing($money),
                    TextEntry::make('line_total')->formatStateUsing($money),
                ]),
                Grid::make(3)->schema([
                    TextEntry::make('subtotal')->label('সাবটোটাল')->formatStateUsing($money),
                    TextEntry::make('discount')->label('ছাড়')->formatStateUsing($money),
                    TextEntry::make('shipping_charge')->label('ডেলিভারি চার্জ')->formatStateUsing($money),
                ]),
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
                TextColumn::make('source')->label('মাধ্যম')->badge()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('creator.name')->label('তৈরি করেছেন')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')->label('তারিখ')->dateTime('d M y, h:i A')->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->label('স্ট্যাটাস')->options(OrderStatus::options()),
                SelectFilter::make('payment_status')->label('পেমেন্ট')->options(PaymentStatus::options()),
                SelectFilter::make('created_by')->label('তৈরি করেছেন (স্টাফ)')
                    ->options(fn () => User::whereIn('role', ['staff', 'admin'])->pluck('name', 'id')->all()),
                Filter::make('has_due')->label('বাকি আছে')->query(fn (Builder $q) => $q->where('due_amount', '>', 0)),
            ])
            ->recordActions([
                ViewAction::make(),
                Action::make('invoice')->label('ইনভয়েস')->icon(Heroicon::OutlinedPrinter)
                    ->url(fn (Order $r) => route('orders.invoice', $r))->openUrlInNewTab(),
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
            ->action(function (Order $record, array $data) {
                app(OrderService::class)->changeStatus($record, OrderStatus::from($data['status']), $data['note'] ?? null);
            })
            ->successNotificationTitle('স্ট্যাটাস আপডেট হয়েছে');
    }

    public static function paymentAction(): Action
    {
        return Action::make('recordPayment')->label('পেমেন্ট গ্রহণ')->icon(Heroicon::OutlinedBanknotes)->color('success')
            ->visible(fn (Order $record) => ! $record->isCancelled() && (float) $record->due_amount > 0)
            ->schema(fn (Order $record) => [
                TextInput::make('amount')->label('পরিমাণ (৳)')->numeric()->required()->minValue(1)->maxValue((float) $record->due_amount)->default((float) $record->due_amount),
                Select::make('method')->label('মাধ্যম')->options(Payment::METHODS)->required()->default('cash'),
                TextInput::make('reference')->label('ট্রানজেকশন আইডি / রেফারেন্স'),
                Textarea::make('note')->label('নোট')->rows(2),
            ])
            ->action(function (Order $record, array $data) {
                app(OrderService::class)->recordPayment($record, (float) $data['amount'], $data['method'], $data['reference'] ?? null, $data['note'] ?? null);
            })
            ->successNotificationTitle('পেমেন্ট যোগ হয়েছে');
    }
}
