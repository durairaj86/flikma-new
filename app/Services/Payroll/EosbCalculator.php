<?php

namespace App\Services\Payroll;

use App\Models\Master\Company;
use App\Models\Payroll\EosbAccrual;
use App\Models\Payroll\EosbSettlement;
use App\Models\Payroll\SalaryStructure;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * End of service benefit, Saudi Labour Law:
 *  - art. 84 (full benefit): half a month's wage for each of the first five years of service, a full month's wage for every year after,
 *    parts of a year pro rata;
 *  - art. 85 (resignation): none under 2 years, a third for 2–5 years, two thirds for 5–10 years, the full benefit from 10 years;
 *  - art. 80 (dismissal for cause): none.
 * The provision (2230) is kept at the full benefit earned to date, the amount owed if the employer ended the contract today.
 */
class EosbCalculator
{
    /** Which part of the salary the benefit is worked out on (Settings › Finance). */
    public const WAGE_BASES = [
        'basic_housing' => 'Basic + housing',
        'basic' => 'Basic salary only',
        'full' => 'Full salary (basic + all allowances)',
    ];

    public function wageBasis(): string
    {
        $basis = Company::withoutGlobalScopes()->whereKey(companyId())->value('eosb_wage_basis');

        return isset(self::WAGE_BASES[$basis]) ? $basis : 'basic_housing';
    }

    /** The monthly wage the benefit is based on: the salary structure in force on $asOf. Null when there is none. */
    public function wage(int $employeeId, Carbon $asOf, ?string $basis = null): ?float
    {
        $s = SalaryStructure::where('employee_id', $employeeId)
            ->whereDate('effective_from', '<=', $asOf)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $asOf))
            ->latest('effective_from')->first()
            // Left after the last structure ended: the last wage earned.
            ?? SalaryStructure::where('employee_id', $employeeId)->whereDate('effective_from', '<=', $asOf)->latest('effective_from')->first();
        if (!$s) {
            return null;
        }

        return round(match ($basis ?? $this->wageBasis()) {
            'basic' => (float) $s->basic_salary,
            'full' => (float) $s->basic_salary + (float) $s->housing_allowance + (float) $s->transportation_allowance + (float) $s->other_allowances,
            default => (float) $s->basic_salary + (float) $s->housing_allowance,
        }, 2);
    }

    /** Years of service from the joining date up to and including $asOf (365-day years). */
    public function serviceYears(Carbon $joined, Carbon $asOf): float
    {
        if ($asOf->lt($joined)) {
            return 0.0;
        }

        return round(((int) $joined->copy()->startOfDay()->diffInDays($asOf->copy()->startOfDay()) + 1) / 365, 4);
    }

    /** Art. 84: half a month's wage per year for the first five years, a full month's wage per year after. */
    public function fullEntitlement(float $wage, float $years): float
    {
        return round($wage / 2 * min($years, 5) + $wage * max($years - 5, 0), 2);
    }

    /** Share of the full benefit due for a reason of leaving. */
    public function factor(string $reason, float $years): float
    {
        return match ($reason) {
            'article_80' => 0.0,
            'resignation' => $years < 2 ? 0.0 : ($years < 5 ? 1 / 3 : ($years < 10 ? 2 / 3 : 1.0)),
            default => 1.0,
        };
    }

    /** Provision booked so far for an employee (sum of the monthly movements). */
    public function provision(int $employeeId): float
    {
        return round((float) EosbAccrual::where('employee_id', $employeeId)->sum('amount'), 2);
    }

    /** Provisions of all employees at once, keyed by employee id. */
    public function provisions(): Collection
    {
        return EosbAccrual::selectRaw('employee_id, SUM(amount) as total')->groupBy('employee_id')->pluck('total', 'employee_id');
    }

    /**
     * Every employee's accrual for a month: status 'ready' with the movement to book, or why they are left out
     * (no_joining_date, not_joined, no_structure, settled).
     */
    public function monthPreview(int $month, int $year): Collection
    {
        $monthEnd = Carbon::create($year, $month, 1)->endOfMonth()->startOfDay();
        $basis = $this->wageBasis();
        $provisions = $this->provisions();
        $settled = EosbSettlement::where('status', 'paid')->pluck('employee_id')->flip();

        return User::where('is_employee', true)->orderBy('name')
            ->get(['id', 'name', 'employee_code', 'department', 'joining_date', 'terminated_at'])
            ->map(function (User $e) use ($monthEnd, $basis, $provisions, $settled) {
                $row = ['employee' => $e, 'provision' => round((float) ($provisions[$e->id] ?? 0), 2)];
                if ($settled->has($e->id)) {
                    return $row + ['status' => 'settled'];
                }
                if (!$e->joining_date) {
                    return $row + ['status' => 'no_joining_date'];
                }
                $joined = Carbon::parse($e->joining_date)->startOfDay();
                if ($joined->gt($monthEnd)) {
                    return $row + ['status' => 'not_joined'];
                }
                // After the last working day the benefit stops growing.
                $asOf = $e->terminated_at ? $monthEnd->copy()->min(Carbon::parse($e->terminated_at)->startOfDay()) : $monthEnd->copy();
                $wage = $this->wage($e->id, $asOf, $basis);
                if ($wage === null) {
                    return $row + ['status' => 'no_structure'];
                }
                $years = $this->serviceYears($joined, $asOf);
                $entitlement = $this->fullEntitlement($wage, $years);

                return $row + [
                    'status' => 'ready',
                    'as_of' => $asOf,
                    'service_years' => $years,
                    'wage' => $wage,
                    'entitlement' => $entitlement,
                    'amount' => round($entitlement - $row['provision'], 2),
                ];
            });
    }

    /** The benefit owed to a leaving employee on their last working day. Null when no wage can be found. */
    public function settlement(User $employee, string $reason): ?array
    {
        $asOf = Carbon::parse($employee->terminated_at)->startOfDay();
        $wage = $this->wage($employee->id, $asOf);
        if ($wage === null || !$employee->joining_date) {
            return null;
        }
        $years = $this->serviceYears(Carbon::parse($employee->joining_date), $asOf);
        $full = $this->fullEntitlement($wage, $years);
        $factor = $this->factor($reason, $years);

        return [
            'last_working_day' => $asOf->toDateString(),
            'service_years' => $years,
            'wage' => $wage,
            'full_entitlement' => $full,
            'factor' => round($factor, 4),
            'amount' => round($full * $factor, 2),
            'provision_released' => max(0, $this->provision($employee->id)),
        ];
    }

    /** "3 years, 4 months" from a decimal number of years. */
    public static function serviceLabel(float $years): string
    {
        $y = (int) floor($years);
        $m = (int) floor(($years - $y) * 12 + 0.0001);

        return __(':y y :m m', ['y' => $y, 'm' => $m]);
    }
}
