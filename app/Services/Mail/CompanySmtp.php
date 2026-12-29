<?php

namespace App\Services\Mail;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Settings › Email Sending: a company may send its emails through its own SMTP server (Microsoft 365, Gmail, Zoho, its host ...).
 * Off (the default) = the server's own mail settings in .env. Stored as one JSON column on the company; the password encrypted.
 */
class CompanySmtp
{
    /**
     * Only the company's own business emails to its customers, suppliers and agents go through its server. Software emails
     * (codes, password and portal access, welcome, staff reminders and alerts, newsletters) always use the .env server,
     * and so does any type not listed here.
     */
    public const BUSINESS_TYPES = ['quotation', 'enquiry-rate-request', 'customer_statement', 'supplier_statement', 'payment-reminder', 'document-email'];

    public const MODES = ['default' => 'Flikma mail server (default)', 'own' => 'Our own SMTP server'];

    public const ENCRYPTIONS = ['tls' => 'STARTTLS (port 587)', 'ssl' => 'SSL/TLS (port 465)', 'none' => 'None'];

    /** host, port, encryption filled in from the provider picked on the page */
    public const PRESETS = [
        'office365' => ['label' => 'Microsoft 365 / Outlook', 'host' => 'smtp.office365.com', 'port' => 587, 'encryption' => 'tls'],
        'gmail' => ['label' => 'Gmail / Google Workspace', 'host' => 'smtp.gmail.com', 'port' => 587, 'encryption' => 'tls'],
        'zoho' => ['label' => 'Zoho Mail', 'host' => 'smtp.zoho.com', 'port' => 587, 'encryption' => 'tls'],
        'hostinger' => ['label' => 'Hostinger', 'host' => 'smtp.hostinger.com', 'port' => 465, 'encryption' => 'ssl'],
    ];

    public const DEFAULTS = [
        'mode' => 'default',
        'host' => '',
        'port' => 587,
        'encryption' => 'tls',
        'username' => '',
        'password' => '',        // encrypted
        'from_address' => '',
        'from_name' => '',
    ];

    private static array $cache = [];

    public static function all(?int $companyId = null): array
    {
        $companyId ??= (int) companyId();
        if (!$companyId) {
            return self::DEFAULTS;
        }
        if (!isset(self::$cache[$companyId])) {
            $saved = json_decode((string) DB::table('companies')->where('id', $companyId)->value('smtp_settings'), true);
            self::$cache[$companyId] = array_merge(self::DEFAULTS, array_intersect_key(is_array($saved) ? $saved : [], self::DEFAULTS));
        }

        return self::$cache[$companyId];
    }

    /** $values['password'] is plain text here; empty keeps the saved one. */
    public static function save(array $values, ?int $companyId = null): void
    {
        $companyId ??= (int) companyId();
        if (!$companyId) {
            return;
        }
        $current = self::all($companyId);
        $values['password'] = filled($values['password'] ?? null) ? Crypt::encryptString($values['password']) : $current['password'];
        $settings = array_intersect_key(array_merge($current, $values), self::DEFAULTS);
        DB::table('companies')->where('id', $companyId)->update(['smtp_settings' => json_encode($settings, JSON_UNESCAPED_UNICODE)]);
        self::$cache[$companyId] = $settings;
    }

    /** The company sends through its own server (switched on and complete). */
    public static function active(?int $companyId): bool
    {
        if (!$companyId) {
            return false;
        }
        $s = self::all($companyId);

        return $s['mode'] === 'own' && filled($s['host']) && filled($s['from_address']);
    }

    /** The default From of this company's emails: its own sender when it has its own server, else the .env one. */
    public static function sender(?int $companyId): array
    {
        if (self::active($companyId)) {
            $s = self::all($companyId);

            return [$s['from_address'], $s['from_name'] ?: EmailSender::DEFAULT_NAME];
        }

        return [(string) config('mail.from.address'), EmailSender::DEFAULT_NAME];
    }

    /** A mailer for these settings (a fresh one each time, so a changed password is used at once). */
    public static function mailer(array $s): \Illuminate\Mail\Mailer
    {
        $password = '';
        if (filled($s['password'])) {
            try {
                $password = Crypt::decryptString($s['password']);
            } catch (\Throwable) {
                $password = (string) $s['password'];   // a plain value from the test form
            }
        }

        return Mail::build([
            'transport' => 'smtp',
            'scheme' => $s['encryption'] === 'ssl' ? 'smtps' : 'smtp',
            'host' => $s['host'],
            'port' => (int) $s['port'],
            'username' => $s['username'] ?: null,
            'password' => $password ?: null,
            'timeout' => 30,
            'auto_tls' => $s['encryption'] !== 'none',
            'require_tls' => $s['encryption'] === 'tls',
        ]);
    }

    /** This email goes through the company's own server: a business email, and the company has one. */
    public static function usesOwn(?int $companyId, ?string $type): bool
    {
        return in_array((string) $type, self::BUSINESS_TYPES, true) && self::active($companyId);
    }

    /** The mailer for a queued email, or null for the default (.env) one. */
    public static function mailerFor(?int $companyId, ?string $type): ?\Illuminate\Mail\Mailer
    {
        return self::usesOwn($companyId, $type) ? self::mailer(self::all($companyId)) : null;
    }
}
