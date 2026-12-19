<?php

declare(strict_types=1);

namespace App\Core\Support;

use App\Http\Middleware\RefuseSwitchedOffScreens;
use Illuminate\Http\Request;

/**
 * A dashboard link only to a screen that opens for this company and this person (owner, 20 Dec 2026).
 *
 * KPI tiles and "Details →" were written once per module and pointed at their screen whatever the company had switched
 * off, so Managio's dashboards sent people to a 404 (13 links on the demo: /purchase/orders, /accounts/loans …).
 * The answer is the door's own: [[RefuseSwitchedOffScreens::refuses()]] (company switch, branch switch, licence,
 * one-branch company), plus a `can:` key written on the route. A closed screen gives '' and the board draws no link.
 *
 * Links it cannot read (another host, '#…', mailto:, an address no route knows) are left as they are.
 */
final class OpenLink
{
    private const CACHE = 'open-link.cache';

    public static function of(?string $href): string
    {
        $href = (string) $href;

        if (trim($href) === '') {
            return '';
        }

        $request = request();
        $cache = (array) $request->attributes->get(self::CACHE, []);

        if (! array_key_exists($href, $cache)) {
            $cache[$href] = self::opens($href) ? $href : '';
            $request->attributes->set(self::CACHE, $cache);
        }

        return $cache[$href];
    }

    public static function opens(string $href): bool
    {
        if (preg_match('#^(\#|mailto:|tel:|javascript:)#i', $href) === 1) {
            return true;
        }

        $parts = parse_url($href);

        if ($parts === false) {
            return true;
        }

        if (isset($parts['host']) && strcasecmp((string) $parts['host'], request()->getHost()) !== 0) {
            return true;
        }

        $path = '/'.ltrim((string) ($parts['path'] ?? '/'), '/');
        $probe = Request::create($path.(isset($parts['query']) ? '?'.$parts['query'] : ''), 'GET');

        try {
            $route = app('router')->getRoutes()->match($probe);
        } catch (\Throwable) {
            return true;
        }

        $name = $route->getName();

        if ($name === null) {
            return true;
        }

        if (app(RefuseSwitchedOffScreens::class)->refuses($name, $route->parameters())) {
            return false;
        }

        $user = auth()->user();

        foreach ($route->gatherMiddleware() as $middleware) {
            // only a plain permission key; `can:update,post` needs the record itself, which a link does not carry
            if (is_string($middleware) && str_starts_with($middleware, 'can:') && ! str_contains($middleware, ',')) {
                if ($user === null || ! $user->can(substr($middleware, 4))) {
                    return false;
                }
            }
        }

        return true;
    }
}
