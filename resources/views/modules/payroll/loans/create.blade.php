@section('page-title', __('New Loan'))
@section('hide-topbar', true)
<x-app-layout>
<div class="pr-wrap">

    <div class="d-flex align-items-center justify-content-between mb-4">
        <div>
            <h1 class="h4 fw-bold text-dark mb-0">{{ __('New Employee Loan') }}</h1>
        </div>
        <div>
            <a href="{{ route('employee-loans.index') }}" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-arrow-left me-1"></i> {{ __('Back') }}
            </a>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-body">
            <form action="{{ route('employee-loans.store') }}" method="POST">
                @csrf
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">{{ __('Employee') }}</label>
                        <x-common.employees name="employee_id" placeholder="{{ __('Select Employee') }}" :required="true" :active-only="true" />
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-bold">{{ __('Loan Amount') }}</label>
                        <input type="text" name="loan_amount" class="decimal form-control" step="0.01" min="1" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-bold">{{ __('Total Installments') }}</label>
                        <input type="text" name="total_installments" class="integer form-control" min="1" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-bold">{{ __('Installment Amount') }}</label>
                        <input type="text" name="installment_amount" class="decimal form-control" step="0.01" min="1" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-bold">{{ __('Start Date') }}</label>
                        <input type="text" name="start_date" class="form-control datepicker" data-min-date="01-01-2000" data-max-date="31-12-2099" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-bold">{{ __('End Date') }}</label>
                        <input type="text" name="end_date" class="form-control datepicker" data-min-date="01-01-2000" data-max-date="31-12-2099">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">{{ __('Paid From') }}</label>
                        <select name="paid_from_account_id" class="form-select tom-select @error('paid_from_account_id') is-invalid @enderror" data-placeholder="{{ __('Select cash / bank account') }}" required>
                            <option value="">{{ __('Select cash / bank account') }}</option>
                            @foreach($paymentAccounts as $acc)
                                <option value="{{ $acc->id }}" {{ (string) old('paid_from_account_id', null) === (string) $acc->id ? 'selected' : '' }}>{{ $acc->code }} — {{ $acc->name }}</option>
                            @endforeach
                        </select>
                        @error('paid_from_account_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="form-text">{{ __('Posted on the start date: Employee Loan Receivable is debited, this account credited.') }}</div>
                    </div>
                    <div class="col-md-12">
                        <label class="form-label small fw-bold">{{ __('Description') }}</label>
                        <textarea name="description" class="form-control" rows="3"></textarea>
                    </div>
                    <div class="col-12">
                        <button class="btn btn-primary"><i class="bi bi-check-lg"></i> {{ __('Create Loan') }}</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
<script>
    // TomSelect and date pickers for this page (content sits outside #content-wrapper; also re-runs after in-place swaps).
    (function () {
        var go = function () {
            if (typeof initTomSelectForm === 'function') { initTomSelectForm($('form')); }
            if (typeof datepicker === 'function') { datepicker(); }
        };
        if (document.readyState === 'complete') { go(); } else { window.addEventListener('load', go); }
    })();
</script>
@include('modules.payroll.loans._calc')
</div>
</x-app-layout>
