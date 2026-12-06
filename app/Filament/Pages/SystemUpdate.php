<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\AdminOnly;
use App\Support\Activity;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Artisan;
use UnitEnum;

/**
 * Shared hosting has no SSH: after new files are uploaded, the admin runs pending
 * database updates and refreshes caches from here.
 */
class SystemUpdate extends Page
{
    use AdminOnly;

    protected string $view = 'filament.pages.system-update';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowPathRoundedSquare;

    protected static string|UnitEnum|null $navigationGroup = 'সেটিংস';

    protected static ?int $navigationSort = 99;

    protected static ?string $title = 'সিস্টেম আপডেট';

    public static function pendingMigrations(): array
    {
        $migrator = app('migrator');
        if (! $migrator->repositoryExists()) {
            return ['(প্রথম সেটআপ)'];
        }
        $files = $migrator->getMigrationFiles($migrator->paths() ? [...$migrator->paths(), database_path('migrations')] : [database_path('migrations')]);
        $ran = $migrator->getRepository()->getRan();

        return array_values(array_diff(array_keys($files), $ran));
    }

    public static function getNavigationBadge(): ?string
    {
        $n = count(self::pendingMigrations());

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    protected function getViewData(): array
    {
        return ['pending' => self::pendingMigrations()];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('run')->label('আপডেট চালান')->icon(Heroicon::OutlinedPlay)
                ->requiresConfirmation()
                ->modalDescription('ডাটাবেস আপডেট হবে আর ক্যাশ নতুন করে তৈরি হবে। কোনো ডাটা মুছবে না।')
                ->action(function () {
                    try {
                        Artisan::call('migrate', ['--force' => true]);
                        $out = trim(Artisan::output());
                        Artisan::call('optimize:clear');
                        Artisan::call('optimize');
                        Activity::log('system.updated', 'সিস্টেম আপডেট চালানো হয়েছে', null, ['output' => mb_substr($out, 0, 2000)]);
                        Notification::make()->title('আপডেট সম্পন্ন ✔')->body(mb_substr($out, 0, 500) ?: 'নতুন কিছু ছিল না')->success()->send();
                    } catch (\Throwable $e) {
                        report($e);
                        Notification::make()->title('আপডেট ব্যর্থ')->body($e->getMessage())->danger()->persistent()->send();
                    }
                }),
        ];
    }
}
