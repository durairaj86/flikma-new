@section('js','supplier')
@section('page-title', __('Suppliers'))
@section('hide-topbar', true)
<x-app-layout>
    <style>
        /* Inactive status tabs share the Pending tab's look; the active tab keeps its own colour with a white icon. */
        #listTabs .status-btn:not(.active) > span:first-child > i { color: var(--bs-warning) !important; }
        #listTabs .status-btn[id="confirmed"]:not(.active),
        #listTabs .status-btn[id="blocked"]:not(.active),
        #listTabs .status-btn[id="overdue"]:not(.active) { background: #f1f3f5; color: #495057; }
        #listTabs .status-btn.active > span:first-child > i { color: #fff !important; }
        /* Selected tab uses the same blue as the Customers "Active" tab. */
        #listTabs .status-btn[id="confirmed"].active { background: rgb(13, 110, 253) !important; color: #fff !important; }
    </style>
    <main class="gmail-content bg-white px-3">
        <style>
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
            #dataTable tbody td{vertical-align:top;padding:.8rem .5rem;border-bottom:1px solid #f1f3f5;white-space:normal;word-break:break-word}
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
            .sup-title { display: none; }
            body:not(.has-top-header) .sup-title { display: block; }
            /* Table header sits flush at the top of the card; the chips row only takes space when filters are applied. */
            .sup-chips-row:has(#supplierFilterChips:empty) { display: none !important; }
            /* header row styled like the Credit Note list */
            #dataTable thead th { background-color: #f8f9fa !important; color: #6c757d; font-weight: 600; text-transform: uppercase; border-bottom: 1px solid #e9ecef; padding: 0.65rem 0.75rem; font-size: 12.5px; letter-spacing: .02em; }
            #dataTable thead th:first-child { border-top-left-radius: 8px; }
            #dataTable thead th:last-child { border-top-right-radius: 8px; }
            /* same header as the Customer list (these come after the base rule above, so they win) */
            #dataTable thead th:first-child{min-width:210px}
            #dataTable thead th{white-space:nowrap;font-size:12px;letter-spacing:.01em}
            #dataTable thead th{padding-inline:.5rem}
        </style>
        <div class="d-flex align-items-center justify-content-between gap-2 flex-wrap pt-2 pb-0">
            <h4 class="fw-bold text-dark mb-0 sup-title">@yield('page-title')</h4>
            <div class="d-flex align-items-center gap-2 ms-auto">
                <button class="btn btn-primary rounded-pill px-4" id="new">{{ __('New Supplier') }}</button>
                <a class="btn btn-icon-search rounded-circle" href="/suppliers/import" title="{{ __('Import') }}" aria-label="{{ __('Import') }}"><i class="bi bi-upload"></i></a>
            </div>
        </div>
        <!-- Summary -->
        <div class="row g-3 pt-3" id="supplierSummary">
            <div class="col-6 col-lg-3"><div class="cl-card cl-blue"><div class="cl-ico"><i class="bi bi-building"></i></div><div class="cl-body"><div class="cl-lbl">{{ __('Active suppliers') }}</div><div class="cl-val" id="sumActive">0</div></div></div></div>
            <div class="col-6 col-lg-3"><div class="cl-card cl-amber"><div class="cl-ico"><i class="bi bi-cash-stack"></i></div><div class="cl-body"><div class="cl-lbl">{{ __('Total payable') }}</div><div class="cl-val" id="sumPayable">0</div></div></div></div>
            <div class="col-6 col-lg-3"><div class="cl-card cl-red"><div class="cl-ico"><i class="bi bi-exclamation-triangle"></i></div><div class="cl-body"><div class="cl-lbl">{{ __('Overdue') }}</div><div class="cl-val" id="sumOverdue">0</div></div></div></div>
            <div class="col-6 col-lg-3"><div class="cl-card cl-green"><div class="cl-ico"><i class="bi bi-wallet2"></i></div><div class="cl-body"><div class="cl-lbl">{{ __('Advance paid') }}</div><div class="cl-val" id="sumAdvance">0</div></div></div></div>
        </div>
        <!-- Tabs -->
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 py-3">
            <div class="align-items-center flex-shrink-0">
                <div class="gap-4">
                    <ul class="nav align-items-center" id="listTabs" role="tablist"
                        aria-label="Navigation 13">
                        <li class="nav-item me-2">
                            <button
                                class="nav-link px-3 py-2 d-flex align-items-center justify-content-between status-btn active"
                                data-bs-toggle="tab" data-bs-target="#tab-basic" type="button" id="confirmed">
                                <span><i class="bi bi-check-circle me-1"></i> {{ __('Active') }} -</span>
                                <span class="status-count ms-2"
                                      id="confirmedCount">0</span>
                            </button>
                        </li>
                        <li class="nav-item me-2">
                            <button
                                class="nav-link px-3 py-2 d-flex align-items-center justify-content-between status-btn"
                                data-bs-toggle="tab" data-bs-target="#tab-basic" type="button" id="overdue">
                                <span><i class="bi bi-exclamation-triangle me-1"></i> {{ __('Overdue') }} -</span>
                                <span class="status-count ms-2"
                                      id="overdueCount">0</span>
                            </button>
                        </li>
                        <li class="nav-item">
                            <button
                                class="nav-link px-3 py-2 d-flex align-items-center justify-content-between status-btn"
                                data-bs-toggle="tab" data-bs-target="#tab-basic" type="button" id="blocked">
                                <span><i class="bi bi-slash-circle me-1"></i> {{ __('Blocked') }} -</span>
                                <span class="status-count ms-2"
                                      id="blockedCount">0</span>
                            </button>
                        </li>
                    </ul>
                </div>
            </div>
                <div class="d-flex align-items-center gap-2">
                    <div class="search-box position-relative">
                        <i class="bi bi-search position-absolute top-50 start-0 translate-middle-y ms-3 text-muted"></i>

                        <input type="text" id="customSearch" class="form-control rounded-pill ps-5"
                               placeholder="{{ __('Search suppliers...') }}" aria-label="{{ __('Search suppliers...') }}">
                    </div>
                    <div class="dropdown">
                        <button class="btn btn-icon-search rounded-circle position-relative" type="button" id="supplierFilterBtn"
                                data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false"
                                title="{{ __('Filter') }}" aria-label="{{ __('Filter') }}">
                            <i class="bi bi-funnel"></i>
                            <span class="badge bg-primary rounded-pill d-none position-absolute top-0 start-100 translate-middle" id="supplierFilterBadge">0</span>
                        </button>
                        <div class="dropdown-menu dropdown-menu-end p-3 shadow" id="supplierFilterForm" style="width:320px;">
                            <div class="mb-3">
                                <label class="form-label small text-muted mb-1">{{ __('Joined Date') }}</label>
                                <div class="d-flex gap-2">
                                    <input type="text" class="form-control datepicker" id="filter-joined-from" data-min-date="01-01-2000" data-max-date="31-12-2099" aria-label="{{ __('From') }}">
                                    <input type="text" class="form-control datepicker" id="filter-joined-to" data-min-date="01-01-2000" data-max-date="31-12-2099" aria-label="{{ __('To') }}">
                                </div>
                            </div>
                            <div class="d-flex justify-content-between">
                                <button type="button" class="btn btn-sm btn-light" id="supplier-filter-clear">{{ __('Clear') }}</button>
                                <button type="button" class="btn btn-sm btn-primary" id="supplier-filter-apply">{{ __('Apply') }}</button>
                            </div>
                        </div>
                    </div>
                </div>
        </div>
        {{-- min-height guarantees room for a fully-expanded row action dropdown
             even with very few rows — overflow:hidden here clips the menu (a
             DOM descendant of this card) at its bottom edge once the menu's
             rendered height exceeds the card's natural content height. --}}
        <div class="border bdr-r-10 pb-3 flex-grow-1">
            <!-- Search & New -->
            <div class="d-flex justify-content-between align-items-center px-3 pt-3 flex-shrink-0 sup-chips-row">
                {{--<div id="searchLabels" class="mb-3 d-flex flex-wrap gap-2"></div>--}}

                <div class="d-flex flex-wrap align-items-center" id="supplierFilterChips"></div>
            </div>

            <!-- Table with scroll -->
            <div class="flex-grow-1">
                <div class="cl-table-wrap">
                <table class="table align-middle custom-table mb-0" id="dataTable" data-title="Supplier" data-model-size="md" data-min-height="min-height:51vh;">
                    <thead>
                    <tr>
                        <th class="ps-3">{{ __('Supplier') }}</th>
                        <th>{{ __('Contact') }}</th>
                        <th>{{ __('Location') }}</th>
                        <th>{{ __('Tax') }}</th>
                        <th class="cl-hl-h">{{ __('Credit Limit') }}</th>
                        <th class="cl-hl-h text-end">{{ __('Due') }}</th>
                        <th class="cl-hl-h text-end">{{ __('Advance') }}</th>
                        <th>{{ __('Joined') }}</th>
                        <th class="text-center pe-3">{{ __('Actions') }}</th>
                    </tr>
                    </thead>
                    <tbody>

                    </tbody>
                </table>
                </div>
            </div>
            <!--end::Row-->
        </div>
    </main>
    @include('modules.supplier.supplier-view')
</x-app-layout>
