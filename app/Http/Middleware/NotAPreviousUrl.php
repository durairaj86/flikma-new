<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Keeps a GET out of the session's "previous URL" (what back() / redirect()->back() return to). StartSession records every non-ajax
 * GET after the response; a drawer fragment or an image loaded by <img> would then be where a language switch or a failed form
 * goes back to. Marking the request as ajax makes StartSession skip it.
 */
class NotAPreviousUrl
{
    public function handle(Request $request, Closure $next)
    {
        $request->headers->set('X-Requested-With', 'XMLHttpRequest');

        return $next($request);
    }
}
