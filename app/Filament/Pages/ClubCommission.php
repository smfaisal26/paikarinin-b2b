<?php

namespace App\Filament\Pages;

use App\Enums\Role;
use App\Filament\Concerns\AdminOnly;
use App\Models\ClubDistribution;
use App\Models\User;
use App\Services\ClubService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/** Club fund, who is a member (or how close), and the once-a-month payout. */
class ClubCommission extends Page implements HasTable
{
    use AdminOnly { canAccess as adminCanAccess; }
    use InteractsWithTable;

    protected string $view = 'filament.pages.club-commission';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTrophy;

    protected static string|UnitEnum|null $navigationGroup = 'কোর্স';

    protected static ?int $navigationSort = 8;

    protected static ?string $title = 'ক্লাব কমিশন';

    protected static ?string $slug = 'club-commission';

    public static function canAccess(): bool
    {
        return self::adminCanAccess() && Schema::hasTable('club_fund_entries');
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $club = app(ClubService::class);
        $balance = $club->balance();
        $members = $club->members()->count();

        return [
            'balance' => $balance, 'members' => $members, 'share' => $club->share($balance, $members),
            'percent' => $club->percent(), 'paid' => $club->paidThisMonth(),
            'history' => ClubDistribution::latest('month')->limit(24)->get(),
        ];
    }

    public function table(Table $table): Table
    {
        $club = app(ClubService::class);
        $target = $club->target();

        return $table
            ->heading('ক্লাব মেম্বার ও অগ্রগতি')
            ->query(fn () => User::query()->where('role', Role::Customer)->where('is_active', true)
                ->whereHas('referrals', fn (Builder $q) => ClubService::paidStudents($q))
                ->withCount(['referrals as paid_referrals' => fn (Builder $q) => ClubService::paidStudents($q)]))
            ->defaultSort('paid_referrals', 'desc')
            ->columns([
                TextColumn::make('name')->label('নাম')->searchable(),
                TextColumn::make('phone')->label('মোবাইল')->searchable()->copyable()->copyMessage('কপি হয়েছে'),
                TextColumn::make('paid_referrals')->label('সরাসরি রেফার')->sortable()->formatStateUsing(fn ($state) => "{$state} / {$target} জন"),
                TextColumn::make('club')->label('ক্লাব')->badge()
                    ->state(fn (User $r) => $r->paid_referrals >= $target ? 'ক্লাব মেম্বার' : 'বাকি '.($target - $r->paid_referrals).' জন')
                    ->color(fn (User $r) => $r->paid_referrals >= $target ? 'success' : 'gray'),
            ])
            ->filters([
                Filter::make('members')->label('শুধু ক্লাব মেম্বার')
                    ->query(fn (Builder $query) => $query->whereIn('id', $club->members()->select('users.id'))),
            ])
            ->emptyStateHeading('এখনো কারও রেফারে কেউ কোর্সে ভর্তি হয়নি');
    }

    protected function getHeaderActions(): array
    {
        $club = app(ClubService::class);

        return [
            Action::make('distribute')->label('এই মাসের কমিশন ভাগ করুন')->icon(Heroicon::OutlinedBanknotes)
                ->disabled(fn () => $club->paidThisMonth())
                ->requiresConfirmation()
                ->modalDescription(function () use ($club) {
                    $members = $club->members()->count();
                    $balance = $club->balance();

                    return 'ফান্ডে আছে ৳'.number_format($balance, 2).", ক্লাব মেম্বার {$members} জন। প্রত্যেকের ওয়ালেটে যাবে ৳"
                        .number_format($club->share($balance, $members), 2).'। এই মাসে আর ভাগ করা যাবে না।';
                })
                ->action(function (Action $action) use ($club) {
                    try {
                        $d = $club->distribute();
                    } catch (ValidationException $e) {
                        Notification::make()->title('ভাগ করা যায়নি')->body($e->getMessage())->danger()->send();
                        $action->halt();
                    }
                    Notification::make()->title('কমিশন ভাগ হয়েছে ✔')
                        ->body("{$d->members_count} জনের ওয়ালেটে ৳".number_format((float) $d->share, 2).' করে গেছে।')->success()->send();
                }),
        ];
    }
}
