<?php

namespace App\Http\Middleware;

use App\Support\SkillSite;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Keeps the academy pages on the academy subdomain and the shop pages on the shop. */
class SkillSiteRouting
{
    public function handle(Request $request, Closure $next): Response
    {
        $uri = $request->getRequestUri();
        $mainHost = SkillSite::mainHost();

        if (SkillSite::isCurrent($request)) {
            if (! $request->is(...SkillSite::PATHS)) {
                return redirect()->away(SkillSite::shopUrl($uri), 302);
            }
        } elseif (strcasecmp($request->getHost(), $mainHost) === 0 && $request->isMethod('GET') && $request->is(...SkillSite::MOVED)) {
            $path = preg_replace('#^/courses(?=/|\?|$)#', '/skill', $uri);

            return redirect()->away(SkillSite::url($path), 301);
        }

        return $next($request);
    }
}
