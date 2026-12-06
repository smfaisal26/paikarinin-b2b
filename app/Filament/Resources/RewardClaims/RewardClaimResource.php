<?php

namespace App\Filament\Resources\RewardClaims;

use App\Enums\ClaimStatus;
use App\Filament\Concerns\AdminOnly;
use App\Models\RewardClaim;
use App\Services\PointService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;
use UnitEnum;

class RewardClaimResource extends Resource
{
    use AdminOnly;

    protected static ?string $model = RewardClaim::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxArrowDown;

    protected static string|UnitEnum|null $navigationGroup = 'পয়েন্ট';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'গিফট ক্লেইম';

    protected static ?string $pluralModelLabel = 'গিফট ক্লেইম';

    public static function getNavigationBadge(): ?string
    {
        // Safe before the database update has run (table may not exist yet).
        if (! \Illuminate\Support\Facades\Schema::hasTable('reward_claims')) {
            return null;
        }
        $n = RewardClaim::where('status', ClaimStatus::Pending)->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('তারিখ')->dateTime('d M Y, h:i A')->sortable(),
                TextColumn::make('user.name')->label('কাস্টমার')->searchable()
                    ->description(fn (RewardClaim $r) => $r->user?->phone),
                TextColumn::make('reward_title')->label('গিফট')->searchable()->description(fn (RewardClaim $r) => $r->customer_note),
                TextColumn::make('points')->label('পয়েন্ট'),
                TextColumn::make('user.points_balance')->label('কাস্টমারের ব্যালেন্স'),
                TextColumn::make('status')->label('স্ট্যাটাস')->badge()
                    ->formatStateUsing(fn (ClaimStatus $state) => $state->label())->color(fn (ClaimStatus $state) => $state->color()),
                TextColumn::make('processor.name')->label('প্রসেস করেছেন')->toggleable()->description(fn (RewardClaim $r) => $r->admin_note),
            ])
            ->filters([
                SelectFilter::make('status')->label('স্ট্যাটাস')->options(ClaimStatus::options())->default(ClaimStatus::Pending->value),
            ])
            ->recordActions([
                self::decide('approve', 'অনুমোদন', 'success', Heroicon::OutlinedCheck),
                self::decide('reject', 'বাতিল', 'danger', Heroicon::OutlinedXMark),
            ]);
    }

    private static function decide(string $name, string $label, string $color, Heroicon $icon): Action
    {
        return Action::make($name)->label($label)->color($color)->icon($icon)
            ->visible(fn (RewardClaim $r) => $r->status === ClaimStatus::Pending)
            ->modalHeading(fn (RewardClaim $r) => "{$label}: {$r->reward_title} ({$r->points} পয়েন্ট)")
            ->modalDescription($name === 'approve' ? 'অনুমোদন দিলে কাস্টমারের পয়েন্ট থেকে কেটে নেওয়া হবে।' : 'বাতিল করলে পয়েন্ট কাটা হবে না।')
            ->schema([Textarea::make('note')->label('নোট (কাস্টমার দেখবে, ঐচ্ছিক)')->rows(2)->maxLength(500)])
            ->action(function (RewardClaim $record, array $data, Action $action) use ($name) {
                try {
                    app(PointService::class)->{$name}($record, $data['note'] ?? null);
                } catch (ValidationException $e) {
                    Notification::make()->title('করা যায়নি')->body(collect($e->errors())->flatten()->implode("\n"))->danger()->send();
                    $action->halt();
                }
            })
            ->successNotificationTitle($name === 'approve' ? 'অনুমোদন হয়েছে, পয়েন্ট কাটা হয়েছে' : 'ক্লেইম বাতিল হয়েছে');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListRewardClaims::route('/')];
    }
}
