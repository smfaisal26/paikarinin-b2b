<?php

namespace App\Filament\Widgets;

use App\Enums\Role;
use App\Models\Product;
use App\Models\User;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class CustomerCatalogOverview extends StatsOverviewWidget
{
    protected static ?int $sort = 2;

    protected function getColumns(): int
    {
        return 3;
    }

    protected function getStats(): array
    {
        $customers = route('filament.admin.resources.customers.index');
        $pending = User::pendingCustomers()->count();

        return [
            Stat::make('মোট কাস্টমার', User::where('role', Role::Customer)->count())
                ->icon('heroicon-o-users')->url($customers),
            Stat::make('পেন্ডিং কাস্টমার', $pending)
                ->description('ইমেইল ভেরিফাই বা অনুমোদন বাকি')
                ->icon('heroicon-o-clock')->color($pending ? 'warning' : 'success')
                ->url($customers.'?'.http_build_query(['filters' => ['pending' => ['isActive' => true]]])),
            Stat::make('মোট পণ্য', Product::count())
                ->description(Product::active()->count().' টি ওয়েবসাইটে চালু')
                ->icon('heroicon-o-cube')->url(route('filament.admin.resources.products.index')),
        ];
    }
}
