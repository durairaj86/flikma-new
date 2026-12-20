<?php

namespace App\Http\Controllers\Master\Settings;

use App\Http\Controllers\Controller;
use App\Services\Finance\FinanceSettings;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Settings › Finance: credit limit check on customer invoices, attachment of emailed statements, cost sheet on / off. */
class FinanceSettingsController extends Controller
{
    public function edit()
    {
        return view('modules.settings.finance', ['settings' => FinanceSettings::all()]);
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
        ], [
            'reminder_before.regex' => __('Enter whole numbers of days separated by commas, for example 3,1.'),
            'reminder_after.regex' => __('Enter whole numbers of days separated by commas, for example 1,7,14.'),
        ], [
            'credit_check' => __('Credit limit check'), 'statement_attachment' => __('Statement email attachment'), 'cost_sheet' => __('Cost sheet'),
            'reminders' => __('Payment reminders'), 'reminder_before' => __('Days before the due date'), 'reminder_after' => __('Days after the due date'),
        ]);
        foreach (['reminder_before', 'reminder_after'] as $k) {
            $days = array_unique(array_filter(array_map('intval', explode(',', (string) ($data[$k] ?? ''))), fn($d) => $d > 0));
            sort($days);
            $data[$k] = implode(',', $days);
        }
        FinanceSettings::save($data);

        return response()->json(['status' => 'success', 'message' => __('Finance settings saved')]);
    }
}
