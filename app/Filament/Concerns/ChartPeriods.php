<?php

namespace App\Filament\Concerns;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Schema;

/** Shared period filter and access rule for the dashboard report charts. */
trait ChartPeriods
{
    public static function canView(): bool
    {
        return (bool) auth()->user()?->hasPermission('reports.view') && Schema::hasTable('expenses');
    }

    protected function getFilters(): ?array
    {
        return ['7' => 'গত ৭ দিন', '30' => 'গত ৩০ দিন', '90' => 'গত ৩ মাস', '365' => 'গত ১ বছর', 'month' => 'এই মাস'];
    }

    /** @return array{0: CarbonInterface, 1: CarbonInterface} */
    protected function period(): array
    {
        return $this->filter === 'month'
            ? [today()->startOfMonth(), today()]
            : [today()->subDays(max(1, (int) $this->filter) - 1), today()];
    }
}
