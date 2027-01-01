<?php

namespace App\Http\Middleware;

use App\Support\BotGuard;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * bot.guard:<form> on a public POST route: refuses what App\Support\BotGuard flags with one generic message
 * (back to the form, typed values kept) and logs the reason.
 */
class BotGuardForms
{
    public function handle(Request $request, Closure $next, string $form): Response
    {
        $reason = BotGuard::check($request, $form);
        if ($reason === null) {
            return $next($request);
        }

        Log::warning('Bot guard refused the ' . $form . ' form: ' . $reason, [
            'ip' => $request->ip(),
            'email' => mb_substr((string) $request->input('email'), 0, 120),
            'name' => mb_substr((string) $request->input('name'), 0, 120),
            'agent' => mb_substr((string) $request->userAgent(), 0, 200),
        ]);

        return back()
            ->withInput($request->except(['password', 'password_confirmation', BotGuard::HONEYPOT, BotGuard::STAMP]))
            ->withErrors(['bot_guard' => __('We could not send the form. Please wait a moment and try again.')]);
    }
}
