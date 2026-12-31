<?php

namespace App\Services;

use App\Models\Admin\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Slack alerts to the platform owner, set in Admin → Settings → Slack alerts: one webhook per channel
 * (server errors, new registrations, new enquiries). Every send is best-effort: a wrong URL or Slack being down
 * must never break the page or the sign-up that triggered it.
 */
class SlackAlert
{
    public const CHANNELS = [
        'errors' => ['Server errors', 'Unhandled exceptions and failed queue jobs'],
        'signups' => ['New registrations', 'A company signs up for the trial'],
        'enquiries' => ['New enquiries', 'Website contact form'],
        'backups' => ['Database backups', 'The result of the daily database backup (failures are always worth watching)'],
        'tickets' => ['Support tickets', 'A user raises a ticket (issue or suggestion) from the right bar'],
        'slow' => ['Slow queries', 'A page, job or database query that takes too long — with the queries that made it slow (the Server errors webhook can be reused)'],
    ];

    /** Slow query / slow page thresholds (Admin → Settings → Slack alerts → Slow queries), in milliseconds. */
    public const SLOW_DEFAULTS = ['query_ms' => 1000, 'page_ms' => 5000];

    /** Server health monitor defaults (Admin → Settings → Slack alerts → Server health). Alerts go to the Server errors channel. */
    public const MONITOR_DEFAULTS = ['enabled' => false, 'cpu' => 90, 'memory' => 90, 'disk' => 10];

    /** Same error is sent once per this many seconds, so a loop cannot flood the channel. */
    private const DEDUPE_SECONDS = 600;

    /**
     * Channel settings + monitor thresholds. A copy is kept in a file too: when the database is down (exactly when an alert
     * matters most) the webhook can no longer be read from it.
     */
    public static function settings(): array
    {
        try {
            return Cache::store(config('cache.internal'))->rememberForever('slack_alert_settings', function () {
                $saved = Setting::getGroup('alerts');
                $out = [];
                foreach (array_keys(self::CHANNELS) as $ch) {
                    $out[$ch] = [
                        'webhook' => (string) ($saved["alert_{$ch}_webhook"] ?? ''),
                        'enabled' => ($saved["alert_{$ch}_enabled"] ?? '0') === '1',
                    ];
                }
                $d = self::MONITOR_DEFAULTS;
                $out['_monitor'] = [
                    'enabled' => ($saved['alert_monitor_enabled'] ?? '0') === '1',
                    'cpu' => (int) ($saved['alert_monitor_cpu'] ?? $d['cpu']),
                    'memory' => (int) ($saved['alert_monitor_memory'] ?? $d['memory']),
                    'disk' => (int) ($saved['alert_monitor_disk'] ?? $d['disk']),
                ];
                $out['_slow'] = [
                    'query_ms' => (int) ($saved['alert_slow_query_ms'] ?? self::SLOW_DEFAULTS['query_ms']),
                    'page_ms' => (int) ($saved['alert_slow_page_ms'] ?? self::SLOW_DEFAULTS['page_ms']),
                ];
                @file_put_contents(self::fallbackFile(), json_encode($out), LOCK_EX);

                return $out;
            });
        } catch (Throwable) {
            $json = @file_get_contents(self::fallbackFile());

            return $json ? (json_decode($json, true) ?: []) : [];
        }
    }

    private static function fallbackFile(): string
    {
        $dir = storage_path('app/private');
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        return $dir . '/slack-alerts.json';
    }

    public static function monitor(): array
    {
        return (self::settings()['_monitor'] ?? []) + self::MONITOR_DEFAULTS;
    }

    public static function slowLimits(): array
    {
        return (self::settings()['_slow'] ?? []) + self::SLOW_DEFAULTS;
    }

    public static function forget(): void
    {
        Cache::store(config('cache.internal'))->forget('slack_alert_settings');
    }

    public static function validWebhook(?string $url): bool
    {
        return (bool) preg_match('#^https://hooks\.slack\.com/(services|workflows|triggers)/[A-Za-z0-9/_-]+$#', (string) $url);
    }

    public static function enabled(string $channel): bool
    {
        $c = self::settings()[$channel] ?? null;

        return $c && $c['enabled'] && self::validWebhook($c['webhook']);
    }

    /** Post $text (Slack mrkdwn) to a channel. Returns true when Slack accepted it. */
    public static function send(string $channel, string $text, bool $force = false): bool
    {
        try {
            $c = self::settings()[$channel] ?? null;
            if (! $c || ! self::validWebhook($c['webhook']) || (! $force && ! $c['enabled'])) {
                return false;
            }

            $res = Http::timeout(3)->connectTimeout(2)->post($c['webhook'], ['text' => mb_substr($text, 0, 3500)]);
            self::note($channel, $res->successful() ? null : 'Slack answered HTTP ' . $res->status() . ' ' . mb_substr($res->body(), 0, 60));

            return $res->successful();
        } catch (Throwable $e) {
            self::note($channel, mb_substr($e->getMessage(), 0, 120));

            return false;
        }
    }

    /** Last result per channel, shown in Admin → Settings: when Slack last accepted a message, or why it refused. */
    private static function note(string $channel, ?string $failure): void
    {
        try {
            Cache::store(config('cache.internal'))->forever("slack_last_{$channel}", ['at' => now()->format('d-m-Y H:i:s'), 'ok' => $failure === null, 'why' => $failure]);
        } catch (Throwable) {
        }
    }

    public static function last(string $channel): ?array
    {
        try {
            return Cache::store(config('cache.internal'))->get("slack_last_{$channel}");
        } catch (Throwable) {
            return null;
        }
    }

    /** Run the send after the response has gone out, so a slow Slack never slows a page. */
    public static function later(string $channel, callable $build): void
    {
        try {
            if (! self::enabled($channel)) {
                return;
            }
            $run = fn () => self::send($channel, (string) $build());
            if (app()->runningInConsole()) {
                $run();
            } else {
                app()->terminating($run);
            }
        } catch (Throwable) {
        }
    }

    // ───────────────────────── server errors ─────────────────────────

    public static function report(Throwable $e, ?string $job = null): void
    {
        $what = class_basename($e) . ': ' . mb_substr($e->getMessage(), 0, 80);
        try {
            if (! self::enabled('errors')) {
                self::decide($what, 'NOT sent — the Server errors channel is switched off or has no saved webhook URL');

                return;
            }
            if (self::ignorable($e)) {
                self::decide($what, 'not sent — this kind of error is skipped (not-found, validation, login …)');

                return;
            }
            $key = 'slack_err_' . md5(get_class($e) . $e->getFile() . $e->getLine());
            if (! Cache::store(config('cache.internal'))->add($key, 1, self::DEDUPE_SECONDS)) {
                // Laravel reports one error twice (the handler, then its own log line): do not let the second call
                // overwrite the "sending" note of the first with "already sent"
                $d = self::lastDecision();
                if (! ($d && $d['what'] === $what && time() - ($d['ts'] ?? 0) < 5 && str_contains($d['decision'], 'sending'))) {
                    self::decide($what, 'not sent — the same error was already sent in the last 10 minutes');
                }

                return;
            }
            self::decide($what, 'sending to Slack');
            self::later('errors', fn () => self::errorText($e, $job));
        } catch (Throwable $x) {
            self::decide($what, 'NOT sent — the alert code itself failed: ' . mb_substr($x->getMessage(), 0, 120));
        }
    }

    /** What the alert system did with the latest error, shown in Admin → Settings → Slack alerts. */
    private static function decide(string $what, string $decision): void
    {
        try {
            Cache::store(config('cache.internal'))->forever('slack_last_decision', ['ts' => time(), 'at' => now()->format('d-m-Y H:i:s'), 'what' => $what, 'decision' => $decision]);
        } catch (Throwable) {
        }
    }

    public static function lastDecision(): ?array
    {
        try {
            return Cache::store(config('cache.internal'))->get('slack_last_decision');
        } catch (Throwable) {
            return null;
        }
    }

    /** Forget the "already sent" mark of this error, so the admin test always goes out. */
    public static function allowAgain(Throwable $e): void
    {
        try {
            Cache::store(config('cache.internal'))->forget('slack_err_' . md5(get_class($e) . $e->getFile() . $e->getLine()));
        } catch (Throwable) {
        }
    }

    /**
     * Errors the code catches and logs itself (Log::error / critical / alert / emergency): the page shows a friendly message, so
     * nothing reaches the exception handler — but they are real failures (a ZATCA submission, a payment, a payroll run).
     */
    public static function logged(string $level, string $message, array $context = []): void
    {
        try {
            if (! in_array($level, ['error', 'critical', 'alert', 'emergency'], true) || ! self::enabled('errors')) {
                return;
            }
            $e = $context['exception'] ?? null;
            if ($e instanceof Throwable) {
                self::report($e);   // same dedupe as an unhandled error: the handler's own log line and this one send once

                return;
            }
            if (! Cache::store(config('cache.internal'))->add('slack_err_' . md5(substr($message, 0, 200)), 1, self::DEDUPE_SECONDS)) {
                return;
            }
            self::later('errors', fn () => ':red_circle: *' . config('app.name') . '* (' . config('app.env') . ') — logged ' . $level
                . "\n" . self::clean($message, 600)
                . (! app()->runningInConsole() && request() ? "\nRequest: `" . request()->method() . ' ' . request()->path() . '`' : '')
                . "\nTime: " . now()->format('d-m-Y H:i:s T'));
        } catch (Throwable) {
        }
    }

    public static function ignorable(Throwable $e): bool
    {
        if ($e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
            return $e->getStatusCode() < 500;       // 404, 403, 419, 429 … are the visitor's doing
        }

        return $e instanceof \Illuminate\Validation\ValidationException
            || $e instanceof \Illuminate\Auth\AuthenticationException
            || $e instanceof \Illuminate\Auth\Access\AuthorizationException
            || $e instanceof \Illuminate\Session\TokenMismatchException
            || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException
            || $e instanceof \Illuminate\Http\Exceptions\ThrottleRequestsException;
    }

    private static function errorText(Throwable $e, ?string $job): string
    {
        $where = ':red_circle: *' . config('app.name') . '* (' . config('app.env') . ') — ' . ($job ? "failed job `{$job}`" : 'server error');
        $lines = [$where, '`' . class_basename($e) . '` ' . self::clean($e->getMessage(), 400)];
        $lines[] = 'File: `' . str_replace(base_path() . DIRECTORY_SEPARATOR, '', $e->getFile()) . ':' . $e->getLine() . '`';
        if (! app()->runningInConsole() && ($req = request())) {
            $lines[] = 'Request: `' . $req->method() . ' ' . $req->path() . '`';
            try {
                if ($u = auth()->user()) {
                    $lines[] = 'User: ' . $u->email . ' (company ' . ($u->company_id ?? '-') . ')';
                }
            } catch (Throwable) {
            }
        }
        $lines[] = 'Time: ' . now()->format('d-m-Y H:i:s T');

        return implode("\n", $lines);
    }

    // ───────────────────────── sign-ups and enquiries ─────────────────────────

    public static function newSignup($user): void
    {
        self::later('signups', function () use ($user) {
            $company = \App\Models\Master\Company::find($user->company_id);

            return ':tada: *New registration* — ' . config('app.name')
                . "\nCompany: " . self::clean($company?->name ?? '-', 120) . ' (' . ($company?->country ?? '-') . ')'
                . "\nName: " . self::clean($user->name, 120)
                . "\nEmail: " . self::clean($user->email, 120)
                . "\nPhone: " . self::clean($company?->phone ?: '-', 60)
                . "\nTrial ends: " . ($company?->trial_ends_at ? $company->trial_ends_at->format('d-m-Y') : '-')
                . "\nTime: " . now()->format('d-m-Y H:i:s T');
        });
    }

    public static function newEnquiry($m): void
    {
        self::later('enquiries', fn () => ':incoming_envelope: *New enquiry* — ' . self::clean($m->interest ?: 'Contact form', 120)
            . "\nName: " . self::clean($m->name, 120)
            . "\nEmail: " . self::clean($m->email, 120)
            . "\nPhone: " . self::clean($m->phone ?: '-', 60)
            . "\n" . self::clean($m->message, 500)
            . "\nTime: " . now()->format('d-m-Y H:i:s T'));
    }

    /** Right bar "Raise a ticket": the ticket with its company, user, page and image links ($imageUrls: label => signed url). */
    public static function newTicket(\App\Models\Support\SupportTicket $ticket, array $context, array $imageUrls): void
    {
        self::later('tickets', fn () => ($ticket->type === 'issue' ? ':ladybug:' : ':bulb:')
            . ' *' . \App\Models\Support\SupportTicket::TYPES[$ticket->type] . ' ' . $ticket->number . '* — ' . self::clean($ticket->title, 150)
            . "\nCompany: " . self::clean($context['company'], 120) . ' (#' . $ticket->company_id . ')'
            . "\nUser: " . self::clean($context['user'], 120) . ' (' . self::clean($context['email'], 120) . ')'
            . "\n" . self::clean($ticket->description, 600)
            . "\nPage: " . self::clean($ticket->page_url, 300)
            . (count($ticket->error_details ?? []) ? "\nErrors: " . self::clean(implode(' | ', array_map(fn ($e) => ($e['kind'] ?? '') . ': ' . ($e['message'] ?? ''), array_slice($ticket->error_details, 0, 3))), 600) : '')
            . implode('', array_map(fn ($label, $url) => "\n" . $label . ': ' . $url, array_keys($imageUrls), $imageUrls))
            . "\nTime: " . now()->format('d-m-Y H:i:s T'));
    }

    // ───────────────────────── database backup ─────────────────────────

    /** The daily db:backup result: file, size and counts when it worked, the reason when it did not. */
    public static function backupResult(bool $ok, array $info): void
    {
        self::later('backups', fn () => $ok
            ? ':floppy_disk: *Database backup OK* — ' . config('app.name') . ' (' . config('app.env') . ')'
                . "\nFile: `" . $info['file'] . '` (' . $info['size'] . ')'
                . "\n" . $info['tables'] . ' tables, ' . $info['rows'] . ' rows, ' . $info['seconds'] . ' s; keeping the newest ' . $info['kept']
                . "\nTime: " . now()->format('d-m-Y H:i:s T')
            : ':red_circle: *Database backup FAILED* — ' . config('app.name') . ' (' . config('app.env') . ')'
                . "\n" . self::clean($info['error'] ?? '', 400)
                . "\nTime: " . now()->format('d-m-Y H:i:s T'));
    }

    /** One line of plain text: no markup that Slack would turn into mentions or links. */
    public static function clean(?string $s, int $max): string
    {
        $s = trim(preg_replace('/\s+/', ' ', (string) $s));
        $s = str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], $s);
        $s = preg_replace('/(password|passwd|token|secret|api[_-]?key)(["\'=:\s]+)[^\s,;&"\']+/i', '$1$2[hidden]', $s);

        return mb_substr($s, 0, $max);
    }
}
