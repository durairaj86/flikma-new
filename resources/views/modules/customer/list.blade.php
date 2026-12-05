@section('js','customer')
@section('page-title', __('Customer Directory'))
@section('hide-topbar', true)
<x-app-layout>
    <!-- Main Content -->
    <main class="gmail-content bg-white px-3">
        <style>
            /* Inactive status tabs all use the Pending tab's colour; the active tab keeps its own. */
            #listTabs .status-btn:not(.active) > span:first-child > i { color: var(--bs-warning) !important; }
            /* Active tab: icon turns white so it stays visible on the filled background. */
            #listTabs .status-btn.active > span:first-child > i { color: #fff !important; }
            /* Selected "Active" tab uses blue instead of the default green. */
            #listTabs .status-btn[id="confirmed"].active { background: rgb(13, 110, 253) !important; color: #fff !important; }
            /* Active / Blocked / Overdue look like the inactive Pending tab (same background and text). */
            #listTabs .status-btn[id="confirmed"]:not(.active),
            #listTabs .status-btn[id="blocked"]:not(.active),
            #listTabs .status-btn[id="overdue"]:not(.active) { background: #f1f3f5; color: #495057; }
        </style>
        <style>
        /* Table header sits flush at the top of the card; the chips row only takes space when filters are applied. */
        .cust-chips-row:has(#customerFilterChips:empty) { display: none !important; }
        /* header row styled like the Credit Note list */
        #dataTable thead th { background-color: #f8f9fa !important; color: #6c757d; font-weight: 600; text-transform: uppercase; border-bottom: 1px solid #e9ecef; padding: 0.65rem 0.75rem; font-size: 12.5px; letter-spacing: .02em; }
        #dataTable thead th:first-child { border-top-left-radius: 8px; }
        #dataTable thead th:last-child { border-top-right-radius: 8px; }
        .cl-card{display:flex;align-items:center;gap:10px;border-radius:12px;padding:10px 12px;height:100%;border:1px solid transparent;min-width:0}
        #customerSummary > div,#supplierSummary > div{min-width:0}
        .cl-card .cl-ico{width:34px;height:34px;border-radius:9px;display:flex;align-items:center;justify-content:center;font-size:17px;flex:none;background:#fff}
        .cl-card .cl-body{min-width:0;flex:1}
        .cl-card .cl-lbl{font-size:10.5px;font-weight:600;text-transform:uppercase;letter-spacing:.04em;line-height:1.2;opacity:.85}
        .cl-card .cl-lbl{display:flex;justify-content:space-between;align-items:center;gap:8px}.cl-card .cl-r{display:inline-flex;align-items:center;gap:5px;flex:none}.cl-chip{background:#fff;border-radius:99px;padding:0 7px;font-size:11px;line-height:1.5}
            .cl-card .cl-val{font-size:17px;font-weight:700;line-height:1.2;font-variant-numeric:tabular-nums;white-space:nowrap}.cl-card .cl-val small{font-size:10px}
        .cl-card .cl-note{font-size:11px;line-height:1.2;opacity:.8}
        .cl-blue{background:#eff6ff;border-color:#bfdbfe;color:#1e40af}.cl-blue .cl-ico{color:#2563eb}
        .cl-amber{background:#fffbeb;border-color:#fde68a;color:#92400e}.cl-amber .cl-ico{color:#d97706}
        .cl-red{background:#fef2f2;border-color:#fecaca;color:#991b1b}.cl-red .cl-ico{color:#dc2626}
        .cl-green{background:#f0fdf4;border-color:#bbf7d0;color:#166534}.cl-green .cl-ico{color:#16a34a}
        #dataTable tbody td{vertical-align:top;padding:.8rem .75rem;border-bottom:1px solid #f1f3f5}
        #dataTable thead th.cl-hl-h{background:#eef2ff !important;color:#3b4bb8}
        #dataTable tbody td.cl-hl{background:#fafbff}
        .cl-av{width:38px;height:38px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:600;font-size:12.5px;flex:none}
        .cl-sub{font-size:12px;color:#6c757d}
        .cl-code{margin-inline-start:8px;background:#f1f3f5;border-radius:4px;padding:0 6px;font-size:11px;color:#495057}
        .cl-badge{font-size:11px;border-radius:99px;padding:2px 8px;display:inline-block}
        .cl-bar{height:5px;border-radius:3px;background:#e9ecef;overflow:hidden;margin:5px 0 3px;min-width:80px}
        .cl-bar i{display:block;height:100%}
        .cl-money{font-size:15px;font-weight:700;font-variant-numeric:tabular-nums}
        .cl-table-wrap{overflow-x:auto}
        #dataTable tbody td{white-space:normal;word-break:break-word}
        #dataTable thead th:first-child{min-width:210px}
            #dataTable thead th{white-space:nowrap;font-size:12px;letter-spacing:.01em}
        #dataTable thead th{padding-inline:.5rem}
        #dataTable tbody td{padding-inline:.5rem}
            .cust-title { display: none; }
            body:not(.has-top-header) .cust-title { display: block; }
        </style>
        <div class="d-flex align-items-center justify-content-between gap-2 flex-wrap pt-2 pb-0">
            <h4 class="fw-bold text-dark mb-0 cust-title">@yield('page-title')</h4>
            <div class="d-flex align-items-center gap-2 ms-auto">
                <button class="btn btn-primary rounded-pill px-4" id="new">{{ __('New Customer') }}</button>
                <a class="btn btn-icon-search rounded-circle" href="/customers/import" title="{{ __('Import') }}" aria-label="{{ __('Import') }}"><i class="bi bi-upload"></i></a>
            </div>
        </div>
        <!-- Summary -->
        <div class="row g-3 pt-3" id="customerSummary">
            <div class="col-6 col-lg-3"><div class="cl-card cl-blue"><div class="cl-ico"><i class="bi bi-people"></i></div><div class="cl-body"><div class="cl-lbl">{{ __('Active customers') }}</div><div class="cl-val" id="sumActive">0</div></div></div></div>
            <div class="col-6 col-lg-3"><div class="cl-card cl-amber"><div class="cl-ico"><i class="bi bi-cash-stack"></i></div><div class="cl-body"><div class="cl-lbl">{{ __('Total receivable') }}</div><div class="cl-val" id="sumReceivable">0</div></div></div></div>
            <div class="col-6 col-lg-3"><div class="cl-card cl-red"><div class="cl-ico"><i class="bi bi-exclamation-triangle"></i></div><div class="cl-body"><div class="cl-lbl">{{ __('Overdue') }}</div><div class="cl-val" id="sumOverdue">0</div></div></div></div>
            <div class="col-6 col-lg-3"><div class="cl-card cl-green"><div class="cl-ico"><i class="bi bi-wallet2"></i></div><div class="cl-body"><div class="cl-lbl">{{ __('Unused advance and credit') }}</div><div class="cl-val" id="sumUnused">0</div></div></div></div>
        </div>
        <!-- Tabs -->
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 py-3">
            <div class="align-items-center flex-shrink-0">
                <div class="gap-4">
                    <ul class="nav align-items-center" id="listTabs" role="tablist"
                        aria-label="Navigation 13">
                        <li class="nav-item me-2">
                            <button
                                class="nav-link py-2 d-flex align-items-center justify-content-between active status-btn"
                                data-bs-toggle="tab" data-bs-target="#tab-basic" type="button" id="confirmed">
                                <span><i class="bi bi-check-circle text-success me-1"></i> {{ __('Active') }} -</span>
                                <span class="status-count ms-2" id="confirmedCount">0</span>
                            </button>
                        </li>
                        <li class="nav-item me-2">
                            <button class="nav-link py-2 d-flex align-items-center justify-content-between status-btn"
                                    data-bs-toggle="tab" data-bs-target="#tab-basic" type="button" id="blocked">
                                <span><i class="bi bi-slash-circle text-secondary me-1"></i> {{ __('Blocked') }} -</span>
                                <span class="status-count ms-2" id="blockedCount">0</span>
                            </button>
                        </li>
                        <li class="nav-item me-2">
                            <button class="nav-link py-2 d-flex align-items-center justify-content-between status-btn"
                                    data-bs-toggle="tab" data-bs-target="#tab-basic" type="button" id="overdue">
                                <span><i class="bi bi-exclamation-triangle text-warning me-1"></i> {{ __('Overdue') }} -</span>
                                <span class="status-count ms-2" id="overdueCount">0</span>
                            </button>
                        </li>
                    </ul>
                </div>
            </div>
                <div class="d-flex align-items-center gap-2">
                    <div class="search-box position-relative">
                        <i class="bi bi-search position-absolute top-50 start-0 translate-middle-y ms-3 text-muted"></i>

                        <input type="text" id="customSearch" class="form-control rounded-pill ps-5"
                               placeholder="{{ __('Search customers...') }}" aria-label="{{ __('Search customers...') }}">
                    </div>
                    <div class="dropdown">
                        <button class="btn btn-icon-search rounded-circle position-relative" title="{{ __('Filter') }}" aria-label="{{ __('Filter') }}" type="button" id="customerFilterBtn"
                                data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">
                            <i class="bi bi-funnel"></i>
                            <span class="badge bg-primary rounded-pill d-none position-absolute top-0 start-100 translate-middle" id="customerFilterBadge">0</span>
                        </button>
                        <div class="dropdown-menu dropdown-menu-end p-3 shadow" id="customerFilterForm" style="width:320px;">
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
                                <label class="form-label small text-muted mb-1">{{ __('Joined Date') }}</label>
                                <div class="d-flex gap-2">
                                    <input type="text" class="form-control datepicker" id="filter-joined-from" data-min-date="01-01-2000" data-max-date="31-12-2099" aria-label="{{ __('From') }}">
                                    <input type="text" class="form-control datepicker" id="filter-joined-to" data-min-date="01-01-2000" data-max-date="31-12-2099" aria-label="{{ __('To') }}">
                                </div>
                            </div>
                            <div class="d-flex justify-content-between">
                                <button type="button" class="btn btn-sm btn-light" id="customer-filter-clear">{{ __('Clear') }}</button>
                                <button type="button" class="btn btn-sm btn-primary" id="customer-filter-apply">{{ __('Apply') }}</button>
                            </div>
                        </div>
                    </div>
                </div>
        </div>

        <!-- Table Section -->
        <div class="border bdr-r-10 pb-3">
            <!-- Search & New -->
            <div class="d-flex justify-content-between px-3 pt-3 flex-shrink-0 cust-chips-row">
                {{--<div id="searchLabels" class="mb-3 d-flex flex-wrap gap-2"></div>--}}

                <!-- Example static label -->
                {{--<div class="d-inline-flex align-items-center bg-light border rounded-pill px-2 py-1 me-2 mb-2 small" style="font-size: 0.8rem;">
                    <span class="me-2">Date: 10-12-2024 / 10-12-2025</span>
                    <button type="button" class="btn btn-sm btn-light p-0 border-0 d-flex align-items-center justify-content-center"
                            style="width: 16px; height: 16px; line-height: 1;" aria-label="Close" onclick="clearDateLabel()">
                        &times;
                    </button>
                </div>--}}
                <div class="d-flex flex-wrap align-items-center" id="customerFilterChips"></div>
            </div>

            <!-- Table with scroll -->
            {{--<div class="flex-grow-1 <!--overflow-auto-->">
                <table class="table align-middle dataTable" id="dataTable" data-title="Customer" data-model-size="md" data-min-height="min-height:51vh;">
                    <thead class="table-light bg-white">
                    <tr>
                        <th>#</th>
                        <th>Customer</th>
                        <th>Contact</th>
                        <th>Location</th>
                        <th>Currency</th>
                        <th>VAT #</th>
                        <th>Credit</th>
                        <th>Salesperson</th>
                        <th>Joined</th>
                        <th class="text-center">Actions</th>
                    </tr>
                    </thead>
                    <tbody>
                    </tbody>
                </table>
            </div>--}}
            <div>
                {{--<div class="card-header bg-white py-3">
                    <div class="row align-items-center">
                        <div class="col">
                            <h6 class="mb-0 fw-bold">Customer Directory</h6>
                        </div>
                        <div class="col-auto">
                        </div>
                    </div>
                </div>--}}

                    <div class="cl-table-wrap">
                    <table class="table align-middle custom-table mb-0" id="dataTable" data-title="Customer"
                           data-model-size="md" data-min-height="min-height:51vh;">
                        <thead>
                        <tr>
                            <th class="ps-3">{{ __('Customer') }}</th>
                            <th>{{ __('Contact') }}</th>
                            <th>{{ __('Location') }}</th>
                            <th>{{ __('Tax') }}</th>
                            <th class="cl-hl-h">{{ __('Credit Limit') }}</th>
                            <th class="cl-hl-h text-end">{{ __('Due') }}</th>
                            <th class="cl-hl-h text-end">{{ __('Unused Amount') }}</th>
                            <th>{{ __('Salesperson') }} / {{ __('Joined') }}</th>
                            <th class="text-center pe-3">{{ __('Actions') }}</th>
                        </tr>
                        </thead>
                        <tbody>

                        </tbody>
                    </table>
                    </div>

            </div>
        </div>
    </main>

    @include('modules.customer.customer-view')
    @include('modules.email.send-email')


</x-app-layout>
