<?php

namespace App\Services\Support;

use App\Models\Support\ErrorLog;
use App\Models\Support\ErrorLogOccurrence;
use App\Services\SlackAlert;
use Illuminate\Support\Facades\DB;
use Throwable;
use WeakMap;

/**
 * Admin > Error Log. Every server error is filed as one ticket per distinct issue: the same issue again (even after it was resolved)
 * adds a history row and bumps the count instead of making a new ticket. A resolved issue that comes back is reopened.
 * Best-effort like SlackAlert: a failure here must never break the page or hide the original error.
 */
class ErrorLogRecorder
{
    /** History rows kept per issue; the count keeps going up past this. */
    private const KEEP_HISTORY = 1000;

    private static bool $busy = false;

    /** Laravel reports one error twice (the handler, then its own log line): file it once. */
    private static ?WeakMap $seen = null;

    public static function exception(Throwable $e, ?string $job = null): void
    {
        if (self::$busy || SlackAlert::ignorable($e)) {
            return;
        }
        try {
            self::$seen ??= new WeakMap();
            if (isset(self::$seen[$e])) {
                return;
            }
            self::$seen[$e] = true;

            [$file, $line] = self::appFrame(array_merge([['file' => $e->getFile(), 'line' => $e->getLine()]], $e->getTrace()));
            $message = mb_substr($e->getMessage() ?: '(no message)', 0, 5000);

            self::file([
                'level' => 'error',
                'exception_class' => get_class($e),
                'message' => $message,
                'file' => $file,
                'line' => $line,
                'trace' => mb_substr($e->getTraceAsString(), 0, 20000),
            ], self::where($job));
        } catch (Throwable) {
        }
    }

    /** Errors the code catches and logs itself (Log::error … emergency) without an exception object. */
    public static function message(string $level, string $message): void
    {
        if (self::$busy || !in_array($level, ['error', 'critical', 'alert', 'emergency'], true)) {
            return;
        }
        try {
            $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 40);
            // skip the logger plumbing: this class and the listener that called it
            $trace = array_values(array_filter($trace, fn ($f) => !str_contains($f['file'] ?? '', 'ErrorLogRecorder.php')
                && !str_contains($f['file'] ?? '', 'AppServiceProvider.php')));
            [$file, $line] = self::appFrame($trace);

            self::file([
                'level' => $level,
                'exception_class' => null,
                'message' => mb_substr($message ?: '(no message)', 0, 5000),
                'file' => $file,
                'line' => $line,
                'trace' => null,
            ], self::where(null));
        } catch (Throwable) {
        }
    }

    /**
     * A slow page or slow query from SlowQueryWatcher: $key groups it (the page, or the query with values blanked), the summary is
     * the message and $detail (slowest / repeated queries) goes where an exception's stack trace would.
     */
    public static function slow(string $kind, string $key, string $summary, string $detail, ?string $where = null): void
    {
        try {
            [$file, $line] = $where && preg_match('/^(.+):(\d+)$/', $where, $m) ? [$m[1], (int) $m[2]] : [$where, null];
            self::file([
                'level' => 'slow',
                'exception_class' => $kind,
                'message' => mb_substr($summary, 0, 5000),
                'file' => $file ? mb_substr($file, 0, 500) : null,
                'line' => $line,
                'trace' => mb_substr($detail, 0, 20000),
            ], self::where(null), md5('slow|' . $kind . '|' . $key), true);   // already after the response
        } catch (Throwable) {
        }
    }

    /** Find or open the issue, add the history row. The write runs after the response in a web request. */
    private static function file(array $issue, array $occurrence, ?string $fingerprint = null, bool $now = false): void
    {
        $issue['fingerprint'] = $fingerprint ?? md5(($issue['exception_class'] ?? 'log:' . $issue['level']) . '|' . $issue['file'] . ':' . $issue['line'] . '|' . self::normalise($issue['message']));

        $run = function () use ($issue, $occurrence) {
            if (self::$busy) {
                return;
            }
            self::$busy = true;
            try {
                $now = now();
                $log = ErrorLog::where('fingerprint', $issue['fingerprint'])->first();
                if (!$log) {
                    try {
                        $log = ErrorLog::create($issue + ['status' => 'open', 'occurrences' => 0, 'first_seen_at' => $now, 'last_seen_at' => $now]);
                    } catch (\Illuminate\Database\UniqueConstraintViolationException) {
                        // another request filed the same issue a moment ago
                        $log = ErrorLog::where('fingerprint', $issue['fingerprint'])->firstOrFail();
                    }
                }

                $changes = [
                    'occurrences' => DB::raw('occurrences + 1'),
                    'last_seen_at' => $now,
                    'message' => $issue['message'],     // latest wording (ids, amounts) of the same issue
                ];
                if ($issue['trace']) {
                    $changes['trace'] = $issue['trace'];
                }
                if ($issue['file']) {
                    $changes += ['file' => $issue['file'], 'line' => $issue['line']];   // a slow query can be run from another place
                }
                if ($log->status === 'resolved' && $log->occurrences > 0) {
                    // it was fixed but came back: same ticket, back to Open, marked as recurred
                    $changes += ['status' => 'open', 'recurred_count' => DB::raw('recurred_count + 1'), 'recurred_at' => $now, 'resolved_at' => null, 'resolved_by' => null];
                }
                ErrorLog::whereKey($log->id)->update($changes);

                ErrorLogOccurrence::create($occurrence + ['error_log_id' => $log->id, 'occurred_at' => $now]);

                if (($log->occurrences + 1) % 100 === 0) {
                    $cut = ErrorLogOccurrence::where('error_log_id', $log->id)->orderByDesc('id')->skip(self::KEEP_HISTORY)->value('id');
                    if ($cut) {
                        ErrorLogOccurrence::where('error_log_id', $log->id)->where('id', '<=', $cut)->delete();
                    }
                }
            } catch (Throwable) {
            } finally {
                self::$busy = false;
            }
        };

        if ($now || app()->runningInConsole()) {
            $run();     // queue workers never "terminate" between jobs; a callback added while terminating would never run
        } else {
            app()->terminating($run);
        }
    }

    /** Who and where, read now — the request and login are gone by the time the deferred write runs. */
    private static function where(?string $job): array
    {
        $out = ['company_id' => null, 'user_id' => null, 'method' => null, 'url' => null, 'ip' => null];
        try {
            if ($u = auth()->user()) {
                $out['company_id'] = $u->company_id ?? null;
                $out['user_id'] = $u->id;
            }
        } catch (Throwable) {
        }
        if ($job) {
            $out['method'] = 'JOB';
            $out['url'] = mb_substr($job, 0, 2000);
        } elseif (app()->runningInConsole()) {
            $out['method'] = 'CLI';
            $out['url'] = mb_substr('artisan ' . implode(' ', array_slice($_SERVER['argv'] ?? [], 1)), 0, 2000);
        } elseif ($req = request()) {
            $out['method'] = $req->method();
            $out['url'] = mb_substr($req->fullUrl(), 0, 2000);
            $out['ip'] = $req->ip();
        }

        return $out;
    }

    /** First frame in the project's own code (not vendor), so all SQL errors are not filed under Connection.php. */
    private static function appFrame(array $frames): array
    {
        $base = base_path() . DIRECTORY_SEPARATOR;
        $first = null;
        foreach ($frames as $f) {
            $file = $f['file'] ?? null;
            if (!$file) {
                continue;
            }
            $first ??= $f;
            if (str_starts_with($file, $base) && !str_starts_with($file, $base . 'vendor' . DIRECTORY_SEPARATOR)) {
                return [str_replace($base, '', $file), (int) ($f['line'] ?? 0)];
            }
        }

        return $first ? [str_replace($base, '', $first['file']), (int) ($first['line'] ?? 0)] : [null, null];
    }

    /** Same issue, different ids/amounts/names: blank numbers and quoted values before hashing. */
    public static function normalise(string $message): string
    {
        $m = preg_replace("/'[^']*'|\"[^\"]*\"|`[^`]*`/", '?', $message);
        $m = preg_replace('/\b[0-9a-f]{8}-[0-9a-f-]{27}\b/i', 'U', $m);
        $m = preg_replace('/\d+(\.\d+)?/', 'N', $m);

        return mb_substr(preg_replace('/\s+/', ' ', $m), 0, 500);
    }
}
