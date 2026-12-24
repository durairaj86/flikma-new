<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Controllers\Controller;
use App\Models\Payroll\EosbAccrual;
use App\Models\Payroll\EosbRun;
use App\Models\Payroll\EosbSettlement;
use App\Models\User;
use App\Services\Payroll\EosbCalculator;
use App\Services\Payroll\PayrollLedger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** End of service benefit: monthly accrual of the provision, and the settlement paid when an employee leaves. */
class EosbController extends Controller
{
    use Concerns\ValidatesPayment;

    public function __construct(
        private readonly EosbCalculator $calculator,
        private readonly PayrollLedger $ledger,
    ) {
    }

    public function index(Request $request): View
    {
        $month = (int) $request->query('month', now()->month);
        $year = (int) $request->query('year', now()->year);
        $monthLabel = Carbon::create($year, $month, 1)->translatedFormat('F Y');

        $run = EosbRun::where('month', $month)->where('year', $year)->first();
        $latest = EosbRun::orderByDesc('year')->orderByDesc('month')->first();
        $preview = $run ? collect() : $this->calculator->monthPreview($month, $year);
        $blocked = $run ? null : $this->postingBlocker($month, $year, $latest);

        $runAccruals = $run ? EosbAccrual::with('employee:id,name,employee_code')->where('run_id', $run->id)->get() : collect();
        $runs = EosbRun::orderByDesc('year')->orderByDesc('month')->limit(24)->get();
        $settlements = EosbSettlement::with('employee:id,name,employee_code')->latest('id')->get();
        $leavers = User::where('is_employee', true)->whereNotNull('terminated_at')
            ->whereNotIn('id', $settlements->pluck('employee_id'))->orderBy('name')->get(['id', 'name', 'terminated_at']);
        $provisionTotal = round((float) EosbAccrual::sum('amount') - (float) $settlements->where('status', 'paid')->sum('provision_released'), 2);
        $wageBasis = __(EosbCalculator::WAGE_BASES[$this->calculator->wageBasis()]);

        return view('modules.payroll.eosb.index', compact(
            'month', 'year', 'monthLabel', 'run', 'latest', 'preview', 'blocked', 'runAccruals', 'runs', 'settlements', 'leavers',
            'provisionTotal', 'wageBasis'
        ));
    }

    /** Why a month cannot be accrued yet, or null when it can. */
    private function postingBlocker(int $month, int $year, ?EosbRun $latest): ?string
    {
        $start = Carbon::create($year, $month, 1);
        if ($start->gt(now())) {
            return __('This month has not started yet.');
        }
        if ($latest && ($latest->year * 12 + $latest->month) > ($year * 12 + $month)) {
            return __('A later month (:m) is already accrued. Months are accrued in order; the next run catches up anything missed.', ['m' => sprintf('%02d/%d', $latest->month, $latest->year)]);
        }

        return null;
    }

    /** Post the month: one accrual line per employee (the growth of the benefit earned), one voucher on the last day of the month. */
    public function storeRun(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'month' => ['required', 'integer', 'min:1', 'max:12'],
            'year' => ['required', 'integer', 'min:2020', 'max:2100'],
        ]);
        $month = (int) $data['month'];
        $year = (int) $data['year'];
        $back = redirect()->route('payroll.eosb.index', ['month' => $month, 'year' => $year]);

        $postingDate = Carbon::create($year, $month, 1)->endOfMonth()->toDateString();
        $this->assertPeriodOpen($postingDate, 'month');

        $error = null;
        $run = DB::transaction(function () use ($month, $year, $postingDate, &$error) {
            // Lock the company's runs so two clicks cannot post the same month twice.
            $latest = EosbRun::lockForUpdate()->orderByDesc('year')->orderByDesc('month')->first();
            if (EosbRun::where('month', $month)->where('year', $year)->exists()) {
                $error = __('This month is already accrued.');
                return null;
            }
            if ($error = $this->postingBlocker($month, $year, $latest)) {
                return null;
            }

            $rows = $this->calculator->monthPreview($month, $year)->where('status', 'ready');
            $run = EosbRun::create([
                'month' => $month,
                'year' => $year,
                'posting_date' => $postingDate,
                'total' => round($rows->sum('amount'), 2),
                'employee_count' => $rows->count(),
                'user_id' => auth()->id(),
            ]);
            foreach ($rows as $r) {
                $run->accruals()->create([
                    'company_id' => $run->company_id,
                    'employee_id' => $r['employee']->id,
                    'as_of' => $r['as_of']->toDateString(),
                    'service_years' => $r['service_years'],
                    'wage' => $r['wage'],
                    'entitlement' => $r['entitlement'],
                    'amount' => $r['amount'],
                ]);
            }
            $this->ledger->postEosbRun($run, $run->accruals()->with('employee:id,name')->get());

            return $run;
        });

        if ($error) {
            return $back->withErrors(['month' => $error]);
        }

        return $back->with('success', __('End of service accrual for :m posted: :total for :count employee(s).', [
            'm' => sprintf('%02d/%d', $month, $year), 'total' => number_format((float) $run->total, 2), 'count' => $run->employee_count,
        ]));
    }

    /** Undo the latest month's accrual (lines and voucher). Not after a benefit it fed was paid. */
    public function destroyRun(EosbRun $eosb_run): RedirectResponse
    {
        $latest = EosbRun::orderByDesc('year')->orderByDesc('month')->first();
        if (!$latest || $latest->id !== $eosb_run->id) {
            return back()->withErrors(['run' => __('Only the latest accrued month can be deleted.')]);
        }
        $paidSince = EosbSettlement::where('status', 'paid')->where('created_at', '>=', $eosb_run->created_at)
            ->whereIn('employee_id', $eosb_run->accruals()->pluck('employee_id'))->exists();
        if ($paidSince) {
            return back()->withErrors(['run' => __('An end of service benefit was paid using this accrual. Disapprove that settlement first.')]);
        }
        $this->assertPeriodOpen($eosb_run->posting_date, 'run');

        DB::transaction(function () use ($eosb_run) {
            $this->ledger->removeEosbRun($eosb_run);
            $eosb_run->accruals()->delete();
            $eosb_run->delete();
        });

        return redirect()->route('payroll.eosb.index', ['month' => $eosb_run->month, 'year' => $eosb_run->year])
            ->with('success', __('End of service accrual deleted.'));
    }

    /** Work out a leaving employee's benefit (draft). The employee must have a termination date (Masters › Employees). */
    public function storeSettlement(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'employee_id' => ['required', Rule::exists('users', 'id')->where('company_id', companyId())->where('is_employee', true)],
            'reason' => ['required', Rule::in(array_keys(EosbSettlement::REASONS))],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ], ['employee_id.required' => __('Please select an employee.'), 'reason.required' => __('Select the reason for leaving.')]);

        $employee = User::findOrFail($data['employee_id']);
        if (!$employee->terminated_at) {
            return back()->withErrors(['employee_id' => __('Set the employee\'s termination date (last working day) in Masters › Employees first.')]);
        }
        if (!$employee->joining_date) {
            return back()->withErrors(['employee_id' => __('The employee has no joining date.')]);
        }
        if (EosbSettlement::where('employee_id', $employee->id)->exists()) {
            return back()->withErrors(['employee_id' => __('This employee already has an end of service settlement.')]);
        }
        $calc = $this->calculator->settlement($employee, $data['reason']);
        if (!$calc) {
            return back()->withErrors(['employee_id' => __('The employee has no salary structure to base the benefit on.')]);
        }

        $st = EosbSettlement::create($calc + [
            'employee_id' => $employee->id,
            'reason' => $data['reason'],
            'remarks' => $data['remarks'] ?? null,
            'status' => 'draft',
            'user_id' => auth()->id(),
        ]);

        return redirect()->route('payroll.eosb.settlements.show', $st)->with('success', __('End of service benefit worked out. Check it and pay it.'));
    }

    public function showSettlement(EosbSettlement $eosb_settlement): View
    {
        $st = $eosb_settlement->load(['employee', 'bankAccount:id,code,name']);
        $entries = $this->ledger->entriesFor(EosbSettlement::class, $st->id);
        $paymentAccounts = $this->paymentAccounts();
        $accrued = $st->isPaid() ? (float) $st->provision_released : max(0, $this->calculator->provision($st->employee_id));

        return view('modules.payroll.eosb.settlement', compact('st', 'entries', 'paymentAccounts', 'accrued'));
    }

    /** Pay the benefit: worked out again from today's data, then posted (provision released, difference to the expense). */
    public function paySettlement(Request $request, EosbSettlement $eosb_settlement): RedirectResponse
    {
        [$accountId, $date, $remarks] = $this->validatedPayment($request);

        $error = null;
        DB::transaction(function () use ($eosb_settlement, $accountId, $date, $remarks, &$error) {
            $st = EosbSettlement::whereKey($eosb_settlement->id)->lockForUpdate()->first();
            if ($st->status !== 'draft') {
                $error = __('This settlement has already been paid.');
                return;
            }
            $employee = User::find($st->employee_id);
            $calc = $employee && $employee->terminated_at ? $this->calculator->settlement($employee, $st->reason) : null;
            if (!$calc) {
                $error = __('The employee\'s termination date or salary structure was removed. Check the employee.');
                return;
            }
            $st->update($calc + [
                'status' => 'paid',
                'payment_date' => $date,
                'bank_account_id' => $accountId,
                'remarks' => $remarks ?: $st->remarks,
            ]);
            $this->ledger->postEosbSettlement($st->fresh('employee'));
        });

        if ($error) {
            return back()->withErrors(['bank_account_id' => $error]);
        }

        return redirect()->route('payroll.eosb.settlements.show', $eosb_settlement)->with('success', __('End of service benefit paid and posted.'));
    }

    public function disapproveSettlement(EosbSettlement $eosb_settlement): RedirectResponse
    {
        if (!$eosb_settlement->isPaid()) {
            return back()->withErrors(['settlement' => __('Only a paid settlement can be disapproved.')]);
        }
        $this->assertPeriodOpen($eosb_settlement->payment_date, 'payment_date');

        DB::transaction(function () use ($eosb_settlement) {
            $st = EosbSettlement::whereKey($eosb_settlement->id)->lockForUpdate()->first();
            if (!$st->isPaid()) {
                return;
            }
            $this->ledger->removeEosbSettlement($st);
            $st->update(['status' => 'draft', 'payment_date' => null, 'bank_account_id' => null]);
        });

        return back()->with('success', __('Payment disapproved. The settlement is back in draft.'));
    }

    public function destroySettlement(EosbSettlement $eosb_settlement): RedirectResponse
    {
        if ($eosb_settlement->isPaid()) {
            return back()->withErrors(['settlement' => __('A paid settlement cannot be deleted. Disapprove it first.')]);
        }
        $eosb_settlement->delete();

        return redirect()->route('payroll.eosb.index', ['tab' => 'settlements'])->with('success', __('Settlement deleted.'));
    }
}
