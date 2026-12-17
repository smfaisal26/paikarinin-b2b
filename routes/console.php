<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// cPanel cron: * * * * * php /home/paikarin/paikarinin/artisan schedule:run
// (optional: without cron the daily post starts after a site visit once it's due)
Schedule::command('blog:auto-post')->everyFifteenMinutes();
