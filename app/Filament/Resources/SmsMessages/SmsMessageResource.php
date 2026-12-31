<?php

namespace App\Filament\Resources\SmsMessages;

use App\Filament\Concerns\ManagesSms;
use App\Models\SmsCampaign;
use App\Models\SmsMessage;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Who got which SMS. Opened from the SMS list, so it has no menu item of its own. */
class SmsMessageResource extends Resource
{
    use ManagesSms;

    protected static ?string $model = SmsMessage::class;

    protected static ?string $slug = 'sms-report';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $modelLabel = 'SMS রিপোর্ট';

    protected static ?string $pluralModelLabel = 'SMS রিপোর্ট';

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['user', 'campaign']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('user.name')->label('কাস্টমার')->searchable()->placeholder('—'),
                TextColumn::make('phone')->label('মোবাইল')->searchable()->copyable(),
                TextColumn::make('status')->label('অবস্থা')->badge()
                    ->formatStateUsing(fn (string $state) => SmsMessage::STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => ['sent' => 'success', 'failed' => 'danger', 'unknown' => 'warning'][$state] ?? 'gray'),
                TextColumn::make('error')->label('কারণ')->wrap()->placeholder('—'),
                TextColumn::make('processed_at')->label('সময়')->dateTime('d M Y, h:i A')->placeholder('—'),
                TextColumn::make('campaign.message')->label('মেসেজ')->limit(40),
            ])
            ->filters([
                SelectFilter::make('sms_campaign_id')->label('কোন SMS')->options(fn () => SmsCampaign::latest('id')->limit(100)->get()
                    ->mapWithKeys(fn (SmsCampaign $c) => [$c->id => $c->scheduled_at->format('d M, h:i A').': '.mb_substr($c->message, 0, 30)])),
                SelectFilter::make('status')->label('অবস্থা')->options(SmsMessage::STATUSES),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListSmsMessages::route('/')];
    }
}
