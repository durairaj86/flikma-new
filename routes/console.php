<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// withoutOverlapping(N): the lock is kept N minutes at most. The default is 24 HOURS: one run that dies (killed by the host, out of
// memory, a crash) leaves its lock behind and the task silently stops for a whole day while the scheduler itself keeps beating.
// N is more than the longest normal run, so a healthy slow run is never started twice, but a dead one is replaced soon.

// The withoutOverlapping() locks live in the file cache, not the cache_locks table: on the shared host each lock insert / delete
// every minute took 1–2.5 s (Error Log "Slow query … cache_locks").
\Illuminate\Support\Facades\Schedule::useCache(config('cache.internal'));

// Punch machines / vendor APIs set up in "pull" mode are polled every minute (each respects its own interval).
\Illuminate\Support\Facades\Schedule::command('attendance:pull')->everyMinute()->withoutOverlapping(10);

// Every email is stored in email_queues first; this sends what is waiting (and retries the ones that failed).
\Illuminate\Support\Facades\Schedule::command('emails:process')->everyMinute()->withoutOverlapping(10);
// Newsletters scheduled in /admin: queue them once their time comes (emails:process then sends them).
\Illuminate\Support\Facades\Schedule::call(function () {
    \App\Models\Admin\Newsletter::where('status', 'scheduled')->where('scheduled_at', '<=', now())->get()
        ->each(fn ($n) => \App\Http\Controllers\Admin\NewsletterController::queue($n, app(\App\Services\Mail\EmailQueueService::class)));
})->everyMinute()->name('newsletters:send-due')->withoutOverlapping(10);
// Finance redesign phase 1: keep the new ledger reporting columns filled until PostingService writes them (docs/finance-ledger-design.md)
\Illuminate\Support\Facades\Schedule::command('finance:sync-columns')->hourly()->withoutOverlapping(30);
// the ports / airports each company uses most come first in its POL / POD searches
\Illuminate\Support\Facades\Schedule::command('ports:rank')->hourly()->withoutOverlapping(30);
// Finance redesign phase 2: keep finance_allocations current until PostingService writes them
\Illuminate\Support\Facades\Schedule::command('finance:sync-allocations')->hourly()->withoutOverlapping(30);
// CRM: one email a day per user with the follow-ups due today or overdue, sent once the company's local time passes 07:00
\Illuminate\Support\Facades\Schedule::command('crm:follow-up-reminders')->hourly()->withoutOverlapping(30);
// CRM: pending quotations past their validity become Expired; "expires soon" follow-ups for the salesperson (company local date)
\Illuminate\Support\Facades\Schedule::command('quotations:expiry')->hourly()->withoutOverlapping(30);
// Settings › Auto Mail Detect: read each company's mailbox and create draft enquiries / supplier invoices
\Illuminate\Support\Facades\Schedule::command('mail:detect')->everyFiveMinutes()->withoutOverlapping(20);   // a run also stops itself after about 4 minutes (AutoMailDetector::TIME_BUDGET)
// Masters › Period Closing › Automatic closing: each company that turned it on gets its periods closed up to the cutoff of ITS OWN today
\Illuminate\Support\Facades\Schedule::command('periods:auto-close')->hourly()->withoutOverlapping(30);
// Daily database backup at 02:30 (gzip SQL in storage/app/private/backups, newest 14 kept); the result goes to the Slack "Database backups" channel
\Illuminate\Support\Facades\Schedule::command('db:backup')->dailyAt('02:30')->withoutOverlapping(60);
// Customers: payment reminder emails N days before / after an invoice's due date (Settings › Finance › Payment reminders)
\Illuminate\Support\Facades\Schedule::command('invoices:payment-reminders')->hourly()->withoutOverlapping(30);
// Documents, vehicle registration / insurance and driver licences expiring in 60 / 30 / 14 / 7 / 1 / 0 days: one digest a day per company to its Super Users
\Illuminate\Support\Facades\Schedule::command('documents:expiry-alerts')->hourly()->withoutOverlapping(30);
// Admin › System Check: a beat every minute proves the Laravel scheduler (the server's cron entry) is running.
\Illuminate\Support\Facades\Schedule::call(fn () => \App\Services\SystemCheck::beat())->everyMinute()->name('system:heartbeat');

\Illuminate\Support\Facades\Schedule::command('monitor:health')->everyFiveMinutes()->withoutOverlapping();   // site / database / CPU / memory / disk → Slack (Admin → Settings → Slack alerts)
