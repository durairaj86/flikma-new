<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Right bar "Lock screen": while the session is locked every page of the app (any tab, a new tab too: the lock lives in the
 * session) shows the lock screen; requests from a page already open get 423, which public/js/screen-lock.js turns into the lock
 * screen. Only unlocking (password) or signing out / in again gets past it.
 */
class ScreenLock
{
    /** Paths that stay open while locked: the lock screen itself, signing out, the language switch, dev tools. */
    private const OPEN = ['lock', 'lock/*', 'logout', 'locale/*', 'up', 'clockwork', 'clockwork/*', '__clockwork/*'];

    public function handle(Request $request, Closure $next): Response
    {
        if (!$request->hasSession() || !$request->session()->get('screen_locked') || !$request->user() || $request->is(...self::OPEN)) {
            return $next($request);
        }

        $lockUrl = route('screen-lock.show');
        if ($request->expectsJson() || $request->ajax() || $request->hasHeader('X-Livewire')) {
            return response()->json(['locked' => true, 'message' => __('Flikma is locked.'), 'redirect' => $lockUrl], 423);
        }
        // a page opened while locked comes back after unlocking
        if ($request->isMethod('GET')) {
            $lockUrl = route('screen-lock.show', ['r' => $request->getRequestUri()]);
        }

        return redirect($lockUrl);
    }
}
