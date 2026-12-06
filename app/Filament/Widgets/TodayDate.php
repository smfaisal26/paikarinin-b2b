<?php

namespace App\Filament\Widgets;

use Filament\Widgets\Widget;

/** Dashboard header: today's date and weekday in Bangla (Asia/Dhaka). */
class TodayDate extends Widget
{
    protected static ?int $sort = 0;

    protected string $view = 'filament.widgets.today-date';

    protected int|string|array $columnSpan = 'full';

    protected function getViewData(): array
    {
        $now = now(config('app.timezone'))->locale('bn');
        $bn = fn (string $s) => strtr($s, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']);

        return [
            'day' => $now->translatedFormat('l'),
            'date' => $bn($now->translatedFormat('j F Y')),
        ];
    }
}
