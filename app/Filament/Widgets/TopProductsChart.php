<?php

namespace App\Filament\Widgets;

use App\Filament\Concerns\ChartPeriods;
use App\Services\ReportService;
use Filament\Widgets\ChartWidget;

class TopProductsChart extends ChartWidget
{
    use ChartPeriods;

    protected static ?int $sort = 4;

    protected ?string $heading = 'কোন প্রোডাক্ট বেশি চলে';

    protected ?string $description = 'বিক্রির টাকা অনুযায়ী সেরা ১০টি পণ্য';

    protected ?string $maxHeight = '320px';

    public ?string $filter = '30';

    protected function getData(): array
    {
        [$from, $to] = $this->period();
        $rows = app(ReportService::class)->products($from, $to, 10);

        return [
            'datasets' => [
                ['label' => 'বিক্রি (৳)', 'data' => $rows->pluck('sales')->all(), 'backgroundColor' => '#800000', 'borderRadius' => 4],
                ['label' => 'লাভ (৳)', 'data' => $rows->pluck('profit')->all(), 'backgroundColor' => '#16a34a', 'borderRadius' => 4],
            ],
            'labels' => $rows->map(fn ($r) => mb_strimwidth((string) $r['name'], 0, 28, '…').' ('.$r['qty'].')')->all(),
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getOptions(): array
    {
        return ['indexAxis' => 'y', 'plugins' => ['legend' => ['display' => true]]];
    }
}
