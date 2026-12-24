@section('page-title', __('Finance Settings'))
<x-app-layout>
    <main class="gmail-content bg-white d-flex">
        @include('includes.settings-navigation')
        <section class="flex-grow-1 px-4 d-flex flex-column">
            <div class="card border-0 shadow-sm rounded-3 p-4 mt-4" style="max-width: 1100px;">
                <h5 class="fw-semibold mb-1">{{ __('Finance Settings') }}</h5>
                <p class="small text-muted mb-4">{{ __('How customer invoices treat credit limits, what emailed statements carry, whether customers get payment reminders, and whether job invoices come from a cost sheet.') }}</p>
                <form id="financeSettingsForm" class="row g-3" novalidate>
                    @csrf
                    <div class="col-lg-5">
                        <label class="form-label fw-medium" for="fs_credit_check">{{ __('Credit limit check') }}</label>
                        <select name="credit_check" id="fs_credit_check" class="tom-select" required>
                            @foreach(\App\Services\Finance\FinanceSettings::CREDIT_CHECKS as $k => $label)
                                <option value="{{ $k }}" @selected($settings['credit_check'] === $k)>{{ __($label) }}</option>
                            @endforeach
                        </select>
                        <div class="form-text">{{ __('Checked when a customer invoice is approved: outstanding balance plus the invoice against the credit limit, and invoices overdue past the credit days.') }}</div>
                    </div>
                    {{-- what the chosen setting does, on a sample customer; the messages are the ones CreditCheck and the approval really give --}}
                    @php
                        $dec = decimals();
                        $ex = ['limit' => 50000, 'out' => 40000, 'amount' => 15000];
                        $exMsg = __(':customer:', ['customer' => __('Sample Customer')]) . ' '
                            . __('Credit limit :limit exceeded: outstanding :out + this invoice :amount = :total.', [
                                'limit' => number_format($ex['limit'], $dec), 'out' => number_format($ex['out'], $dec),
                                'amount' => number_format($ex['amount'], $dec), 'total' => number_format($ex['out'] + $ex['amount'], $dec)])
                            . ' ' . __('Overdue invoices: :list.', ['list' => __(':no (:days days)', ['no' => 'IN/26/0010', 'days' => 12])]);
                    @endphp
                    <div class="col-lg-7">
                        <div class="border rounded-3 p-3 bg-light-subtle h-100" id="fsCreditExample" aria-live="polite">
                            <div class="small fw-semibold text-uppercase text-muted mb-2"><i class="bi bi-lightbulb me-1"></i>{{ __('Example') }}</div>
                            <table class="table table-sm table-borderless small mb-2 w-auto">
                                <tr><td class="text-muted pe-4 py-0">{{ __('Customer') }}</td><td class="py-0 fw-medium">{{ __('Sample Customer') }}</td></tr>
                                <tr><td class="text-muted pe-4 py-0">{{ __('Credit limit') }}</td><td class="py-0 text-end">{{ number_format($ex['limit'], $dec) }}</td></tr>
                                <tr><td class="text-muted pe-4 py-0">{{ __('Outstanding balance') }}</td><td class="py-0 text-end">{{ number_format($ex['out'], $dec) }}</td></tr>
                                <tr><td class="text-muted pe-4 py-0">{{ __('This invoice') }}</td><td class="py-0 text-end">{{ number_format($ex['amount'], $dec) }}</td></tr>
                                <tr class="border-top"><td class="text-muted pe-4 py-0 pt-1">{{ __('Total after approval') }}</td><td class="py-0 pt-1 text-end fw-semibold text-danger">{{ number_format($ex['out'] + $ex['amount'], $dec) }}</td></tr>
                                <tr><td class="text-muted pe-4 py-0">{{ __('Overdue invoice') }}</td><td class="py-0 text-end">IN/26/0010 · {{ __(':days days', ['days' => 12]) }}</td></tr>
                            </table>
                            <div class="small fw-semibold mb-1">{{ __('When this invoice is approved:') }}</div>
                            <div class="fs-example" data-mode="off">
                                <div class="small text-success"><i class="bi bi-check-circle me-1"></i>{{ __('Nothing is checked. The invoice is approved, even over the limit and with overdue invoices.') }}</div>
                            </div>
                            <div class="fs-example" data-mode="warn">
                                <div class="alert alert-warning small py-2 px-3 mb-1">{{ $exMsg }}</div>
                                <div class="small text-muted">{{ __('The invoice is still approved: the approver only sees this warning.') }}</div>
                            </div>
                            <div class="fs-example" data-mode="block">
                                <div class="alert alert-danger small py-2 px-3 mb-1">{{ $exMsg }} {{ __('Request a higher limit on Finances › Credit Approval, or ask a user with the Credit override right.') }}</div>
                                <div class="small text-muted">{{ __('The invoice stays in draft. A user with the Credit Limit Override right (and the Super User) can still approve it.') }}</div>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-5">
                        <label class="form-label fw-medium" for="fs_statement_attachment">{{ __('Statement email attachment') }}</label>
                        <select name="statement_attachment" id="fs_statement_attachment" class="tom-select" required>
                            @foreach(\App\Services\Finance\FinanceSettings::STATEMENT_ATTACHMENTS as $k => $label)
                                <option value="{{ $k }}" @selected($settings['statement_attachment'] === $k)>{{ __($label) }}</option>
                            @endforeach
                        </select>
                        <div class="form-text">{{ __('What is attached when a customer or supplier statement is sent by email.') }}</div>
                    </div>
                    <div class="col-lg-5">
                        <label class="form-label fw-medium" for="fs_cost_sheet">{{ __('Cost sheet') }}</label>
                        <select name="cost_sheet" id="fs_cost_sheet" class="tom-select" required data-saved="{{ $settings['cost_sheet'] }}">
                            @foreach(\App\Services\Finance\FinanceSettings::COST_SHEET as $k => $label)
                                <option value="{{ $k }}" @selected($settings['cost_sheet'] === $k)>{{ __($label) }}</option>
                            @endforeach
                        </select>
                        <div class="form-text">{{ __('On: each job has a cost sheet with the expected sale and cost per charge, and the customer invoice is created from it. The cost sheet is locked once invoiced; a full credit note opens it again.') }}</div>
                    </div>
                    <div class="col-12"><hr class="my-1"></div>
                    <div class="col-lg-5">
                        <label class="form-label fw-medium" for="fs_reminders">{{ __('Payment reminders') }}</label>
                        <select name="reminders" id="fs_reminders" class="tom-select" required>
                            @foreach(\App\Services\Finance\FinanceSettings::REMINDERS as $k => $label)
                                <option value="{{ $k }}" @selected($settings['reminders'] === $k)>{{ __($label) }}</option>
                            @endforeach
                        </select>
                        <div class="form-text">{{ __('Each day after 08:00 (company time) an email goes to every customer with approved, unpaid invoices that reach one of the days below. A reminder is sent once per invoice and day. Customers without an email address are skipped.') }}</div>
                    </div>
                    <div class="col-lg-3 fs-reminder-days">
                        <label class="form-label fw-medium" for="fs_reminder_before">{{ __('Days before the due date') }}</label>
                        <input type="text" name="reminder_before" id="fs_reminder_before" class="form-control" maxlength="30" inputmode="numeric" placeholder="3,1" value="{{ $settings['reminder_before'] }}">
                        <div class="form-text">{{ __('Example: 3,1 = three days and one day before.') }}</div>
                    </div>
                    <div class="col-lg-4 fs-reminder-days">
                        <label class="form-label fw-medium" for="fs_reminder_after">{{ __('Days after the due date') }}</label>
                        <input type="text" name="reminder_after" id="fs_reminder_after" class="form-control" maxlength="30" inputmode="numeric" placeholder="1,7,14" value="{{ $settings['reminder_after'] }}">
                        <div class="form-text">{{ __('Example: 1,7,14 = one, seven and fourteen days overdue.') }}</div>
                    </div>
                    <div class="col-12"><hr class="my-1"></div>
                    <div class="col-md-4">
                        <label class="form-label fw-medium" for="fs_gosi_enabled">{{ __('GOSI on payroll') }}</label>
                        <select name="gosi_enabled" id="fs_gosi_enabled" class="tom-select" required>
                            <option value="0" @selected(!$company?->gosi_enabled)>{{ __('Off') }}</option>
                            <option value="1" @selected($company?->gosi_enabled)>{{ __('On') }}</option>
                        </select>
                        <div class="form-text">{{ __('On: for employees with a GOSI number, payroll withholds the employee share and books the employer share, both on basic + housing (capped at 45,000), and posts them to GOSI Payable.') }}</div>
                    </div>
                    <div class="col-md-4 fs-gosi-rates">
                        <label class="form-label fw-medium" for="fs_gosi_employee_rate">{{ __('Employee share %') }}</label>
                        <input type="text" name="gosi_employee_rate" id="fs_gosi_employee_rate" class="form-control decimal" maxlength="6" value="{{ number_format((float) ($company?->gosi_employee_rate ?? 9.75), 2, '.', '') }}">
                        <div class="form-text">{{ __('Withheld from the salary.') }}</div>
                    </div>
                    <div class="col-md-4 fs-gosi-rates">
                        <label class="form-label fw-medium" for="fs_gosi_employer_rate">{{ __('Employer share %') }}</label>
                        <input type="text" name="gosi_employer_rate" id="fs_gosi_employer_rate" class="form-control decimal" maxlength="6" value="{{ number_format((float) ($company?->gosi_employer_rate ?? 11.75), 2, '.', '') }}">
                        <div class="form-text">{{ __('Company cost, not deducted from the salary.') }}</div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-medium" for="fs_eosb_wage_basis">{{ __('End of service wage') }}</label>
                        <select name="eosb_wage_basis" id="fs_eosb_wage_basis" class="tom-select" required>
                            @foreach(\App\Services\Payroll\EosbCalculator::WAGE_BASES as $k => $label)
                                <option value="{{ $k }}" @selected(($company?->eosb_wage_basis ?? 'basic_housing') === $k)>{{ __($label) }}</option>
                            @endforeach
                        </select>
                        <div class="form-text">{{ __('The monthly wage the end of service benefit is worked out on (Labour Law art. 84). Applies to the next accrual.') }}</div>
                    </div>
                    <div class="col-12">
                        <button type="submit" class="btn btn-primary rounded-pill px-4" id="financeSettingsSave">{{ __('Save Settings') }}</button>
                    </div>
                </form>
            </div>
        </section>
    </main>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            initTomSelectForm($('#financeSettingsForm'));
            // the example on the right follows the chosen credit check
            const showExample = () => {
                const mode = $('#fs_credit_check').val();
                $('#fsCreditExample .fs-example').each(function () { $(this).toggle($(this).data('mode') === mode); });
            };
            $('#fs_credit_check').on('change', showExample);
            const showDays = () => $('.fs-reminder-days').toggle($('#fs_reminders').val() === 'on');
            $('#fs_reminders').on('change', showDays);
            showDays();
            const showGosi = () => $('.fs-gosi-rates').toggle($('#fs_gosi_enabled').val() === '1');
            $('#fs_gosi_enabled').on('change', showGosi);
            showGosi();
            showExample();
            $('#financeSettingsForm').on('submit', function (e) {
                e.preventDefault();
                const $f = $(this);
                // switching the cost sheet off: say what happens before saving
                const cs = $('#fs_cost_sheet');
                if (cs.data('saved') === 'on' && cs.val() === 'off'
                    && !confirm(trans('Cost sheets will be hidden. Existing ones are kept and nothing in your accounts changes. Invoices made from a cost sheet keep their lines locked.'))) return;
                $f.find('.is-invalid').removeClass('is-invalid');
                $f.find('.invalid-feedback').remove();
                $('#financeSettingsSave').prop('disabled', true);
                $.post(GLOBAL_FN.buildUrl('settings/finance'), $f.serialize())
                    .done(res => { toastr.success(res.message); cs.data('saved', cs.val()); })
                    .fail(function (xhr) {
                        const errors = (xhr.responseJSON || {}).errors || {};
                        Object.entries(errors).forEach(([name, msgs]) => {
                            const $i = $f.find('[name="' + name + '"]').addClass('is-invalid');
                            $i.after('<div class="invalid-feedback d-block">' + $('<span>').text(msgs[0]).html() + '</div>');
                        });
                        toastr.error((xhr.responseJSON || {}).message || trans('Something went wrong.'));
                    })
                    .always(() => $('#financeSettingsSave').prop('disabled', false));
            });
        });
    </script>
</x-app-layout>
