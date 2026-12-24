<?php

namespace App\Services\Sales;

use Illuminate\Support\Facades\DB;

/**
 * Settings › Quotation: which print layout a quotation uses (the letter layout of a forwarder's emailed quote, or the table layout
 * with VAT and totals) and the letter's own text: the greeting, the opening and closing paragraphs ({company} = company name).
 */
class QuotationSettings
{
    public const PRINT_STYLES = [
        'table' => 'Table - charge lines with qty, VAT and totals, one table per carrier option',
        'letter' => 'Letter - rates as sentences, carrier options, no totals (like a forwarder quote)',
    ];

    /** Bank details on the quotation print: off by default (payment details belong on the proforma / invoice); on for advance-payment customers. */
    public const BANK_DETAILS = [
        'hide' => 'Hide - payment details go on the proforma / invoice',
        'show' => 'Show - for customers who pay in advance before booking',
    ];

    public const DEFAULTS = [
        'print_style' => 'table',
        'bank_details' => 'hide',
        'greeting' => 'Dear Sir,',
        'opening' => "Good day greetings from {company},\n\nThank you for the opportunity to provide a quote for your inquiry. Please find our best offer below for your kind consideration.",
        'closing' => "Should you have any questions or need any further assistance, do not hesitate to contact us.\n\nLooking forward to hearing from you soon with positive feedback.",
        'sign_off' => 'Thank You',
        'opening_ar' => '',
        'closing_ar' => '',
    ];

    private static array $cache = [];

    public static function get(string $key, ?int $companyId = null): string
    {
        return (string) (self::all($companyId)[$key] ?? self::DEFAULTS[$key]);
    }

    public static function all(?int $companyId = null): array
    {
        $companyId ??= (int) companyId();
        if (!isset(self::$cache[$companyId])) {
            $saved = $companyId ? json_decode((string) DB::table('companies')->where('id', $companyId)->value('quotation_settings'), true) : null;
            self::$cache[$companyId] = array_merge(self::DEFAULTS, array_intersect_key(is_array($saved) ? $saved : [], self::DEFAULTS));
        }

        return self::$cache[$companyId];
    }

    public static function save(array $values, ?int $companyId = null): void
    {
        $companyId ??= (int) companyId();
        $settings = array_intersect_key(array_merge(self::all($companyId), $values), self::DEFAULTS);
        DB::table('companies')->where('id', $companyId)->update(['quotation_settings' => json_encode($settings)]);
        self::$cache[$companyId] = $settings;
    }

    /** A letter text with {company} filled in. */
    public static function text(string $key, string $companyName, ?int $companyId = null): string
    {
        return str_replace('{company}', $companyName, self::get($key, $companyId));
    }
}
