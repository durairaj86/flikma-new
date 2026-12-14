<?php

namespace App\Services\Mail;

use Illuminate\Support\Facades\DB;

/**
 * Settings › Auto Mail Detect: the company's mailbox and what may be read from it.
 * Stored as one JSON column on the company, like the CRM and Finance settings; empty = detection is off.
 */
class MailSettings
{
    public const ON_OFF = ['off' => 'Off', 'on' => 'On'];

    public const PROVIDERS = [
        'outlook' => 'Outlook / Microsoft 365',
        'gmail' => 'Gmail',
        'zoho' => 'Zoho Mail',
        'imap' => 'Other IMAP',
    ];

    public const AUTH_TYPES = [
        'password' => 'Password / app password',
        'oauth' => 'OAuth2 (refresh token)',
    ];

    public const HINTS = [
        'outlook' => 'Uses Microsoft Graph. Create an app registration with the Mail.Read application permission and admin consent.',
        'gmail' => 'Uses IMAP. For a password use a Google app password; OAuth2 needs a Google Cloud OAuth client with the mail scope.',
        'zoho' => 'Uses IMAP. For a password use a Zoho app-specific password; OAuth2 needs a Zoho client with the ZOHOMAIL.PROTOCOL.IMAP scope.',
        'imap' => 'Any IMAP server. Use SSL/TLS on port 993 or STARTTLS on port 143.',
    ];

    public const ENCRYPTIONS = [
        'ssl' => 'SSL/TLS',
        'tls' => 'STARTTLS',
        'none' => 'None',
    ];

    /** Server defaults filled in when the user leaves them blank. */
    public const PRESETS = [
        'outlook' => [],
        'gmail' => [
            'imap_host' => 'imap.gmail.com',
            'imap_port' => 993,
            'imap_encryption' => 'ssl',
            'oauth_token_url' => 'https://oauth2.googleapis.com/token',
            'oauth_scope' => 'https://mail.google.com/',
        ],
        'zoho' => [
            'imap_host' => 'imap.zoho.com',
            'imap_port' => 993,
            'imap_encryption' => 'ssl',
            'oauth_token_url' => 'https://accounts.zoho.com/oauth/v2/token',
            'oauth_scope' => 'ZOHOMAIL.PROTOCOL.IMAP',
        ],
        'imap' => [
            'imap_host' => '',
            'imap_port' => 993,
            'imap_encryption' => 'ssl',
            'oauth_token_url' => '',
            'oauth_scope' => '',
        ],
    ];

    public const DEFAULTS = [
        'provider' => 'outlook',          // outlook, gmail, zoho or imap
        'auth_type' => 'password',        // password (app password) or oauth (refresh token)
        'mailbox' => '',                  // the mailbox that is read
        'extra_mailboxes' => [],          // more mailboxes of the same Outlook app, each read on its own (Outlook only)
        'sender_filter' => [],            // only emails from these senders are read (an address or @domain); empty = any sender
        'tenant_id' => '',                // Outlook only
        'client_id' => '',                // Outlook app registration
        'client_secret' => '',            // Outlook app registration
        'imap_host' => '',
        'imap_port' => 993,
        'imap_encryption' => 'ssl',
        'imap_username' => '',
        'imap_password' => '',
        'imap_validate_cert' => 'on',
        'oauth_client_id' => '',
        'oauth_client_secret' => '',
        'oauth_refresh_token' => '',
        'oauth_token_url' => '',
        'oauth_scope' => '',
        'folder' => 'inbox',
        'read_enquiry' => 'off',          // every new email becomes an enquiry in Pending (draft)
        'read_supplier_invoice' => 'off', // invoice emails become draft supplier invoices
        'read_carrier_rate' => 'off',     // an agent's rate email becomes a carrier rate (to confirm) on its enquiry
        'read_quotation_reply' => 'off',  // a customer's answer to a quotation is stored on it (to apply or dismiss)
        'ai_analyse' => 'on',             // the AI reads each email and decides what it is and what it says (rules are used when the AI is unavailable)
        'mark_as_read' => 'on',           // mark processed emails as read in the mailbox
        'default_activity_id' => null,    // department of an auto-generated enquiry
        'default_supplier_id' => null,    // used when the sender is not a known supplier
        'last_run_at' => null,
        'last_result' => null,
    ];

    /** Settings of a company, defaults filled in (read once per request). */
    private static array $cache = [];

    public static function all(?int $companyId = null): array
    {
        $companyId ??= (int) companyId();
        if (!$companyId) {
            return self::withProviderDefaults(self::DEFAULTS);
        }
        if (!isset(self::$cache[$companyId])) {
            $saved = json_decode((string) DB::table('companies')->where('id', $companyId)->value('mail_settings'), true);
            self::$cache[$companyId] = self::withProviderDefaults(
                array_merge(self::DEFAULTS, array_intersect_key(is_array($saved) ? $saved : [], self::DEFAULTS))
            );
        }

        return self::$cache[$companyId];
    }

    public static function get(string $key, ?int $companyId = null)
    {
        return self::all($companyId)[$key] ?? self::DEFAULTS[$key] ?? null;
    }

    public static function save(array $values, ?int $companyId = null): void
    {
        $companyId ??= (int) companyId();
        if (!$companyId) {
            return;
        }
        $settings = self::withProviderDefaults(array_merge(self::all($companyId), $values));
        $settings = array_intersect_key($settings, self::DEFAULTS);
        DB::table('companies')->where('id', $companyId)
            ->update(['mail_settings' => json_encode($settings, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)]);
        self::$cache[$companyId] = $settings;
    }

    /** Remember the last detection run (shown on the settings page). */
    public static function rememberRun(int $companyId, array $summary): void
    {
        self::save([
            'last_run_at' => now()->toDateTimeString(),
            'last_result' => $summary,
        ], $companyId);
    }

    public static function provider(array $settings): string
    {
        $provider = strtolower(trim((string) ($settings['provider'] ?? 'outlook')));
        $provider = $provider === 'graph' ? 'outlook' : $provider;

        return isset(self::PROVIDERS[$provider]) ? $provider : 'outlook';
    }

    public static function authType(array $settings): string
    {
        return ($settings['auth_type'] ?? 'password') === 'oauth' ? 'oauth' : 'password';
    }

    /** Fill the preset host / port / token URL and sensible defaults without overwriting user values. */
    public static function withProviderDefaults(array $settings): array
    {
        $settings = array_merge(self::DEFAULTS, $settings);
        $settings['provider'] = self::provider($settings);
        $settings['auth_type'] = self::authType($settings);
        $settings['imap_encryption'] = isset(self::ENCRYPTIONS[(string) $settings['imap_encryption']])
            ? (string) $settings['imap_encryption']
            : 'ssl';
        $settings['imap_validate_cert'] = in_array($settings['imap_validate_cert'] ?? 'on', ['on', '1', 1, true], true) ? 'on' : 'off';
        $settings['folder'] = trim((string) ($settings['folder'] ?? '')) ?: 'inbox';
        $settings['imap_port'] = (int) ($settings['imap_port'] ?? 0) ?: ($settings['imap_encryption'] === 'ssl' ? 993 : 143);

        if ($settings['provider'] !== 'outlook') {
            foreach (self::PRESETS[$settings['provider']] ?? [] as $key => $value) {
                if (blank($settings[$key] ?? null)) {
                    $settings[$key] = $value;
                }
            }
            if (blank($settings['imap_username'] ?? null)) {
                $settings['imap_username'] = (string) ($settings['mailbox'] ?? '');
            }
        }

        return $settings;
    }

    /** Every mailbox that is read, the main one first, without repeats. Only Outlook (Graph) reads more than one. */
    public static function mailboxes(array $settings): array
    {
        $list = [strtolower(trim((string) ($settings['mailbox'] ?? '')))];
        if (self::provider($settings) === 'outlook') {
            foreach ((array) ($settings['extra_mailboxes'] ?? []) as $extra) {
                $list[] = strtolower(trim((string) $extra));
            }
        }

        return array_values(array_unique(array_filter($list, fn ($m) => $m !== '' && filter_var($m, FILTER_VALIDATE_EMAIL))));
    }

    /** Senders that may be read: an address or "@domain.com". Empty list = everybody. */
    public static function senders(array $settings): array
    {
        return array_values(array_unique(array_filter(array_map(
            fn ($s) => strtolower(trim((string) $s)),
            (array) ($settings['sender_filter'] ?? [])
        ))));
    }

    public static function senderAllowed(array $settings, ?string $email): bool
    {
        $senders = self::senders($settings);
        if (!$senders) {
            return true;
        }
        $email = strtolower(trim((string) $email));
        $domain = strpos($email, '@') !== false ? substr($email, strpos($email, '@')) : '';
        foreach ($senders as $allowed) {
            if ($allowed === $email || ($allowed[0] === '@' && $allowed === $domain)) {
                return true;
            }
        }

        return false;
    }

    public static function isEnabled(array $settings): bool
    {
        return ($settings['read_enquiry'] ?? 'off') === 'on' || ($settings['read_supplier_invoice'] ?? 'off') === 'on' || ($settings['read_carrier_rate'] ?? 'off') === 'on' || ($settings['read_quotation_reply'] ?? 'off') === 'on';
    }

    public static function isConfigured(array $settings): bool
    {
        $settings = self::withProviderDefaults($settings);

        if (blank($settings['mailbox'] ?? null)) {
            return false;
        }

        if ($settings['provider'] === 'outlook') {
            return filled($settings['tenant_id'] ?? null)
                && filled($settings['client_id'] ?? null)
                && filled($settings['client_secret'] ?? null);
        }

        if (blank($settings['imap_host'] ?? null)) {
            return false;
        }

        if (self::authType($settings) === 'oauth') {
            return filled($settings['oauth_client_id'] ?? null)
                && filled($settings['oauth_client_secret'] ?? null)
                && filled($settings['oauth_refresh_token'] ?? null)
                && filled($settings['oauth_token_url'] ?? null);
        }

        return filled($settings['imap_password'] ?? null);
    }
}
