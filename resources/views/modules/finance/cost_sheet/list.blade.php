@section('page-title', __('Cost Sheet'))
@section('hide-topbar', true)
@php
    $dec = decimals();
    $keep = array_filter($filters, fn ($x) => $x !== '');   // the filter panel's values, carried by the tab links and the search
    $money = fn ($v) => number_format((float) $v, $dec);
    $canCreate = userCan('finances.cost-sheets', 'create');
    $canDelete = userCan('finances.cost-sheets', 'delete');
@endphp
<x-app-layout>
    <main class="gmail-content bg-white px-3">
        <style>
            #listTabs .status-btn:not(.active) { background: #f1f3f5; color: #495057; }
            #listTabs .status-btn:not(.active) > span:first-child > i { color: var(--bs-warning) !important; }
            #listTabs .status-btn.active { background: rgb(13, 110, 253) !important; color: #fff !important; }
            #listTabs .status-btn.active > span:first-child > i { color: #fff !important; }
            .bg-cs-sale { background-color: #dcfce7; } .text-cs-sale { color: #166534; }
            .bg-cs-open { background-color: #e0e7ff; } .text-cs-open { color: #3730a3; }
        </style>
        <div class="d-flex align-items-center justify-content-between gap-2 flex-wrap pt-2 pb-0">
            <div>
                <h4 class="fw-bold text-dark mb-0">{{ __('Cost Sheet') }}</h4>
                <div class="text-muted small">{{ __('Expected sale and cost per job. The customer invoice is created from the cost sheet.') }}</div>
            </div>
            @if($canCreate)
                <button class="btn btn-primary rounded-pill px-4" id="costSheetNew">{{ __('New Cost Sheet') }}</button>
            @endif
        </div>

        <div id="filterPanel" class="card shadow-sm border-0 filter-panel-card {{ $activeFilters ? '' : 'd-none' }}">
            <div class="card-header bg-white border-0 pt-3 pb-0">
                <div class="d-flex align-items-center gap-2">
                    <span class="filter-panel-icon"><i class="bi bi-funnel-fill"></i></span>
                    <h6 class="mb-0 fw-semibold">{{ __('Filters') }}</h6>
                </div>
            </div>
            <div class="card-body pt-3">
                <form method="get" action="{{ url('invoice/cost-sheets') }}" novalidate>
                    <input type="hidden" name="tab" value="{{ $tab }}">
                    @if($q !== '')<input type="hidden" name="q" value="{{ $q }}">@endif
                    <div class="row g-4">
                        <div class="col-md-6 col-xl-4 form-filter">
                            <label class="form-label fw-medium filter-label-row">{{ __('Cost Sheet Date') }}</label>
                            <div class="filter-date-range">
                                <input type="text" class="form-control datepicker" name="from" value="{{ $filters['from'] }}" data-min-date="01-01-2000" data-max-date="31-12-2099" aria-label="{{ __('From') }}">
                                <i class="bi bi-arrow-right filter-date-range-arrow"></i>
                                <input type="text" class="form-control datepicker" name="to" value="{{ $filters['to'] }}" data-min-date="01-01-2000" data-max-date="31-12-2099" aria-label="{{ __('To') }}">
                            </div>
                        </div>
                        <div class="col-md-6 col-xl-3 form-filter">
                            <label class="form-label fw-medium filter-label-row">{{ __('Customer') }}</label>
                            <select class="tom-select avoid-filter" name="customer" data-live-search="true" placeholder="{{ __('All Customers') }}">
                                <option value="">{{ __('All Customers') }}</option>
                                @foreach($customers as $c)<option value="{{ $c->id }}" @selected((string) $filters['customer'] === (string) $c->id)>{{ $c->name_en }}</option>@endforeach
                            </select>
                        </div>
                        <div class="col-md-6 col-xl-3 form-filter">
                            <label class="form-label fw-medium filter-label-row">{{ __('Job') }}</label>
                            <select class="tom-select avoid-filter" name="job" data-live-search="true" placeholder="{{ __('All Jobs') }}">
                                <option value="">{{ __('All Jobs') }}</option>
                                @foreach($jobs as $j)<option value="{{ $j->id }}" @selected((string) $filters['job'] === (string) $j->id)>{{ $j->row_no }}</option>@endforeach
                            </select>
                        </div>
                        <div class="col-md-6 col-xl-2 form-filter">
                            <label class="form-label fw-medium filter-label-row">{{ __('Margin') }}</label>
                            <select class="tom-select avoid-filter" name="margin">
                                <option value="">{{ __('All') }}</option>
                                <option value="profit" @selected($filters['margin'] === 'profit')>{{ __('Profitable') }}</option>
                                <option value="loss" @selected($filters['margin'] === 'loss')>{{ __('Loss making') }}</option>
                            </select>
                        </div>
                    </div>
                    <div class="text-center mt-4 pt-2 border-top filter-panel-actions">
                        <a href="{{ url('invoice/cost-sheets?tab=' . $tab . ($q !== '' ? '&q=' . urlencode($q) : '')) }}" class="btn btn-light btn-round px-4 me-2">{{ __('Clear') }}</a>
                        <button class="btn btn-primary btn-round px-4" type="submit"><i class="bi bi-search me-1"></i> {{ __('Search') }}</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="d-flex align-items-center justify-content-between gap-2 flex-wrap py-3">
            <ul class="nav align-items-center" id="listTabs" role="tablist" aria-label="{{ __('Cost sheet status') }}">
                @foreach(\App\Http\Controllers\Job\CostSheetController::TABS as $key => $label)
                    <li class="nav-item me-2">
                        <a href="{{ url('invoice/cost-sheets?' . http_build_query(['tab' => $key] + ($q !== '' ? ['q' => $q] : []) + $keep)) }}" id="{{ $key }}"
                           class="nav-link px-3 py-2 d-flex align-items-center justify-content-between status-btn {{ $tab === $key ? 'active' : '' }}">
                            <span><i class="bi {{ ['all' => 'bi-collection', 'open' => 'bi-clock', 'invoiced' => 'bi-check-circle'][$key] ?? 'bi-circle' }} me-1"></i> {{ __($label) }} -</span>
                            <span class="status-count ms-2">{{ $counts[$key] ?? 0 }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
            <form method="get" action="{{ url('invoice/cost-sheets') }}" class="d-flex align-items-center gap-2" role="search">
                <input type="hidden" name="tab" value="{{ $tab }}">
                @foreach($keep as $k => $val)<input type="hidden" name="{{ $k }}" value="{{ $val }}">@endforeach
                <div class="search-box position-relative">
                    <i class="bi bi-search position-absolute top-50 start-0 translate-middle-y ms-3 text-muted"></i>
                    <input type="search" name="q" value="{{ $q }}" class="form-control rounded-pill ps-5" style="min-width:260px" maxlength="50"
                           placeholder="{{ __('Cost sheet, job, customer or invoice no.') }}" aria-label="{{ __('Search') }}">
                </div>
                <button class="btn btn-icon-search rounded-circle" id="toggle-summary" type="button" title="{{ __('Hide Summary') }}" aria-label="{{ __('Hide Summary') }}"><i class="bi bi-eye-slash"></i></button>
                <button class="btn btn-icon-search rounded-circle position-relative" id="filter-box" type="button" title="{{ __('Filter') }}" aria-label="{{ __('Filter') }}">
                    <i class="bi bi-funnel"></i>
                    @if($activeFilters)<span class="badge bg-primary rounded-pill position-absolute top-0 start-100 translate-middle">{{ $activeFilters }}</span>@endif
                </button>
            </form>
        </div>

        <div class="container-fluid pb-3 px-0" id="summary-cards">
            <div class="row g-3">
                <div class="col-12 col-lg-4">
                    <div class="ci-kpi bg-body-tertiary h-100">
                        <div class="ci-kpi-main">
                            <div class="ci-kpi-title text-muted"><i class="bi bi-calculator"></i>{{ __('Summary') }}</div>
                            <div class="ci-kpi-big"><span>{{ $counts['all'] ?? 0 }}</span><small class="text-muted">{{ __('Cost Sheets') }}</small></div>
                        </div>
                        <div class="ci-kpi-side">
                            <div class="ci-kv"><span>{{ __('Open') }}</span><b>{{ $counts['open'] ?? 0 }}</b></div>
                            <div class="ci-kv"><span>{{ __('Invoiced') }}</span><b>{{ $counts['invoiced'] ?? 0 }}</b></div>
                        </div>
                    </div>
                </div>
                <div class="col-12 col-lg-4">
                    <div class="ci-kpi bg-cs-sale h-100">
                        <div class="ci-kpi-main">
                            <div class="ci-kpi-title text-cs-sale"><i class="bi bi-graph-up-arrow"></i>{{ __('Expected Sale') }}</div>
                            <div class="ci-kpi-big"><span>{{ $money($totals['sale']) }}</span><small class="text-muted">{{ __('Total') }}</small></div>
                        </div>
                        <div class="ci-kpi-side">
                            <div class="ci-kv"><span>{{ __('Cost') }}</span><b>{{ $money($totals['cost']) }}</b></div>
                            <div class="ci-kv"><span>{{ __('Margin') }}</span><b class="{{ $totals['margin'] < 0 ? 'text-danger' : '' }}">{{ $money($totals['margin']) }}@if($totals['sale'] > 0) ({{ number_format($totals['margin'] / $totals['sale'] * 100, 1) }}%)@endif</b></div>
                        </div>
                    </div>
                </div>
                <div class="col-12 col-lg-4">
                    <div class="ci-kpi bg-cs-open h-100">
                        <div class="ci-kpi-main">
                            <div class="ci-kpi-title text-cs-open"><i class="bi bi-hourglass-split"></i>{{ __('Not Invoiced Yet') }}</div>
                            <div class="ci-kpi-big"><span>{{ $money($totals['open_sale']) }}</span><small class="text-muted">{{ __('Expected Sale') }}</small></div>
                        </div>
                        <div class="ci-kpi-side">
                            <div class="ci-kv"><span>{{ __('Cost') }}</span><b>{{ $money($totals['open_cost']) }}</b></div>
                            <div class="ci-kv"><span>{{ __('Margin') }}</span><b>{{ $money($totals['open_sale'] - $totals['open_cost']) }}</b></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="shadow bdr-r-10 py-3 flex-grow-1">
            <div class="table-responsive">
                <table class="table align-middle mb-0 list-head" id="costSheets">
                    <thead class="table-light">
                    <tr>
                        <th class="ps-3">{{ __('Cost Sheet') }}</th>
                        <th>{{ __('Job') }}</th>
                        <th>{{ __('Customer') }}</th>
                        <th class="text-end">{{ __('Sale') }}</th>
                        <th class="text-end">{{ __('Cost') }}</th>
                        <th class="text-end">{{ __('Margin') }}</th>
                        <th>{{ __('Updated') }}</th>
                        <th class="text-end pe-3">{{ __('Action') }}</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse($sheets as $s)
                        @php($margin = (float) $s->sale_total - (float) $s->cost_total)
                        <tr data-id="{{ $s->id }}" data-job="{{ $s->job_id }}" data-no="{{ $s->row_no }}">
                            <td class="ps-3">
                                <a href="#" class="fw-bold text-primary text-decoration-none cs-open">{{ $s->row_no ?: '#' . $s->id }}</a>
                                <div class="small text-muted">{{ $s->cost_sheet_date?->translatedFormat('d-M-Y') }}</div>
                                <div class="d-flex align-items-center gap-2 mt-1">
                                    @if($s->locked())
                                        <span class="badge bg-success-subtle text-success-emphasis"><i class="bi bi-lock-fill me-1"></i>{{ __('Invoiced') }}</span>
                                    @else
                                        <span class="badge bg-secondary-subtle text-secondary-emphasis">{{ __('Open') }}</span>
                                    @endif
                                </div>
                                {{-- the invoice made from it, under the cost sheet number --}}
                                @if($s->invoice)
                                    <div class="small mt-1"><i class="bi bi-receipt me-1 text-success"></i><span class="text-success fw-semibold">{{ $s->invoice->row_no }}</span></div>
                                @endif
                            </td>
                            <td class="text-nowrap"><div class="fw-semibold">{{ $s->job->row_no ?? '—' }}</div>@if($s->job && ($s->job->job_date ?: $s->job->posted_at))<div class="small text-muted">{{ \Illuminate\Support\Carbon::parse($s->job->job_date ?: $s->job->posted_at)->translatedFormat('d-M-Y') }}</div>@endif</td>
                            <td><div>{{ $s->job->customer->name_en ?? '—' }}</div><div class="small text-muted">{{ $s->job->customer->row_no ?? '' }}</div></td>
                            <td class="text-end">{{ $money($s->sale_total) }}</td>
                            <td class="text-end">{{ $money($s->cost_total) }}</td>
                            <td class="text-end fw-semibold {{ $margin < 0 ? 'text-danger' : 'text-success' }}">
                                {{ $money($margin) }}
                                @if((float) $s->sale_total > 0)<div class="small fw-normal">{{ number_format($margin / (float) $s->sale_total * 100, 1) }}%</div>@endif
                            </td>
                            <td class="small text-muted">{{ $s->updated_at?->format('d-m-Y H:i') }}</td>
                            <td class="text-end text-nowrap pe-3">
                                <button type="button" class="btn btn-sm btn-outline-primary rounded-pill cs-open">
                                    {{ $s->locked() ? __('View') : __('Edit') }}
                                </button>
                                @if($canDelete && !$s->locked())
                                    <button type="button" class="btn btn-sm btn-outline-danger rounded-pill cs-delete" aria-label="{{ __('Delete') }}"><i class="bi bi-trash"></i></button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center text-muted py-5">{{ $q !== '' ? __('No cost sheet matches the search.') : __('No cost sheets yet.') }}</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </main>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const base = GLOBAL_FN.buildUrl('invoice/cost-sheets');
            const reload = () => window.location.reload();
            const openSheet = (jobId, no) => webModal.openGlobalModal({
                title: @json(__('Cost Sheet')) + (no ? ' - ' + no : ''), url: base + '/job/' + jobId, content: null, size: '3xl', scroll: true, heightPct: 90,
            });

            // filter panel and summary cards, as on the customer invoice list
            if (typeof datepicker === 'function') datepicker();
            if (typeof initTomSelectForm === 'function') initTomSelectForm($('#filterPanel'));
            // the funnel button is wired by the shared script (startup.js), as on the invoice lists
            $('#toggle-summary').on('click', function () {
                const hidden = $('#summary-cards').toggleClass('d-none').hasClass('d-none');
                $(this).find('i').toggleClass('bi-eye-slash', !hidden).toggleClass('bi-eye', hidden);
            });

            $('#costSheetNew').on('click', function () {
                // one modal: the job is chosen in the cost sheet's own Job box
                webModal.openGlobalModal({title: @json(__('New Cost Sheet')), url: base + '/create', content: null, size: '3xl', scroll: true, heightPct: 90});
            });
            $(document).on('click', '#costSheets .cs-open', function (e) {
                e.preventDefault();
                const tr = $(this).closest('tr');
                openSheet(tr.data('job'), tr.data('no'));
            });
            $(document).on('click', '#costSheets .cs-delete', function () {
                const tr = $(this).closest('tr');
                appConfirm({
                    title: @json(__('Delete cost sheet?')), message: tr.data('no') + ': ' + @json(__('its lines are removed. The job and its documents stay.')),
                    button: @json(__('Delete')), btnClass: 'btn-danger', icon: 'bi-trash', tone: 'danger',
                    onConfirm: () => $.ajax({url: base + '/' + tr.data('id'), type: 'DELETE'})
                        .done(r => { toastr.success(r.message); reload(); })
                        .fail(xhr => toastr.error((xhr.responseJSON || {}).message || trans('Something went wrong!')))
                });
            });

            // saving the sheet or creating its invoice in the modal: show the new figures (only while on this page)
            const afterSave = () => setTimeout(reload, 300);
            window.costSheetSaved = afterSave;
            document.addEventListener('turbo:before-render', () => { if (window.costSheetSaved === afterSave) window.costSheetSaved = null; }, {once: true});
        });
    </script>
</x-app-layout>
