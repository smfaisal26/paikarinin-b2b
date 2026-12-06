<?php

namespace App\Providers;

use App\Models\User;
use App\Support\Activity;
use App\Support\Settings;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Track staff/admin logins for the activity log.
        Event::listen(Login::class, function (Login $event) {
            if ($event->user instanceof User && $event->user->isBackoffice()) {
                Activity::log('auth.login', 'লগইন করেছেন', $event->user);
            }
        });

        View::composer('*', function ($view) {
            $view->with('settings', collect(Settings::all())->except(Settings::SECRETS)->all());
        });
    }
}
