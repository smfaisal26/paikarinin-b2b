<?php

namespace App\Filament\Widgets;

use App\Filament\Concerns\ChartPeriods;
use App\Services\ReportService;
use Filament\Widgets\ChartWidget;

class TopCustomersChart extends ChartWidget
{
    use ChartPeriods;

    protected static ?int $sort = 5;

    protected ?string $heading = 'কোন কাস্টমার বেশি কেনে';

    protected ?string $description = 'কেনাকাটার টাকা অনুযায়ী সেরা ১০ জন';

    protected ?string $maxHeight = '320px';

    public ?string $filter = '30';

    protected function getData(): array
    {
        [$from, $to] = $this->period();
        $rows = app(ReportService::class)->customers($from, $to, 10);

        return [
            'datasets' => [
                ['label' => 'কেনাকাটা (৳)', 'data' => $rows->pluck('sales')->all(), 'backgroundColor' => '#b02a2a', 'borderRadius' => 4],
                ['label' => 'বাকি (৳)', 'data' => $rows->pluck('due')->all(), 'backgroundColor' => '#f59e0b', 'borderRadius' => 4],
            ],
            'labels' => $rows->map(fn ($r) => mb_strimwidth((string) $r['name'], 0, 24, '…').' ('.$r['orders'].' অর্ডার)')->all(),
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getOptions(): array
    {
        return ['indexAxis' => 'y'];
    }
}
