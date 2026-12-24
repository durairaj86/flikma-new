@section('page-title', __('Edit Loan'))
@section('hide-topbar', true)
<x-app-layout>
<div class="pr-wrap">

    <div class="d-flex align-items-center justify-content-between mb-4">
        <div>
            <h1 class="h4 fw-bold text-dark mb-0">{{ __('Edit Loan') }}</h1>
        </div>
        <div>
            <a href="{{ route('employee-loans.index') }}" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-arrow-left me-1"></i> {{ __('Back') }}
            </a>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-body">
            <form action="{{ route('employee-loans.update', $employeeLoan) }}" method="POST">
                @csrf @method('PUT')
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">{{ __('Employee') }}</label>
                        @if($employeeLoan->hasDeductions())
                            {{-- A disabled select does not submit, so the id travels in a hidden field. --}}
                            <input type="hidden" name="employee_id" value="{{ $employeeLoan->employee_id }}">
                            <x-common.employees name="employee_id_locked" :value="$employeeLoan->employee_id" :placeholder="null" disabled />
                            <div class="form-text small text-muted"><i class="bi bi-lock-fill me-1"></i>{{ __('Locked — instalments have already been deducted from this employee.') }}</div>
                        @else
                            <x-common.employees name="employee_id" :value="$employeeLoan->employee_id" :placeholder="null" :required="true" />
                        @endif
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-bold">{{ __('Loan Amount') }}</label>
                        <input type="text" name="loan_amount" class="decimal form-control{{ $employeeLoan->hasDeductions() ? ' bg-light' : '' }}" step="0.01" min="1" value="{{ $employeeLoan->loan_amount }}" required {{ $employeeLoan->hasDeductions() ? 'readonly' : '' }}>
                        @if($employeeLoan->hasDeductions())
                            <div class="form-text small text-muted"><i class="bi bi-lock-fill me-1"></i>{{ __('Locked — instalments have already been deducted.') }}</div>
                        @endif
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-bold">{{ __('Total Installments') }}</label>
                        <input type="text" name="total_installments" class="integer form-control" min="1" value="{{ $employeeLoan->total_installments }}" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-bold">{{ __('Installment Amount') }}</label>
                        <input type="text" name="installment_amount" class="decimal form-control" step="0.01" min="1" value="{{ $employeeLoan->installment_amount }}" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-bold">{{ __('Start Date') }}</label>
                        <input type="text" name="start_date" class="form-control datepicker" data-min-date="01-01-2000" data-max-date="31-12-2099" value="{{ $employeeLoan->start_date->format('d-m-Y') }}" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-bold">{{ __('End Date') }}</label>
                        <input type="text" name="end_date" class="form-control datepicker" data-min-date="01-01-2000" data-max-date="31-12-2099" value="{{ $employeeLoan->end_date?->format('d-m-Y') }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-bold">{{ __('Status') }}</label>
                        <select name="status" class="form-select tom-select" required>
                            <option value="active" {{ $employeeLoan->status == 'active' ? 'selected' : '' }}>{{ __('Active') }}</option>
                            <option value="closed" {{ $employeeLoan->status == 'closed' ? 'selected' : '' }}>{{ __('Closed') }}</option>
                            <option value="cancelled" {{ $employeeLoan->status == 'cancelled' ? 'selected' : '' }}>{{ __('Cancelled') }}</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">{{ __('Paid From') }}</label>
                        <select name="paid_from_account_id" class="form-select tom-select @error('paid_from_account_id') is-invalid @enderror" data-placeholder="{{ __('Select cash / bank account') }}" {{ $employeeLoan->hasDeductions() && $employeeLoan->paid_from_account_id ? 'disabled' : '' }}>
                            <option value="">{{ __('Select cash / bank account') }}</option>
                            @foreach($paymentAccounts as $acc)
                                <option value="{{ $acc->id }}" {{ (string) old('paid_from_account_id', $employeeLoan->paid_from_account_id) === (string) $acc->id ? 'selected' : '' }}>{{ $acc->code }} — {{ $acc->name }}</option>
                            @endforeach
                        </select>
                        @error('paid_from_account_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="form-text">{{ $employeeLoan->paid_from_account_id ? __('Posted on the start date: Employee Loan Receivable is debited, this account credited.') : __('This loan was created before loans were posted. Choose the account it was paid from to post it now.') }}</div>
                    </div>
                    <div class="col-md-12">
                        <label class="form-label small fw-bold">{{ __('Description') }}</label>
                        <textarea name="description" class="form-control" rows="3">{{ $employeeLoan->description }}</textarea>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-bold required">{{ __('Reason for update') }}</label>
                        <textarea name="update_reason" class="form-control @error('update_reason') is-invalid @enderror" rows="2" minlength="3" maxlength="500" placeholder="{{ __('Why are you changing this loan?') }}" required>{{ old('update_reason') }}</textarea>
                        @error('update_reason')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12">
                        <button class="btn btn-primary"><i class="bi bi-check-lg"></i> {{ __('Update') }}</button>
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
