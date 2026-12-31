<?php

use App\Services\Sms\SmsCampaignSender;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// cPanel cron: * * * * * php /home/paikarin/paikarinin/artisan schedule:run
// (optional: without cron, due SMS go out after page views, see App\Http\Middleware\SendDueSms)
Schedule::call(fn () => app(SmsCampaignSender::class)->run())->name('sms-campaigns')->everyMinute();
