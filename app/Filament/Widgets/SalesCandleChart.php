<?php

namespace App\Filament\Widgets;

use App\Services\ReportService;
use Carbon\Carbon;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Schema;

/** Sales candles drawn as SVG on the server (Chart.js has no candlestick type built in). */
class SalesCandleChart extends Widget
{
    protected static ?int $sort = 3;

    protected string $view = 'filament.widgets.sales-candle';

    protected int|string|array $columnSpan = 'full';

    public string $period = 'week';

    public static function canView(): bool
    {
        return (bool) auth()->user()?->hasPermission('reports.view') && Schema::hasTable('expenses');
    }

    public function setPeriod(string $period): void
    {
        $this->period = in_array($period, ['week', 'month'], true) ? $period : 'week';
    }

    protected function getViewData(): array
    {
        $candles = app(ReportService::class)->candles($this->period, 12);
        $months = ['জানু', 'ফেব্রু', 'মার্চ', 'এপ্রি', 'মে', 'জুন', 'জুলা', 'আগ', 'সেপ্টে', 'অক্টো', 'নভে', 'ডিসে'];
        $label = function (string $key) use ($months) {
            $d = Carbon::parse(strlen($key) === 7 ? $key.'-01' : $key);

            return strlen($key) === 7 ? $months[$d->month - 1].' '.$d->format('y') : $d->format('d').' '.$months[$d->month - 1];
        };

        $w = 800;
        $h = 260;
        $pad = ['l' => 56, 'r' => 12, 't' => 14, 'b' => 30];
        $max = max(1.0, (float) $candles->max('high'));
        $max = $this->niceMax($max);
        $y = fn (float $v) => round($pad['t'] + ($h - $pad['t'] - $pad['b']) * (1 - $v / $max), 1);
        $slot = ($w - $pad['l'] - $pad['r']) / max(1, $candles->count());

        $bars = $candles->values()->map(function (array $c, int $i) use ($y, $slot, $pad, $label) {
            $cx = round($pad['l'] + $slot * $i + $slot / 2, 1);
            $up = $c['close'] >= $c['open'];
            $top = $y(max($c['open'], $c['close']));
            $bottom = $y(min($c['open'], $c['close']));

            return $c + [
                'x' => $cx, 'bw' => round(min(28, $slot * 0.55), 1), 'up' => $up,
                'yHigh' => $y($c['high']), 'yLow' => $y($c['low']), 'yTop' => $top, 'bh' => max(2, round($bottom - $top, 1)),
                'label' => $label($c['key']),
            ];
        });

        $ticks = collect(range(0, 4))->map(fn ($i) => ['v' => $max * $i / 4, 'y' => $y($max * $i / 4)]);

        return compact('bars', 'ticks', 'w', 'h', 'pad') + ['total' => (float) $candles->sum('total')];
    }

    private function niceMax(float $v): float
    {
        $mag = 10 ** floor(log10($v));
        foreach ([1, 2, 2.5, 5, 10] as $m) {
            if ($v <= $m * $mag) {
                return $m * $mag;
            }
        }

        return 10 * $mag;
    }
}
