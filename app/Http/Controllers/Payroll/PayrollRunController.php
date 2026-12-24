<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Controllers\Controller;
use App\Models\Finance\Account\Account;
use App\Models\Log\LogHistory;
use App\Models\Master\Company;
use App\Models\Payroll\EmployeeLoan;
use App\Models\Payroll\LoanInstallment;
use App\Models\Payroll\PayrollRecord;
use App\Models\User;
use App\Services\Payroll\PayrollCalculationService;
use App\Services\Payroll\PayrollLedger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class PayrollRunController extends Controller
{
    use Concerns\ValidatesPayment;

    public function __construct(
        private readonly PayrollCalculationService $calculator,
        private readonly PayrollLedger $ledger,
    ) {
    }

    public function index(Request $request): View
    {
        $month = (int) $request->query('month', now()->month);
        $year = (int) $request->query('year', now()->year);

        $records = PayrollRecord::with('employee:id,name,department,employee_code')
            ->where('month', $month)
            ->where('year', $year)
            ->when($request->query('employee_id'), fn ($q, $id) => $q->where('employee_id', $id))
            ->join('users', 'users.id', '=', 'payroll_records.employee_id')
            ->orderBy('users.name')
            ->select('payroll_records.*')
            ->get();

        $employees = User::where('is_employee', true)->orderBy('name')->get(['id', 'name']);

        // Salary is paid out of cash or a bank account only — offering every non-income account let a salary
        // be "paid from" the Salary Expense account itself (debit and credit cancelling, nothing leaving the bank).
        $paymentAccounts = Account::query()->active()->posting()->cashOrBank()
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'type']);

        $monthLabel = Carbon::create($year, $month, 1)->translatedFormat('F Y');

        return view('modules.payroll.runs.index', compact('records', 'employees', 'month', 'year', 'monthLabel', 'paymentAccounts'));
    }

    public function show(PayrollRecord $payroll_record): View
    {
        $record = $payroll_record->load(['employee', 'bankAccount']);

        $loans = EmployeeLoan::with('installments')
            ->where('employee_id', $record->employee_id)
            ->orderByDesc('id')->get();

        // Instalments taken from this salary.
        $recovered = $record->isPaid() ? $loans->flatMap->installments->where('payroll_record_id', $record->id)->sum('amount') : 0;

        $entries = $this->ledger->entriesFor(PayrollRecord::class, $record->id);
        $payer = $entries->isNotEmpty() ? User::withoutGlobalScopes()->find($entries->first()->user_id) : null;

        $audit = LogHistory::where('loggable_type', PayrollRecord::class)->where('loggable_id', $record->id)->latest('id')->get();

        return view('modules.payroll.runs.show', compact('record', 'payer', 'loans', 'recovered', 'entries', 'audit'));
    }

    /** Printable salary slip (browser print / save as PDF). */
    public function slip(PayrollRecord $payroll_record): View
    {
        $record = $payroll_record->load(['employee', 'bankAccount']);
        $company = authUserCompany();

        return view('modules.payroll.runs.slip', compact('record', 'company'));
    }

    public function create(Request $request): View
    {
        $month = (int) $request->query('month', now()->month);
        $year = (int) $request->query('year', now()->year);

        $existingEmployeeIds = PayrollRecord::where('month', $month)->where('year', $year)->pluck('employee_id');

        $preview = User::where('is_employee', true)
            ->orderBy('name')
            ->get()
            ->map(function (User $employee) use ($month, $year, $existingEmployeeIds) {
                if ($existingEmployeeIds->contains($employee->id)) {
                    return ['employee' => $employee, 'status' => 'exists', 'calc' => null];
                }

                $calc = $this->calculator->evaluate($employee, $month, $year);
                if (isset($calc['skip'])) {
                    return ['employee' => $employee, 'status' => $calc['skip'] === 'not_employed' ? 'not_employed' : 'skipped', 'calc' => null];
                }

                return ['employee' => $employee, 'status' => 'ready', 'calc' => $calc];
            });

        $monthLabel = Carbon::create($year, $month, 1)->translatedFormat('F Y');

        return view('modules.payroll.runs.create', compact('preview', 'month', 'year', 'monthLabel'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'month' => ['required', 'integer', 'min:1', 'max:12'],
            'year' => ['required', 'integer', 'min:2020', 'max:2100'],
            'employee_ids' => ['required', 'array', 'min:1'],
            'employee_ids.*' => [Rule::exists('users', 'id')->where('company_id', companyId())->where('is_employee', true)],
        ]);

        $existingEmployeeIds = PayrollRecord::where('month', $data['month'])->where('year', $data['year'])->pluck('employee_id');

        $created = 0;
        $skipped = [];
        $notEmployed = [];

        foreach ($data['employee_ids'] as $employeeId) {
            if ($existingEmployeeIds->contains((int) $employeeId)) {
                continue;
            }

            $employee = User::find($employeeId);
            $calc = $employee ? $this->calculator->evaluate($employee, $data['month'], $data['year']) : ['skip' => 'no_structure'];

            if (isset($calc['skip'])) {
                if ($calc['skip'] === 'not_employed') {
                    $notEmployed[] = $employee->name;
                } else {
                    $skipped[] = $employee?->name ?? "#{$employeeId}";
                }
                continue;
            }

            PayrollRecord::create(array_merge(
                [
                    'employee_id' => $employeeId,
                    'payroll_number' => sprintf('PR-%d%02d-%d', $data['year'], $data['month'], $employeeId),
                    'month' => $data['month'],
                    'year' => $data['year'],
                    'status' => 'draft',
                ],
                collect($calc)->only(PayrollCalculationService::RECORD_FIELDS)->toArray()
            ));
            $created++;
        }

        $message = __(':count payroll record(s) generated.', ['count' => $created]);
        if ($skipped) {
            $message .= ' ' . __('Skipped (no salary structure): :names', ['names' => implode(', ', $skipped)]);
        }
        if ($notEmployed) {
            $message .= ' ' . __('Skipped (not employed in this month): :names', ['names' => implode(', ', $notEmployed)]);
        }

        return redirect()->route('payroll.runs.index', ['month' => $data['month'], 'year' => $data['year']])
            ->with('success', $message);
    }

    public function pay(Request $request, PayrollRecord $payroll_record): RedirectResponse
    {
        if ($payroll_record->status !== 'draft') {
            return back()->withErrors(['bank_account_id' => __('This payroll record has already been paid.')]);
        }

        [$accountId, $date, $description] = $this->validatedPayment($request);

        $paid = DB::transaction(fn () => $this->payRecord($payroll_record, $accountId, $date, $description));
        if (!$paid) {
            return back()->withErrors(['bank_account_id' => __('This payroll record has already been paid.')]);
        }

        return redirect()->route('payroll.runs.index', ['month' => $payroll_record->month, 'year' => $payroll_record->year])
            ->with('success', __('Salary paid successfully.'));
    }

    /** Pay several draft records of the month at once, from one account on one date (one voucher per employee). */
    public function payBulk(Request $request): RedirectResponse
    {
        $ids = $request->validate([
            'record_ids' => ['required', 'array', 'min:1'],
            'record_ids.*' => ['integer'],
        ], ['record_ids.required' => __('Select at least one draft payroll record to pay.')])['record_ids'];

        [$accountId, $date, $description] = $this->validatedPayment($request);

        $records = PayrollRecord::with('employee:id,name')->whereIn('id', $ids)->where('status', 'draft')->get();
        if ($records->isEmpty()) {
            return back()->withErrors(['record_ids' => __('Select at least one draft payroll record to pay.')]);
        }

        $count = 0;
        $total = 0.0;
        DB::transaction(function () use ($records, $accountId, $date, $description, &$count, &$total) {
            foreach ($records as $record) {
                if ($this->payRecord($record, $accountId, $date, $description)) {
                    $count++;
                    $total += (float) $record->fresh()->net_payable;
                }
            }
        });

        $first = $records->first();

        return redirect()->route('payroll.runs.index', ['month' => $first->month, 'year' => $first->year])
            ->with('success', __('Salaries paid: :count (total :total).', ['count' => $count, 'total' => number_format($total, 2)]));
    }

    /** Work a draft record out again from the current salary structure, attendance, loans and GOSI settings. */
    public function recalculate(PayrollRecord $payroll_record): RedirectResponse
    {
        if (!$payroll_record->isDraft()) {
            return back()->withErrors(['payroll_record' => __('Only a draft payroll record can be recalculated.')]);
        }
        $employee = User::find($payroll_record->employee_id);
        $calc = $employee ? $this->calculator->evaluate($employee, (int) $payroll_record->month, (int) $payroll_record->year) : ['skip' => 'no_structure'];
        if (isset($calc['skip'])) {
            return back()->withErrors(['payroll_record' => $calc['skip'] === 'not_employed'
                ? __('The employee was not employed in this month. Delete the record instead.')
                : __('The employee has no salary structure for this month.')]);
        }
        $payroll_record->update(collect($calc)->only(PayrollCalculationService::RECORD_FIELDS)->toArray());

        return back()->with('success', __('Payroll record recalculated. Net payable: :net', ['net' => number_format((float) $payroll_record->net_payable, 2)]));
    }

    /**
     * Pay one draft record (inside the caller's transaction): the row is locked so a double click or second tab cannot pay it
     * twice, the loan instalments are recovered and linked to the record, and the voucher is posted. False when it was no longer a draft.
     */
    protected function payRecord(PayrollRecord $record, int $accountId, string $date, ?string $description): bool
    {
        $record = PayrollRecord::whereKey($record->id)->lockForUpdate()->first();
        if (!$record || !$record->isDraft()) {
            return false;
        }

        $record->update(['status' => 'paid', 'payment_date' => $date, 'bank_account_id' => $accountId]);
        $this->applyLoanRepayment($record);

        $description = $description ?: __('Salary payment - :name (:month/:year)', [
            'name' => $record->employee?->name,
            'month' => $record->month,
            'year' => $record->year,
        ]);
        $this->ledger->postPayroll($record->fresh(), $accountId, $description);

        return true;
    }

    /**
     * Undo a salary payment: everything it posted to the ledger is removed, the employee's loan instalment is
     * given back, and the record returns to draft so it can be corrected and paid again.
     */
    public function disapprove(PayrollRecord $payroll_record): RedirectResponse
    {
        if ($payroll_record->status !== 'paid') {
            return back()->withErrors(['payroll_record' => __('Only a paid payroll record can be disapproved.')]);
        }
        $this->assertPeriodOpen($payroll_record->payment_date, 'payment_date');

        DB::transaction(function () use ($payroll_record) {
            $payroll_record = PayrollRecord::whereKey($payroll_record->id)->lockForUpdate()->first();
            if (!$payroll_record->isPaid()) {
                return;
            }
            $paidOn = $payroll_record->payment_date;

            $payroll_record->update([
                'status' => 'draft',
                'payment_date' => null,
                'bank_account_id' => null,
            ]);

            $this->ledger->removePayroll($payroll_record);
            $this->reverseLoanRepayment($payroll_record, $paidOn);
        });

        return redirect()->route('payroll.runs.index', ['month' => $payroll_record->month, 'year' => $payroll_record->year])
            ->with('success', __('Salary payment disapproved. The record is back in draft.'));
    }

    /** Give back the loan instalments taken when this salary was paid. */
    protected function reverseLoanRepayment(PayrollRecord $record, $paidOn): void
    {
        $installments = LoanInstallment::with('loan')->where('payroll_record_id', $record->id)->get();

        // Paid before recoveries were linked to their record: the old match on employee, amount and pay date.
        if ($installments->isEmpty() && (float) $record->loan_deduction > 0) {
            $legacy = LoanInstallment::with('loan')->whereNull('payroll_record_id')->whereNull('bank_account_id')
                ->whereHas('loan', fn ($q) => $q->where('employee_id', $record->employee_id))
                ->where('amount', $record->loan_deduction)
                ->when($paidOn, fn ($q) => $q->whereDate('paid_date', $paidOn))
                ->orderByDesc('id')->first();
            $installments = collect($legacy ? [$legacy] : []);
        }

        foreach ($installments as $installment) {
            $loan = EmployeeLoan::whereKey($installment->loan_id)->lockForUpdate()->first();
            if ($loan) {
                $loan->paid_amount = max(0, (float) $loan->paid_amount - (float) $installment->amount);
                $loan->remaining_amount = (float) $loan->remaining_amount + (float) $installment->amount;
                if ($loan->status === 'closed' && $loan->remaining_amount > 0) {
                    $loan->status = 'active';
                }
                $loan->save();
            }
            $installment->delete();
        }
    }

    public function destroy(PayrollRecord $payroll_record): RedirectResponse
    {
        if ($payroll_record->status === 'paid') {
            return back()->withErrors(['payroll_record' => __('Cannot delete a paid payroll record.')]);
        }

        $month = $payroll_record->month;
        $year = $payroll_record->year;
        $payroll_record->delete();

        return redirect()->route('payroll.runs.index', ['month' => $month, 'year' => $year])
            ->with('success', __('Payroll record deleted.'));
    }

    /**
     * Recover the loan instalments withheld from this salary: oldest active loan first, never more than each loan still owes. When the
     * loans changed since the record was generated (repaid in cash, cancelled) and less can be recovered, the record is corrected so the
     * salary paid and the ledger match what was really recovered.
     */
    protected function applyLoanRepayment(PayrollRecord $record): void
    {
        $withheld = round((float) $record->loan_deduction, 2);
        if ($withheld <= 0) {
            return;
        }
        $left = $withheld;
        $until = Carbon::create((int) $record->year, (int) $record->month, 1)->endOfMonth();
        foreach ($this->calculator->recoverableLoans((int) $record->employee_id, $until) as $loan) {
            $loan = EmployeeLoan::whereKey($loan->id)->lockForUpdate()->first();
            $amount = round(min($left, (float) $loan->remaining_amount), 2);
            if ($amount <= 0) {
                continue;
            }
            $loan->installments()->create([
                'company_id' => $record->company_id,
                'payroll_record_id' => $record->id,
                'amount' => $amount,
                'paid_date' => $record->payment_date ?? now(),
                'remarks' => __('Salary :no', ['no' => $record->payroll_number]),
            ]);
            $loan->paid_amount += $amount;
            $loan->remaining_amount -= $amount;
            if ($loan->remaining_amount <= 0.001) {
                $loan->status = 'closed';
                $loan->remaining_amount = 0;
            }
            $loan->save();
            $left = round($left - $amount, 2);
            if ($left <= 0) {
                break;
            }
        }

        if ($left > 0) {
            $recovered = round($withheld - $left, 2);
            $record->update([
                'loan_deduction' => $recovered,
                'total_deductions' => round((float) $record->total_deductions - $left, 2),
                'net_payable' => round((float) $record->net_payable + $left, 2),
            ]);
        }
    }
}
