<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: [__DIR__.'/../routes/web.php', __DIR__.'/../routes/admin.php', __DIR__.'/../routes/portal.php'],
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->validateCsrfTokens(except: [
            'api/payroll/attendance/punch',
            'api/attendance/*',
            'iclock/*',
        ]);

        $middleware->alias([
            'module.permission' => \App\Http\Middleware\CheckModulePermission::class,
            'owner' => \App\Http\Middleware\OwnerOnly::class,
            'verified' => \App\Http\Middleware\EnsureEmailIsVerifiedForApp::class,
            'admin' => \App\Http\Middleware\AdminMiddleware::class,
            'portal.customer' => \App\Http\Middleware\PortalCustomer::class,
            'not-previous-url' => \App\Http\Middleware\NotAPreviousUrl::class,
            'bot.guard' => \App\Http\Middleware\BotGuardForms::class,
        ]);

        // /admin and the customer portal (/portal) have their own login and home
        $middleware->redirectGuestsTo(fn ($request) => $request->is('portal', 'portal/*') ? url('/portal/login')
            : ($request->is('admin', 'admin/*') ? route('admin.login') : route('login')));
        $middleware->redirectUsersTo(fn ($request) => $request->is('portal', 'portal/*') ? url('/portal')
            : ($request->is('admin', 'admin/*') ? route('admin.dashboard') : route('dashboard')));

        $middleware->web(append: [
            \App\Http\Middleware\NoIndexSoftware::class,
            \App\Http\Middleware\DarkSheetsForFragments::class,
            \App\Http\Middleware\CheckMaintenanceMode::class,   // Admin → Settings → Maintenance: signed-in company users see the countdown page (admins + /admin stay open)
            \App\Http\Middleware\SetLocale::class,
            \App\Http\Middleware\EnsureUserCanLogin::class,
            //\App\Http\Middleware\EnsureSingleSession::class,
            \App\Http\Middleware\TrackLastSeen::class,
            \App\Http\Middleware\ScreenLock::class,   // right bar lock icon: a locked session sees only the lock screen
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Slack alert for unhandled server errors (Admin → Settings → Slack alerts); the normal log entry is kept
        $exceptions->report(function (\Throwable $e) {
            \App\Services\SlackAlert::report($e);
            \App\Services\Support\ErrorLogRecorder::exception($e);   // Admin → Error Log (one ticket per issue + history)
        });
        // AI token exhaustion is a user-fixable condition, not a crash, so the
        // scanning endpoints want a readable message they can surface in their
        // own error UI. 402 (Payment Required) keeps it distinct from a 500.
        $exceptions->render(function (\App\Exceptions\AiTokenLimitExceededException $e, $request) {
            \Illuminate\Support\Facades\Log::info('AI Token limit exception rendered');
            if ($request->expectsJson()) {
                return response()->json([
                    'status' => 'error',
                    'title' => 'AI Token Limit Reached',
                    'message' => $e->getMessage(),
                    'data' => [],
                ], 402);
            }

            return null;
        });
    })->create();
