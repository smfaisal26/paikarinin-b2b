<?php

namespace App\Filament\Widgets;

use App\Enums\EnrollmentStatus;
use App\Enums\OrderStatus;
use App\Models\CourseEnrollment;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Support\Settings;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Schema;

class BusinessOverview extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        $today = Order::open()->whereDate('created_at', today());
        $lowStock = Product::active()->where('track_stock', true)->where('stock_qty', '<=', (int) Settings::get('low_stock_threshold', 10))->count();

        $stats = [
            Stat::make('আজকের অর্ডার', (clone $today)->count())
                ->description('৳'.number_format((float) (clone $today)->sum('total'), 0).' বিক্রি'),
            Stat::make('অপেক্ষমাণ অর্ডার', Order::where('status', OrderStatus::Pending)->count())
                ->color('warning')->url(route('filament.admin.resources.orders.index', ['filters[status][value]' => 'pending'])),
            Stat::make('মোট বাকি (কাস্টমারদের কাছে)', '৳'.number_format((float) Order::open()->sum('due_amount'), 0))->color('danger'),
            Stat::make('কম স্টকের পণ্য', $lowStock)->color($lowStock ? 'danger' : 'success'),
        ];

        // Safe before the database update has run.
        if (Schema::hasTable('course_enrollments')) {
            $pending = CourseEnrollment::where('status', EnrollmentStatus::Pending)->count();
            $stats[] = Stat::make('মোট পার্টনার', User::whereNotNull('partner_since')->count())->color('success');
            $stats[] = Stat::make('কোর্স ভর্তি অপেক্ষমাণ', $pending)->color($pending ? 'warning' : 'success')
                ->description('চালু শিক্ষার্থী: '.CourseEnrollment::active()->count());
        }

        return $stats;
    }
}
