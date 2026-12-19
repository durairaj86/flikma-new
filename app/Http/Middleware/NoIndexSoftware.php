<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Only the marketing website (routes/website.php, route names "website.*") belongs in search engines.
 * Everything else on the domain is the software itself: login, register, dashboard, modules, admin, portal, API.
 * A header covers every response (JSON, downloads, error pages) and cannot be forgotten in a new layout.
 */
class NoIndexSoftware
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $name = (string) optional($request->route())->getName();
        if (!str_starts_with($name, 'website.')) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow, noarchive');
        }

        return $response;
    }
}
