<?php

namespace App\Filament\Widgets;

use App\Enums\Role;
use App\Models\Product;
use App\Models\User;
use App\Models\Vendor;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Schema;

class CustomerCatalogOverview extends StatsOverviewWidget
{
    protected static ?int $sort = 2;

    protected function getColumns(): int
    {
        return 4;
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
            ...(Schema::hasTable('vendors') ? [
                Stat::make('মোট ভেন্ডর', Vendor::count())
                    ->description(Vendor::where('status', 'active')->count().' জন সক্রিয় · আজ নতুন '.Vendor::whereDate('created_at', today())->count())
                    ->icon('heroicon-o-building-storefront')->url(route('filament.admin.resources.vendors.index')),
            ] : []),
        ];
    }
}
