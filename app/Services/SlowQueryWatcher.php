<?php

namespace App\Services;

use App\Services\Support\ErrorLogRecorder;
use Closure;
use Illuminate\Database\Connection;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Slow pages and slow queries (Admin → Settings → Slack alerts → Slow queries). In a web request every query is timed; when the
 * page took longer than the page limit, or one query took longer than the query limit, ONE Slack message goes out after the response
 * with the slowest queries (time, SQL, the code line that ran it) and any query repeated many times (an N+1 loop). Queue workers and
 * commands report a single slow query straight away. The same problems are filed in Admin → Error Log (count + history).
 * Best-effort: nothing here may slow down or break the page it watches.
 */
class SlowQueryWatcher
{
    /** Slowest queries kept per request. */
    private const TOP = 5;

    /** A query repeated this often in one request is called out as a loop (N+1). */
    private const REPEAT = 25;

    /** Same slow page / query is sent once per this many seconds. */
    private const DEDUPE_SECONDS = 600;

    private static bool $busy = false;
    private static int $count = 0;
    private static float $dbMs = 0;
    private static float $connectMs = 0;   // opening the database connection (not part of any query)
    private static array $top = [];        // [ms, sql, where]
    private static array $repeats = [];    // md5 => [count, ms, sql, where]
    private static ?array $limits = null;
    private static int $limitsAt = 0;

    public static function register(): void
    {
        try {
            DB::listen(fn (QueryExecuted $q) => self::query($q));
            DB::beforeExecuting(fn ($sql, $bindings, Connection $c) => self::connect($c));
            if (! app()->runningInConsole()) {
                app()->terminating(fn () => self::finishRequest());
            }
        } catch (Throwable) {
        }
    }

    /**
     * Laravel opens the connection lazily inside the first query's timer, so the first query of every request (the auth
     * "select * from users where id = ?") was blamed for a slow connect. Open it here, timed on its own.
     */
    private static function connect(Connection $c): void
    {
        try {
            if ($c->getRawPdo() instanceof Closure) {
                $t = microtime(true);
                $c->getPdo();
                self::$connectMs += (microtime(true) - $t) * 1000;
            }
        } catch (Throwable) {
            // a failed connect is retried (and reported) by the query itself
        }
    }

    private static function query(QueryExecuted $q): void
    {
        if (self::$busy) {
            return;     // the alert's own Error Log writes
        }
        try {
            $ms = (float) $q->time;
            $limits = self::limits();

            if (app()->runningInConsole()) {
                if ($ms >= $limits['query_ms']) {
                    self::slowQueryNow($q->sql, $ms, self::where(), $q->connectionName);
                }

                return;
            }

            self::$count++;
            self::$dbMs += $ms;

            $key = md5(ErrorLogRecorder::normalise($q->sql));
            if (isset(self::$repeats[$key])) {
                self::$repeats[$key][0]++;
                self::$repeats[$key][1] += $ms;
            } elseif (count(self::$repeats) < 500) {
                self::$repeats[$key] = [1, $ms, $q->sql, null];
            }
            // where the loop runs: read the stack once, when it starts to look like one
            if (isset(self::$repeats[$key]) && self::$repeats[$key][0] === self::REPEAT) {
                self::$repeats[$key][3] = self::where();
            }

            $min = count(self::$top) < self::TOP ? -1 : end(self::$top)[0];
            if ($ms > $min && $ms >= 50) {
                self::$top[] = [$ms, $q->sql, self::where()];
                usort(self::$top, fn ($a, $b) => $b[0] <=> $a[0]);
                self::$top = array_slice(self::$top, 0, self::TOP);
            }
        } catch (Throwable) {
        }
    }

    /**
     * Thresholds, read once per request (once a minute in a long-running worker). Reading them can itself run a query (database
     * cache), which comes back here — the guard stops that loop.
     */
    private static function limits(): array
    {
        if (self::$limits === null || (app()->runningInConsole() && time() - self::$limitsAt > 60)) {
            $was = self::$busy;
            self::$busy = true;
            try {
                self::$limits = SlackAlert::slowLimits();
            } catch (Throwable) {
                self::$limits = SlackAlert::SLOW_DEFAULTS;
            } finally {
                self::$busy = $was;
            }
            self::$limitsAt = time();
        }

        return self::$limits;
    }

    /** End of a web request: one message for the page, if it was slow or ran a slow query. */
    private static function finishRequest(): void
    {
        if (self::$busy) {
            return;
        }
        self::$busy = true;
        try {
            $start = defined('LARAVEL_START') ? LARAVEL_START : ($_SERVER['REQUEST_TIME_FLOAT'] ?? microtime(true));
            $pageMs = (microtime(true) - $start) * 1000;
            $limits = self::limits();
            $worst = self::$top[0][0] ?? 0;
            $loops = array_values(array_filter(self::$repeats, fn ($r) => $r[0] >= self::REPEAT));
            usort($loops, fn ($a, $b) => $b[1] <=> $a[1]);

            $slowConnect = self::$connectMs >= $limits['query_ms'];
            if ($pageMs < $limits['page_ms'] && $worst < $limits['query_ms'] && ! $slowConnect) {
                return;
            }

            $req = request();
            $route = $req->route()?->uri() ?? $req->path();
            $what = $req->method() . ' /' . ltrim($route, '/');
            $user = self::user();

            $lines = [];
            foreach (self::$top as $i => [$ms, $sql, $where]) {
                $lines[] = ($i + 1) . '. ' . self::ms($ms) . ($ms >= $limits['query_ms'] ? ' (slow)' : '') . ' — ' . SlackAlert::clean($sql, 400) . ($where ? ' — at ' . $where : '');
            }
            $loopLines = [];
            foreach (array_slice($loops, 0, 3) as [$n, $ms, $sql, $where]) {
                $loopLines[] = 'Ran ' . number_format($n) . '× = ' . self::ms($ms) . ' — ' . SlackAlert::clean($sql, 300) . ($where ? ' — at ' . $where : '') . ' (query in a loop: load it once / eager-load)';
            }
            $outside = $pageMs - self::$dbMs - self::$connectMs;
            $loopMs = array_sum(array_column($loops, 1));
            $cause = match (true) {
                $slowConnect => 'Opening the database connection took ' . self::ms(self::$connectMs) . ' (no query was slow): the database server or network was busy — check MySQL load, max_connections, skip_name_resolve.',
                $worst >= $limits['query_ms'] => 'Slow query: ' . self::ms($worst) . ' in one query.',
                $outside > self::$dbMs => 'Most time (' . self::ms($outside) . ') was outside the database: PHP work, an external API, a file or e-mail call.',
                $loopMs > self::$dbMs / 2 => 'Repeated queries (N+1): ' . self::ms($loopMs) . ' of the database time.',
                default => 'Database time spread over ' . number_format(self::$count) . ' queries.',
            };

            $connect = self::$connectMs >= 50 ? ', connect ' . self::ms(self::$connectMs) : '';
            $summary = $what . ' took ' . self::ms($pageMs) . ' (database ' . self::ms(self::$dbMs) . ' in ' . number_format(self::$count) . ' queries' . $connect . '). ' . $cause;
            $detail = "Slowest queries:\n" . ($lines ? implode("\n", $lines) : '(none over 50 ms)') . ($loopLines ? "\n\nRepeated queries:\n" . implode("\n", $loopLines) : '');

            // Error Log: one ticket per page (or per slow query / slow connect), every time it is slow adds history
            if ($slowConnect && $worst < $limits['query_ms']) {
                ErrorLogRecorder::slow('Slow DB connection', 'connect|' . DB::getDefaultConnection(), $summary, $detail);
            } else {
                ErrorLogRecorder::slow(
                    $worst >= $limits['query_ms'] ? 'Slow query' : 'Slow page',
                    $worst >= $limits['query_ms'] ? 'query|' . ErrorLogRecorder::normalise(self::$top[0][1]) : 'page|' . $what,
                    $summary . ($worst >= $limits['query_ms'] ? "\nQuery: " . self::$top[0][1] : ''),
                    $detail,
                    $worst >= $limits['query_ms'] ? self::$top[0][2] : null,
                );
            }

            if (! Cache::store(config('cache.internal'))->add('slack_slow_' . md5($what), 1, self::DEDUPE_SECONDS)) {
                return;
            }
            if (! SlackAlert::enabled('slow')) {
                return;
            }
            // already after the response: send now (a callback added while terminating would never run)
            SlackAlert::send('slow', implode("\n", array_filter([
                ':turtle: *' . config('app.name') . '* (' . config('app.env') . ') — slow page `' . $what . '` *' . self::ms($pageMs) . '*',
                'Database: ' . self::ms(self::$dbMs) . ' in ' . number_format(self::$count) . ' queries' . $connect . ' · outside database: ' . self::ms(max(0, $outside)),
                'Cause: ' . $cause,
                'Page: ' . SlackAlert::clean($req->fullUrl(), 300),
                $user,
                $lines ? "*Slowest queries:*\n" . implode("\n", $lines) : null,
                $loopLines ? "*Repeated queries:*\n" . implode("\n", $loopLines) : null,
                'Time: ' . now()->format('d-m-Y H:i:s T') . ' · limits: page ' . self::ms($limits['page_ms']) . ', query ' . self::ms($limits['query_ms']),
            ])));
        } catch (Throwable) {
        } finally {
            self::$busy = false;
        }
    }

    /** A queue job or command ran one slow query: report it at once (a worker never "finishes" a request). */
    private static function slowQueryNow(string $sql, float $ms, ?string $where, ?string $connection): void
    {
        self::$busy = true;
        try {
            $job = 'artisan ' . implode(' ', array_slice($_SERVER['argv'] ?? [], 1));
            $norm = ErrorLogRecorder::normalise($sql);
            ErrorLogRecorder::slow('Slow query', 'query|' . $norm,
                'Query took ' . self::ms($ms) . ' in ' . $job . "\nQuery: " . $sql, 'Connection: ' . $connection, $where);

            if (! Cache::store(config('cache.internal'))->add('slack_slow_' . md5($norm), 1, self::DEDUPE_SECONDS)) {
                return;
            }
            SlackAlert::later('slow', fn () => ':turtle: *' . config('app.name') . '* (' . config('app.env') . ') — slow query *' . self::ms($ms) . '*'
                . "\nIn: `" . SlackAlert::clean($job, 200) . '`'
                . "\nQuery: " . SlackAlert::clean($sql, 1200)
                . ($where ? "\nAt: `" . $where . '`' : '')
                . "\nTime: " . now()->format('d-m-Y H:i:s T'));
        } catch (Throwable) {
        } finally {
            self::$busy = false;
        }
    }

    /** The project file and line that ran the query (first frame outside vendor), or the Blade view it came from. */
    private static function where(): ?string
    {
        $base = base_path() . DIRECTORY_SEPARATOR;
        $views = storage_path('framework' . DIRECTORY_SEPARATOR . 'views');
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 60) as $f) {
            $file = $f['file'] ?? '';
            if (str_starts_with($file, $views)) {
                // compiled views end with /**PATH resources/views/... ENDPATH**/
                $tail = @file_get_contents($file, false, null, max(0, (int) @filesize($file) - 400));
                return preg_match('#/\*\*PATH (.+?) ENDPATH\*\*/#', (string) $tail, $m)
                    ? 'view ' . str_replace($base, '', $m[1]) : 'a Blade view';
            }
            if (str_starts_with($file, $base) && ! str_starts_with($file, $base . 'vendor' . DIRECTORY_SEPARATOR) && ! str_ends_with($file, 'SlowQueryWatcher.php')) {
                return str_replace($base, '', $file) . ':' . ($f['line'] ?? 0);
            }
        }

        return null;
    }

    private static function user(): ?string
    {
        try {
            if ($u = auth()->user()) {
                $company = \App\Models\Master\Company::withoutGlobalScopes()->whereKey($u->company_id)->value('name');

                return 'User: ' . $u->email . ' · Company: ' . SlackAlert::clean($company ?: '-', 120) . ' (#' . ($u->company_id ?? '-') . ')';
            }
        } catch (Throwable) {
        }

        return null;
    }

    private static function ms(float $ms): string
    {
        return $ms >= 1000 ? number_format($ms / 1000, 1) . ' s' : number_format($ms) . ' ms';
    }
}
