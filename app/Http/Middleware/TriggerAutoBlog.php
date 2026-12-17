<?php

namespace App\Http\Middleware;

use App\Services\Blog\AutoBlogPublisher;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The cPanel host may have no cron job, so the daily auto blog post also starts after an
 * ordinary page visit once it's due. It runs after the page was sent, so nobody waits for it.
 */
class TriggerAutoBlog
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->isMethod('GET') && ! $request->hasHeader('X-Livewire') && ! app()->runningUnitTests()) {
            $publisher = app(AutoBlogPublisher::class);
            if ($publisher->isDue()) {
                app()->terminating(fn () => $publisher->runIfDueInBackground());
            }
        }

        return $response;
    }
}
