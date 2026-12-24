<?php

namespace App\Http\Controllers\Payroll\Concerns;

use App\Models\Finance\Account\Account;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/** Pay From account, payment date and note of a payroll payment (salary, end of service). */
trait ValidatesPayment
{
    /** Validated [account id, Y-m-d date, note]: a cash / bank account, a date not in the future and in an open period. */
    protected function validatedPayment(Request $request): array
    {
        $data = $request->validate([
            'bank_account_id' => ['required', 'integer'],
            'payment_date' => ['required', 'string'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        if (!Account::query()->active()->posting()->cashOrBank()->whereKey($data['bank_account_id'])->exists()) {
            throw ValidationException::withMessages(['bank_account_id' => __('Pay From Account must be a cash or bank account.')]);
        }
        $date = formDate($data['payment_date']);
        if (!$date || Carbon::parse($date)->gt(now()->endOfDay())) {
            throw ValidationException::withMessages(['payment_date' => __('Payment date is invalid or in the future.')]);
        }
        $this->assertPeriodOpen($date, 'payment_date');

        return [(int) $data['bank_account_id'], $date, $data['description'] ?? null];
    }

    /** Cash and bank accounts a payment can be made from. */
    protected function paymentAccounts()
    {
        return Account::query()->active()->posting()->cashOrBank()->orderBy('code')->get(['id', 'code', 'name', 'type']);
    }
}
