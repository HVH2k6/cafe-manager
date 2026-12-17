<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Dev only. A free ngrok domain answers browser requests that lack its
 * "abuse_interstitial" cookie with its warning page (ERR_NGROK_6024), and it does so
 * for CSS and JS too. Safari / in-app browsers on iOS often don't send the cookie the
 * warning page sets, so the stylesheet comes back as HTML and the page shows unstyled.
 * Setting that cookie ourselves on every page lets the assets through.
 */
class SkipNgrokBrowserWarning
{
    public const COOKIE = 'abuse_interstitial';

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $host = $request->getHost();

        if (app()->isProduction() || ! preg_match('/\.ngrok(-free)?\.(app|dev|io)$/', $host)) {
            return $response;
        }

        if ($request->cookie(self::COOKIE) !== $host) {
            // ngrok only accepts the raw host name as the value, so the cookie is set raw.
            $response->headers->setCookie(Cookie::create(
                name: self::COOKIE,
                value: $host,
                expire: now()->addWeek(),
                secure: true,
                httpOnly: false,
                raw: true,
                sameSite: Cookie::SAMESITE_LAX,
            ));
        }

        return $response;
    }
}
