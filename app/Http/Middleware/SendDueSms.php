<?php

namespace App\Http\Middleware;

use App\Models\SmsCampaign;
use App\Services\Sms\SmsCampaignSender;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The cPanel host may have no cron job, so due SMS campaigns also move forward after any page
 * view. The work starts once the page has been sent, so visitors don't wait for it.
 */
class SendDueSms
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        try {
            if (! SmsCampaign::anyDue()) {
                return;
            }
            // Without these the connection stays open until we finish, so keep it very short.
            $detached = function_exists('fastcgi_finish_request') || function_exists('litespeed_finish_request');
            ignore_user_abort(true);
            @set_time_limit(90);
            app(SmsCampaignSender::class)->run($detached ? 25 : 3);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
