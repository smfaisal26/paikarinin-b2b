<?php

namespace App\Filament\Resources\Customers;

use App\Enums\Role;
use App\Filament\Concerns\StaffCannotDelete;
use App\Models\CustomerGroup;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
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
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class CustomerResource extends Resource
{
    use StaffCannotDelete;

    protected static ?string $model = User::class;

    protected static ?string $slug = 'customers';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = 'কাস্টমার';

    protected static ?string $modelLabel = 'কাস্টমার';

    protected static ?string $pluralModelLabel = 'কাস্টমার';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'name';

    /** Customers with orders are kept for the ledger; deactivate them instead. */
    public static function canDelete(Model $record): bool
    {
        return (bool) auth()->user()?->isAdmin() && ! $record->orders()->exists();
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('role', Role::Customer);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('কাস্টমারের তথ্য')->columnSpan(2)->columns(2)->schema([
                TextInput::make('name')->label('নাম')->required()->maxLength(255),
                TextInput::make('business_name')->label('ব্যবসার নাম')->maxLength(255),
                TextInput::make('phone')->label('মোবাইল')->tel()->required()->regex('/^(\+?88)?01[3-9]\d{8}$/'),
                TextInput::make('email')->label('ইমেইল')->email()->required()->unique(ignoreRecord: true),
                TextInput::make('city')->label('জেলা / শহর'),
                TextInput::make('password')->label('পাসওয়ার্ড')->password()->revealable()
                    ->required(fn (string $operation) => $operation === 'create')
                    ->dehydrated(fn ($state) => filled($state))->minLength(8)
                    ->helperText(fn (string $operation) => $operation === 'edit' ? 'পরিবর্তন না করলে খালি রাখুন' : null),
                Textarea::make('address')->label('ঠিকানা')->rows(2)->columnSpanFull(),
            ]),
            Section::make('অ্যাকাউন্ট')->columnSpan(1)->schema([
                Select::make('customer_group_id')->label('কাস্টমার গ্রুপ')->relationship('customerGroup', 'name')->preload()
                    ->default(fn () => CustomerGroup::default()?->id),
                TextInput::make('credit_limit')->label('ক্রেডিট লিমিট (৳)')->numeric()->minValue(0)->default(0)
                    ->helperText('০ মানে বাকিতে অর্ডার করতে পারবে না'),
                Toggle::make('is_active')->label('সক্রিয়')->default(true),
                TextEntry::make('due_summary')->label('বর্তমান বাকি')
                    ->state(fn (?User $record) => $record ? '৳'.number_format($record->outstandingDue(), 2).' (ব্যবহারযোগ্য ক্রেডিট ৳'.number_format($record->availableCredit(), 2).')' : '—')
                    ->visibleOn('edit'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('name')->label('নাম')->searchable()->description(fn (User $r) => $r->business_name),
                TextColumn::make('phone')->label('মোবাইল')->searchable(),
                TextColumn::make('email')->label('ইমেইল')->searchable()->toggleable(),
                TextColumn::make('customerGroup.name')->label('গ্রুপ')->badge(),
                TextColumn::make('orders_sum_due_amount')->label('বাকি')->money('BDT')->sortable()
                    ->sum(['orders' => fn ($q) => $q->where('status', '!=', 'cancelled')], 'due_amount')
                    ->color(fn ($state) => $state > 0 ? 'danger' : null),
                TextColumn::make('credit_limit')->label('ক্রেডিট লিমিট')->money('BDT')->toggleable(),
                TextColumn::make('points_balance')->label('পয়েন্ট')->sortable()->toggleable(),
                IconColumn::make('email_verified_at')->label('ভেরিফাইড')->boolean()->getStateUsing(fn (User $r) => $r->hasVerifiedEmail()),
                IconColumn::make('approved_at')->label('অনুমোদিত')->boolean()->getStateUsing(fn (User $r) => $r->approved_at !== null)->toggleable(),
                IconColumn::make('is_active')->label('সক্রিয়')->boolean(),
                TextColumn::make('created_at')->label('যোগদান')->date('d M Y')->sortable()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('customer_group_id')->label('গ্রুপ')->relationship('customerGroup', 'name'),
                TernaryFilter::make('email_verified_at')->label('ইমেইল ভেরিফাইড')->nullable(),
                TernaryFilter::make('approved_at')->label('অনুমোদিত')->nullable(),
                TernaryFilter::make('is_active')->label('সক্রিয়'),
                Filter::make('pending')->label('অপেক্ষমাণ (ভেরিফাই/অনুমোদন বাকি)')
                    ->query(fn (Builder $query) => $query->pendingCustomers()),
                Filter::make('has_due')->label('বাকি আছে')
                    ->query(fn (Builder $q) => $q->whereHas('orders', fn ($o) => $o->where('status', '!=', 'cancelled')->where('due_amount', '>', 0))),
            ])
            ->recordActions([
                EditAction::make(),
                ActionGroup::make([
                    Action::make('approve')->label('অনুমোদন দিন')->icon(Heroicon::OutlinedCheckBadge)->color('success')
                        ->visible(fn (User $r) => $r->approved_at === null)
                        ->action(fn (User $r) => $r->forceFill(['approved_at' => now()])->save()),
                    Action::make('adjustPoints')->label('পয়েন্ট যোগ/কমান')->icon(Heroicon::OutlinedStar)
                        ->visible(fn () => auth()->user()?->isAdmin())
                        ->modalDescription(fn (User $r) => "বর্তমান পয়েন্ট: {$r->points_balance}")
                        ->schema([
                            \Filament\Forms\Components\TextInput::make('points')->label('পয়েন্ট (কমাতে মাইনাস দিন, যেমন -২০)')
                                ->numeric()->integer()->required()->notIn([0]),
                            \Filament\Forms\Components\TextInput::make('note')->label('কারণ')->required()->maxLength(200),
                        ])
                        ->action(function (User $record, array $data, Action $action) {
                            try {
                                app(\App\Services\PointService::class)->adjust($record, (int) $data['points'], $data['note']);
                            } catch (\Illuminate\Validation\ValidationException $e) {
                                \Filament\Notifications\Notification::make()->title('করা যায়নি')->body(collect($e->errors())->flatten()->implode("\n"))->danger()->send();
                                $action->halt();
                            }
                        })
                        ->successNotificationTitle('পয়েন্ট আপডেট হয়েছে'),
                    Action::make('verifyEmail')->label('ইমেইল ম্যানুয়ালি ভেরিফাই')->icon(Heroicon::OutlinedEnvelope)
                        ->visible(fn (User $r) => ! $r->hasVerifiedEmail())->requiresConfirmation()
                        ->action(fn (User $r) => $r->markEmailAsVerified()),
                    Action::make('resendVerification')->label('ভেরিফিকেশন ইমেইল পাঠান')->icon(Heroicon::OutlinedPaperAirplane)
                        ->visible(fn (User $r) => ! $r->hasVerifiedEmail())
                        ->action(fn (User $r) => $r->sendEmailVerificationNotification()),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCustomers::route('/'),
            'create' => Pages\CreateCustomer::route('/create'),
            'edit' => Pages\EditCustomer::route('/{record}/edit'),
        ];
    }
}
