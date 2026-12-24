<?php

namespace App\Http\Controllers\Master\Settings;

use App\Http\Controllers\Controller;
use App\Services\Sales\QuotationSettings;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Settings › Quotation: print layout and the letter text around the rates. */
class QuotationSettingsController extends Controller
{
    public function edit()
    {
        return view('modules.settings.quotation', ['settings' => QuotationSettings::all()]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'print_style' => ['required', Rule::in(array_keys(QuotationSettings::PRINT_STYLES))],
            'bank_details' => ['required', Rule::in(array_keys(QuotationSettings::BANK_DETAILS))],
            'greeting' => ['nullable', 'string', 'max:100'],
            'opening' => ['nullable', 'string', 'max:2000'],
            'closing' => ['nullable', 'string', 'max:2000'],
            'sign_off' => ['nullable', 'string', 'max:100'],
            'opening_ar' => ['nullable', 'string', 'max:2000'],
            'closing_ar' => ['nullable', 'string', 'max:2000'],
        ], [], [
            'print_style' => __('Print layout'), 'bank_details' => __('Bank details on the print'), 'greeting' => __('Greeting'), 'opening' => __('Opening text'), 'closing' => __('Closing text'),
            'sign_off' => __('Sign-off'), 'opening_ar' => __('Opening text (Arabic)'), 'closing_ar' => __('Closing text (Arabic)'),
        ]);
        QuotationSettings::save(array_map(fn($v) => (string) ($v ?? ''), $data));

        return response()->json(['status' => 'success', 'message' => __('Quotation settings saved')]);
    }
}
