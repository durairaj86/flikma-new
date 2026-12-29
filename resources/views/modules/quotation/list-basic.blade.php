@section('page-title', __('Quotations'))
@section('hide-topbar', true)
@push('page-title-action')
    <button class="btn btn-link btn-sm text-muted p-0 text-decoration-none lh-1"
            data-bs-toggle="modal" data-bs-target="#quotationWorkflowModal"
            title="{{ __('How quotations work') }}">
        <i class="bi bi-info-circle fs-6"></i><span class="d-none d-md-inline ms-1" style="font-size:0.8rem;">{{ __('How it works') }}</span>
    </button>
@endpush
{{--
    Temporary basic/static replacement for modules.quotation.list.
    The original dynamic, column-settings-driven list is left untouched at
    resources/views/modules/quotation/list.blade.php (its Column Settings
    button/modal are just hidden with d-none there) — swap the route back to
    it whenever the dynamic column list is wanted again.

    This page intentionally does NOT load the "quotation" JS module (no
    @section('js', ...)), so none of the dynamic column-settings machinery
    runs here. Columns below are hardcoded (no Status column — it's already
    shown via the tabs). Filter, New Quotation, row actions, and click-to-view
    are all wired up with self-contained handlers below, reusing the same
    endpoints/shared helpers (FILTER, webModal, webDataTable.actions.icons,
    changeCustomerStatus, initTomSelectSearch) the rest of the app uses —
    module-agnostic pieces that don't need quotation.js loaded.
--}}
<x-app-layout>
    <script src="{{ asset('js/page-all-js/quotation.js') }}?v={{ appVersion() }}"></script>
    <style>
        /* Same tab look as the Customers list: inactive = soft grey with amber icon, active = blue with white icon. */
        #basicListTabs .status-btn:not(.active) { background: #f1f3f5; color: #495057; }
        /* a customer email reply waiting to be applied (Auto Mail Detect) */
        .qt-reply { display: inline-block; font-size: 11px; font-weight: 600; line-height: 1.25; border-radius: 8px; padding: 2px 8px; margin-top: 3px; cursor: pointer; border: 1px solid; }
        .qt-reply.accept { background: #e4f6ea; color: #15803d; border-color: #b7e4c7; }
        .qt-reply.revise { background: #fff1d6; color: #9a5b00; border-color: #f1d28a; }
        .qt-reply.cancel { background: #fde8e8; color: #b91c1c; border-color: #f5c2c2; }
        .qt-reply.question, .qt-reply.other { background: #e0f2fe; color: #075985; border-color: #bae6fd; }
        #basicQuotationTable tbody tr:has(.qt-reply) td:first-child { box-shadow: inset 3px 0 0 #6366f1; }
        #basicListTabs .status-btn:not(.active) > span:first-child > i { color: var(--bs-warning) !important; }
        #basicListTabs .status-btn.active { background: rgb(13, 110, 253) !important; color: #fff !important; }
        #basicListTabs .status-btn.active > span:first-child > i { color: #fff !important; }
        /* Header row background only (same light grey as the other lists); text styling unchanged. */
        #basicQuotationTable thead th { background-color: #f8f9fa !important; color:#6c757d; font-weight:600; text-transform:uppercase; font-size:12px; letter-spacing:.01em; white-space:nowrap; border-bottom:1px solid #e9ecef; }
        #basicQuotationTable thead th.qt-hl { background-color:#eef4ff !important; color:#0d6efd; }
        #basicQuotationTable tbody td.qt-hl { background:#fafcff; }
        .qt-tile{border:1px solid #e9ecef;border-radius:10px;padding:9px 14px;background:#fff;height:100%}
        .qt-tile small{display:block;color:#6c757d;font-size:11px;text-transform:uppercase;letter-spacing:.04em;font-weight:600}
        .qt-tile b{font-size:19px;font-variant-numeric:tabular-nums;white-space:nowrap}
        .qt-tile em{font-style:normal;font-size:11px;color:#94a3b8;margin-left:4px}
        .qt-sub{display:block;font-size:11.5px;color:#6c757d;line-height:1.35}
        .qt-late{color:#dc3545}
        .qt-mode{font-size:10px;font-weight:700;letter-spacing:.04em;border-radius:4px;padding:1px 5px;background:#e7f1ff;color:#0d6efd;margin-right:4px}
    </style>
    <main class="gmail-content bg-white px-3">
        <style>
            .quo-title { display: none; }
            body:not(.has-top-header) .quo-title { display: block; }
        </style>
        <div class="d-flex align-items-center justify-content-between gap-2 flex-wrap pt-2 pb-0">
            <div class="d-flex align-items-center gap-2 quo-title">
                <h4 class="fw-bold text-dark mb-0">@yield('page-title')</h4>
                @stack('page-title-action')
            </div>
            <div class="d-flex align-items-center gap-2 ms-auto">
                <button class="btn btn-primary rounded-pill px-4" id="new">{{ __('New Quotation') }}</button>
            </div>
        </div>

        <!-- Summary -->
        <div class="row g-3 pt-3" id="quotationSummary">
            <div class="col-6 col-lg-3"><div class="qt-tile"><small>{{ __('Open quotations') }}</small><b id="sumOpen">0</b></div></div>
            <div class="col-6 col-lg-3"><div class="qt-tile"><small>{{ __('Open value') }}</small><b id="sumValue">0.00</b><em class="sum-cur"></em></div></div>
            <div class="col-6 col-lg-3"><div class="qt-tile"><small>{{ __('Expiring in 7 days') }}</small><b class="text-warning" id="sumExpiring">0</b></div></div>
            <div class="col-6 col-lg-3"><div class="qt-tile"><small>{{ __('Accepted') }} / {{ __('Converted To Job') }}</small><b class="text-success" id="sumWon">0</b></div></div>
        </div>

        <div id="filterPanel" class="card shadow-sm border-0 d-none filter-panel-card">

            <!-- Header -->
            <div class="card-header bg-white border-0 pt-3 pb-0">
                <div class="d-flex align-items-center gap-2">
                    <span class="filter-panel-icon"><i class="bi bi-funnel-fill"></i></span>
                    <h6 class="mb-0 fw-semibold">{{ __('Filters') }}</h6>
                </div>
            </div>

            <div class="card-body pt-3">
                <form id="list-filter" method="post" novalidate="novalidate">
                    @csrf
                    <div class="row g-4">

                        <div class="col-md-6 col-xl-4 form-filter">
                            <label class="form-label fw-medium filter-label-row">{{ __('Quotation Date') }}</label>
                            <div class="filter-date-range">
                                <input type="text" class="form-control datepicker from-date default-filter" id="filter-from-date" name="filter-from-date" autocomplete="off" data-min-date="01-01-2000" data-max-date="31-12-2099"
                                       value="{{ \Carbon\Carbon::today()->subMonths(3)->startOfMonth()->format('d-m-Y') }}">
                                <i class="bi bi-arrow-right filter-date-range-arrow"></i>
                                <input type="text" class="form-control datepicker to-date default-filter" id="filter-to-date" name="filter-to-date" autocomplete="off" data-min-date="01-01-2000" data-max-date="31-12-2099"
                                       value="{{ \Carbon\Carbon::today()->format('d-m-Y') }}">
                            </div>
                        </div>

                        <div class="col-md-6 col-xl-2 form-filter">
                            <label class="form-label fw-medium filter-label-row">{{ __('Customer') }}</label>
                            <x-common.customers multiple></x-common.customers>
                        </div>

                        <div class="col-md-6 col-xl-3 form-filter pol-pod-select">
                            <div class="d-flex align-items-center justify-content-between filter-label-row">
                                <label class="form-label fw-medium mb-0">
                                    {{ __('POL') }} <span class="text-muted fw-normal">({{ __('Port of Loading') }})</span>
                                </label>
                                <div class="shipment-toggle">
                                    <input type="radio" class="btn-check basic-sync-sea avoid-filter" name="basic_shipment_mode" id="basicPolSea" value="sea" checked>
                                    <label for="basicPolSea">{{ __('Sea') }}</label>
                                    <input type="radio" class="btn-check basic-sync-air avoid-filter" name="basic_shipment_mode" id="basicPolAir" value="air">
                                    <label for="basicPolAir">{{ __('Air') }}</label>
                                </div>
                            </div>
                            <select id="filter-pol" name="filter-pol" class="tom-select-search" data-placeholder="{{ __('Select Port of Loading') }}">
                                <option value=""></option>
                            </select>
                        </div>

                        <div class="col-md-6 col-xl-3 form-filter pol-pod-select">
                            <div class="d-flex align-items-center justify-content-between filter-label-row">
                                <label class="form-label fw-medium mb-0">
                                    {{ __('POD') }} <span class="text-muted fw-normal">({{ __('Port of Discharge') }})</span>
                                </label>
                                <div class="shipment-toggle">
                                    <input type="radio" class="btn-check basic-sync-sea avoid-filter" name="basic_shipment_mode_2" id="basicPodSea" value="sea" checked>
                                    <label for="basicPodSea">{{ __('Sea') }}</label>
                                    <input type="radio" class="btn-check basic-sync-air avoid-filter" name="basic_shipment_mode_2" id="basicPodAir" value="air">
                                    <label for="basicPodAir">{{ __('Air') }}</label>
                                </div>
                            </div>
                            <select id="filter-pod" name="filter-pod" class="tom-select-search" data-placeholder="{{ __('Select Port of Discharge') }}">
                                <option value=""></option>
                            </select>
                        </div>

                    </div>

                    <!-- Action Buttons -->
                    <div class="text-center mt-4 pt-2 border-top filter-panel-actions">
                        <button class="btn btn-primary btn-round px-4" type="button" id="apply-filter">
                            <i class="bi bi-search me-1"></i> {{ __('Search') }}
                        </button>
                    </div>

                </form>
            </div>
        </div>

        <!-- Tabs -->
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 py-3">
            <div class="align-items-center flex-shrink-0">
                <ul class="nav align-items-center" id="basicListTabs" role="tablist">
                    <li class="nav-item me-2">
                        <button class="nav-link px-3 py-2 d-flex align-items-center justify-content-between active status-btn"
                                type="button" data-tab="pending">
                            <span><i class="bi bi-clock me-1"></i> {{ __('Pending') }} -</span>
                            <span class="status-count ms-2" id="pendingCount">0</span>
                        </button>
                    </li>
                    <li class="nav-item me-2">
                        <button class="nav-link py-2 d-flex align-items-center justify-content-between status-btn"
                                type="button" data-tab="accepted">
                            <span><i class="bi bi-check-circle me-1"></i> {{ __('Accepted') }} -</span>
                            <span class="status-count ms-2" id="acceptedCount">0</span>
                        </button>
                    </li>
                    <li class="nav-item me-2">
                        <button class="nav-link py-2 d-flex align-items-center justify-content-between status-btn"
                                type="button" data-tab="converted">
                            <span><i class="bi bi-arrow-repeat me-1"></i> {{ __('Converted To Job') }} -</span>
                            <span class="status-count ms-2" id="convertedCount">0</span>
                        </button>
                    </li>
                    <li class="nav-item me-2">
                        <button class="nav-link py-2 d-flex align-items-center justify-content-between status-btn"
                                type="button" data-tab="replies" title="{{ __('Quotations with a customer email reply waiting to be applied') }}">
                            <span><i class="bi bi-envelope-open me-1"></i> {{ __('Email Replies') }} -</span>
                            <span class="status-count ms-2" id="repliesCount">0</span>
                        </button>
                    </li>
                    <li class="nav-item me-2">
                        <button class="nav-link py-2 d-flex align-items-center justify-content-between status-btn"
                                type="button" data-tab="cancelled">
                            <span><i class="bi bi-x-circle me-1"></i> {{ __('Cancelled / Expired') }} -</span>
                            <span class="status-count ms-2" id="cancelledCount">0</span>
                        </button>
                    </li>
                </ul>
            </div>
            <div class="d-flex align-items-center gap-2">
                <div class="search-box position-relative">
                    <i class="bi bi-search position-absolute top-50 start-0 translate-middle-y ms-3 text-muted"></i>
                    <input type="text" id="customSearch" class="form-control rounded-pill ps-5"
                           placeholder="{{ __('Search quotations...') }}" aria-label="{{ __('Search quotations...') }}">
                </div>
                <button class="btn btn-icon-search rounded-circle" id="filter-box" type="button"
                        title="{{ __('Filter') }}" aria-label="{{ __('Filter') }}"><i class="bi bi-funnel"></i></button>
            </div>
        </div>

        <!-- Table Section -->
        <div class="shadow bdr-r-10 py-3 flex-grow-1">
            <!-- Applied filters appear here as removable chips (filled by FILTER.filteredColumn in startup.js) -->
            <div class="d-flex justify-content-between align-items-start gap-2 px-3 flex-shrink-0">
                <div id="filtered-data" class="d-flex flex-wrap align-items-center"></div>
                <div class="d-flex align-items-center gap-2 ms-auto mb-2 flex-shrink-0">
                    <label for="qtnPageLength" class="small text-muted mb-0">{{ __('Show') }}</label>
                    <select id="qtnPageLength" class="form-select form-select-sm w-auto" aria-label="{{ __('Rows per page') }}">
                        <option value="10" selected>10</option>
                        <option value="25">25</option>
                        <option value="50">50</option>
                        <option value="100">100</option>
                    </select>
                    <span class="small text-muted">{{ __('entries') }}</span>
                </div>
            </div>
            <div class="flex-grow-1">
                <table class="table align-middle list-head" id="basicQuotationTable" data-empty-noun="{{ __('quotations') }}">
                    <thead class="table-light sticky-top">
                    <tr>
                        <th>{{ __('Quote No') }}</th>
                        <th>{{ __('Client') }}</th>
                        <th>{{ __('Services') }}</th>
                        <th class="qt-hl">{{ __('Route') }}</th>
                        <th>{{ __('Cargo') }}</th>
                        <th class="qt-hl text-end">{{ __('Amount') }}</th>
                        <th class="qt-hl">{{ __('Dates') }}</th>
                        <th>{{ __('Salesperson') }}</th>
                        <th>{{ __('Actions') }}</th>
                    </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </main>

    @include('modules.quotation.quotation-view')
    @include('modules.common.linked-drawer', ['mainWidth' => 55, 'subWidth' => 40])
    @include('modules.email.send-email', ['customerLink' => true, 'fromLogin' => true])
    @include('modules.workflows.quotation')

    <script>
        $(function () {
            // ── POL/POD live search + Sea/Air toggle in the filter panel ──
            initTomSelectSearch('#filter-pol', 'sea', 100);
            initTomSelectSearch('#filter-pod', 'sea', 100);

            $('input[name=basic_shipment_mode]').on('change', function () {
                document.querySelector('#filter-pol').tomselect.destroy();
                initTomSelectSearch('#filter-pol', $(this).val(), 100);
            });
            $('input[name=basic_shipment_mode_2]').on('change', function () {
                document.querySelector('#filter-pod').tomselect.destroy();
                initTomSelectSearch('#filter-pod', $(this).val(), 100);
            });

            function collectFilterData() {
                return {
                    'filter-from-date': $('#filter-from-date').val() || '',
                    'filter-to-date': $('#filter-to-date').val() || '',
                    'customers': $('#customers').val() || [],
                    'filter-pol': $('#filter-pol').val() || '',
                    'filter-pod': $('#filter-pod').val() || '',
                };
            }

            function renderRowNo(data, type, row) {
                if (type !== 'display') return data ?? '';
                let html = `<span class="fw-semibold text-primary quotation-no-link" style="cursor:pointer;">${data ?? ''}</span>`;
                if (row.linked_enquiry_no) {
                    html += `<small class="d-block text-muted lh-sm">{{ __('Enquiry') }}: ${row.linked_enquiry_no}</small>`;
                }
                if (row.linked_job_no) {
                    html += `<small class="d-block text-muted lh-sm">{{ __('Job') }}: ${row.linked_job_no}</small>`;
                }
                if (row.parent_no) {
                    html += `<small class="d-block text-muted lh-sm">{{ __('Revision of') }} ${row.parent_no}</small>`;
                }
                // a customer email reply waiting (Auto Mail Detect): what the customer wants; the badge opens the quotation
                if (Number(row.pending_replies) > 0) {
                    const RL = {accept: {{ Illuminate\Support\Js::from(__('Customer accepts')) }}, revise: {{ Illuminate\Support\Js::from(__('Customer asks for a revision')) }},
                        cancel: {{ Illuminate\Support\Js::from(__('Customer declines')) }}, question: {{ Illuminate\Support\Js::from(__('Customer has a question')) }}, other: {{ Illuminate\Support\Js::from(__('Customer replied')) }}};
                    const d = RL[row.reply_decision] ? row.reply_decision : 'other';
                    html += `<div><span class="qt-reply ${d}" role="button" tabindex="0" title="{{ __('Customer email reply waiting') }}"><i class="bi bi-envelope-open me-1"></i>${RL[d]}${Number(row.pending_replies) > 1 ? ' +' + (Number(row.pending_replies) - 1) : ''}</span></div>`;
                }
                return html + statusNote(row);
            }

            const esc = v => $('<span>').text(v == null ? '' : String(v)).html();
            const dash = '<span class="text-muted">—</span>';

            function renderClient(data, type, row) {
                if (type !== 'display') return data ?? '';
                if (!data) return dash;
                const kind = row.client_type === 'customer' ? {{ Illuminate\Support\Js::from(__('Customer')) }} : (row.client_type === 'prospect' ? {{ Illuminate\Support\Js::from(__('Prospect')) }} : '');
                const tone = row.client_type === 'customer' ? 'bg-success-subtle text-success-emphasis' : 'bg-info-subtle text-info-emphasis';
                return `<div class="fw-semibold">${esc(data)}</div><span class="qt-sub">${row.client_code ? esc(row.client_code) + ' ' : ''}${kind ? `<span class="badge rounded-pill ${tone}">${esc(kind)}</span>` : ''}</span>${row.shipper ? `<span class="qt-sub">{{ __('Shipper') }}: ${esc(row.shipper)}</span>` : ''}`;
            }

            function renderRoute(data, type, row) {
                if (type !== 'display') return `${row.pol ?? ''} ${row.pod ?? ''}`;
                const mode = String(row.shipment_mode || '').toLowerCase();
                const tag = mode ? `<span class="qt-mode">${esc(mode === 'air' ? 'AIR' : mode === 'sea' ? 'SEA' : mode.toUpperCase())}</span>` : '';
                const sub = [row.activity_name, row.incoterm, row.carrier, [row.vessel_name, row.voyage_no].filter(Boolean).join(' ')].filter(Boolean).map(esc).join(' · ');
                const port = v => v ? `<span title="${esc(v)}">${esc(String(v).split(' - ')[0])}</span>` : '—';
                return `<div class="fw-medium text-nowrap">${tag}${port(row.pol)} &rarr; ${port(row.pod)}</div>${sub ? `<span class="qt-sub">${sub}</span>` : ''}`;
            }

            function renderCargo(data, type, row) {
                if (type !== 'display') return row.commodity ?? '';
                const n = v => (v !== null && v !== undefined && v !== '' && Number(v) !== 0) ? Number(v) : null;
                const size = [n(row.gross_weight) ? n(row.gross_weight) + ' ' + (row.weight_unit || '') : '', n(row.volume) ? n(row.volume) + ' ' + (row.volume_unit || '') : '',
                    n(row.no_of_containers) ? n(row.no_of_containers) + ' × ' + (row.container_type || '') : '', n(row.no_of_pcs) ? n(row.no_of_pcs) + ' {{ __('pcs') }}' : ''].map(v => v.trim()).filter(Boolean).map(esc).join(' · ');
                if (!row.commodity && !size) return dash;
                return `<div>${row.commodity ? esc(row.commodity) : ''}</div>${size ? `<span class="qt-sub">${size}</span>` : ''}`;
            }

            function renderPeople(data, type, row) {
                if (type !== 'display') return data ?? '';
                const created = row.created_at ? String(row.created_at).substring(0, 10).split('-').reverse().join('-') : '';
                return `<div>${data ? esc(data) : dash}</div>${row.prepared_by ? `<span class="qt-sub">{{ __('Prepared by') }} ${esc(row.prepared_by)}</span>` : ''}${created ? `<span class="qt-sub">{{ __('Created') }} ${esc(created)}</span>` : ''}`;
            }

            function renderAmount(data, type, row) {
                if (type !== 'display') return data ?? 0;
                const n = Number(data) || 0;
                if (!n) return dash;
                const cost = Number(row.cost_total) || 0;
                const margin = cost ? `<span class="qt-sub ${n - cost < 0 ? 'qt-late' : 'text-success'}">{{ __('Margin') }} ${(n - cost).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})} (${n ? ((n - cost) / n * 100).toFixed(1) : 0}%)</span>` : '';
                return `<div class="fw-semibold">${n.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}</div>${margin}`;
            }

            function renderDates(data, type, row) {
                if (type !== 'display') return data ?? '';
                let html = `<div>${esc(row.posted_at || '—')}</div>`;
                if (row.valid_until) {
                    html += `<span class="qt-sub">{{ __('Valid until') }} ${esc(row.valid_until)}</span>`;
                    if (Number(row.status) === 1 && row.days_left !== null) {
                        const d = Number(row.days_left);
                        const cls = d < 0 ? 'bg-danger-subtle text-danger-emphasis' : (d <= 7 ? 'bg-warning-subtle text-warning-emphasis' : 'bg-light text-secondary border');
                        const txt = d < 0 ? {{ Illuminate\Support\Js::from(__('Expired')) }} : (d === 0 ? {{ Illuminate\Support\Js::from(__('today')) }} : d + ' ' + {{ Illuminate\Support\Js::from(__('days left')) }});
                        html += `<span class="badge rounded-pill ${cls}">${esc(txt)}</span>`;
                    }
                }
                return html;
            }

            // what the tab alone does not say: the customer's own answer, or the next follow-up
            function statusNote(row) {
                if (Number(row.customer_status) === 1) return `<small class="d-block text-success lh-sm">{{ __('Customer accepted') }}</small>`;
                if (Number(row.customer_status) === 2) return `<small class="d-block qt-late lh-sm">{{ __('Customer rejected') }}</small>`;
                if (Number(row.status) === 1 && row.follow_up_overdue) return `<small class="d-block qt-late lh-sm">{{ __('Follow-up overdue') }}</small>`;
                if (Number(row.status) === 1 && row.next_follow_up) return `<small class="d-block text-muted lh-sm">{{ __('Follow-up') }} ${esc(String(row.next_follow_up).substring(0, 10))}</small>`;
                return '';
            }

            // Mirrors services() in app/Helpers/pre-defined-helpers.php.
            const SERVICE_LABELS = {
                1: "{{ __('Freight Forwarding') }}",
                2: "{{ __('Customs Clearance') }}",
                3: "{{ __('Transportation') }}",
                4: "{{ __('Warehousing') }}",
                5: "{{ __('Moving & Relocation') }}",
                6: "{{ __('Import/Export Trading') }}",
                7: "{{ __('Courier & Express Delivery') }}",
            };

            function renderServices(data) {
                if (!data) return '';
                const items = Array.isArray(data) ? data : String(data).split(',');
                return items.filter(Boolean).map(id => SERVICE_LABELS[id] ?? id).join(', ');
            }

            // Same 3-dot dropdown markup as the full list's action column
            // (GLOBAL_FN.dataTable.optionButton() in startup.js) — the menu
            // itself is populated on click from the real /actions endpoint,
            // same as everywhere else in the app.
            function renderActions(data, type, row) {
                if (type !== 'display') return '';
                if (!row.company_id) return '';
                return `<div class="dropdown">
                    <a class="btn btn-outline-secondary btn-sm rounded-circle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="bi bi-three-dots-vertical"></i>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end"></ul>
                </div>`;
            }

            function setStatusCounts(counts) {
                if (!counts) return;
                Object.entries(counts).forEach(([status, count]) => {
                    $('#' + status.toLowerCase() + 'Count').text(count);
                });
            }

            function setSummary(s) {
                if (!s) return;
                $('#sumOpen').text(s.open_count);
                $('#sumValue').text(Number(s.open_value).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2}));
                $('#quotationSummary .sum-cur').text(s.currency);
                $('#sumExpiring').text(s.expiring);
                $('#sumWon').text(s.accepted_count + ' / ' + s.converted_count);
            }

            let table = null;
            let currentTab = 'pending';

            // Shared modal-save code calls this to refresh the list after a quotation is saved.
            window.afterModalSave = function () { if (table) { table.ajax.reload(null, false); } };

            function loadTab(tab) {
                currentTab = tab;
                if ($.fn.DataTable.isDataTable('#basicQuotationTable')) {
                    table.destroy();
                    $('#basicQuotationTable tbody').empty();
                }

                table = $('#basicQuotationTable').DataTable({
                    lengthChange: false,                       // the "Show N entries" selector lives in the chips row
                    pageLength: parseInt($('#qtnPageLength').val(), 10) || 10,
                    serverSide: true,
                    processing: true,
                    order: [],
                    ajax: {
                        url: '/sales/quotation/data',
                        type: 'POST',
                        data: (d) => {
                            d.tab = tab;
                            d.filterData = collectFilterData();
                        },
                        dataSrc: (json) => {
                            setStatusCounts(json.statusCounts);
                            setSummary(json.summary);
                            return json.data;
                        },
                    },
                    columns: [
                        {data: 'row_no', render: renderRowNo, defaultContent: ''},
                        {data: 'client_name', render: renderClient, defaultContent: ''},
                        {data: 'services', render: (d, t) => t === 'display' ? (renderServices(d) ? esc(renderServices(d)) : dash) : (d ?? ''), defaultContent: ''},
                        {data: null, className: 'qt-hl', render: renderRoute, defaultContent: ''},
                        {data: null, render: renderCargo, defaultContent: ''},
                        {data: 'amount', className: 'qt-hl text-end', render: renderAmount, defaultContent: ''},
                        {data: 'posted_at', className: 'qt-hl', render: renderDates, defaultContent: ''},
                        {data: 'salesperson_name', render: renderPeople, defaultContent: ''},
                        {data: null, orderable: false, searchable: false, render: renderActions, defaultContent: ''},
                    ],
                });
            }

            $('#basicListTabs .status-btn').on('click', function () {
                $('#basicListTabs .status-btn').removeClass('active');
                $(this).addClass('active');
                loadTab($(this).data('tab'));
            });

            $('#apply-filter').on('click', function () {
                if (window.FILTER && FILTER.filteredColumn) { FILTER.filteredColumn(); }   // show the applied filters as chips
                loadTab(currentTab);
            });

            $('#qtnPageLength').on('change', function () {
                if (table) { table.page.len(parseInt(this.value, 10)).draw(); }
            });

            // Search box: wait until typing stops, then ask the server.
            $('#customSearch').on('keyup input', window.debounceSearch(function () {
                if (table) { table.search(this.value).draw(); }
            }));

            // Same customer/prospect mutual-exclusion as ENQUIRY.form.customerProspectToggle()
            // in enquiry.js — picking one disables the other. Normally wired up by
            // QUOTATION.form.openCallback() (loadJs('form.openCallback') inside
            // webModal.openGlobalModal's success handler), but that's a no-op here
            // since this page doesn't load the quotation module — bind it ourselves
            // via openGlobalModal's callBack option instead.
            function bindCustomerProspectToggle() {
                $('#customer').off('change.custProspect').on('change.custProspect', function () {
                    const customerValue = $(this).val();
                    const prospectSelect = document.querySelector('#prospect');
                    if (customerValue && customerValue !== '') {
                        if (prospectSelect?.tomselect) prospectSelect.tomselect.disable();
                    } else {
                        if (prospectSelect?.tomselect) prospectSelect.tomselect.enable();
                    }
                });
                $('#prospect').off('change.custProspect').on('change.custProspect', function () {
                    const prospectValue = $(this).val();
                    const customerSelect = document.querySelector('#customer');
                    if (prospectValue && prospectValue !== '') {
                        if (customerSelect?.tomselect) customerSelect.tomselect.disable();
                    } else {
                        if (customerSelect?.tomselect) customerSelect.tomselect.enable();
                    }
                });
                // Reflect whichever is already filled in (e.g. editing an
                // existing quotation, or a New Quotation pre-filled from an
                // enquiry) as soon as the form loads, not just on change.
                $('#customer').trigger('change.custProspect');
                $('#prospect').trigger('change.custProspect');
            }

            // Origin / Destination search: the same live port search the Job form uses (list follows the
            // department's mode: sea / air / land ...). This page doesn't load the quotation module, so
            // QUOTATION.form.polPodLoad() / activityChange() never run here. Wire them up ourselves.
            function bindRoutePorts() {
                const load = function () {
                    const port = $('#activity-id-hidden').val() || 'sea';
                    ['#pol', '#pod'].forEach(function (sel) {
                        const el = document.querySelector(sel);
                        if (!el) return;
                        if (el.tomselect) el.tomselect.destroy();
                        initTomSelectSearch(sel, port, 50, true);
                    });
                    // Shipping Line / Airline: the same live search over the Shipping Lines / Airlines directory (carrier data exists for sea and air)
                    const lines = {sea: 'seaLines', air: 'airLines'}[String(port).toLowerCase()];
                    const carrier = document.querySelector('#carrier');
                    if (carrier && lines) {
                        if (carrier.tomselect) carrier.tomselect.destroy();
                        initTomSelectSearch('#carrier', lines, 50, true);
                    }
                };
                load();
                $('#activity-id').off('change.ports').on('change.ports', function () {
                    const type = this.selectedOptions[0] ? this.selectedOptions[0].dataset.shipmentType : null;
                    if (type && $('#activity-id-hidden').val() !== type) {
                        $('#activity-id-hidden').val(type);
                        load();
                    }
                });
            }

            // The form's own helpers (container / package / charge rows, customer address, terms) live in the
            // quotation module, which isn't loaded as this page's module. Load it just for those helpers.
            function bindQuotationFormHelpers() {
                if (!window.QUOTATION || !QUOTATION.form) return;
                ['addContainer', 'addPackage', 'removeRow', 'initOptions', 'initCharges', 'carrierRatePicker', 'termSections', 'rateSheets', 'customerAddressFetch', 'termsAutoFill', 'portGuard'].forEach(function (fn) {
                    try { if (typeof QUOTATION.form[fn] === 'function') QUOTATION.form[fn](); } catch (e) { console.error('QUOTATION.form.' + fn, e); }
                });
            }

            function openNewQuotationModal(content) {
                webModal.openGlobalModal({
                    title: {{ Illuminate\Support\Js::from(__('New Quotation')) }},
                    url: '/sales/quotation/create',
                    size: 'xl',
                    scroll: false,
                    content: content,
                    callBack: function () {
                        setTimeout(bindCustomerProspectToggle);
                        setTimeout(bindRoutePorts);
                        setTimeout(bindQuotationFormHelpers);
                    },
                });
            }

            $('#new').on('click', function () {
                openNewQuotationModal();
            });

            // Coming from Enquiry's "Convert to Quotation" (which stores the
            // enquiry id then redirects here) — auto-open the New Quotation
            // modal pre-filled with that enquiry's details, same as the
            // dynamic list's QUOTATION.form.load() used to.
            const convertEnquiryId = localStorage.getItem('convert-enquiry');
            if (convertEnquiryId) {
                openNewQuotationModal({enquiryId: convertEnquiryId});
                localStorage.removeItem('convert-enquiry');
            }

            // ── Row actions dropdown ──────────────────────────────────────
            // Mirrors webDataTable.actions.menu()/menuCallBack() in
            // startup.js, but self-contained (that shared version needs
            // window[MODULE].actionUrl, which only exists when the full
            // "quotation" JS module is loaded — this page deliberately
            // doesn't load it). Same /actions endpoint, same menu JSON,
            // same icon map (webDataTable.actions.icons is itself
            // module-agnostic so it's reused directly).
            function openDrawer(id, name) {
                $('#drawerSubtitle').text(name || '');
                $('#moduleOverview').html('<div class="text-center py-5 text-muted"><div class="spinner-border spinner-border-sm me-2"></div> {{ __('Loading...') }}</div>');
                bootstrap.Offcanvas.getOrCreateInstance(document.getElementById('moduleDrawer')).show();
                // Always start on the General tab, whichever tab the previous quotation was left on.
                bootstrap.Tab.getOrCreateInstance(document.getElementById('quotation-general-tab')).show();
                loadDrawerActions(id);
                $.get('/sales/quotation/' + id + '/overview-drawer', function (data) {
                    $('#moduleOverview').html(data);
                }).fail(function () {
                    $('#moduleOverview').html('<div class="alert alert-danger m-3">{{ __('Failed to load quotation details.') }}</div>');
                });
            }

            // The next-step actions for this quotation's status (same ones the row menu offers):
            // pending → Accepted / Cancelled, accepted → Move to Pending / Convert To Job.
            const DRAWER_ACTIONS = {
                row_accepted: {cls: 'da-accept', icon: 'bi-check-circle', label: {{ Illuminate\Support\Js::from(__('Mark as Accepted')) }}},
                row_convert_to_job: {cls: 'da-accept', icon: 'bi-arrow-repeat'},
                row_pending: {cls: 'da-soft', icon: 'bi-arrow-counterclockwise'},
                row_rejected: {cls: 'da-cancel', icon: 'bi-x-circle', label: {{ Illuminate\Support\Js::from(__('Mark as Cancelled')) }}},
                row_revise: {cls: 'da-soft', icon: 'bi-arrow-clockwise', label: {{ Illuminate\Support\Js::from(__('Revise')) }}},
            };

            function loadDrawerActions(id) {
                const $box = $('#drawerActions').empty();
                $.get('/sales/quotation/' + id + '/actions', function (items) {
                    const flat = [];
                    items.forEach(i => { if (i.items) i.items.forEach(s => flat.push(s)); else flat.push(i); });
                    // Accepted / Move to Pending / Convert To Job first, Cancelled last.
                    const order = ['row_accepted', 'row_pending', 'row_convert_to_job', 'row_revise', 'row_rejected'];
                    order.forEach(key => {
                        const a = flat.find(x => x.id === key);
                        if (!a || !DRAWER_ACTIONS[key]) return;
                        const d = DRAWER_ACTIONS[key];
                        $box.append(`<button type="button" class="da-btn ${d.cls} drawer-action" data-id="${a['data-id']}" data-value="${a['data-value']}" data-action="${key}"><i class="bi ${d.icon} me-1"></i>${d.label || a.label}</button>`);
                    });
                    // Print is available at every status.
                    $box.append(`<button type="button" class="da-icon drawer-print" data-id="${id}" title="{{ __('Print') }}" aria-label="{{ __('Print') }}"><i class="bi bi-printer"></i></button>`);
                });
            }

            function printQuotation(id) {
                const iframe = document.getElementById('print-frame');
                iframe.onload = function () {
                    try {
                        iframe.contentWindow.focus();
                        iframe.contentWindow.print();
                    } catch (e) {
                        console.error('Cannot print iframe content.', e);
                    }
                };
                iframe.src = '/sales/quotation/' + id + '/print';
            }

            // cancelling a quotation is a lost deal: ask why (CRM lost reason)
            function cancelQuotation(id, newStatus) {
                CRM.lost({
                    url: '/sales/quotation/' + id + '/status/' + newStatus,
                    title: {{ Illuminate\Support\Js::from(__('Cancel quotation')) }},
                    button: {{ Illuminate\Support\Js::from(__('Cancel quotation')) }},
                    onDone: function () {
                        table.ajax.reload(null, false);
                        const dr = bootstrap.Offcanvas.getInstance(document.getElementById('moduleDrawer'));
                        if (dr) dr.hide();
                    },
                });
            }

            // Accepted / Convert To Job with two carrier options or more: say which option the customer confirmed (the job takes it)
            const OPTION_STATUSES = [{{ \App\Enums\QuotationEnum::ACCEPTED->value }}, {{ \App\Enums\QuotationEnum::CONVERTED->value }}];
            function changeStatus(id, newStatus, confirmMessage) {
                if (!OPTION_STATUSES.includes(Number(newStatus))) return sendStatus(id, newStatus, confirmMessage, []);
                $.get('/sales/quotation/' + id + '/options')
                    .done(res => sendStatus(id, newStatus, confirmMessage, res.options || [], res.currency))
                    .fail(() => sendStatus(id, newStatus, confirmMessage, []));
            }

            function sendStatus(id, newStatus, confirmMessage, options, currency) {
                let fd = new FormData();
                const choose = options.length > 1;
                if (choose) {
                    confirmMessage = '<p class="mb-2">' + esc(confirmMessage) + '</p><div class="text-start"><div class="fw-semibold small mb-1">'
                        + esc({{ Illuminate\Support\Js::from(__('Which carrier option did the customer confirm?')) }}) + '</div>'
                        + options.map(o => `<label class="d-flex gap-2 align-items-start border rounded p-2 mb-1 qt-opt-pick" style="cursor:pointer">
                            <input type="radio" name="qt_option_pick" class="form-check-input mt-1" value="${o.id}" ${o.primary ? 'checked' : ''}>
                            <span class="flex-grow-1"><b>${esc({{ Illuminate\Support\Js::from(__('Option')) }})} ${o.no}</b> · ${esc(o.carrier || '-')}
                                ${o.customer ? `<span class="badge bg-success-subtle text-success-emphasis ms-1">${esc({{ Illuminate\Support\Js::from(__('Customer chose online')) }})}</span>` : ''}
                                <span class="d-block small text-muted">${[o.route, o.transit].filter(Boolean).map(esc).join(' · ')}</span></span>
                            <span class="text-nowrap small fw-semibold">${esc(currency || '')} ${Number(o.total || 0).toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2})}</span>
                        </label>`).join('') + '</div>';
                }
                changeCustomerStatus('/sales/quotation/' + id + '/status/' + newStatus, {
                    method: 'POST',
                    data: fd,
                    confirmMessage: confirmMessage,
                    columnClass: choose ? 'col-md-6 col-md-offset-3 col-lg-5' : null,
                    onContentReady: choose ? function () {
                        const dlg = this, $radios = this.$content.find('input[name="qt_option_pick"]');
                        ($radios.filter(':checked').length ? $radios.filter(':checked') : $radios.first()).trigger('focus');
                        // keyboard: arrows move between options (native), 1-9 picks Option n, Enter confirms
                        $radios.on('keydown', function (e) {
                            if (e.key === 'Enter') { e.preventDefault(); dlg.$$confirm.trigger('click'); }
                        });
                        this.$content.on('keydown', function (e) {
                            const n = parseInt(e.key, 10);
                            if (n >= 1 && n <= $radios.length) { $radios.eq(n - 1).prop('checked', true).trigger('focus'); e.preventDefault(); }
                        });
                    } : null,
                    beforeSend: choose ? function ($content) {
                        const picked = $content.find('input[name="qt_option_pick"]:checked').val();
                        if (!picked) {
                            toastr.error({{ Illuminate\Support\Js::from(__('Choose the carrier option the customer confirmed.')) }});
                            return false;
                        }
                        fd.set('option_id', picked);
                    } : null,
                    // changeCustomerStatus() already toasts success itself
                    // before calling this — just refresh the table here.
                    callBack: function () {
                        table.ajax.reload(null, false);
                        const dr = bootstrap.Offcanvas.getInstance(document.getElementById('moduleDrawer'));
                        if (dr) dr.hide();
                    },
                }, String(newStatus));
            }

            function buildMenuHtml(actions) {
                let menu = '';
                actions.forEach(item => {
                    if (item.type === 'item') {
                        if (item.separator === 'before') menu += '<li class="separator"></li>';
                        menu += `<li><a class="dropdown-item" href="#" id="${item.id}" data-id="${item['data-id']}" ${item['data-value'] !== undefined ? `data-value="${item['data-value']}"` : ''}><i class="${webDataTable.actions.icons(item.icon)}"></i> ${item.label}</a></li>`;
                        if (item.separator === 'after') menu += '<li class="separator"></li>';
                    } else if (item.type === 'submenu') {
                        menu += `<li class="dropdown-submenu"><a class="dropdown-item dropdown-toggle"><i class="${webDataTable.actions.icons(item.icon)}"></i> ${item.label}</a><ul class="dropdown-menu">`;
                        item.items.forEach(sub => {
                            menu += `<li><a class="dropdown-item" href="#" id="${sub.id}" data-id="${sub['data-id']}" data-value="${sub['data-value']}"><i class="${webDataTable.actions.icons(sub.icon)}"></i> ${sub.label}</a></li>`;
                        });
                        menu += `</ul></li>`;
                        if (item.separator === 'after') menu += '<li class="separator"></li>';
                    }
                });
                return menu;
            }

            // the email-reply badge opens the quotation (its replies are at the top of the drawer)
            $('#basicQuotationTable tbody').on('click keydown', '.qt-reply', function (e) {
                if (e.type === 'keydown' && e.key !== 'Enter' && e.key !== ' ') return;
                e.preventDefault(); e.stopPropagation();
                const row = $(this).closest('tr');
                openDrawer(row.data('id'), row.data('name'));
            });
            // apply / dismiss a customer email reply in the drawer
            $(document).off('click.qreply').on('click.qreply', '.qr-apply, .qr-dismiss', function () {
                const $b = $(this), apply = $b.hasClass('qr-apply');
                $b.prop('disabled', true);
                $.post('/sales/quotation-reply/' + $b.data('id') + (apply ? '/apply' : '/dismiss'))
                    .done(r => { toastr.success(r.message); openDrawer($b.data('quotation'), ''); loadTab(currentTab); })
                    .fail(xhr => { toastr.error((xhr.responseJSON && xhr.responseJSON.message) || 'Error'); $b.prop('disabled', false); });
            });

            // Quote No click — opens the same view drawer as the "View" menu item.
            $('#basicQuotationTable tbody').on('click', '.quotation-no-link', function (e) {
                e.preventDefault();
                e.stopPropagation();
                const row = $(this).closest('tr');
                openDrawer(row.data('id'), row.data('name'));
            });

            $('#basicQuotationTable tbody').on('click', '.dropdown > a.btn', function (e) {
                e.preventDefault();
                e.stopPropagation();
                const row = $(this).closest('tr');
                const $menu = $(this).siblings('ul.dropdown-menu');

                $('#basicQuotationTable').find('.dropdown .dropdown-menu').not($menu).removeClass('show').empty();
                $menu.html('<li class="text-center p-3"><div class="spinner-border spinner-border-sm text-primary"></div></li>');

                $.get('/sales/quotation/' + row.data('id') + '/actions', function (actions) {
                    $menu.html(buildMenuHtml(actions));
                }).fail(function () {
                    $menu.html('');
                    toastr.error({{ Illuminate\Support\Js::from(__('Failed to load actions')) }});
                });
            });

            // Delegated handlers for whichever menu items are currently
            // rendered — ids match app/Http/Controllers/Quotation/
            // QuotationController::actions().
            $('#basicQuotationTable tbody').on('click', '#row_view', function () {
                const row = $(this).closest('tr');
                openDrawer(row.data('id'), row.data('name'));
            });
            // Send Email (row menu) — mirrors QUOTATION.list.actions.email in quotation.js, which this page doesn't load.
            $('#basicQuotationTable tbody').on('click', '#row_email', function () {
                const id = $(this).data('id');
                $.get('/sales/quotation/' + id + '/email-data', function (data) {
                    $('#emailTo').val(data.to);
                    $('#emailCc').val(data.cc);
                    $('#emailSubject').val('Quotation #' + data.id);
                    $('#emailQuotationId').val(id);
                    // the accept / reject link only makes sense while the quotation waits for an answer
                    $('#emailCustomerLink').prop('checked', !!data.pending).prop('disabled', !data.pending);
                    bootstrap.Offcanvas.getOrCreateInstance(document.getElementById('sendEmailDrawer')).show();
                    $('#sendEmailForm').off('submit').on('submit', function (e) {
                        e.preventDefault();
                        const formData = new FormData(this);
                        const submitBtn = $(this).find('button[type="submit"]');
                        const originalBtnText = submitBtn.html();
                        submitBtn.html('<span class="spinner-border spinner-border-sm"></span> ' + {{ Illuminate\Support\Js::from(__('Sending...')) }});
                        submitBtn.prop('disabled', true);
                        $.ajax({
                            url: '/sales/quotation/send-email',
                            type: 'POST',
                            data: formData,
                            processData: false,
                            contentType: false,
                            success(response) {
                                bootstrap.Offcanvas.getInstance(document.getElementById('sendEmailDrawer')).hide();
                                toastr.success(response.message);
                                $('#sendEmailForm')[0].reset();
                            },
                            error(xhr) {
                                toastr.error((xhr.responseJSON && xhr.responseJSON.message) || {{ Illuminate\Support\Js::from(__('An error occurred while sending the email.')) }});
                            },
                            complete() {
                                submitBtn.html(originalBtnText);
                                submitBtn.prop('disabled', false);
                            }
                        });
                    });
                }).fail(function () {
                    toastr.error({{ Illuminate\Support\Js::from(__('Could not load the email details.')) }});
                });
            });

            $('#basicQuotationTable tbody').on('click', '#row_print', function () {
                printQuotation($(this).closest('tr').data('id'));
            });
            $('#basicQuotationTable tbody').on('click', '#row_edit', function () {
                openEdit($(this).data('id'));
            });
            function openEdit(id) {
                webModal.openGlobalModal({
                    title: {{ Illuminate\Support\Js::from(__('Edit Quotation')) }},
                    url: '/sales/quotation/' + id + '/create',
                    size: 'xl',
                    scroll: true,
                    callBack: function () {
                        setTimeout(bindCustomerProspectToggle);
                        setTimeout(bindRoutePorts);
                        setTimeout(bindQuotationFormHelpers);
                    },
                });
            }

            // Revise: new version (-R1 ...) of this quotation, opened straight in the edit form for the new rates
            function reviseQuotation(id) {
                CRM.revise(id, function (res) {
                    table.ajax.reload(null, false);
                    const dr = bootstrap.Offcanvas.getInstance(document.getElementById('moduleDrawer'));
                    if (dr) dr.hide();
                    openEdit(res.id);
                });
            }
            $('#basicQuotationTable tbody').on('click', '#row_revise', function () {
                reviseQuotation($(this).data('id'));
            });
            // another version in the drawer's revision history
            $('#moduleDrawer').on('click', '.open-revision', function (e) {
                e.preventDefault();
                openDrawer($(this).data('id'), $(this).data('no'));
            });
            function statusConfirmMessage(action) {
                if (action === 'row_convert_to_job') return {{ Illuminate\Support\Js::from(__('Are you sure you want to convert this quotation to a job?')) }};
                if (action === 'row_accepted') return {{ Illuminate\Support\Js::from(__('Are you sure you want to mark this quotation as Accepted?')) }};
                if (action === 'row_pending') return {{ Illuminate\Support\Js::from(__('Are you sure you want to move this quotation back to Pending?')) }};
                if (action === 'row_rejected') return {{ Illuminate\Support\Js::from(__('Are you sure you want to cancel this quotation?')) }};
                return {{ Illuminate\Support\Js::from(__('Are you sure you want to change status?')) }};
            }

            $('#moduleDrawer').on('click', '.drawer-print', function () {
                printQuotation($(this).data('id'));
            });

            // Buttons in the view drawer's header
            $('#moduleDrawer').on('click', '.drawer-action', function () {
                if ($(this).data('action') === 'row_rejected') return cancelQuotation($(this).data('id'), $(this).data('value'));
                if ($(this).data('action') === 'row_revise') return reviseQuotation($(this).data('id'));
                changeStatus($(this).data('id'), $(this).data('value'), statusConfirmMessage($(this).data('action')));
            });

            $('#basicQuotationTable tbody').on('click', '#row_log_activity', function () {
                CRM.logActivity('quotation', $(this).closest('tr').data('id'));
            });
            $('#basicQuotationTable tbody').on('click', '#row_accepted,#row_pending,#row_rejected,#row_convert_to_job', function () {
                const id = $(this).data('id');
                const value = $(this).data('value');
                if (this.id === 'row_rejected') return cancelQuotation(id, value);
                let confirmMessage = {{ Illuminate\Support\Js::from(__('Are you sure you want to change status?')) }};
                if (this.id === 'row_convert_to_job') confirmMessage = {{ Illuminate\Support\Js::from(__('Are you sure you want to convert this quotation to a job?')) }};
                else if (this.id === 'row_accepted') confirmMessage = {{ Illuminate\Support\Js::from(__('Are you sure you want to mark this quotation as Accepted?')) }};
                else if (this.id === 'row_pending') confirmMessage = {{ Illuminate\Support\Js::from(__('Are you sure you want to move this quotation back to Pending?')) }};
                else if (this.id === 'row_rejected') confirmMessage = {{ Illuminate\Support\Js::from(__('Are you sure you want to cancel this quotation?')) }};
                changeStatus(id, value, confirmMessage);
            });

            if (typeof datepicker === 'function') { datepicker(); }                     // calendar pickers for the date range
            if (window.FILTER && FILTER.filteredColumn) { FILTER.filteredColumn(); }   // default date range shows as a chip
            loadTab('pending');

            // a link from the CRM pipeline / follow-ups (?open=<id>) opens that quotation's drawer once
            const params = new URLSearchParams(window.location.search);
            const openId = params.get('open'), editId = params.get('edit');
            if ((openId && /^\d+$/.test(openId)) || (editId && /^\d+$/.test(editId))) {
                history.replaceState(null, '', window.location.pathname);
                if (editId) openEdit(editId); else openDrawer(openId, '');
            }
        });
    </script>
</x-app-layout>
