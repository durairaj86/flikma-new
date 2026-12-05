<?php

namespace App\Services\Finance;

use App\Models\Crm\CrmActivity;
use App\Models\Log\LogHistory;
use App\Models\Master\PeriodClosing;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Masters › Period Closing › Automatic closing. The company sets it once: "keep the last N months open, in steps of a month
 * (or a quarter)". Every day the scheduler (periods:auto-close) works out the cutoff on the company's own clock and closes the
 * period up to it, so nobody has to remember: with N = 2 and steps of a month, on 1 Nov everything up to 30 Sep is locked, on 1 Dec
 * everything up to 31 Oct.
 *
 * It only ever moves the lock FORWARD and uses the same rows as a manual closing (one per year, closing_date + is_closed), so every
 * existing check (PeriodClosing::isLocked) works unchanged. A period a user reopens on purpose stays open until the next step.
 * Settings live with the other finance settings (companies.finance_settings).
 */
class PeriodAutoClose
{
    public const UNITS = ['month' => 'Month', 'quarter' => 'Quarter'];

    public const MAX_MONTHS = 24;

    public static function enabled(?int $companyId = null): bool
    {
        return FinanceSettings::all($companyId)['period_auto'] === 'on';
    }

    /** What is saved for the company: on/off, step, months kept open, and the last cutoff that was applied. */
    public static function settings(?int $companyId = null): array
    {
        $all = FinanceSettings::all($companyId);

        return [
            'enabled' => $all['period_auto'] === 'on',
            'unit' => isset(self::UNITS[$all['period_auto_unit']]) ? $all['period_auto_unit'] : 'month',
            'after' => max(0, min(self::MAX_MONTHS, (int) $all['period_auto_after'])),
            'last' => $all['period_auto_last'] !== '' ? $all['period_auto_last'] : null,
        ];
    }

    /** Everything on or before this date is locked: the end of the month `after` months back, or of the last quarter that ended by then. */
    public static function cutoff(Carbon $today, string $unit, int $after): Carbon
    {
        $month = $today->copy()->startOfMonth()->subMonthsNoOverflow($after)->endOfMonth()->startOfDay();
        if ($unit !== 'quarter') {
            return $month;
        }
        $quarterEndMonth = intdiv($month->month, 3) * 3;   // 3, 6, 9, 12 (0 = last December)

        return $quarterEndMonth === 0
            ? Carbon::create($month->year - 1, 12, 31)->startOfDay()
            : Carbon::create($month->year, $quarterEndMonth, 1)->endOfMonth()->startOfDay();
    }

    /** The next day on which the cutoff moves, and where it moves to (shown on the settings card). */
    public static function next(Carbon $today, string $unit, int $after): array
    {
        $now = self::cutoff($today, $unit, $after);
        $day = $today->copy()->startOfMonth();
        for ($i = 0; $i < 6; $i++) {
            $day = $day->copy()->addMonthNoOverflow()->startOfMonth();
            $to = self::cutoff($day, $unit, $after);
            if ($to->gt($now)) {
                return ['on' => $day, 'to' => $to];
            }
        }

        return ['on' => null, 'to' => null];
    }

    public static function today(?int $companyId = null): Carbon
    {
        return CrmActivity::localNow($companyId)->startOfDay();
    }

    /**
     * Close what is due for one company. Returns the cutoff that was newly locked, or null when nothing changed.
     * $force = true (saving the settings) applies today's cutoff even if it was applied before.
     */
    public static function run(int $companyId, bool $force = false): ?Carbon
    {
        $s = self::settings($companyId);
        if (!$s['enabled']) {
            return null;
        }
        $cutoff = self::cutoff(self::today($companyId), $s['unit'], $s['after']);
        if (!$force && $s['last'] && $cutoff->lte(Carbon::parse($s['last']))) {
            return null;   // already applied (a period reopened by hand stays open until the next step)
        }
        FinanceSettings::save(['period_auto_last' => $cutoff->toDateString()], $companyId);

        $locked = PeriodClosing::withoutGlobalScopes()->where('company_id', $companyId)->where('is_closed', true)->max('closing_date');
        if ($locked && Carbon::parse($locked)->gte($cutoff)) {
            return null;   // a manual closing already covers it: the lock never moves back
        }

        $row = PeriodClosing::withoutGlobalScopes()->where('company_id', $companyId)->where('year', $cutoff->year)->first();
        $isNew = !$row;
        $row ??= new PeriodClosing();
        $old = $isNew ? null : $row->closing_date?->format('d-m-Y');
        $row->company_id = $companyId;
        $row->year = $cutoff->year;
        $row->closing_date = $cutoff->toDateString();
        $row->notes = $row->notes ?: __('Closed automatically');
        $row->is_closed = true;
        $row->closed_by = null;   // nobody: the system did it (the list shows it as automatic)
        $row->closed_at = now();
        $row->save();
        Cache::forget('period-closing-lock:' . $companyId);

        LogHistory::create([
            'company_id' => $companyId,
            'loggable_type' => PeriodClosing::class,
            'loggable_id' => $row->id,
            'loggable_number' => (string) $row->year,
            'loggable_name' => $cutoff->format('d-m-Y'),
            'user_id' => ['id' => null, 'name' => __('System (automatic closing)')],
            'action' => 'closed',
            'changes' => $old && $old !== $cutoff->format('d-m-Y') ? ['closing_date' => ['old' => $old, 'new' => $cutoff->format('d-m-Y')]] : null,
        ]);

        return $cutoff;
    }
}
