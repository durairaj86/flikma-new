@section('page-title', __('Prospects'))
@section('js','prospect')
@section('hide-topbar', true)
<x-app-layout>
    <!-- Main Content -->
    <style>
        /* Selected tab uses the same blue as the Customers "Active" tab, with a white icon. */
        #listTabs .status-btn.active { background: rgb(13, 110, 253) !important; color: #fff !important; }
        #listTabs .status-btn.active .status-count { color: #fff !important; }
        #listTabs .status-btn.active > span:first-child > i { color: #fff !important; }
    </style>
    <main class="gmail-content bg-white px-3">
        <style>
            /* same compact tile as the Customers page */
            .pr-kpi{border:1px solid #e9ecef;border-radius:10px;padding:9px 14px;background:#fff;height:100%}
            .pr-kpi small{display:block;color:#6c757d;font-size:11px;text-transform:uppercase;letter-spacing:.04em;font-weight:600}
            .pr-kpi .v{font-size:19px;font-weight:700;font-variant-numeric:tabular-nums;white-space:nowrap}
            .pr-kpi em{font-style:normal;font-size:11px;color:#94a3b8;margin-left:4px}
            #listTabs .status-btn:not(.active){background:#f1f3f5;color:#495057}
            #listTabs .status-btn:not(.active) > span:first-child > i{color:var(--bs-warning) !important}
            #dataTable thead th{background-color:#f8f9fa !important;color:#6c757d;font-weight:600;text-transform:uppercase;border-bottom:1px solid #e9ecef;padding:.65rem .5rem;font-size:12.5px;letter-spacing:.02em;white-space:normal}
            #dataTable tbody td{padding:.8rem .5rem;vertical-align:top;border-bottom:1px solid #f1f3f5;white-space:normal;word-break:break-word}
            #dataTable thead th.pr-hl-h{background:#eef2ff !important;color:#3b4bb8}
            #dataTable tbody td.pr-hl{background:#fafbff}
            .pr-av{width:38px;height:38px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:600;font-size:12.5px;flex:none}
            .pr-sub{font-size:12px;color:#6c757d}
            .pr-code{margin-inline-start:8px;background:#f1f3f5;border-radius:4px;padding:0 6px;font-size:11px;color:#495057}
            .pr-badge{font-size:11px;border-radius:99px;padding:2px 8px;display:inline-block}
            .pr-table-wrap{overflow-x:auto}
            .pro-title { display: none; }
            body:not(.has-top-header) .pro-title { display: block; }
            /* Table header sits flush at the top of the card; the chips row only takes space when filters are applied. */
            .pro-chips-row:has(#prospectFilterChips:empty) { display: none !important; }
            #dataTable thead th:first-child { border-top-left-radius: 10px; }
            #dataTable thead th:last-child { border-top-right-radius: 10px; }
        </style>
        <div class="d-flex align-items-center justify-content-between gap-2 flex-wrap pt-2 pb-0">
            <h4 class="fw-bold text-dark mb-0 pro-title">@yield('page-title')</h4>
            <div class="d-flex align-items-center gap-2 ms-auto">
                <button class="btn btn-primary rounded-pill px-4" id="new">{{ __('New Prospect') }}</button>
            </div>
        </div>
        <!-- Summary -->
        <div class="row g-3 pt-3" id="prospectSummary">
            <div class="col-6 col-lg-3"><div class="pr-kpi"><small>{{ __('Total prospects') }}</small><b class="v" id="sumTotal">0</b></div></div>
            <div class="col-6 col-lg-3"><div class="pr-kpi"><small>{{ __('New this week') }}</small><b class="v" id="sumNew">0</b><em id="sumNewMail"></em></div></div>
            <div class="col-6 col-lg-3"><div class="pr-kpi"><small>{{ __('Follow-ups due') }}</small><b class="v text-danger" id="sumDue">0</b><em id="sumOverdue"></em></div></div>
            <div class="col-6 col-lg-3"><div class="pr-kpi"><small>{{ __('Quoted') }}</small><b class="v text-success" id="sumQuoted">0</b><em id="sumQuotedPct"></em></div></div>
        </div>
        <!-- Tabs -->
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 py-3">
            <div class="align-items-center flex-shrink-0">
                <div class="gap-4">
                    <ul class="nav align-items-center" id="listTabs" role="tablist"
                        aria-label="Navigation 13">
                        @foreach(['all' => ['bi-people', __('All')], 'new' => ['bi-stars', __('New')], 'contacted' => ['bi-telephone', __('Contacted')], 'qualified' => ['bi-check2-circle', __('Qualified')], 'lost' => ['bi-x-circle', __('Lost')]] as $key => [$icon, $label])
                            <li class="nav-item me-2">
                                <button class="nav-link px-3 py-2 d-flex align-items-center justify-content-between status-btn {{ $key === 'all' ? 'active' : '' }}"
                                        data-bs-toggle="tab" data-bs-target="#tab-basic" type="button" id="{{ $key }}Tab">
                                    <span><i class="bi {{ $icon }} me-1"></i> {{ $label }} -</span>
                                    <span class="status-count ms-2" id="{{ $key }}Count">0</span>
                                </button>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
                <div class="d-flex align-items-center gap-2">
                    <div class="search-box position-relative">
                        <i class="bi bi-search position-absolute top-50 start-0 translate-middle-y ms-3 text-muted"></i>

                        <input type="text" id="customSearch" class="form-control rounded-pill ps-5"
                               placeholder="{{ __('Search prospects...') }}" aria-label="{{ __('Search prospects...') }}">
                    </div>
                    <div class="dropdown">
                        <button class="btn btn-icon-search rounded-circle position-relative" type="button" id="prospectFilterBtn"
                                data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false"
                                title="{{ __('Filter') }}" aria-label="{{ __('Filter') }}">
                            <i class="bi bi-funnel"></i>
                            <span class="badge bg-primary rounded-pill d-none position-absolute top-0 start-100 translate-middle" id="prospectFilterBadge">0</span>
                        </button>
                        <div class="dropdown-menu dropdown-menu-end p-3 shadow" id="prospectFilterForm" style="width:320px;">
                            <div class="mb-2">
                                <label class="form-label small text-muted mb-1">{{ __('Salesman') }}</label>
                                <select class="tom-select avoid-filter" id="filter-salesman" placeholder="{{ __('All Salesmen') }}">
                                    <option value="">{{ __('All Salesmen') }}</option>
                                    @foreach(\App\Models\Master\Salesperson\Salesperson::orderBy('name')->get(['id', 'name']) as $sp)
                                        <option value="{{ $sp->id }}">{{ $sp->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label small text-muted mb-1">{{ __('Created Date') }}</label>
                                <div class="d-flex gap-2">
                                    <input type="text" class="form-control datepicker" id="filter-joined-from" data-min-date="01-01-2000" data-max-date="31-12-2099" aria-label="{{ __('From') }}">
                                    <input type="text" class="form-control datepicker" id="filter-joined-to" data-min-date="01-01-2000" data-max-date="31-12-2099" aria-label="{{ __('To') }}">
                                </div>
                            </div>
                            <div class="d-flex justify-content-between">
                                <button type="button" class="btn btn-sm btn-light" id="prospect-filter-clear">{{ __('Clear') }}</button>
                                <button type="button" class="btn btn-sm btn-primary" id="prospect-filter-apply">{{ __('Apply') }}</button>
                            </div>
                        </div>
                    </div>
                </div>
        </div>

        <!-- Table Section -->
        <div class="border bdr-r-10 pb-3 flex-grow-1">
            <!-- Search & New -->
            <div class="d-flex justify-content-between px-3 pt-3 flex-shrink-0 pro-chips-row">
                {{--<div id="searchLabels" class="mb-3 d-flex flex-wrap gap-2"></div>--}}

                <div class="d-flex flex-wrap align-items-center" id="prospectFilterChips"></div>
            </div>

            <!-- Table with scroll -->
            <div class="flex-grow-1">
                <div class="pr-table-wrap">
                <table class="table align-middle custom-table mb-0" id="dataTable" data-title="Prospect" data-model-size="smd" data-min-height="min-height:0;">
                    <thead>
                    <tr>
                        <th class="ps-3">{{ __('Prospect') }}</th>
                        <th>{{ __('Contact') }}</th>
                        <th>{{ __('Requirement') }}</th>
                        <th class="pr-hl-h">{{ __('Pipeline') }}</th>
                        <th class="pr-hl-h">{{ __('Next follow-up') }}</th>
                        <th>{{ __('Salesperson') }} / {{ __('Created') }}</th>
                        <th class="text-center pe-3">{{ __('Actions') }}</th>
                    </tr>
                    </thead>
                    <tbody></tbody>
                </table>
                </div>
            </div>
        </div>
    </main>

    @include('modules.email.send-email')


</x-app-layout>
