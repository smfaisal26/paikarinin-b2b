<?php

namespace App\Filament\Resources\Customers;

use App\Enums\Role;
use App\Filament\Concerns\StaffCannotDelete;
use App\Filament\Support\CopyContactsAction;
use App\Models\CustomerGroup;
use App\Models\User;
use App\Services\AccountDeletionService;
use App\Services\AdvanceService;
use App\Services\PointService;
use App\Services\WalletService;
use App\Support\Activity;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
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
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema as DbSchema;
use Illuminate\Validation\ValidationException;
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
                Select::make('referred_by')->label('রেফার করেছেন')->searchable()->nullable()
                    ->getSearchResultsUsing(fn (string $search) => User::where('role', 'customer')
                        ->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%"))
                        ->limit(20)->get()->mapWithKeys(fn (User $u) => [$u->id => "{$u->name} ({$u->phone})"]))
                    ->getOptionLabelUsing(fn ($value) => ($u = User::find($value)) ? "{$u->name} ({$u->phone})" : null)
                    ->helperText('এই কাস্টমারের ডেলিভারি সম্পন্ন অর্ডার থেকে রেফারকারীর ওয়ালেটে কমিশন যাবে।'),
                Toggle::make('is_active')->label('সক্রিয়')->default(true),
                TextEntry::make('due_summary')->label('বর্তমান বাকি')
                    ->state(fn (?User $record) => $record ? '৳'.number_format($record->outstandingDue(), 2).' (ব্যবহারযোগ্য ক্রেডিট ৳'.number_format($record->availableCredit(), 2).')' : '—')
                    ->visibleOn('edit'),
                TextEntry::make('advance_summary')->label('অগ্রিম ব্যালেন্স')
                    ->state(fn (?User $record) => $record ? '৳'.number_format((float) $record->advance_balance, 2) : '—')
                    ->helperText('ইনভয়েসের চেয়ে বেশি পেমেন্টের বাড়তি টাকা। ক্রেডিট লিমিটে যোগ হয় ও পরের অর্ডারে নিজে থেকে কাটা যায়।')
                    ->visibleOn('edit'),
                TextEntry::make('wallet_summary')->label('ওয়ালেট')
                    ->state(fn (?User $record) => $record ? '৳'.number_format((float) $record->wallet_balance, 2).' | রেফার করেছেন: '.$record->referrals()->count().' জন' : '—')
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
                // disabledClick: a tap copies and the text can be marked with the mouse, instead of opening the customer.
                TextColumn::make('phone')->label('মোবাইল')->searchable()->copyable()->copyMessage('কপি হয়েছে')->disabledClick(),
                TextColumn::make('email')->label('ইমেইল')->searchable()->copyable()->copyMessage('কপি হয়েছে')->disabledClick()->toggleable(),
                TextColumn::make('customerGroup.name')->label('গ্রুপ')->badge(),
                TextColumn::make('orders_sum_due_amount')->label('বাকি')->money('BDT')->sortable()
                    ->sum(['orders' => fn ($q) => $q->whereNotIn('status', ['cancelled', 'returned'])], 'due_amount')
                    ->color(fn ($state) => $state > 0 ? 'danger' : null),
                TextColumn::make('credit_limit')->label('ক্রেডিট লিমিট')->money('BDT')->toggleable(),
                TextColumn::make('advance_balance')->label('অগ্রিম')->money('BDT')->sortable()->toggleable()
                    ->color(fn ($state) => $state > 0 ? 'success' : null),
                TextColumn::make('points_balance')->label('পয়েন্ট')->sortable()->toggleable(),
                TextColumn::make('wallet_balance')->label('ওয়ালেট')->money('BDT')->sortable()->toggleable(),
                IconColumn::make('partner_since')->label('পার্টনার')->boolean()->getStateUsing(fn (User $r) => $r->isPartner())->toggleable(),
                TextColumn::make('referrer.name')->label('রেফারার')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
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
                TernaryFilter::make('partner_since')->label('পার্টনার')->nullable(),
                Filter::make('pending')->label('অপেক্ষমাণ (ভেরিফাই/অনুমোদন বাকি)')
                    ->query(fn (Builder $query) => $query->pendingCustomers()),
                Filter::make('has_due')->label('বাকি আছে')
                    ->query(fn (Builder $q) => $q->whereHas('orders', fn ($o) => $o->whereNotIn('status', ['cancelled', 'returned'])->where('due_amount', '>', 0))),
            ])
            ->recordActions([
                EditAction::make(),
                ActionGroup::make([
                    Action::make('togglePartner')
                        ->label(fn (User $r) => $r->isPartner() ? 'পার্টনার থেকে বাদ দিন' : 'পার্টনার করুন')
                        ->icon(Heroicon::OutlinedUserGroup)->color(fn (User $r) => $r->isPartner() ? 'danger' : 'success')
                        ->requiresConfirmation()
                        ->modalDescription('পার্টনাররা অর্ডার ও কোর্স রেফারেলে ৫ ধাপে (A থেকে E) কমিশন পায়; সাধারণ কাস্টমার শুধু ধাপ A।')
                        ->action(fn (User $r) => $r->forceFill(['partner_since' => $r->isPartner() ? null : now()])->save()),
                    Action::make('approve')->label('অনুমোদন দিন')->icon(Heroicon::OutlinedCheckBadge)->color('success')
                        ->visible(fn (User $r) => $r->approved_at === null)
                        ->action(fn (User $r) => $r->forceFill(['approved_at' => now()])->save()),
                    Action::make('adjustPoints')->label('পয়েন্ট যোগ/কমান')->icon(Heroicon::OutlinedStar)
                        ->visible(fn () => auth()->user()?->isAdmin())
                        ->modalDescription(fn (User $r) => "বর্তমান পয়েন্ট: {$r->points_balance}")
                        ->schema([
                            TextInput::make('points')->label('পয়েন্ট (কমাতে মাইনাস দিন, যেমন -২০)')
                                ->numeric()->integer()->required()->notIn([0]),
                            TextInput::make('note')->label('কারণ')->required()->maxLength(200),
                        ])
                        ->action(function (User $record, array $data, Action $action) {
                            try {
                                app(PointService::class)->adjust($record, (int) $data['points'], $data['note']);
                            } catch (ValidationException $e) {
                                Notification::make()->title('করা যায়নি')->body(collect($e->errors())->flatten()->implode("\n"))->danger()->send();
                                $action->halt();
                            }
                        })
                        ->successNotificationTitle('পয়েন্ট আপডেট হয়েছে'),
                    Action::make('adjustWallet')->label('ওয়ালেট সমন্বয়/পরিশোধ')->icon(Heroicon::OutlinedWallet)
                        ->visible(fn () => auth()->user()?->isAdmin())
                        ->modalDescription(fn (User $r) => 'বর্তমান ওয়ালেট: ৳'.number_format((float) $r->wallet_balance, 2).' — টাকা দিয়ে দিলে মাইনাস দিন (যেমন -৫০)।')
                        ->schema([
                            TextInput::make('amount')->label('পরিমাণ (৳)')->numeric()->required()->notIn([0]),
                            TextInput::make('note')->label('কারণ')->required()->maxLength(200),
                        ])
                        ->action(function (User $record, array $data, Action $action) {
                            try {
                                app(WalletService::class)->adjust($record, (float) $data['amount'], $data['note']);
                            } catch (ValidationException $e) {
                                Notification::make()->title('করা যায়নি')->body(collect($e->errors())->flatten()->implode("\n"))->danger()->send();
                                $action->halt();
                            }
                        })
                        ->successNotificationTitle('ওয়ালেট আপডেট হয়েছে'),
                    Action::make('adjustAdvance')->label('অগ্রিম ব্যালেন্স জমা/ফেরত')->icon(Heroicon::OutlinedBanknotes)
                        ->visible(fn () => auth()->user()?->isAdmin())
                        ->modalDescription(fn (User $r) => 'বর্তমান অগ্রিম: ৳'.number_format((float) $r->advance_balance, 2).' — কাস্টমার আগাম টাকা দিলে প্লাস, টাকা ফেরত দিলে মাইনাস দিন (যেমন -৫০০)।')
                        ->schema([
                            TextInput::make('amount')->label('পরিমাণ (৳)')->numeric()->required()->notIn([0]),
                            TextInput::make('note')->label('কারণ / মাধ্যম')->required()->maxLength(200),
                        ])
                        ->action(function (User $record, array $data, Action $action) {
                            try {
                                app(AdvanceService::class)->adjust($record, (float) $data['amount'], $data['note']);
                            } catch (ValidationException $e) {
                                Notification::make()->title('করা যায়নি')->body(collect($e->errors())->flatten()->implode("\n"))->danger()->send();
                                $action->halt();
                            }
                        })
                        ->successNotificationTitle('অগ্রিম ব্যালেন্স আপডেট হয়েছে'),
                    Action::make('verifyEmail')->label('ইমেইল ম্যানুয়ালি ভেরিফাই')->icon(Heroicon::OutlinedEnvelope)
                        ->visible(fn (User $r) => ! $r->hasVerifiedEmail())->requiresConfirmation()
                        ->action(fn (User $r) => $r->markEmailAsVerified()),
                    Action::make('resendVerification')->label('ভেরিফিকেশন ইমেইল পাঠান')->icon(Heroicon::OutlinedPaperAirplane)
                        ->visible(fn (User $r) => ! $r->hasVerifiedEmail())
                        ->action(fn (User $r) => $r->sendEmailVerificationNotification()),
                    static::deleteCustomerAction(),
                ]),
            ])
            ->toolbarActions([
                CopyContactsAction::make(fn (User $r) => ['name' => $r->name, 'phone' => $r->phone, 'email' => $r->email]),
            ]);
    }

    /** Anything that must not vanish with the account: orders, referrals, money, points, course fees. */
    public static function hasHistory(User $user): bool
    {
        if ($user->orders()->exists() || $user->referrals()->exists()
            || (float) $user->wallet_balance != 0.0 || (float) $user->advance_balance != 0.0 || (int) $user->points_balance !== 0) {
            return true;
        }
        foreach (['wallet_transactions', 'point_transactions', 'reward_claims', 'course_enrollments'] as $table) {
            if (DbSchema::hasTable($table) && DB::table($table)->where('user_id', $user->id)->exists()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Admin deletes a customer. No orders and no referrals: removed completely. Otherwise the
     * account is closed and personal data erased, while orders, wallet and referral chain stay.
     */
    public static function deleteCustomerAction(): Action
    {
        $keepsHistory = fn (User $r) => static::hasHistory($r);

        return Action::make('deleteCustomer')->label('ডিলিট')->icon(Heroicon::OutlinedTrash)->color('danger')
            ->visible(fn (User $r) => auth()->user()?->isAdmin() && $r->account_deleted_at === null)
            ->requiresConfirmation()
            ->modalHeading(fn (User $r) => "{$r->name} ডিলিট করবেন?")
            ->modalDescription(fn (User $r) => $keepsHistory($r)
                ? 'এই কাস্টমারের অর্ডার, রেফারেল, ওয়ালেট/পয়েন্ট বা কোর্সের হিসাব আছে, তাই হিসাব ঠিক রাখতে অর্ডারগুলো থাকবে। কিন্তু অ্যাকাউন্ট বন্ধ হবে আর নাম, ফোন, ইমেইল, ঠিকানা মুছে যাবে। এটা আর ফেরানো যাবে না।'
                : 'কাস্টমার পুরোপুরি মুছে যাবে। এটা আর ফেরানো যাবে না।')
            ->modalSubmitActionLabel('হ্যাঁ, ডিলিট করুন')
            ->action(function (User $record) use ($keepsHistory) {
                abort_unless(auth()->user()?->isAdmin() && $record->isCustomer(), 403);
                $name = $record->name;
                $hard = ! $keepsHistory($record);
                if ($hard) {
                    try {
                        DB::transaction(fn () => $record->delete());
                        Activity::log('customer.deleted', "অ্যাডমিন কাস্টমার {$name} (#{$record->id}) পুরোপুরি মুছে দিয়েছেন");
                    } catch (QueryException) {
                        $hard = false; // linked records (points, claims, courses…): keep them, erase the person
                    }
                }
                if (! $hard) {
                    app(AccountDeletionService::class)->delete($record->fresh(), byAdmin: true);
                }
                Notification::make()->title("{$name} ডিলিট হয়েছে")->success()->send();
            });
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
