<?php

namespace App\Services\Finance;

use Illuminate\Support\Facades\DB;

/**
 * Choices a company makes in Settings › Finance: what happens when a customer invoice goes over the customer's credit limit,
 * what an emailed customer / supplier statement carries, and whether customer invoices are made from the job's cost sheet.
 */
class FinanceSettings
{
    public const CREDIT_CHECKS = [
        'off' => 'Off - no check',
        'warn' => 'Warn - show the limit, the user can still approve',
        'block' => 'Block - refuse the approval (users with the Credit override right can still approve)',
    ];

    public const STATEMENT_ATTACHMENTS = [
        'pdf' => 'PDF',
        'pdf_excel' => 'PDF and Excel',
        'excel' => 'Excel',
    ];

    public const COST_SHEET = [
        'off' => 'Off',
        'on' => 'On',
    ];

    public const REMINDERS = [
        'off' => 'Off',
        'on' => 'On - email customers about invoices coming due or overdue',
    ];

    public const DEFAULTS = [
        'credit_check' => 'off',
        'statement_attachment' => 'pdf',
        'cost_sheet' => 'off',
        // Masters › Period Closing › Automatic closing (see PeriodAutoClose)
        'period_auto' => 'off',
        'period_auto_unit' => 'month',
        'period_auto_after' => '2',
        'period_auto_last' => '',
        // Settings › Finance › Payment reminders (see PaymentReminders): days before the due date and days after it, comma separated
        'reminders' => 'off',
        'reminder_before' => '3',
        'reminder_after' => '1,7,14',
    ];

    public static function get(string $key): string
    {
        return (string) (self::all()[$key] ?? self::DEFAULTS[$key]);
    }

    /** Every setting of the current company, defaults filled in (read once per request). */
    private static array $cache = [];

    public static function all(?int $companyId = null): array
    {
        $companyId ??= (int) companyId();
        if (!isset(self::$cache[$companyId])) {
            $saved = $companyId ? json_decode((string) DB::table('companies')->where('id', $companyId)->value('finance_settings'), true) : null;
            self::$cache[$companyId] = array_merge(self::DEFAULTS, array_intersect_key(is_array($saved) ? $saved : [], self::DEFAULTS));
        }

        return self::$cache[$companyId];
    }

    public static function save(array $values, ?int $companyId = null): void
    {
        $companyId ??= (int) companyId();
        $settings = array_intersect_key(array_merge(self::all($companyId), $values), self::DEFAULTS);
        DB::table('companies')->where('id', $companyId)->update(['finance_settings' => json_encode($settings)]);
        self::$cache[$companyId] = $settings;
    }
}
