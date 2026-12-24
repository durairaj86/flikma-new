@section('page-title', __('End of Service') . ' — ' . ($st->employee->name ?? ''))
@section('hide-topbar', true)
<x-app-layout>
<div class="pr-wrap">

@php
    $statusClass = $st->isPaid() ? 'bg-success-subtle text-success border-success-subtle' : 'bg-warning-subtle text-warning-emphasis border-warning-subtle';
    $money = fn ($v) => number_format((float) $v, 2);
    $years = (float) $st->service_years;
    $wage = (float) $st->wage;
    $first = round($wage / 2 * min($years, 5), 2);
    $after = round($wage * max($years - 5, 0), 2);
    $diff = round((float) $st->amount - $accrued, 2);
@endphp
<div id="payrollAjaxRoot">
<div class="container-fluid px-2 pt-4 pt-md-0">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
        <div>
            <nav aria-label="breadcrumb" class="d-none d-md-block">
                <ol class="breadcrumb mb-1">
                    <li class="breadcrumb-item"><a href="{{ route('payroll.dashboard') }}">{{ __('Payroll') }}</a></li>
                    <li class="breadcrumb-item"><a href="{{ route('payroll.eosb.index', ['tab' => 'settlements']) }}">{{ __('End of Service') }}</a></li>
                    <li class="breadcrumb-item active">{{ $st->voucherNo() }}</li>
                </ol>
            </nav>
            <h1 class="h4 fw-bold text-dark mb-0">
                {{ $st->employee->name ?? '—' }}
                <span class="badge rounded-pill px-2 py-1 border fs-6 ms-2 {{ $statusClass }}">{{ __(ucfirst($st->status)) }}</span>
            </h1>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @if($st->isPaid())
                <form method="POST" action="{{ route('payroll.eosb.settlements.disapprove', $st) }}"
                      data-confirm="{{ __('Disapprove this payment? Its entries are removed and the settlement goes back to draft.') }}">
                    @csrf
                    <button type="submit" class="btn btn-outline-warning shadow-sm"><i class="bi bi-arrow-counterclockwise me-1"></i>{{ __('Disapprove') }}</button>
                </form>
            @else
                <button type="button" class="btn btn-primary shadow-sm" data-bs-toggle="modal" data-bs-target="#payEosbModal">
                    <i class="bi bi-cash-coin me-1"></i>{{ __('Pay') }}
                </button>
                <form method="POST" action="{{ route('payroll.eosb.settlements.destroy', $st) }}" data-confirm="{{ __('Delete this settlement?') }}">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-outline-danger shadow-sm"><i class="bi bi-trash"></i></button>
                </form>
            @endif
            <a href="{{ route('payroll.eosb.index', ['tab' => 'settlements']) }}" class="btn btn-light border shadow-sm">
                <i class="bi bi-arrow-left me-1"></i>{{ __('Back') }}
            </a>
        </div>
    </div>

    @if (session('success'))
        <div class="alert alert-success border-0 shadow-sm mb-4"><i class="bi bi-check-circle-fill me-2"></i>{{ session('success') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger border-0 shadow-sm mb-4">
            <ul class="mb-0 small">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <div class="row g-3">
        <div class="col-lg-6">
            <div class="card border-0 shadow-sm h-100"><div class="card-body">
                <h6 class="fw-bold mb-3">{{ __('Employee') }}</h6>
                <dl class="row small mb-0">
                    <dt class="col-5 text-muted fw-normal">{{ __('Employee Code') }}</dt><dd class="col-7">{{ $st->employee->employee_code ?? '—' }}</dd>
                    <dt class="col-5 text-muted fw-normal">{{ __('Joining Date') }}</dt><dd class="col-7">{{ $st->employee?->joining_date ? \Illuminate\Support\Carbon::parse($st->employee->joining_date)->format('d-m-Y') : '—' }}</dd>
                    <dt class="col-5 text-muted fw-normal">{{ __('Last Working Day') }}</dt><dd class="col-7">{{ $st->last_working_day->format('d-m-Y') }}</dd>
                    <dt class="col-5 text-muted fw-normal">{{ __('Service') }}</dt><dd class="col-7">{{ \App\Services\Payroll\EosbCalculator::serviceLabel($years) }} <span class="text-muted">({{ number_format($years, 2) }} {{ __('years') }})</span></dd>
                    <dt class="col-5 text-muted fw-normal">{{ __('Reason for Leaving') }}</dt><dd class="col-7">{{ $st->reasonLabel() }} <span class="text-muted">({{ \App\Models\Payroll\EosbSettlement::REASONS[$st->reason][1] ?? '' }})</span></dd>
                    @if($st->remarks)
                        <dt class="col-5 text-muted fw-normal">{{ __('Remarks') }}</dt><dd class="col-7">{{ $st->remarks }}</dd>
                    @endif
                    @if($st->isPaid())
                        <dt class="col-5 text-muted fw-normal">{{ __('Paid On') }}</dt><dd class="col-7">{{ $st->payment_date?->format('d-m-Y') }}</dd>
                        <dt class="col-5 text-muted fw-normal">{{ __('Paid From') }}</dt><dd class="col-7">{{ $st->bankAccount ? $st->bankAccount->code . ' — ' . $st->bankAccount->name : '—' }}</dd>
                    @endif
                </dl>
            </div></div>
        </div>

        <div class="col-lg-6">
            <div class="card border-0 shadow-sm h-100"><div class="card-body">
                <h6 class="fw-bold mb-3">{{ __('Benefit Calculation') }}</h6>
                <table class="table table-sm small mb-0 align-middle">
                    <tbody>
                        <tr><td>{{ __('Monthly wage') }}</td><td class="text-end tabular-nums">{{ $money($wage) }}</td></tr>
                        <tr><td>{{ __('First 5 years: half a month per year') }} <span class="text-muted">({{ number_format(min($years, 5), 2) }})</span></td><td class="text-end tabular-nums">{{ $money($first) }}</td></tr>
                        <tr><td>{{ __('After 5 years: a month per year') }} <span class="text-muted">({{ number_format(max($years - 5, 0), 2) }})</span></td><td class="text-end tabular-nums">{{ $money($after) }}</td></tr>
                        <tr class="fw-bold table-light"><td>{{ __('Full benefit (art. 84)') }}</td><td class="text-end tabular-nums">{{ $money($st->full_entitlement) }}</td></tr>
                        <tr><td>{{ __('Share due for this reason') }}</td><td class="text-end tabular-nums">{{ rtrim(rtrim(number_format((float) $st->factor * 100, 2), '0'), '.') }}%</td></tr>
                        <tr class="fw-bold fs-6"><td>{{ __('Benefit payable') }}</td><td class="text-end tabular-nums">{{ $money($st->amount) }}</td></tr>
                        <tr class="text-muted"><td>{{ __('Provision accrued') }}</td><td class="text-end tabular-nums">{{ $money($accrued) }}</td></tr>
                        @if(abs($diff) >= 0.01)
                            <tr class="text-muted"><td>{{ $diff > 0 ? __('Charged to expense on payment') : __('Provision released back to expense') }}</td><td class="text-end tabular-nums">{{ $money(abs($diff)) }}</td></tr>
                        @endif
                    </tbody>
                </table>
                @unless($st->isPaid())
                    <p class="small text-muted mt-2 mb-0">{{ __('Worked out again when paid, from the salary structure, joining and termination dates and accruals at that time.') }}</p>
                @endunless
            </div></div>
        </div>

        <div class="col-12">
            <div class="card border-0 shadow-sm"><div class="card-body">
                <h6 class="fw-bold mb-3">{{ __('Accounting Entries') }}</h6>
                @if($entries->isEmpty())
                    <p class="text-muted small mb-0">{{ __('No ledger entries posted.') }}</p>
                @else
                    <div class="table-responsive">
                        <table class="table table-sm small align-middle mb-0">
                            <thead class="table-light"><tr>
                                <th>{{ __('Date') }}</th><th>{{ __('Account') }}</th><th>{{ __('Description') }}</th>
                                <th class="text-end">{{ __('Debit') }}</th><th class="text-end">{{ __('Credit') }}</th>
                            </tr></thead>
                            <tbody>
                                @foreach($entries as $e)
                                    <tr>
                                        <td>{{ \Illuminate\Support\Carbon::parse($e->reference_date)->format('d-m-Y') }}</td>
                                        <td>{{ $e->account->code ?? '' }} {{ $e->account->name ?? '' }}</td>
                                        <td class="text-muted">{{ $e->description }}</td>
                                        <td class="text-end tabular-nums">{{ (float) $e->debit ? $money($e->debit) : '' }}</td>
                                        <td class="text-end tabular-nums">{{ (float) $e->credit ? $money($e->credit) : '' }}</td>
                                    </tr>
                                @endforeach
                                <tr class="fw-bold table-light">
                                    <td colspan="3" class="text-end">{{ __('Total') }}</td>
                                    <td class="text-end tabular-nums">{{ $money($entries->sum('debit')) }}</td>
                                    <td class="text-end tabular-nums">{{ $money($entries->sum('credit')) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                @endif
            </div></div>
        </div>
    </div>
</div>

@unless($st->isPaid())
    <div class="modal fade" id="payEosbModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST" action="{{ route('payroll.eosb.settlements.pay', $st) }}">
                    @csrf
                    <div class="modal-header d-flex align-items-center justify-content-between">
                        <h5 class="modal-title fw-bold mb-0">{{ __('Pay End of Service Benefit') }}</h5>
                        <div class="d-flex gap-2">
                            <button type="button" class="btn btn-light border btn-sm d-flex align-items-center gap-1" data-bs-dismiss="modal">
                                <i class="bi bi-x-circle"></i> {{ __('Cancel') }}
                            </button>
                            <button type="submit" class="btn btn-primary btn-sm d-flex align-items-center gap-1">
                                <i class="bi bi-check-lg"></i> {{ __('Confirm Payment') }}
                            </button>
                        </div>
                    </div>
                    <div class="modal-body">
                        <div class="alert alert-light border small mb-3">{{ __('Benefit payable') }}: <strong class="tabular-nums">{{ $money($st->amount) }}</strong></div>
                        <div class="mb-3">
                            <label class="form-label small fw-bold required">{{ __('Pay From Account') }}</label>
                            <select name="bank_account_id" class="form-select tom-select" required>
                                <option value="">{{ __('Select account...') }}</option>
                                @foreach($paymentAccounts as $acc)
                                    <option value="{{ $acc->id }}">{{ $acc->code }} — {{ $acc->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-bold required">{{ __('Payment Date') }}</label>
                            <input type="text" name="payment_date" value="{{ now()->format('d-m-Y') }}" class="form-control datepicker" required>
                        </div>
                        <div class="mb-0">
                            <label class="form-label small fw-bold">{{ __('Description') }}</label>
                            <textarea name="description" rows="2" class="form-control" maxlength="1000"></textarea>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endunless

<script>
    (function () {
        var go = function () { if (typeof initTomSelectForm === 'function') { initTomSelectForm($('#payrollAjaxRoot')); } };
        if (document.readyState === 'complete') { go(); } else { window.addEventListener('load', go); }
    })();
</script>
@include('modules.payroll._ajax')
</div>
</div>
</x-app-layout>
