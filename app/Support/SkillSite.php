<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * The "Digital Skill" academy (courses, learning, partner) lives on its own subdomain,
 * e.g. digitalskill.paikarinin.com, served by this same app, database and login.
 */
class SkillSite
{
    /** Paths the academy serves itself; everything else on the subdomain goes to the shop. */
    public const PATHS = ['/', 'skill', 'skill/*', 'my-courses', 'my-courses/*', 'partner', 'certificate/*', 'seminar', 'seminar/*', 'live', 'start', 'start/*',
        'login', 'logout', 'register', 'forgot-password', 'reset-password', 'reset-password/*',
        'email/*', 'account', 'account/*', 'privacy', 'up'];

    /** Course pages that moved off the shop; old links there are sent to the academy. */
    public const MOVED = ['skill', 'skill/*', 'my-courses', 'my-courses/*', 'partner', 'certificate/*', 'courses', 'courses/*',
        'seminar', 'seminar/*', 'live', 'start', 'start/*'];

    public static function mainHost(): string
    {
        return (string) parse_url((string) config('app.url'), PHP_URL_HOST);
    }

    public static function host(): string
    {
        return (string) (config('app.skill_host') ?: 'digitalskill.'.static::mainHost());
    }

    public static function isCurrent(?Request $request = null): bool
    {
        $request ??= request();

        return $request !== null && strcasecmp($request->getHost(), static::host()) === 0;
    }

    public static function url(string $path = '/'): string
    {
        $scheme = parse_url((string) config('app.url'), PHP_URL_SCHEME) ?: 'https';

        return $scheme.'://'.static::host().'/'.ltrim($path, '/');
    }

    public static function shopUrl(string $path = '/'): string
    {
        return rtrim((string) config('app.url'), '/').'/'.ltrim($path, '/');
    }

    /** Cookie domain shared by the shop and the academy, so one login works on both. */
    public static function cookieDomain(): ?string
    {
        $main = static::mainHost();

        // Only for a real domain (not localhost or an IP) that the academy host belongs to.
        if (! str_contains($main, '.') || filter_var($main, FILTER_VALIDATE_IP)
            || ! str_ends_with(strtolower(static::host()), '.'.strtolower($main))) {
            return null;
        }

        return '.'.$main;
    }
}
