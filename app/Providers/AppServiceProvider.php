<?php

namespace App\Providers;

use App\Models\User;
use App\Support\Activity;
use App\Support\Settings;
use App\Support\SkillSite;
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
        // One login for the shop and the academy subdomain. A new cookie name, so the old
        // shop-only cookie can't shadow the shared one (everyone signs in again once).
        if ($domain = SkillSite::cookieDomain()) {
            config(['session.domain' => $domain, 'session.cookie' => 'paikarinin_session_shared']);
        }

        // Track staff/admin logins for the activity log.
        Event::listen(Login::class, function (Login $event) {
            if ($event->user instanceof User && $event->user->isBackoffice()) {
                Activity::log('auth.login', 'লগইন করেছেন', $event->user);
            }
        });

        View::composer('*', function ($view) {
            $view->with('settings', collect(Settings::all())->except(Settings::SECRETS)->all());
            $view->with('onSkillSite', SkillSite::isCurrent());
        });
    }
}
