<?php

namespace App\Providers;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // report date filters: an unreadable date is put back with a message instead of a 500 (see the hook). Registered here,
        // not in boot(): Livewire wires its component hooks up when it boots, which is before this provider's boot().
        \Livewire\Livewire::componentHook(\App\Livewire\Hooks\SafeDateFilters::class);

        // Phones and tablets get the *.mobile.blade.php sibling of a page when one exists (the app-style mobile site,
        // layouts/app-mobile); every other page, and every desktop request, renders the normal view. See MobileAwareViewFinder.
        $this->app->extend('view.finder', function ($finder, $app) {
            return new \App\Support\MobileAwareViewFinder($app['files'], $finder->getPaths(), $finder->getExtensions());
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // dark theme: remember which views a page renders, so it links only their dark sheets (see App\Support\DarkTheme)
        \Illuminate\Support\Facades\View::composer('*', fn ($view) => \App\Support\DarkTheme::record($view->name(), $view->getPath()));

        // CRM actions that happen in the system (enquiry, quotation, job, invoice, collection) are logged by the system
        \App\Services\Crm\CrmAutoLog::listen();

        // "company_exists:table,column": like exists, but only a row of the signed-in company counts ("exists:customers,id" alone
        // accepted another company's customer / supplier id posted straight to a form)
        \Illuminate\Support\Facades\Validator::extend('company_exists', function ($attribute, $value, $parameters) {
            return \Illuminate\Support\Facades\DB::table($parameters[0])->where($parameters[1] ?? 'id', $value)->where('company_id', companyId())->exists();
        }, trans('validation.exists'));

        // sign-in, "forgot password" and reset look a user up across all companies (see UnscopedEloquentUserProvider)
        Auth::provider('eloquent-unscoped', fn ($app, array $config) => new \App\Auth\UnscopedEloquentUserProvider($app['hash'], $config['model']));

        // users.last_login: shown in the users list and counted on the admin dashboard
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Login::class, function ($event) {
            if (session('impersonating')) return;   // an admin using "Login as" is not the user signing in
            \Illuminate\Support\Facades\DB::table('users')->where('id', $event->user->getAuthIdentifier())->update(['last_login' => now()]);
            // One sign-in at a time: this sign-in becomes the only valid one. Its token is saved on the user and in this device's
            // session (and a cookie, so "Remember me" on this same device is recognised later); every other device holds an older
            // token and is signed out on its next request (App\Http\Middleware\EnsureSingleSession). Only an interactive sign-in
            // counts: a "Remember me" cookie reviving an old session must not take over from the device the person is using now.
            if (request()->isMethod('post') && request()->is('login', 'admin/login', 'register')) {
                try {
                    $token = \Illuminate\Support\Str::random(40);
                    \Illuminate\Support\Facades\DB::table('users')->where('id', $event->user->getAuthIdentifier())->update(['login_token' => $token]);
                    session(['login_token' => $token]);
                    \Illuminate\Support\Facades\Cookie::queue('login_token', $token, 60 * 24 * 30);
                } catch (\Throwable $e) {
                    // an older database without the column: sign-in still works, it is just not limited to one device yet
                    \Illuminate\Support\Facades\Log::warning('Single sign-in token not saved: ' . $e->getMessage());
                }
            }
            \Illuminate\Support\Facades\DB::table('login_histories')->insert([
                'user_id' => $event->user->getAuthIdentifier(), 'company_id' => $event->user->company_id ?? null,
                'ip_address' => request()->ip(), 'user_agent' => (string) request()->userAgent(),
                'logged_in_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        });

        // Slack alerts (Admin → Settings → Slack alerts): failed queue jobs, logged errors, new sign-ups, new enquiries
        \Illuminate\Support\Facades\Queue::failing(function ($event) {
            \App\Services\SlackAlert::report($event->exception, $event->job->resolveName());
            \App\Services\Support\ErrorLogRecorder::exception($event->exception, $event->job->resolveName());
        });
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Registered::class, fn ($event) => \App\Services\SlackAlert::newSignup($event->user));
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Log\Events\MessageLogged::class, function ($e) {
            \App\Services\SlackAlert::logged($e->level, (string) $e->message, $e->context);
            if (in_array($e->level, ['error', 'critical', 'alert', 'emergency'], true)) {
                ($e->context['exception'] ?? null) instanceof \Throwable
                    ? \App\Services\Support\ErrorLogRecorder::exception($e->context['exception'])
                    : \App\Services\Support\ErrorLogRecorder::message($e->level, (string) $e->message);
            }
        });
        \App\Services\SlowQueryWatcher::register();   // slow pages / queries → Slack 'Slow queries' + Error Log
        \App\Models\ContactMessage::created(fn ($message) => \App\Services\SlackAlert::newEnquiry($message));

        // /admin/log-viewer (System Logs in the admin panel) is for platform admins only
        \Illuminate\Support\Facades\Gate::define('viewLogViewer', fn ($user = null) => (bool) $user?->is_admin);

        // Every document that belongs to a job is mirrored into job_links (one common table), and the job's
        // summary (jobs.invoice_json) is refreshed from it.
        foreach (array_keys(\App\Services\Job\JobLinks::TYPES) as $model) {
            $model::saved(function ($m) {
                foreach (\App\Services\Job\JobLinks::sync($m) as $jobId) {
                    \App\Services\Job\JobInvoiceSummary::refresh($jobId);
                }
            });
            $model::deleted(function ($m) {
                foreach (\App\Services\Job\JobLinks::remove($m) as $jobId) {
                    \App\Services\Job\JobInvoiceSummary::refresh($jobId);
                }
            });
            if (method_exists($model, 'restored')) {
                $model::restored(function ($m) {
                    foreach (\App\Services\Job\JobLinks::sync($m) as $jobId) {
                        \App\Services\Job\JobInvoiceSummary::refresh($jobId);
                    }
                });
            }
        }

        // A cost sheet locked by its invoice opens again once that invoice is deleted (draft), cancelled or credited in full.
        \App\Models\Finance\CustomerInvoice\CustomerInvoice::deleted(fn ($m) => \App\Models\Job\CostSheet::release((int) $m->id));
        \App\Models\Finance\CustomerInvoice\CustomerInvoice::updated(function ($m) {
            if ($m->wasChanged('status')) {
                \App\Models\Job\CostSheet::release((int) $m->id);
            }
        });
        \App\Models\Finance\Adjustment\CreditNote::saved(function ($m) {
            if ($m->invoice_id && $m->wasChanged('status')) {
                \App\Models\Job\CostSheet::release((int) $m->invoice_id);
            }
        });

        // Once a person's email is verified (by code or by the old link), they get the welcome email, one time.
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Verified::class, function ($event) {
            try {
                app(\App\Services\Mail\WelcomeEmail::class)->queue($event->user);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error('Could not queue the welcome email: ' . $e->getMessage());
            }
        });

        View::share('user', $this->getUser());
    }

    private function getUser()
    {
        $user = Auth::user();
        if ($user) {
            return $user;
        }
        
        return new class {
            public $name = 'Guest';
            public $email = '';
            public $profile_photo_path = null;
        };
    }
}
