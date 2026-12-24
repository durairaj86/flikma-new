@section('page-title', __('End of Service'))
@section('hide-topbar', true)
@php
    $money = fn ($v) => number_format((float) $v, 2);
    $tab = request('tab') === 'settlements' ? 'settlements' : 'accrual';
    $skipLabels = [
        'settled' => [__('Settled'), 'bg-secondary-subtle text-secondary border-secondary-subtle'],
        'no_joining_date' => [__('No joining date'), 'bg-warning-subtle text-warning-emphasis border-warning-subtle'],
        'not_joined' => [__('Not joined yet'), 'bg-secondary-subtle text-secondary border-secondary-subtle'],
        'no_structure' => [__('No Salary Structure'), 'bg-warning-subtle text-warning-emphasis border-warning-subtle'],
    ];
@endphp
<x-app-layout>
<div class="pr-wrap">

<div id="payrollAjaxRoot">
    <div class="container-fluid px-2 pt-4 pt-md-0">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
            <div>
                <nav aria-label="breadcrumb" class="d-none d-md-block">
                    <ol class="breadcrumb mb-1">
                        <li class="breadcrumb-item"><a href="{{ route('payroll.dashboard') }}">{{ __('Payroll') }}</a></li>
                        <li class="breadcrumb-item active">{{ __('End of Service') }}</li>
                    </ol>
                </nav>
                <h1 class="h4 fw-bold text-dark mb-0">{{ __('End of Service') }}</h1>
                <div class="small text-muted">{{ __('Provision balance') }}: <strong class="tabular-nums text-dark">{{ $money($provisionTotal) }}</strong> · {{ __('Wage basis') }}: {{ $wageBasis }}</div>
            </div>
            <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#newSettlementModal">
                <i class="bi bi-person-dash me-1"></i>{{ __('New Settlement') }}
            </button>
        </div>

        @if (session('success'))
            <div class="alert alert-success border-0 shadow-sm mb-4">
                <i class="bi bi-check-circle-fill me-2"></i>{{ session('success') }}
            </div>
        @endif
        @if ($errors->any())
            <div class="alert alert-danger border-0 shadow-sm mb-4">
                <ul class="mb-0 small">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <ul class="nav nav-tabs mb-3" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link {{ $tab === 'accrual' ? 'active' : '' }}" data-bs-toggle="tab" data-bs-target="#eosbAccrual" type="button" role="tab">{{ __('Monthly Accrual') }}</button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link {{ $tab === 'settlements' ? 'active' : '' }}" data-bs-toggle="tab" data-bs-target="#eosbSettlements" type="button" role="tab">
                    {{ __('Settlements') }} <span class="badge bg-secondary-subtle text-secondary ms-1">{{ $settlements->count() }}</span>
                </button>
            </li>
        </ul>

        <div class="tab-content">
            {{-- Monthly accrual --}}
            <div class="tab-pane fade {{ $tab === 'accrual' ? 'show active' : '' }}" id="eosbAccrual" role="tabpanel">
                <div class="card border-0 shadow-sm mb-4">
                    <div class="card-body">
                        <form method="GET" action="{{ route('payroll.eosb.index') }}" class="row g-3 align-items-end">
                            <div class="col-md-3">
                                <label class="form-label small fw-bold text-muted">{{ __('Month') }}</label>
                                <select name="month" class="form-select tom-select" onchange="this.form.requestSubmit()">
                                    @foreach(range(1, 12) as $m)
                                        <option value="{{ $m }}" {{ $month === $m ? 'selected' : '' }}>{{ \Illuminate\Support\Carbon::create()->month($m)->translatedFormat('F') }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold text-muted">{{ __('Year') }}</label>
                                <select name="year" class="form-select tom-select" onchange="this.form.requestSubmit()">
                                    @foreach(range(now()->year - 2, now()->year) as $y)
                                        <option value="{{ $y }}" {{ $year === $y ? 'selected' : '' }}>{{ $y }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </form>
                    </div>
                </div>

                <div class="card border-0 shadow-sm rounded-3 overflow-hidden mb-4">
                    <div class="card-header bg-white d-flex flex-wrap align-items-center justify-content-between gap-2 py-3">
                        <span class="fw-bold small text-uppercase text-muted">
                            {{ $run ? __('Accrued for :month', ['month' => $monthLabel]) : __('Preview — :month', ['month' => $monthLabel]) }}
                        </span>
                        @if($run)
                            <span class="small text-muted">{{ __('Voucher') }} <strong>{{ $run->voucherNo() }}</strong> · {{ $run->posting_date->format('d-m-Y') }}</span>
                        @elseif($blocked)
                            <span class="small text-warning-emphasis"><i class="bi bi-info-circle me-1"></i>{{ $blocked }}</span>
                        @else
                            <form method="POST" action="{{ route('payroll.eosb.runs.store') }}"
                                  data-confirm="{{ __('Post the end of service accrual for :month? One voucher is posted on the last day of the month.', ['month' => $monthLabel]) }}">
                                @csrf
                                <input type="hidden" name="month" value="{{ $month }}">
                                <input type="hidden" name="year" value="{{ $year }}">
                                <button type="submit" class="btn btn-primary btn-sm shadow-sm" {{ $preview->where('status', 'ready')->isEmpty() ? 'disabled' : '' }}>
                                    <i class="bi bi-journal-check me-1"></i>{{ __('Post Accrual') }}
                                </button>
                            </form>
                        @endif
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr class="small fw-bold text-uppercase text-secondary">
                                    <th class="px-4 py-3">{{ __('Employee') }}</th>
                                    <th class="px-4 py-3">{{ __('Service') }}</th>
                                    <th class="px-4 py-3 text-end">{{ __('Wage') }}</th>
                                    <th class="px-4 py-3 text-end">{{ __('Benefit to Date') }}</th>
                                    @unless($run)<th class="px-4 py-3 text-end">{{ __('Provision So Far') }}</th>@endunless
                                    <th class="px-4 py-3 text-end">{{ __('This Month') }}</th>
                                    @unless($run)<th class="px-4 py-3">{{ __('Status') }}</th>@endunless
                                </tr>
                            </thead>
                            <tbody class="small">
                                @if($run)
                                    @forelse($runAccruals as $a)
                                        <tr>
                                            <td class="px-4 py-2 fw-bold text-dark">{{ $a->employee->name ?? '—' }}<div class="text-muted extra-small fw-normal">{{ $a->employee->employee_code ?? '' }}</div></td>
                                            <td class="px-4 py-2">{{ \App\Services\Payroll\EosbCalculator::serviceLabel((float) $a->service_years) }}</td>
                                            <td class="px-4 py-2 text-end tabular-nums">{{ $money($a->wage) }}</td>
                                            <td class="px-4 py-2 text-end tabular-nums">{{ $money($a->entitlement) }}</td>
                                            <td class="px-4 py-2 text-end tabular-nums fw-bold">{{ $money($a->amount) }}</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="5" class="px-4 py-4 text-center text-muted">{{ __('No employees were accrued this month.') }}</td></tr>
                                    @endforelse
                                @else
                                    @forelse($preview as $row)
                                        <tr class="{{ $row['status'] !== 'ready' ? 'opacity-50' : '' }}">
                                            <td class="px-4 py-2 fw-bold text-dark">{{ $row['employee']->name }}<div class="text-muted extra-small fw-normal">{{ $row['employee']->employee_code ?? '' }}</div></td>
                                            @if($row['status'] === 'ready')
                                                <td class="px-4 py-2">{{ \App\Services\Payroll\EosbCalculator::serviceLabel($row['service_years']) }}</td>
                                                <td class="px-4 py-2 text-end tabular-nums">{{ $money($row['wage']) }}</td>
                                                <td class="px-4 py-2 text-end tabular-nums">{{ $money($row['entitlement']) }}</td>
                                                <td class="px-4 py-2 text-end tabular-nums text-muted">{{ $money($row['provision']) }}</td>
                                                <td class="px-4 py-2 text-end tabular-nums fw-bold">{{ $money($row['amount']) }}</td>
                                                <td class="px-4 py-2"><span class="badge rounded-pill bg-success-subtle text-success border border-success-subtle px-2 py-1">{{ __('Ready') }}</span></td>
                                            @else
                                                <td class="px-4 py-2 text-muted" colspan="5">—</td>
                                                <td class="px-4 py-2"><span class="badge rounded-pill border px-2 py-1 {{ $skipLabels[$row['status']][1] }}">{{ $skipLabels[$row['status']][0] }}</span></td>
                                            @endif
                                        </tr>
                                    @empty
                                        <tr><td colspan="7" class="px-4 py-5 text-center text-muted"><i class="bi bi-people display-6 d-block mb-2 opacity-25"></i>{{ __('No employees found.') }}</td></tr>
                                    @endforelse
                                @endif
                            </tbody>
                            @php($rows = $run ? $runAccruals : $preview->where('status', 'ready'))
                            @if($rows->isNotEmpty())
                                <tfoot class="table-light small fw-bold">
                                    <tr>
                                        <td class="px-4 py-2" colspan="{{ $run ? 4 : 5 }}">{{ __('Total') }} ({{ $rows->count() }})</td>
                                        <td class="px-4 py-2 text-end tabular-nums">{{ $money($rows->sum('amount')) }}</td>
                                        @unless($run)<td></td>@endunless
                                    </tr>
                                </tfoot>
                            @endif
                        </table>
                    </div>
                </div>

                <div class="card border-0 shadow-sm rounded-3 overflow-hidden">
                    <div class="card-header bg-white fw-bold small text-uppercase text-muted py-3">{{ __('Accrued Months') }}</div>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr class="small fw-bold text-uppercase text-secondary">
                                    <th class="px-4 py-3">{{ __('Month') }}</th>
                                    <th class="px-4 py-3">{{ __('Voucher') }}</th>
                                    <th class="px-4 py-3 text-center">{{ __('Employees') }}</th>
                                    <th class="px-4 py-3 text-end">{{ __('Amount') }}</th>
                                    <th class="px-4 py-3 text-end">{{ __('Actions') }}</th>
                                </tr>
                            </thead>
                            <tbody class="small">
                                @forelse($runs as $r)
                                    <tr>
                                        <td class="px-4 py-2"><a href="{{ route('payroll.eosb.index', ['month' => $r->month, 'year' => $r->year]) }}">{{ \Illuminate\Support\Carbon::create($r->year, $r->month, 1)->translatedFormat('F Y') }}</a></td>
                                        <td class="px-4 py-2 tabular-nums">{{ $r->voucherNo() }}</td>
                                        <td class="px-4 py-2 text-center tabular-nums">{{ $r->employee_count }}</td>
                                        <td class="px-4 py-2 text-end tabular-nums fw-bold">{{ $money($r->total) }}</td>
                                        <td class="px-4 py-2 text-end">
                                            @if($latest && $latest->id === $r->id)
                                                <form method="POST" action="{{ route('payroll.eosb.runs.destroy', $r) }}" class="d-inline"
                                                      data-confirm="{{ __('Delete this month\'s end of service accrual and its voucher?') }}">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-outline-danger btn-sm shadow-sm" title="{{ __('Delete') }}"><i class="bi bi-trash"></i></button>
                                                </form>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="px-4 py-4 text-center text-muted">{{ __('No month accrued yet.') }}</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            {{-- Settlements --}}
            <div class="tab-pane fade {{ $tab === 'settlements' ? 'show active' : '' }}" id="eosbSettlements" role="tabpanel">
                <div class="card border-0 shadow-sm rounded-3 overflow-hidden">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr class="small fw-bold text-uppercase text-secondary">
                                    <th class="px-4 py-3">{{ __('Employee') }}</th>
                                    <th class="px-4 py-3">{{ __('Reason') }}</th>
                                    <th class="px-4 py-3">{{ __('Last Working Day') }}</th>
                                    <th class="px-4 py-3">{{ __('Service') }}</th>
                                    <th class="px-4 py-3 text-end">{{ __('Benefit') }}</th>
                                    <th class="px-4 py-3">{{ __('Status') }}</th>
                                    <th class="px-4 py-3 text-end">{{ __('Actions') }}</th>
                                </tr>
                            </thead>
                            <tbody class="small">
                                @forelse($settlements as $s)
                                    <tr>
                                        <td class="px-4 py-2 fw-bold text-dark">{{ $s->employee->name ?? '—' }}</td>
                                        <td class="px-4 py-2">{{ $s->reasonLabel() }}</td>
                                        <td class="px-4 py-2">{{ $s->last_working_day->format('d-m-Y') }}</td>
                                        <td class="px-4 py-2">{{ \App\Services\Payroll\EosbCalculator::serviceLabel((float) $s->service_years) }}</td>
                                        <td class="px-4 py-2 text-end tabular-nums fw-bold">{{ $money($s->amount) }}</td>
                                        <td class="px-4 py-2">
                                            <span @class(['badge rounded-pill px-2 py-1 border', 'bg-success-subtle text-success border-success-subtle' => $s->isPaid(), 'bg-warning-subtle text-warning-emphasis border-warning-subtle' => !$s->isPaid()])>
                                                {{ __(ucfirst($s->status)) }}
                                            </span>
                                        </td>
                                        <td class="px-4 py-2 text-end">
                                            <a href="{{ route('payroll.eosb.settlements.show', $s) }}" class="btn btn-outline-secondary btn-sm rounded-circle opacity-75" title="{{ __('View') }}"><i class="bi bi-eye"></i></a>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="7" class="px-4 py-5 text-center text-muted">
                                        <i class="bi bi-person-dash display-6 d-block mb-2 opacity-25"></i>{{ __('No end of service settlements yet.') }}
                                    </td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- New settlement --}}
    <div class="modal fade" id="newSettlementModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST" action="{{ route('payroll.eosb.settlements.store') }}">
                    @csrf
                    <div class="modal-header d-flex align-items-center justify-content-between">
                        <h5 class="modal-title fw-bold mb-0">{{ __('New Settlement') }}</h5>
                        <div class="d-flex gap-2">
                            <button type="button" class="btn btn-light border btn-sm d-flex align-items-center gap-1" data-bs-dismiss="modal">
                                <i class="bi bi-x-circle"></i> {{ __('Cancel') }}
                            </button>
                            <button type="submit" class="btn btn-primary btn-sm d-flex align-items-center gap-1">
                                <i class="bi bi-calculator"></i> {{ __('Work Out Benefit') }}
                            </button>
                        </div>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label small fw-bold required">{{ __('Employee') }}</label>
                            <select name="employee_id" class="form-select tom-select" required>
                                <option value="">{{ __('Select employee...') }}</option>
                                @foreach($leavers as $l)
                                    <option value="{{ $l->id }}">{{ $l->name }} — {{ __('left') }} {{ \Illuminate\Support\Carbon::parse($l->terminated_at)->format('d-m-Y') }}</option>
                                @endforeach
                            </select>
                            <div class="form-text">{{ __('Only employees with a termination date (Masters › Employees) and no settlement yet are listed.') }}</div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-bold required">{{ __('Reason for Leaving') }}</label>
                            <select name="reason" class="form-select tom-select" required>
                                <option value="">{{ __('Select reason...') }}</option>
                                @foreach(\App\Models\Payroll\EosbSettlement::REASONS as $k => [$label, $article])
                                    <option value="{{ $k }}">{{ __($label) }} ({{ $article }})</option>
                                @endforeach
                            </select>
                            <div class="form-text">{{ __('Resignation: nothing under 2 years, one third for 2–5 years, two thirds for 5–10 years, full from 10 years.') }}</div>
                        </div>
                        <div class="mb-0">
                            <label class="form-label small fw-bold">{{ __('Remarks') }}</label>
                            <textarea name="remarks" rows="2" class="form-control" maxlength="1000"></textarea>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>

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
