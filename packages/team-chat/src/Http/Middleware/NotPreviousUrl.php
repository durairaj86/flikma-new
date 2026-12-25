<?php

namespace Durai\TeamChat\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Marks a GET as ajax so StartSession does not record it as the "previous URL" (images / audio loaded by the panel). */
class NotPreviousUrl
{
    public function handle(Request $request, Closure $next)
    {
        $request->headers->set('X-Requested-With', 'XMLHttpRequest');

        return $next($request);
    }
}
