<?php

namespace App\Services\Ocr\Support;

use Carbon\Carbon;

/** Cleans values read from documents: text, Arabic digits, day-first dates, amounts, currency codes. */
class Normalizer
{
    private const ARABIC_DIGITS = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩', '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹', '٫', '٬'];
    private const LATIN_DIGITS = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9', '0', '1', '2', '3', '4', '5', '6', '7', '8', '9', '.', ','];

    /** Symbols and local spellings the AI sometimes returns instead of an ISO code. */
    private const CURRENCY_ALIASES = [
        'SR' => 'SAR', 'RS' => 'SAR', 'ر.س' => 'SAR', 'ريال' => 'SAR', 'RIYAL' => 'SAR', 'RIYALS' => 'SAR',
        '$' => 'USD', 'US$' => 'USD', 'DOLLAR' => 'USD', '€' => 'EUR', '£' => 'GBP', '₹' => 'INR',
        'KD' => 'KWD', 'د.ك' => 'KWD', 'DHS' => 'AED', 'DH' => 'AED', 'د.إ' => 'AED', 'BD' => 'BHD', 'QR' => 'QAR', 'RO' => 'OMR',
    ];

    public static function text(mixed $value): string
    {
        return trim(preg_replace('/\s+/u', ' ', (string) ($value ?? '')));
    }

    public static function digits(string $value): string
    {
        return str_replace(self::ARABIC_DIGITS, self::LATIN_DIGITS, $value);
    }

    public static function number(mixed $value, float $default = 0): float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }
        $clean = preg_replace('/[^0-9.\-]/', '', str_replace(',', '', self::digits((string) $value)));

        return is_numeric($clean) ? (float) $clean : $default;
    }

    /**
     * YYYY-MM-DD or null. Numeric dates are day-first (GCC/Saudi style), so 05-08-2026
     * is 5 August; ISO and month-name dates are read as written.
     */
    public static function date(mixed $value): ?string
    {
        $value = self::text(self::digits((string) ($value ?? '')));
        if ($value === '') {
            return null;
        }
        $formats = ['Y-m-d', 'Y/m/d', 'd-m-Y', 'd/m/Y', 'd.m.Y', 'd-m-y', 'd/m/y', 'd-M-Y', 'd-M-y', 'd M Y', 'd F Y', 'M d, Y', 'F d, Y', 'F j, Y'];
        foreach ($formats as $format) {
            try {
                $date = Carbon::createFromFormat('!' . $format, $value);
            } catch (\Throwable) {
                continue;
            }
            if ($date && $date->format($format) !== false && $date->year >= 2000 && $date->year <= 2100) {
                return $date->format('Y-m-d');
            }
        }

        return null;
    }

    public static function currency(mixed $value): ?string
    {
        $code = strtoupper(self::text($value));
        $code = self::CURRENCY_ALIASES[$code] ?? $code;

        return preg_match('/^[A-Z]{3}$/', $code) ? $code : null;
    }

    /** VAT / tax registration numbers compared on digits only (Arabic digits and spaces ignored). */
    public static function sameTaxNumber(?string $a, ?string $b): bool
    {
        $a = preg_replace('/\D/', '', self::digits((string) $a));
        $b = preg_replace('/\D/', '', self::digits((string) $b));

        return $a !== '' && $a === $b;
    }
}
