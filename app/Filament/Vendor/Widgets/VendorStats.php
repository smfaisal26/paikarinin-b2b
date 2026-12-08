<?php

namespace App\Filament\Vendor\Widgets;

use App\Models\Product;
use App\Models\VendorOrder;
use App\Models\VendorTransaction;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class VendorStats extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        $user = auth()->user();
        $vendor = $user->vendor;
        $vid = (int) $user->vendor_id;
        $month = VendorTransaction::where('vendor_id', $vid)->whereIn('type', ['sale', 'return'])
            ->where('created_at', '>=', now()->startOfMonth());
        $newOrders = VendorOrder::where('vendor_id', $vid)->where('status', 'new')
            ->whereHas('order', fn ($q) => $q->whereNotIn('status', ['cancelled', 'returned']))->count();
        $pending = Product::where('vendor_id', $vid)->where('approval_status', 'pending')->count();

        return [
            Stat::make('নতুন অর্ডার', $newOrders)->color($newOrders ? 'warning' : 'success')
                ->url(route('filament.vendor.resources.orders.index')),
            Stat::make('এই মাসের বিক্রি (কমিশন বাদে)', '৳'.number_format((float) (clone $month)->sum('amount'), 0))
                ->description('মোট বিক্রি ৳'.number_format((float) (clone $month)->sum('gross'), 0).' · ডিফল্ট কমিশন '.$vendor?->commissionPercent().'%'),
            Stat::make('আপনার পাওনা', '৳'.number_format((float) $vendor?->balance, 0))->color('success')
                ->url(route('filament.vendor.resources.account.index')),
            Stat::make('অনুমোদনের অপেক্ষায় পণ্য', $pending)->color($pending ? 'warning' : 'gray')
                ->url(route('filament.vendor.resources.products.index')),
        ];
    }
}
