<?php

namespace App\Http\Middleware;

use App\Models\Admin\Setting;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Admin → Settings → Maintenance Mode. The public website (and the login page) keep running; while it is active every
 * signed-in company user gets the 503 countdown page instead of the app. Not affected: platform admins and the admin
 * panel (so maintenance can always be switched off), logging out, and the health check.
 * A planned end time that has passed simply stops blocking: nobody is ever locked out by an expired window.
 * Runs after the session starts (web group), so the admin check works.
 */
class CheckMaintenanceMode
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || $user->is_admin || $request->is('admin', 'admin/*', 'up', 'log-viewer', 'log-viewer/*', 'logout')) {
            return $next($request);
        }

        $m = Setting::maintenance();
        if (! $m['active']) {
            return $next($request);
        }

        $retry = $m['until'] ? max(1, $m['until'] - time()) : 3600;
        if ($request->expectsJson()) {
            return response()->json(['message' => $m['message'] ?: 'We are doing planned maintenance. Please try again soon.'], 503, ['Retry-After' => $retry]);
        }

        return response()->view('errors.maintenance', ['until' => $m['until'], 'message' => $m['message']], 503, ['Retry-After' => $retry]);
    }
}
