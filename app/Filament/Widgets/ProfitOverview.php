<?php

namespace App\Filament\Widgets;

use App\Services\ReportService;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Schema;

/** Profit after purchase cost and expenses: today and this month. */
class ProfitOverview extends StatsOverviewWidget
{
    protected static ?int $sort = 2;

    protected ?string $heading = 'লাভ-ক্ষতি (শুধু ডেলিভারি হওয়া অর্ডার)';

    public static function canView(): bool
    {
        // Safe before the database update has run.
        return (bool) auth()->user()?->hasPermission('reports.view') && Schema::hasTable('expenses');
    }

    protected function getStats(): array
    {
        $reports = app(ReportService::class);
        $today = $reports->summary(today(), today());
        $month = $reports->summary(today()->startOfMonth(), today());
        $tk = fn (float $v) => ($v < 0 ? '-' : '').'৳'.number_format(abs($v), 0);
        $link = route('filament.admin.pages.business-report');

        $stats = [
            Stat::make('আজকের লাভ', $tk($today['net_profit']))
                ->description('বিক্রি '.$tk($today['net_sales']).' − ক্রয় '.$tk($today['cost']).' − খরচ '.$tk($today['expenses']))
                ->color($today['net_profit'] >= 0 ? 'success' : 'danger'),
            Stat::make('এই মাসে ডেলিভারি হওয়া বিক্রি', $tk($month['net_sales']))->description($month['orders'].' অর্ডার, '.$month['qty'].' পিস'),
            Stat::make('এই মাসের ক্রয়মূল্য', $tk($month['cost']))->description('বিক্রি হওয়া পণ্যের কেনা দাম'),
            Stat::make('এই মাসের এক্সপেন্স', $tk($month['expenses']))->color('warning')
                ->url(route('filament.admin.resources.expenses.index')),
            Stat::make('এই মাসের নিট লাভ', $tk($month['net_profit']))
                ->description('মার্জিন '.$month['margin'].'% · বিস্তারিত রিপোর্ট')
                ->color($month['net_profit'] >= 0 ? 'success' : 'danger')->url($link),
        ];

        $waiting = $reports->pendingDelivery();
        $stats[] = Stat::make('ডেলিভারির অপেক্ষায়', $tk($waiting['sales']))->color('gray')
            ->description($waiting['orders'].' অর্ডার · ডেলিভারি হলে লাভে যোগ হবে');

        if ($month['missing_cost'] > 0) {
            $stats[] = Stat::make('ক্রয়মূল্য দেওয়া নেই', $month['missing_cost'].' লাইন')
                ->description('এই মাসে বিক্রি হওয়া কিছু পণ্যে পারচেজ প্রাইস নেই, তাই লাভ বেশি দেখাচ্ছে')
                ->color('danger')->url(route('filament.admin.resources.products.index'));
        }

        return $stats;
    }
}
