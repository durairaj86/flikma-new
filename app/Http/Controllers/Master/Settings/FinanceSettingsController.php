<?php

namespace App\Http\Controllers\Master\Settings;

use App\Http\Controllers\Controller;
use App\Services\Finance\FinanceSettings;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Settings › Finance: credit limit check on customer invoices, attachment of emailed statements, cost sheet on / off, payroll GOSI. */
class FinanceSettingsController extends Controller
{
    public function edit()
    {
        $company = \App\Models\Master\Company::withoutGlobalScopes()->find(companyId());

        return view('modules.settings.finance', ['settings' => FinanceSettings::all(), 'company' => $company]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'credit_check' => ['required', Rule::in(array_keys(FinanceSettings::CREDIT_CHECKS))],
            'statement_attachment' => ['required', Rule::in(array_keys(FinanceSettings::STATEMENT_ATTACHMENTS))],
            'cost_sheet' => ['required', Rule::in(array_keys(FinanceSettings::COST_SHEET))],
            'reminders' => ['required', Rule::in(array_keys(FinanceSettings::REMINDERS))],
            'reminder_before' => ['nullable', 'regex:/^\s*\d{1,3}(\s*,\s*\d{1,3})*\s*$/'],
            'reminder_after' => ['nullable', 'regex:/^\s*\d{1,3}(\s*,\s*\d{1,3})*\s*$/'],
            'gosi_enabled' => ['required', 'in:0,1'],
            'gosi_employee_rate' => ['required', 'numeric', 'min:0', 'max:30'],
            'gosi_employer_rate' => ['required', 'numeric', 'min:0', 'max:30'],
            'eosb_wage_basis' => ['required', Rule::in(array_keys(\App\Services\Payroll\EosbCalculator::WAGE_BASES))],
        ], [
            'reminder_before.regex' => __('Enter whole numbers of days separated by commas, for example 3,1.'),
            'reminder_after.regex' => __('Enter whole numbers of days separated by commas, for example 1,7,14.'),
        ], [
            'credit_check' => __('Credit limit check'), 'statement_attachment' => __('Statement email attachment'), 'cost_sheet' => __('Cost sheet'),
            'reminders' => __('Payment reminders'), 'reminder_before' => __('Days before the due date'), 'reminder_after' => __('Days after the due date'),
            'gosi_enabled' => __('GOSI'), 'gosi_employee_rate' => __('Employee share %'), 'gosi_employer_rate' => __('Employer share %'),
            'eosb_wage_basis' => __('End of service wage'),
        ]);
        // GOSI lives on the company row (read by payroll); the rest in the finance settings store.
        \App\Models\Master\Company::withoutGlobalScopes()->whereKey(companyId())->update([
            'gosi_enabled' => (int) $data['gosi_enabled'],
            'gosi_employee_rate' => round((float) $data['gosi_employee_rate'], 2),
            'gosi_employer_rate' => round((float) $data['gosi_employer_rate'], 2),
            'eosb_wage_basis' => $data['eosb_wage_basis'],
        ]);
        unset($data['gosi_enabled'], $data['gosi_employee_rate'], $data['gosi_employer_rate'], $data['eosb_wage_basis']);
        foreach (['reminder_before', 'reminder_after'] as $k) {
            $days = array_unique(array_filter(array_map('intval', explode(',', (string) ($data[$k] ?? ''))), fn($d) => $d > 0));
            sort($days);
            $data[$k] = implode(',', $days);
        }
        FinanceSettings::save($data);

        return response()->json(['status' => 'success', 'message' => __('Finance settings saved')]);
    }
}
