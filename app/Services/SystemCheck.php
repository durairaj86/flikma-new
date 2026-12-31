<?php

namespace App\Services;

use App\Services\Mail\EmailQueueService;
use App\Services\Mail\MailSettings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Admin › System Check: looks at everything the platform depends on (scheduler, email queue, queue worker, database,
 * cache, storage, PHP, Gemini AI, mail reading) and says for each item ok / warning / failed with what to do.
 * Every group is guarded: a check that cannot run is reported as failed, it never breaks the page.
 */
class SystemCheck
{
    public const OK = 'ok';
    public const WARN = 'warn';
    public const FAIL = 'fail';
    public const INFO = 'info';

    private const BEAT_KEY = 'system.scheduler_heartbeat';

    /** Called by the scheduler every minute. */
    public static function beat(): void
    {
        Cache::store(config('cache.internal'))->forever(self::BEAT_KEY, now()->timestamp);
    }

    /** @return array<int, array{title:string, icon:string, checks:array}> */
    public function run(): array
    {
        $groups = [];
        foreach ([
            ['Scheduler (cron)', 'bi-clock-history', 'scheduler'],
            ['Email queue', 'bi-envelope-check', 'emailQueue'],
            ['Queue worker & jobs', 'bi-stack', 'jobs'],
            ['Auto Mail Detect', 'bi-inbox', 'mailDetect'],
            ['AI (Gemini)', 'bi-stars', 'ai'],
            ['Database', 'bi-database', 'database'],
            ['Cache & session', 'bi-lightning', 'cache'],
            ['Storage & logs', 'bi-hdd', 'storage'],
            ['PHP & environment', 'bi-cpu', 'environment'],
        ] as [$title, $icon, $method]) {
            try {
                $checks = $this->$method();
            } catch (\Throwable $e) {
                $checks = [$this->c('Check could not run', self::FAIL, $e->getMessage())];
            }
            $groups[] = ['title' => $title, 'icon' => $icon, 'checks' => $checks];
        }

        return $groups;
    }

    /** ['ok' => n, 'warn' => n, 'fail' => n] over all groups. */
    public static function counts(array $groups): array
    {
        $n = [self::OK => 0, self::WARN => 0, self::FAIL => 0];
        foreach ($groups as $g) {
            foreach ($g['checks'] as $c) {
                if (isset($n[$c['status']])) {
                    $n[$c['status']]++;
                }
            }
        }

        return $n;
    }

    private function c(string $label, string $status, ?string $detail = null, ?string $hint = null): array
    {
        return ['label' => $label, 'status' => $status, 'detail' => $detail, 'hint' => $hint];
    }

    private function ago(?int $timestamp): string
    {
        return $timestamp ? \Illuminate\Support\Carbon::createFromTimestamp($timestamp)->diffForHumans() : 'never';
    }

    // ───────────────────────── scheduler ─────────────────────────

    private function scheduler(): array
    {
        $beat = Cache::store(config('cache.internal'))->get(self::BEAT_KEY);
        $age = $beat ? now()->timestamp - (int) $beat : null;
        $checks = [];
        if ($beat === null) {
            $checks[] = $this->c('Scheduler heartbeat', self::FAIL, 'No beat has ever been recorded.',
                'The server cron entry is missing or never ran: add  * * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1');
        } elseif ($age > 180) {
            $checks[] = $this->c('Scheduler heartbeat', self::FAIL, 'Last beat ' . $this->ago((int) $beat) . '.', 'The cron entry stopped running. Check the server cron job.');
        } else {
            $checks[] = $this->c('Scheduler heartbeat', self::OK, 'Last beat ' . $this->ago((int) $beat) . ' (runs every minute).');
        }

        try {
            // the schedule is defined in routes/console.php, which only artisan loads: on this web page it is empty until the console is booted
            \Illuminate\Support\Facades\Artisan::all();
            $events = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events());
            $checks[] = $this->c('Scheduled tasks', self::INFO, $events->count() . ' tasks: ' . $events->map(fn ($e) => trim(preg_replace('/^.*artisan\'?\s*/', '', (string) $e->command)) ?: ($e->description ?: 'closure'))->unique()->take(14)->implode(', '));
        } catch (\Throwable $e) {
            // the list is only informative
        }

        return $checks;
    }

    // ───────────────────────── email queue ─────────────────────────

    private function emailQueue(): array
    {
        $checks = [];
        $mailer = (string) config('mail.default');
        $host = (string) config('mail.mailers.' . $mailer . '.host', '');
        if (in_array($mailer, ['log', 'array'], true)) {
            $checks[] = $this->c('Mail driver', self::WARN, "MAIL_MAILER is '{$mailer}': emails are not really sent.", 'Set MAIL_MAILER to smtp (or your provider) on the live server.');
        } elseif ($mailer === 'smtp' && $host === '') {
            $checks[] = $this->c('Mail driver', self::FAIL, 'SMTP host is empty.', 'Fill MAIL_HOST / MAIL_PORT / MAIL_USERNAME / MAIL_PASSWORD.');
        } else {
            $checks[] = $this->c('Mail driver', self::OK, $mailer . ($host ? " ({$host})" : '') . ', from ' . (config('mail.from.address') ?: 'not set'));
        }
        if (!config('mail.from.address')) {
            $checks[] = $this->c('From address', self::FAIL, 'MAIL_FROM_ADDRESS is empty.');
        }

        if (!Schema::hasTable('email_queues')) {
            return array_merge($checks, [$this->c('email_queues table', self::FAIL, 'Missing: run the migrations.')]);
        }
        $max = EmailQueueService::MAX_ATTEMPTS;
        $pending = DB::table('email_queues')->where('status', 'pending')->count();
        $oldest = DB::table('email_queues')->where('status', 'pending')->min('created_at');
        $failed = DB::table('email_queues')->where('status', 'failed')->where('attempts', '>=', $max)->count();
        $retrying = DB::table('email_queues')->where('status', 'failed')->where('attempts', '<', $max)->count();
        $lastSent = DB::table('email_queues')->where('status', 'sent')->max('sent_at');
        $sent24 = DB::table('email_queues')->where('status', 'sent')->where('sent_at', '>=', now()->subDay())->count();

        $stuck = $oldest && \Illuminate\Support\Carbon::parse($oldest)->lt(now()->subMinutes(10));
        $checks[] = $this->c('Waiting to send', $stuck ? self::FAIL : ($pending ? self::INFO : self::OK),
            $pending . ' waiting' . ($oldest ? ', oldest ' . \Illuminate\Support\Carbon::parse($oldest)->diffForHumans() : ''),
            $stuck ? 'Emails wait more than 10 minutes: the scheduler (emails:process) is not running, or the mail server refuses.' : null);
        // which email and why, so the cause is visible here (the newest one that gave up)
        $latest = $failed ? DB::table('email_queues')->where('status', 'failed')->where('attempts', '>=', $max)->orderByDesc('failed_at')->first(['to', 'subject', 'error_message', 'failed_at']) : null;
        $why = $latest ? ' Latest: "' . \Illuminate\Support\Str::limit((string) $latest->subject, 60) . '" to ' . \Illuminate\Support\Str::limit(trim((string) $latest->to, '[]"'), 60)
            . ($latest->failed_at ? ' (' . \Illuminate\Support\Carbon::parse($latest->failed_at)->diffForHumans() . ')' : '')
            . ($latest->error_message ? ' - ' . \Illuminate\Support\Str::limit(trim((string) preg_replace('/\s+/', ' ', $latest->error_message)), 200) : '') : '';
        $checks[] = $this->c('Failed (gave up)', $failed ? self::FAIL : self::OK, $failed ? "{$failed} email(s) failed {$max} times and are no longer retried." . $why : 'None.',
            $failed ? 'Admin › Email Queue: open them, fix the cause (address, SMTP), then Retry.' : null);
        if ($retrying) {
            $checks[] = $this->c('Retrying', self::WARN, "{$retrying} email(s) failed and will be tried again.");
        }
        $checks[] = $this->c('Sent', self::INFO, $sent24 . ' in the last 24 hours; last ' . ($lastSent ? \Illuminate\Support\Carbon::parse($lastSent)->diffForHumans() : 'never') . '.');

        return $checks;
    }

    // ───────────────────────── queue worker ─────────────────────────

    private function jobs(): array
    {
        $conn = (string) config('queue.default');
        $checks = [$this->c('Queue connection', $conn === 'sync' ? self::INFO : self::OK, $conn === 'sync' ? "QUEUE_CONNECTION is 'sync': jobs run at once, no worker is needed." : $conn)];
        if ($conn !== 'database') {
            return $checks;
        }
        // In Flikma the table named "jobs" holds the SHIPMENT jobs. Laravel's queue table has the columns queue + payload.
        if (!Schema::hasTable('jobs') || !Schema::hasColumn('jobs', 'payload') || !Schema::hasColumn('jobs', 'queue')) {
            return array_merge($checks, [$this->c('Queue table', self::WARN,
                "QUEUE_CONNECTION is 'database' but the table 'jobs' is the shipment jobs table, not a queue table.",
                "Nothing in the app uses Laravel's queue (email uses email_queues), so it is harmless today; set QUEUE_CONNECTION=sync so no queued job is ever written into the shipments table.")]);
        }
        $waiting = DB::table('jobs')->count();
        $oldest = DB::table('jobs')->min('created_at');
        $age = $oldest ? now()->timestamp - (int) $oldest : null;
        $checks[] = $this->c('Jobs waiting', $age !== null && $age > 600 ? self::FAIL : ($waiting ? self::INFO : self::OK),
            $waiting . ' waiting' . ($age !== null ? ', oldest ' . \Illuminate\Support\Carbon::createFromTimestamp((int) $oldest)->diffForHumans() : ''),
            $age !== null && $age > 600 ? 'Jobs wait more than 10 minutes: no queue worker is running (php artisan queue:work).' : null);
        $failed = Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0;
        $checks[] = $this->c('Failed jobs', $failed ? self::WARN : self::OK, $failed ? "{$failed} failed job(s)." : 'None.', $failed ? 'php artisan queue:failed to see them, queue:retry all to try again.' : null);

        return $checks;
    }

    // ───────────────────────── Auto Mail Detect ─────────────────────────

    private function mailDetect(): array
    {
        $checks = [];
        if (!Schema::hasColumn('companies', 'mail_settings')) {
            return [$this->c('Settings column', self::FAIL, 'companies.mail_settings is missing.', 'Run the SQL / migration 2026_12_02_000001_company_mail_settings.')];
        }
        $any = false;
        foreach (DB::table('companies')->whereNotNull('mail_settings')->whereNull('deleted_at')->get(['id', 'name']) as $company) {
            $s = MailSettings::all((int) $company->id);
            if (!MailSettings::isEnabled($s)) {
                continue;
            }
            $any = true;
            $name = $company->name ?: ('#' . $company->id);
            if (!MailSettings::isConfigured($s)) {
                $checks[] = $this->c($name, self::FAIL, 'Reading is switched on but the mailbox is not fully set up.', 'Settings › Auto Mail Detect.');
                continue;
            }
            $last = $s['last_run_at'] ? \Illuminate\Support\Carbon::parse($s['last_run_at']) : null;
            $res = (array) ($s['last_result'] ?? []);
            $errors = (array) ($res['errors'] ?? []);
            $detail = strtoupper(MailSettings::provider($s)) . ', ' . count(MailSettings::mailboxes($s)) . ' mailbox(es); last run ' . ($last ? $last->diffForHumans() : 'never')
                . ($res ? sprintf(' - %d read, %d enquiries, %d supplier invoices, %d ignored', $res['messages'] ?? 0, $res['enquiries'] ?? 0, $res['supplier_invoices'] ?? 0, $res['ignored'] ?? 0) : '');
            $status = self::OK;
            $hint = null;
            if (!$last || $last->lt(now()->subMinutes(15))) {
                $status = self::FAIL;
                $hint = 'Not read for 15 minutes or more: check the scheduler (mail:detect runs every 5 minutes).';
            } elseif ($errors) {
                $status = self::FAIL;
                $detail .= ' - ' . implode(' ', array_slice($errors, 0, 2));
                $hint = 'The last run failed (the error is above, and in storage/logs/laravel.log). If it names the mailbox or the login, check Settings › Auto Mail Detect.';
            } elseif (!empty($res['partial'])) {
                $status = self::WARN;
                $detail .= ' - stopped at the time limit.';
                $hint = $res['note'] ?? null;
            } elseif (!empty($res['waiting'])) {
                $status = self::WARN;
                $detail .= ' - ' . $res['waiting'] . ' email(s) waiting for the AI.';
                $hint = $res['note'] ?? null;
            }
            $checks[] = $this->c($name, $status, $detail, $hint);
        }
        if (!$any) {
            $checks[] = $this->c('Companies reading mail', self::INFO, 'No company has Auto Mail Detect switched on.');
        }

        return $checks;
    }

    // ───────────────────────── AI (Gemini) ─────────────────────────

    private function ai(): array
    {
        $checks = [];
        $key = (string) config('services.gemini.key', '');
        $checks[] = $key === ''
            ? $this->c('Gemini API key', self::FAIL, 'GEMINI_API_KEY is not set: every AI feature (document scan, mail analysis, AI assist) is off.', 'Set GEMINI_API_KEY in the server .env, then clear the config cache.')
            : $this->c('Gemini API key', self::OK, 'Set (' . strlen($key) . ' characters). Use "Test Gemini" above to prove the key works.');

        if (!Schema::hasColumn('companies', 'ai_token_limit')) {
            return array_merge($checks, [$this->c('Token balance', self::FAIL, 'companies.ai_token_limit is missing.')]);
        }
        foreach (DB::table('companies')->whereNull('deleted_at')->orderBy('id')->get(['id', 'name', 'ai_token_limit', 'ai_tokens_used']) as $co) {
            $limit = (int) $co->ai_token_limit;
            $used = (int) $co->ai_tokens_used;
            $name = $co->name ?: ('#' . $co->id);
            if ($limit <= 0) {
                $checks[] = $this->c($name, self::INFO, 'No AI token limit: AI is off for this company.');
                continue;
            }
            $left = max(0, $limit - $used);
            $pct = (int) round($used / $limit * 100);
            $status = $left < 2500 ? self::FAIL : ($pct >= 80 ? self::WARN : self::OK);
            $checks[] = $this->c($name, $status, number_format($used) . ' of ' . number_format($limit) . " tokens used ({$pct}%), " . number_format($left) . ' left',
                $status === self::FAIL ? 'Almost nothing left: AI scans and mail analysis stop (emails wait). Add tokens.' : ($status === self::WARN ? 'Running low: add tokens soon.' : null));
        }
        if (Schema::hasTable('ai_usage_logs')) {
            $last = DB::table('ai_usage_logs')->max('created_at');
            $checks[] = $this->c('Last AI use', self::INFO, $last ? \Illuminate\Support\Carbon::parse($last)->diffForHumans() : 'never');
        }

        return $checks;
    }

    // ───────────────────────── database ─────────────────────────

    /** Columns added by recent changes: missing ones are the usual cause of "Unknown column" errors after a deploy. */
    private const EXPECTED_COLUMNS = [
        ['customers', 'allow_multi_currency'], ['suppliers', 'allow_multi_currency'],
        ['enquiries', 'reference_no'], ['enquiries', 'commodity'], ['enquiries', 'service_type'],
        ['mail_messages', 'mailbox'], ['mail_messages', 'conversation_id'], ['mail_messages', 'thread_key'],
        ['banks', 'account_id'], ['companies', 'mail_settings'], ['companies', 'ai_token_limit'], ['companies', 'ai_tokens_used'],
    ];

    private function database(): array
    {
        $checks = [];
        $t = microtime(true);
        DB::select('select 1');
        $ms = round((microtime(true) - $t) * 1000, 1);
        $checks[] = $this->c('Connection', $ms > 500 ? self::WARN : self::OK, DB::connection()->getDatabaseName() . " ({$ms} ms)");

        $missing = [];
        foreach (self::EXPECTED_COLUMNS as [$table, $column]) {
            if (!Schema::hasTable($table) || !Schema::hasColumn($table, $column)) {
                $missing[] = "{$table}.{$column}";
            }
        }
        $checks[] = $this->c('Required columns', $missing ? self::FAIL : self::OK, $missing ? 'Missing: ' . implode(', ', $missing) : 'All ' . count(self::EXPECTED_COLUMNS) . ' present.',
            $missing ? 'Run the pending migrations (php artisan migrate --force) or the SQL for these columns.' : null);

        try {
            $migrator = app('migrator');
            $files = array_keys($migrator->getMigrationFiles(database_path('migrations')));
            $ran = $migrator->getRepository()->getRan();
            $pending = array_values(array_diff($files, $ran));
            $checks[] = $this->c('Migrations', $pending ? self::WARN : self::OK, $pending ? count($pending) . ' not run: ' . implode(', ', array_slice($pending, 0, 5)) . (count($pending) > 5 ? ' ...' : '') : 'All migrations have run.',
                $pending ? 'php artisan migrate --force' : null);
        } catch (\Throwable $e) {
            $checks[] = $this->c('Migrations', self::WARN, 'Could not read: ' . $e->getMessage());
        }

        return $checks;
    }

    // ───────────────────────── cache & session ─────────────────────────

    private function cache(): array
    {
        $key = 'system.check.' . uniqid();
        Cache::put($key, 'ok', 30);
        $ok = Cache::get($key) === 'ok';
        Cache::forget($key);

        return [
            $this->c('Cache (' . config('cache.default') . ')', $ok ? self::OK : self::FAIL, $ok ? 'Write and read work.' : 'Could not write / read the cache.', $ok ? null : 'Check CACHE_STORE and its table / folder.'),
            $this->c('Session driver', self::INFO, (string) config('session.driver') . ', lifetime ' . config('session.lifetime') . ' min'),
        ];
    }

    // ───────────────────────── storage & logs ─────────────────────────

    private function storage(): array
    {
        $checks = [];
        foreach (['storage/app' => storage_path('app'), 'storage/logs' => storage_path('logs'), 'storage/framework/cache' => storage_path('framework/cache'), 'bootstrap/cache' => base_path('bootstrap/cache')] as $label => $path) {
            $checks[] = $this->c($label, is_writable($path) ? self::OK : self::FAIL, is_writable($path) ? 'Writable.' : 'Not writable by the web server.', is_writable($path) ? null : 'chmod -R 775 and give the web user ownership.');
        }
        $link = public_path('storage');
        $checks[] = $this->c('public/storage link', is_link($link) || is_dir($link) ? self::OK : self::WARN, is_link($link) || is_dir($link) ? 'Present.' : 'Missing: uploaded files will not show.', is_link($link) || is_dir($link) ? null : 'php artisan storage:link');

        $free = @disk_free_space(base_path());
        $total = @disk_total_space(base_path());
        if ($free && $total) {
            $pct = round($free / $total * 100, 1);
            $checks[] = $this->c('Disk space', $pct < 5 ? self::FAIL : ($pct < 15 ? self::WARN : self::OK), round($free / 1073741824, 1) . ' GB free (' . $pct . '%)');
        }

        // errors in the newest log file during the last 24 hours
        $files = glob(storage_path('logs/*.log')) ?: [];
        usort($files, fn ($a, $b) => filemtime($b) <=> filemtime($a));
        if ($files) {
            $file = $files[0];
            $size = filesize($file);
            $fh = fopen($file, 'r');
            fseek($fh, max(0, $size - 400000));
            $tail = (string) stream_get_contents($fh);
            fclose($fh);
            preg_match_all('/^\[(\d{4}-\d\d-\d\d \d\d:\d\d:\d\d)[^\]]*\] \S+\.(ERROR|CRITICAL|ALERT|EMERGENCY): (.{0,140})/m', $tail, $m, PREG_SET_ORDER);
            $recent = array_values(array_filter($m, fn ($x) => \Illuminate\Support\Carbon::parse($x[1])->gt(now()->subDay())));
            $checks[] = $this->c('Errors in the log (24 h)', count($recent) > 20 ? self::FAIL : (count($recent) ? self::WARN : self::OK),
                count($recent) ? count($recent) . ' error(s); latest: ' . $recent[count($recent) - 1][3] : 'None in the latest log.',
                count($recent) ? 'Open System Logs from the menu for the full trace.' : null);
            $checks[] = $this->c('Log file size', $size > 200 * 1048576 ? self::WARN : self::OK, basename($file) . ' ' . round($size / 1048576, 1) . ' MB', $size > 200 * 1048576 ? 'Very large: rotate or delete old logs.' : null);
        }

        return $checks;
    }

    // ───────────────────────── PHP & environment ─────────────────────────

    private function environment(): array
    {
        $checks = [];
        $prod = app()->environment('production');
        $checks[] = $this->c('Environment', self::INFO, strtoupper(app()->environment()) . ', Laravel ' . app()->version() . ', app ' . appVersion());
        $checks[] = $this->c('APP_DEBUG', config('app.debug') && $prod ? self::FAIL : (config('app.debug') ? self::WARN : self::OK), config('app.debug') ? 'On' : 'Off',
            config('app.debug') ? ($prod ? 'Debug is ON in production: it shows secrets in error pages. Set APP_DEBUG=false.' : 'Fine on a local machine; must be false on the live server.') : null);
        $url = (string) config('app.url');
        $host = request()->getHost();
        $checks[] = $this->c('APP_URL', $url && !str_contains($url, $host) ? self::WARN : self::OK, $url ?: 'not set', $url && !str_contains($url, $host) ? "Does not match this site ({$host}): links in emails and queued jobs use APP_URL." : null);
        $checks[] = $this->c('HTTPS', request()->isSecure() || !$prod ? self::OK : self::WARN, request()->isSecure() ? 'This page is served over HTTPS.' : 'Not HTTPS', request()->isSecure() || !$prod ? null : 'Use HTTPS on the live site.');
        $checks[] = $this->c('PHP', version_compare(PHP_VERSION, '8.2.0', '>=') ? self::OK : self::WARN, PHP_VERSION . ', timezone ' . date_default_timezone_get());

        $missing = array_values(array_filter(['mbstring', 'openssl', 'pdo_mysql', 'curl', 'json', 'fileinfo', 'gd', 'zip', 'xml', 'intl'], fn ($e) => !extension_loaded($e)));
        $checks[] = $this->c('PHP extensions', $missing ? self::FAIL : self::OK, $missing ? 'Missing: ' . implode(', ', $missing) : 'All needed extensions are loaded.');
        $mem = ini_get('memory_limit');
        $checks[] = $this->c('Limits', self::INFO, "memory {$mem}, upload " . ini_get('upload_max_filesize') . ', post ' . ini_get('post_max_size') . ', time ' . ini_get('max_execution_time') . 's');
        $opcache = function_exists('opcache_get_status') && @opcache_get_status(false);
        $checks[] = $this->c('OPcache', $opcache ? self::OK : self::INFO, $opcache ? 'Enabled' : 'Disabled (faster when enabled on the live server)');

        return $checks;
    }

    // ───────────────────────── Gemini live test ─────────────────────────

    /** One tiny real call to Gemini: proves the key, the model and the network work. Not counted on any company. */
    public function testGemini(): array
    {
        $key = (string) config('services.gemini.key', '');
        if ($key === '') {
            return ['ok' => false, 'message' => 'GEMINI_API_KEY is not set.'];
        }
        $prop = new \ReflectionProperty(GeminiService::class, 'defaultModel');
        $prop->setAccessible(true);
        $model = (string) $prop->getValue((new \ReflectionClass(GeminiService::class))->newInstanceWithoutConstructor());
        $t = microtime(true);
        try {
            // the key goes in a header, never in the URL, so no error message can ever show it
            $r = \Illuminate\Support\Facades\Http::timeout(30)->withHeaders(['x-goog-api-key' => $key])->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", [
                'contents' => [['parts' => [['text' => 'Reply with the single word OK.']]]],
                'generationConfig' => ['temperature' => 0, 'maxOutputTokens' => 20],
            ]);
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Could not reach Gemini: ' . str_replace($key, '***', $e->getMessage())];
        }
        $ms = round((microtime(true) - $t) * 1000);
        if (!$r->successful()) {
            return ['ok' => false, 'message' => 'Gemini answered HTTP ' . $r->status() . ': ' . \Illuminate\Support\Str::limit(str_replace($key, '***', (string) ($r->json('error.message') ?? $r->body())), 200)];
        }

        return ['ok' => true, 'message' => "Gemini works (model {$model}, {$ms} ms): " . trim((string) $r->json('candidates.0.content.parts.0.text'))];
    }
}
