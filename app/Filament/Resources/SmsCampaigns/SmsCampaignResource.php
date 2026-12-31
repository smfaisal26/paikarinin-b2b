<?php

namespace App\Filament\Resources\SmsCampaigns;

use App\Filament\Concerns\ManagesSms;
use App\Filament\Resources\SmsMessages\SmsMessageResource;
use App\Models\CustomerGroup;
use App\Models\SmsCampaign;
use App\Models\User;
use App\Support\Activity;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Write an SMS, choose who gets it and when. */
class SmsCampaignResource extends Resource
{
    use ManagesSms;

    protected static ?string $model = SmsCampaign::class;

    protected static ?string $slug = 'sms';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static string|UnitEnum|null $navigationGroup = 'কাস্টমার';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'SMS পাঠান';

    protected static ?string $modelLabel = 'SMS';

    protected static ?string $pluralModelLabel = 'SMS পাঠান';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Radio::make('audience')->label('কাদের পাঠাবেন')->options(SmsCampaign::AUDIENCES)->default('all')->required()->live()->columns(2),
            Select::make('customer_group_id')->label('গ্রুপ')->options(fn () => CustomerGroup::orderBy('name')->pluck('name', 'id'))
                ->required()->live()->visible(fn (Get $get) => $get('audience') === 'group'),
            Select::make('customer_ids')->label('কাস্টমার')->multiple()->searchable()->required()->live()
                ->visible(fn (Get $get) => $get('audience') === 'selected')
                ->getSearchResultsUsing(fn (string $search) => User::where('role', 'customer')->where('is_active', true)
                    ->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%"))
                    ->limit(20)->get()->mapWithKeys(fn (User $u) => [$u->id => "{$u->name} ({$u->phone})"]))
                ->getOptionLabelsUsing(fn (array $values) => User::whereKey($values)->get()->mapWithKeys(fn (User $u) => [$u->id => "{$u->name} ({$u->phone})"])->all()),
            Textarea::make('message')->label('মেসেজ')->required()->rows(4)->maxLength(1000)->live(debounce: 600)
                ->helperText('{name} লিখলে কাস্টমারের নাম, {due} লিখলে তার বাকি টাকা বসবে।'),
            DateTimePicker::make('scheduled_at')->label('কখন যাবে')->seconds(false)
                ->helperText('খালি রাখলে এখনই যাওয়া শুরু হবে। সময় দিলে সেই সময়ে নিজে থেকে যাবে।'),
            TextEntry::make('estimate')->label('খরচের হিসাব (আনুমানিক)')->state(fn (Get $get) => self::estimate($get)),
        ]);
    }

    private static function estimate(Get $get): string
    {
        $campaign = new SmsCampaign([
            'audience' => $get('audience'),
            'customer_group_id' => $get('customer_group_id'),
            'customer_ids' => $get('customer_ids'),
        ]);
        $people = $campaign->recipientCount();
        $parts = filled($get('message')) ? SmsCampaign::parts((string) $get('message')) : 1;

        return "{$people} জন × {$parts} SMS = মোট ".($people * $parts).' টি SMS কাটবে';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('customerGroup')->withCount([
                'messages',
                'messages as sent_count' => fn (Builder $q) => $q->where('status', 'sent'),
                'messages as failed_count' => fn (Builder $q) => $q->whereIn('status', ['failed', 'unknown']),
            ]))
            // While SMS are going out the list refreshes itself, which also keeps the sending moving.
            ->poll(fn () => SmsCampaign::due()->exists() ? '5s' : '60s')
            ->columns([
                TextColumn::make('scheduled_at')->label('সময়')->dateTime('d M Y, h:i A')->sortable(),
                TextColumn::make('message')->label('মেসেজ')->searchable()->limit(80)->wrap(),
                TextColumn::make('audience')->label('কাদের')
                    ->formatStateUsing(fn (string $state, SmsCampaign $record) => $state === 'group'
                        ? 'গ্রুপ: '.($record->customerGroup?->name ?? 'মুছে ফেলা') : (SmsCampaign::AUDIENCES[$state] ?? $state)),
                TextColumn::make('status')->label('অবস্থা')->badge()
                    ->formatStateUsing(fn (string $state) => SmsCampaign::STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => ['scheduled' => 'info', 'sending' => 'warning', 'paused' => 'danger', 'done' => 'success'][$state] ?? 'gray')
                    ->description(fn (SmsCampaign $record) => $record->status === 'paused' ? $record->error : null),
                TextColumn::make('sent_count')->label('গেছে')
                    ->formatStateUsing(fn ($state, SmsCampaign $record) => $record->messages_count ? "{$state} / {$record->messages_count}" : '—'),
                TextColumn::make('failed_count')->label('যায়নি')->color(fn ($state) => $state > 0 ? 'danger' : null),
            ])
            ->filters([SelectFilter::make('status')->label('অবস্থা')->options(SmsCampaign::STATUSES)])
            ->recordActions([
                EditAction::make()->visible(fn (SmsCampaign $record) => $record->status === 'scheduled')
                    ->mutateDataUsing(fn (array $data) => self::normalize($data))
                    ->before(function (SmsCampaign $record, EditAction $action) {
                        if ($record->fresh()?->status !== 'scheduled') {
                            Notification::make()->title('SMS পাঠানো শুরু হয়ে গেছে, আর বদলানো যাবে না')->danger()->send();
                            $action->cancel();
                        }
                    }),
                Action::make('stop')->label('থামান')->icon(Heroicon::OutlinedStop)->color('danger')
                    ->visible(fn (SmsCampaign $record) => in_array($record->status, ['scheduled', 'sending', 'paused'], true))
                    ->requiresConfirmation()->modalDescription('বাকি SMS আর যাবে না। যেগুলো চলে গেছে সেগুলো ফেরানো যাবে না।')
                    ->action(function (SmsCampaign $record) {
                        $record->update(['status' => 'cancelled']);
                        Activity::log('sms.cancelled', "SMS #{$record->id} থামানো হয়েছে", $record);
                    }),
                ActionGroup::make([
                    Action::make('report')->label('কার কাছে গেছে')->icon(Heroicon::OutlinedClipboardDocumentCheck)
                        ->url(fn (SmsCampaign $record) => SmsMessageResource::getUrl('index', ['filters' => ['sms_campaign_id' => ['value' => $record->id]]])),
                    Action::make('resume')->label('আবার চালু')->icon(Heroicon::OutlinedPlay)->color('success')
                        ->visible(fn (SmsCampaign $record) => $record->status === 'paused')
                        ->requiresConfirmation()->modalDescription('যে সমস্যায় থেমেছিল (ব্যালেন্স, API Key) সেটা ঠিক করে চালু করুন। যাদের কাছে যায়নি তাদের কাছেও আবার যাবে।')
                        ->action(fn (SmsCampaign $record) => self::retry($record)),
                    Action::make('retry')->label('যাদের যায়নি তাদের আবার')->icon(Heroicon::OutlinedArrowPath)
                        ->visible(fn (SmsCampaign $record) => $record->status === 'done' && $record->messages()->where('status', 'failed')->exists())
                        ->requiresConfirmation()
                        ->action(fn (SmsCampaign $record) => self::retry($record)),
                    Action::make('again')->label('অন্য সময়ে আবার পাঠান')->icon(Heroicon::OutlinedDocumentDuplicate)
                        ->modalDescription('একই মেসেজ একই কাস্টমারদের কাছে আরেকবার যাবে।')
                        ->schema([DateTimePicker::make('scheduled_at')->label('কখন যাবে')->seconds(false)->required()])
                        ->action(function (SmsCampaign $record, array $data) {
                            $copy = SmsCampaign::create($record->only(['message', 'audience', 'customer_group_id', 'customer_ids'])
                                + ['scheduled_at' => $data['scheduled_at'], 'created_by' => auth()->id()]);
                            self::logCreated($copy);
                            Notification::make()->title('শিডিউল হয়েছে')->success()->send();
                        }),
                ]),
            ])
            ->emptyStateHeading('এখনো কোনো SMS পাঠানো হয়নি');
    }

    /** Empty time means now, and fields of another audience are dropped. */
    public static function normalize(array $data): array
    {
        $data['scheduled_at'] = $data['scheduled_at'] ?? now();
        $data['customer_group_id'] = $data['audience'] === 'group' ? $data['customer_group_id'] : null;
        $data['customer_ids'] = $data['audience'] === 'selected' ? array_map('intval', $data['customer_ids']) : null;

        return $data;
    }

    public static function logCreated(SmsCampaign $campaign): void
    {
        Activity::log('sms.created', "SMS #{$campaign->id} তৈরি: ".SmsCampaign::AUDIENCES[$campaign->audience], $campaign, ['message' => $campaign->message]);
    }

    private static function retry(SmsCampaign $campaign): void
    {
        $campaign->messages()->where('status', 'failed')->update(['status' => 'pending', 'error' => null]);
        // Paused before the list was made (no API set): start from the beginning.
        $campaign->update(['status' => $campaign->messages()->exists() ? 'sending' : 'scheduled', 'error' => null]);
        Activity::log('sms.resumed', "SMS #{$campaign->id} আবার চালু", $campaign);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageSmsCampaigns::route('/')];
    }
}
