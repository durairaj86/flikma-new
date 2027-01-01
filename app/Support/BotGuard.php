<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Keeps bots off the public forms (signup, website contact) without any third-party captcha. Four checks:
 *  - honeypot: a field people never see or tab into (partials/bot-guard); anything typed there is a bot
 *  - fill time: an encrypted "form shown at" stamp; a submit faster than MIN_SECONDS is a script
 *  - rate: per IP and form, every POST counts (refused ones too)
 *  - junk: links or random-case gibberish in name fields, a throwaway email domain, a message stuffed with links
 * Routes use the bot.guard:<form> middleware (App\Http\Middleware\BotGuardForms); the view includes the partial.
 * A refused post gets one generic message and is logged — the reason is never shown.
 */
class BotGuard
{
    public const HONEYPOT = 'website';

    public const STAMP = '_fk_shown';

    /** Seconds a real person needs at least to fill the form. */
    public const MIN_SECONDS = 3;

    /** A stamp older than this (a tab left open overnight) is renewed, the person just sends again. */
    private const MAX_AGE = 12 * 3600;

    /** Per form: [attempts, per seconds] for one IP; name fields checked for junk; message fields checked for links. */
    private const FORMS = [
        'register' => ['limit' => [8, 3600], 'names' => ['name', 'company_name'], 'texts' => []],
        'contact' => ['limit' => [5, 600], 'names' => ['name', 'company'], 'texts' => ['message']],
    ];

    private const DISPOSABLE_DOMAINS = [
        'mailinator.com', 'guerrillamail.com', 'guerrillamail.net', 'sharklasers.com', 'grr.la', '10minutemail.com',
        'yopmail.com', 'tempmail.com', 'temp-mail.org', 'temp-mail.io', 'trashmail.com', 'getnada.com', 'dispostable.com',
        'maildrop.cc', 'throwawaymail.com', 'fakeinbox.com', 'mailnesia.com', 'mohmal.com', 'emailondeck.com', 'tempail.com',
    ];

    /** The encrypted stamp the form carries: which form, and when it was shown. */
    public static function stamp(string $form): string
    {
        return Crypt::encryptString($form . '|' . time());
    }

    /**
     * Why this post looks like a bot, or null when it passes. Counts the attempt towards the rate limit.
     */
    public static function check(Request $request, string $form): ?string
    {
        $config = self::FORMS[$form] ?? null;
        if (! $config) {
            return null;
        }

        [$limit, $seconds] = $config['limit'];
        $key = 'bot-guard:' . $form . ':' . $request->ip();
        if (RateLimiter::tooManyAttempts($key, $limit)) {
            return 'rate limit';
        }
        RateLimiter::hit($key, $seconds);

        if (filled($request->input(self::HONEYPOT))) {
            return 'honeypot filled';
        }

        try {
            [$stampForm, $shownAt] = explode('|', Crypt::decryptString((string) $request->input(self::STAMP)), 2) + [null, null];
        } catch (\Throwable) {
            return 'stamp missing or invalid';
        }
        if ($stampForm !== $form) {
            return 'stamp from another form';
        }
        $age = time() - (int) $shownAt;
        if ($age < self::MIN_SECONDS) {
            return 'submitted after ' . $age . 's';
        }
        if ($age > self::MAX_AGE) {
            return 'stamp expired';
        }

        foreach ($config['names'] as $field) {
            $value = (string) $request->input($field);
            if (self::hasLink($value)) {
                return 'link in ' . $field;
            }
            if (self::gibberish($value)) {
                return 'gibberish in ' . $field;
            }
        }
        foreach ($config['texts'] as $field) {
            if (preg_match_all('~https?://|www\.~i', (string) $request->input($field)) >= 3) {
                return 'links in ' . $field;
            }
        }

        $domain = strtolower(substr(strrchr((string) $request->input('email'), '@') ?: '', 1));
        if ($domain !== '' && in_array($domain, self::DISPOSABLE_DOMAINS, true)) {
            return 'disposable email';
        }

        return null;
    }

    private static function hasLink(string $value): bool
    {
        return (bool) preg_match('~https?://|www\.|<a\s|\[url~i', $value);
    }

    /**
     * Random-case strings bots type ("rKjHgTfDsQ"): a long letters-only word whose case flips on more than half its letters.
     * Real names flip a few times at most ("AbdulRahmanAlHarbi", "DHLExpress"), all-caps never.
     */
    private static function gibberish(string $value): bool
    {
        foreach (preg_split('/\s+/', trim($value)) as $word) {
            if (! preg_match('/^[A-Za-z]{8,}$/', $word)) {
                continue;
            }
            $flips = 0;
            for ($i = 1, $n = strlen($word); $i < $n; $i++) {
                $flips += ctype_upper($word[$i]) !== ctype_upper($word[$i - 1]) ? 1 : 0;
            }
            if ($flips / strlen($word) > 0.5) {
                return true;
            }
        }

        return false;
    }
}
