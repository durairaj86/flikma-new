<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Server health, checked every 5 minutes by `monitor:health`: the site answering, the database answering, CPU, memory,
 * disk space. A problem is reported to Slack once when it starts, again
 * every hour while it lasts, and once when it clears. The state lives in a file, not the database — the database is one of
 * the things being watched.
 *
 * It can only report while the server is alive. If the whole host is down, only a monitor outside it can tell you
 * (UptimeRobot, Better Stack … pointed at /up).
 */
class ServerHealth
{
    private const REMIND_AFTER = 3600;

    /** Run every check. $notify = false just returns the readings (the admin "check now" button). */
    public static function run(bool $notify = true): array
    {
        $cfg = SlackAlert::monitor();
        $r = [];

        // each check on its own: a function the host blocks (/proc, sleep …) must never take the others down
        $safe = fn (callable $check, array $fallback = ['value' => null, 'bad' => false, 'needs' => 1]) => (function () use ($check, $fallback) {
            try {
                return $check();
            } catch (Throwable) {
                return $fallback;
            }
        })();
        $num = fn (callable $read, int $limit, bool $above, int $needs) => $safe(function () use ($read, $limit, $above, $needs) {
            $v = $read();

            return ['value' => $v, 'bad' => $v !== null && ($above ? $v >= $limit : $v <= $limit), 'limit' => $limit, 'needs' => $needs];
        });

        $r['site'] = $safe(fn () => self::site());
        $r['database'] = $safe(fn () => self::database());
        $r['cpu'] = $num(fn () => self::cpu(), $cfg['cpu'], true, 2);   // two checks in a row = ~10 min busy
        $r['memory'] = $num(fn () => self::memory(), $cfg['memory'], true, 2);
        $r['disk'] = $num(fn () => self::diskFree(), $cfg['disk'], false, 1);

        if ($notify) {
            self::notify($r);
        }

        return $r;
    }

    // ───────────────────────── checks ─────────────────────────

    private static function site(): array
    {
        if (app()->environment('local') || ! config('app.url')) {
            return ['value' => null, 'bad' => false, 'needs' => 1];
        }
        $url = rtrim(config('app.url'), '/') . '/up';
        for ($try = 0; $try < 2; $try++) {
            try {
                $res = Http::timeout(10)->connectTimeout(5)->withoutVerifying()->get($url);
                if ($res->successful()) {
                    return ['value' => 'up', 'bad' => false, 'needs' => 1];
                }
                $why = 'HTTP ' . $res->status();
            } catch (Throwable $e) {
                $why = mb_substr($e->getMessage(), 0, 160);
            }
            if ($try === 0) {
                sleep(5);   // one retry: a single dropped request is not an outage
            }
        }

        return ['value' => 'down', 'bad' => true, 'needs' => 1, 'why' => "{$url} → {$why}"];
    }

    private static function database(): array
    {
        try {
            DB::select('select 1');

            return ['value' => 'up', 'bad' => false, 'needs' => 1];
        } catch (Throwable $e) {
            return ['value' => 'down', 'bad' => true, 'needs' => 1, 'why' => mb_substr($e->getMessage(), 0, 200)];
        }
    }

    /** CPU busy % over two seconds, from /proc/stat; the 1-minute load average ÷ cores when /proc is not readable. */
    private static function cpu(): ?float
    {
        $a = self::cpuTimes();
        if ($a) {
            sleep(2);
            $b = self::cpuTimes();
            if ($b && ($b[1] - $a[1]) > 0) {
                return round(100 * (1 - ($b[0] - $a[0]) / ($b[1] - $a[1])), 1);
            }
        }
        if (function_exists('sys_getloadavg') && ($load = @sys_getloadavg())) {
            return round(min(100, 100 * $load[0] / max(1, self::cores())), 1);
        }

        return null;
    }

    /** [idle, total] jiffies, or null. */
    private static function cpuTimes(): ?array
    {
        $line = @file('/proc/stat', FILE_IGNORE_NEW_LINES)[0] ?? null;
        if (! $line || ! str_starts_with($line, 'cpu ')) {
            return null;
        }
        $n = array_map('intval', preg_split('/\s+/', trim(substr($line, 4))));

        return [($n[3] ?? 0) + ($n[4] ?? 0), array_sum(array_slice($n, 0, 8))];
    }

    private static function cores(): int
    {
        $info = @file_get_contents('/proc/cpuinfo');

        return max(1, $info ? preg_match_all('/^processor\s*:/m', $info) : 1);
    }

    private static function memory(): ?float
    {
        $m = @file_get_contents('/proc/meminfo');
        if (! $m || ! preg_match('/MemTotal:\s+(\d+)/', $m, $t) || ! preg_match('/MemAvailable:\s+(\d+)/', $m, $a) || ! (int) $t[1]) {
            return null;
        }

        return round(100 * (1 - $a[1] / $t[1]), 1);
    }

    private static function diskFree(): ?float
    {
        $free = @disk_free_space(base_path());
        $total = @disk_total_space(base_path());

        return $free !== false && $total ? round(100 * $free / $total, 1) : null;
    }

    // ───────────────────────── alerting ─────────────────────────

    private static function notify(array $r): void
    {
        $file = storage_path('app/private/health-state.json');
        $state = json_decode((string) @file_get_contents($file), true) ?: [];
        $cfg = SlackAlert::monitor();
        $app = config('app.name') . ' (' . config('app.env') . ')';

        foreach ($r as $key => $c) {
            $channel = $c['channel'] ?? 'errors';
            $s = $state[$key] ?? ['bad_runs' => 0, 'alerted' => 0, 'last' => 0];
            if ($c['value'] === null && ! $c['bad']) {
                continue;   // cannot be measured here
            }
            if ($c['bad']) {
                $s['bad_runs']++;
                $due = $s['bad_runs'] >= ($c['needs'] ?? 1);
                if ($due && (! $s['alerted'] || time() - $s['last'] >= self::REMIND_AFTER)
                    && $cfg['enabled']
                    && SlackAlert::send($channel, self::message($key, $c, $app, (bool) $s['alerted']))) {
                    $s['alerted'] = 1;
                    $s['last'] = time();
                }
            } else {
                if ($s['alerted'] && SlackAlert::send($channel, ":white_check_mark: *{$app}* — " . self::label($key) . ' is back to normal' . self::reading($key, $c) . '.')) {
                    $s['alerted'] = 0;
                }
                if (! $s['alerted']) {
                    $s['bad_runs'] = 0;
                }
            }
            $state[$key] = $s;
        }
        @file_put_contents($file, json_encode($state), LOCK_EX);
    }

    private static function label(string $key): string
    {
        return ['site' => 'Site', 'database' => 'Database', 'cpu' => 'CPU', 'memory' => 'Memory', 'disk' => 'Disk space'][$key] ?? $key;
    }

    private static function reading(string $key, array $c): string
    {
        return match ($key) {
            'cpu', 'memory' => " ({$c['value']}%)",
            'disk' => " ({$c['value']}% free)",
            default => '',
        };
    }

    private static function message(string $key, array $c, string $app, bool $again): string
    {
        $head = ($again ? ':warning: *Still* — ' : ':rotating_light: ') . "*{$app}* — ";
        $time = "\nTime: " . now()->format('d-m-Y H:i:s T');

        return $head . match ($key) {
            'site' => 'SITE IS DOWN' . "\n" . ($c['why'] ?? ''),
            'database' => 'DATABASE IS NOT ANSWERING' . "\n" . ($c['why'] ?? ''),
            'cpu' => "high CPU: {$c['value']}% (alert at {$c['limit']}%, for 10+ minutes)",
            'memory' => "high memory: {$c['value']}% used (alert at {$c['limit']}%)",
            'disk' => "low disk space: {$c['value']}% free (alert at {$c['limit']}%)",
            default => $key,
        } . $time;
    }
}
