@section('js','customer_invoice')
@section('extra-js','credit_note,collection')
@section('page-title', __('Customer Invoice'))
@section('hide-topbar', true)
@push('page-title-action')
    <button class="btn btn-link btn-sm text-muted p-0 text-decoration-none lh-1"
            data-bs-toggle="modal" data-bs-target="#customerInvoiceWorkflowModal"
            title="{{ __('How customer invoices work') }}">
        <i class="bi bi-info-circle fs-6"></i><span class="d-none d-md-inline ms-1" style="font-size:0.8rem;">{{ __('How it works') }}</span>
    </button>
    <button class="btn btn-link btn-sm p-0 text-decoration-none lh-1 ms-2" id="customerInvoiceWatchVideo"
            data-bs-toggle="modal" data-bs-target="#customerInvoiceVideoModal" title="{{ __('Watch video') }}">
        <i class="bi bi-play-circle-fill fs-6"></i><span class="d-none d-md-inline ms-1" style="font-size:0.8rem;">{{ __('Watch video') }}</span>
    </button>
@endpush
<x-app-layout>
    <main class="gmail-content bg-white px-3">
        <style>
            .ci-history-link { text-decoration: none; border-bottom: 1px dashed currentColor; cursor: pointer; }
            .ci-history-link:hover { opacity: .75; }
            .bg-ci-approved { background-color: #dcfce7; }
            .text-ci-approved { color: #166534; }
            .bg-ci-draft { background-color: #e0e7ff; }
            .text-ci-draft { color: #3730a3; }
            .ci-title { display: none; }
            body:not(.has-top-header) .ci-title { display: block; }
            #dataTable thead th { background-color: #f8f9fa !important; }
            #dataTable thead th:first-child { border-top-left-radius: 8px; }
            #dataTable thead th:last-child { border-top-right-radius: 8px; }
            #listTabs .status-btn:not(.active) { background: #f1f3f5; color: #495057; }
            #listTabs .status-btn:not(.active) > span:first-child > i { color: var(--bs-warning) !important; }
            #listTabs .status-btn.active { background: rgb(13, 110, 253) !important; color: #fff !important; }
            #listTabs .status-btn.active > span:first-child > i { color: #fff !important; }
        </style>
        <div class="d-flex align-items-center justify-content-between gap-2 flex-wrap pt-2 pb-0">
            <div class="d-flex align-items-center gap-2 ci-title">
                <h4 class="fw-bold text-dark mb-0">@yield('page-title')</h4>
                @stack('page-title-action')
            </div>
            <style>
                /* header buttons: one main action (the app's primary violet), the other quiet; flat, square corners, sharp text (as in the drawers) */
                .ci-hdr .hb { display: inline-flex; align-items: center; justify-content: center; gap: 6px; height: 34px; padding: 0 16px; border: 1px solid #d1d5db; border-radius: 8px; background: #fff; color: #111827; font-size: 13px; font-weight: 500; letter-spacing: 0; line-height: 1; box-shadow: none; white-space: nowrap; transition: background .15s; }
                .ci-hdr .hb:hover { background: #f3f4f6; }
                .ci-hdr .hb.hb-main { background: #6366f1; border-color: #6366f1; color: #fff; }
                .ci-hdr .hb.hb-main:hover { background: #4f46e5; border-color: #4f46e5; }
            </style>
            <div class="d-flex align-items-center gap-2 ms-auto ci-hdr">
                <span id="ciList" class="d-none" data-loader-id="{{ $job_id ?? 'list' }}" data-cost-sheet="{{ \App\Models\Job\CostSheet::enabled() ? 1 : 0 }}"></span>
                @if(userCan('finances', 'create'))
                {{-- The old "New Customer Invoice" modal is replaced by the cost / sale (GP) form: this one button (id="new", also used by the
                     keyboard shortcut and the empty-list button) now opens it.
                <button type="button" class="btn btn-outline-primary rounded-pill px-4" id="newGp" ...>Invoice with Cost (GP)</button> --}}
                @if(\App\Models\Job\CostSheet::enabled())
                    {{-- cost sheet on: a job invoice is made from the cost sheet; New Customer Invoice is the general invoice (no job), for users with that right --}}
                    @php($showNewInvoice = empty($job_id) && userCanExplicit('finances.general-invoices', 'create'))
                    @if(userCan('finances.cost-sheets', 'create'))
                        <button class="hb {{ $showNewInvoice ? '' : 'hb-main' }}" id="newCostSheet" data-job-id="{{ !empty($job_id) ? decodeId($job_id) : '' }}">{{ empty($job_id) ? __('New Cost Sheet') : __('Cost Sheet') }}</button>
                    @endif
                    @if($showNewInvoice)
                        <button class="hb hb-main" id="new" data-loader-id="list" data-job-id="">{{ __('New Customer Invoice') }}</button>
                    @endif
                @else
                    <button class="hb hb-main" id="new" data-loader-id="{{ $job_id ?? 'list' }}" data-job-id="{{ !empty($job_id) ? encodeId($job_id) : '' }}">{{ __('New Customer Invoice') }}</button>
                @endif
                @endif
            </div>
        </div>

        <div id="filterPanel" class="card shadow-sm border-0 d-none filter-panel-card">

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

                        {{-- Opened from a job: every invoice of that job is listed, so there is no date range --}}
                        @if(empty($job_id))
                        <div class="col-md-6 col-xl-4 form-filter">
                            <label class="form-label fw-medium filter-label-row">{{ __('Invoice Date') }}</label>
                            <div class="filter-date-range">
                                <input type="date" class="form-control datepicker from-date default-filter" id="filter-from-date" name="filter-from-date"
                                       value="{{ \Carbon\Carbon::today()->subMonth(6)->startOfMonth()->format('d-m-Y') }}">
                                <i class="bi bi-arrow-right filter-date-range-arrow"></i>
                                <input type="date" class="form-control datepicker to-date default-filter" id="filter-to-date" name="filter-to-date"
                                       value="{{ \Carbon\Carbon::today()->format('d-m-Y') }}">
                            </div>
                        </div>
                        @endif

                        <div class="col-md-6 col-xl-4 form-filter">
                            <label class="form-label fw-medium filter-label-row">{{ __('Customer') }}</label>
                            <x-common.customers multiple="true" :value="request()->query('customer') ? [(int) request()->query('customer')] : null"></x-common.customers>
                        </div>

                        @if(empty($job_id))
                        <div class="col-md-6 col-xl-4 form-filter">
                            <label class="form-label fw-medium filter-label-row">{{ __('Job') }}</label>
                            <x-common.jobs name="filter-job" id="filter-job" :placeholder="__('All Jobs')" />
                        </div>
                        @endif

                        <div class="col-md-6 col-xl-4 form-filter">
                            <label class="form-label fw-medium filter-label-row">{{ __('Status') }}</label>
                            <select class="tom-select avoid-filter" name="filter-status" id="filter-status" size="3" placeholder="{{ __('All Status') }}">
                                    <option value="all" selected>{{ __('All Status') }}</option>
                                    <option value="1">{{ __('Draft') }}</option>
                                    <option value="3">{{ __('Approved') }}</option>
                                    <option value="5">{{ __('Cancelled') }}</option>
                                </select>
                        </div>

                        <div class="col-md-6 col-xl-4 form-filter">
                            <label class="form-label fw-medium filter-label-row">{{ __('Payment Status') }}</label>
                            <select class="tom-select avoid-filter" name="filter-payment-status" id="filter-payment-status" size="3" placeholder="{{ __('All Payments') }}">
                                    <option value="all" selected>{{ __('All Payments') }}</option>
                                    <option value="paid">{{ __('Paid') }}</option>
                                    <option value="partial">{{ __('Partially Paid') }}</option>
                                    <option value="unpaid">{{ __('Unpaid') }}</option>
                                </select>
                        </div>

                        <div class="col-md-6 col-xl-4 form-filter">
                            <label class="form-label fw-medium filter-label-row">{{ __('Invoice Type') }}</label>
                            <select class="tom-select avoid-filter" name="filter-overdue" id="filter-overdue">
                                    <option value="all" selected>{{ __('All Invoices') }}</option>
                                    <option value="overdue">{{ __('Overdue Invoices') }}</option>
                                    <option value="non_due">{{ __('Non-Due Invoices') }}</option>
                                </select>
                        </div>

                        <div class="col-md-6 col-xl-4 form-filter">
                            <label class="form-label fw-medium filter-label-row">{{ __('Invoice For') }}</label>
                            <select class="tom-select avoid-filter" name="filter-invoice-for" id="filter-invoice-for">
                                    <option value="all" selected>{{ __('All') }}</option>
                                    <option value="job">{{ __('Job invoices') }}</option>
                                    <option value="general">{{ __('General (no job)') }}</option>
                                </select>
                        </div>

                        <div class="col-md-6 col-xl-4 form-filter">
                            <label class="form-label fw-medium filter-label-row">{{ __('ZATCA Status') }}</label>
                            <select class="tom-select avoid-filter" name="filter-zatca" id="filter-zatca">
                                    <option value="all" selected>{{ __('All') }}</option>
                                    <option value="submitted">{{ __('Submitted to ZATCA') }}</option>
                                    <option value="not_submitted">{{ __('Approved, not submitted') }}</option>
                                </select>
                        </div>

                        <div class="col-md-6 col-xl-4 form-filter">
                            <label class="form-label fw-medium filter-label-row">{{ __('Deleted Invoices') }}</label>
                            <select class="tom-select avoid-filter" name="filter-deleted" id="filter-deleted">
                                    <option value="" selected>{{ __('Hide deleted') }}</option>
                                    <option value="1">{{ __('Include deleted') }}</option>
                                </select>
                        </div>

                    </div>

                    <div class="text-center mt-4 pt-2 border-top filter-panel-actions">
                        <button class="btn btn-primary btn-round px-4" type="button" id="apply-filter">
                            <i class="bi bi-search me-1"></i> {{ __('Search') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 py-3">
            <div class="align-items-center flex-shrink-0">
                <div class="gap-4">
                    <ul class="nav align-items-center" id="listTabs" role="tablist"
                        aria-label="Navigation 13">
                        <li class="nav-item me-2">
                            <button
                                class="nav-link px-3 py-2 d-flex align-items-center active justify-content-between status-btn"
                                data-bs-toggle="tab" data-bs-target="#tab-basic" type="button" id="all">
                                <span><i class="bi bi-collection me-1"></i> {{ __('All') }} -</span>
                                <span class="status-count ms-2" id="allCount">0</span>
                            </button>
                        </li>

                        <li class="nav-item me-2">
                            <button
                                class="nav-link px-3 py-2 d-flex align-items-center justify-content-between status-btn"
                                data-bs-toggle="tab" data-bs-target="#tab-basic" type="button" id="draft">
                                <span><i class="bi bi-clock text-secondary me-1"></i> {{ __('Draft') }} -</span>
                                <span class="status-count ms-2" id="draftCount">0</span>
                            </button>
                        </li>

                        <li class="nav-item me-2">
                            <button
                                class="nav-link py-2 d-flex align-items-center justify-content-between status-btn"
                                data-bs-toggle="tab" data-bs-target="#tab-basic" type="button" id="approved">
                                <span><i class="bi bi-check-circle me-1"></i> {{ __('Approved') }} -</span>
                                <span class="status-count ms-2" id="approvedCount">0</span>
                            </button>
                        </li>

                        <li class="nav-item me-2">
                            <button
                                class="nav-link py-2 d-flex align-items-center justify-content-between status-btn"
                                data-bs-toggle="tab" data-bs-target="#tab-basic" type="button" id="overdue">
                                <span><i class="bi bi-exclamation-triangle text-danger me-1"></i> {{ __('Overdue Invoice') }} -</span>
                                <span class="status-count ms-2" id="overdueCount">0</span>
                            </button>
                        </li>

                        <li class="nav-item me-2">
                            <button
                                class="nav-link py-2 d-flex align-items-center justify-content-between status-btn"
                                data-bs-toggle="tab" data-bs-target="#tab-basic" type="button" id="creditnote">
                                <span><i class="bi bi-receipt-cutoff text-warning me-1"></i> {{ __('Credit Note Received') }} -</span>
                                <span class="status-count ms-2" id="creditnoteCount">0</span>
                            </button>
                        </li>

                        <li class="nav-item">
                            <button class="nav-link py-2 d-flex align-items-center justify-content-between status-btn"
                                    data-bs-toggle="tab" data-bs-target="#tab-basic" type="button" id="cancelled">
                                <span><i class="bi bi-x-circle"></i> {{ __('Cancelled') }} -</span>
                                <span class="status-count ms-2" id="cancelledCount">0</span>
                            </button>
                        </li>

                    </ul>
                </div>
            </div>
            <div class="d-flex align-items-center gap-2">
                <div class="search-box position-relative">
                    <i class="bi bi-search position-absolute top-50 start-0 translate-middle-y ms-3 text-muted"></i>
                    <input type="text" id="customSearch" class="form-control rounded-pill ps-5"
                           placeholder="{{ __('Search...') }}" aria-label="{{ __('Search...') }}">
                </div>
                @if(empty($job_id))
                <button class="btn btn-icon-search rounded-circle" id="toggle-summary" type="button"
                        title="{{ __('Hide Summary') }}" aria-label="{{ __('Hide Summary') }}"><i class="bi bi-eye-slash"></i></button>
                <button class="btn btn-icon-search rounded-circle" id="filter-box" type="button"
                        title="{{ __('Filter') }}" aria-label="{{ __('Filter') }}"><i class="bi bi-funnel"></i></button>
                @endif
            </div>
        </div>

        <div class="container-fluid pb-3" id="summary-cards">
            <div class="row g-3">

                {{-- Same figures as before, one compact line per card: the main figure on the left, the details stacked on the right --}}
                <div class="col-12 col-lg-4">
                    <div class="ci-kpi bg-body-tertiary h-100">
                        <div class="ci-kpi-main">
                            <div class="ci-kpi-title text-muted"><i class="bi bi-receipt"></i>{{ __('Summary') }}</div>
                            <div class="ci-kpi-big"><span id="cardAllCount">0</span><small class="text-muted">{{ __('Total Invoices') }}</small></div>
                        </div>
                        <div class="ci-kpi-side">
                            <div class="ci-bar"><span id="cardApprovedBar" class="a"></span><span id="cardDraftBar" class="d"></span></div>
                            <div class="ci-kv"><span><i class="ci-dot a"></i>{{ __('Approved') }}</span><b id="cardApprovedCount">0</b></div>
                            <div class="ci-kv"><span><i class="ci-dot d"></i>{{ __('Draft') }}</span><b id="cardDraftCount">0</b></div>
                        </div>
                    </div>
                </div>

                <div class="col-12 col-lg-4">
                    <div class="ci-kpi bg-ci-approved h-100">
                        <div class="ci-kpi-main">
                            <div class="ci-kpi-title text-ci-approved"><i class="bi bi-check-circle"></i>{{ __('Approved Invoices') }}</div>
                            <div class="ci-kpi-big"><span id="total_approved_grand">0.00</span><small class="text-muted">{{ __('Net Total') }}</small></div>
                        </div>
                        <div class="ci-kpi-side">
                            <div class="ci-kv"><span>{{ __('Total Amount') }}</span><b id="total_approved_sub">0.00</b></div>
                            <div class="ci-kv"><span>{{ __('Total Tax') }}</span><b id="total_approved_tax">0.00</b></div>
                        </div>
                    </div>
                </div>

                <div class="col-12 col-lg-4">
                    <div class="ci-kpi bg-ci-draft h-100">
                        <div class="ci-kpi-main">
                            <div class="ci-kpi-title text-ci-draft"><i class="bi bi-pencil-square"></i>{{ __('Draft Invoices') }}</div>
                            <div class="ci-kpi-big"><span id="total_draft_grand">0.00</span><small class="text-muted">{{ __('Net Total') }}</small></div>
                        </div>
                        <div class="ci-kpi-side">
                            <div class="ci-kv"><span>{{ __('Total Amount') }}</span><b id="total_draft_sub">0.00</b></div>
                            <div class="ci-kv"><span>{{ __('Total Tax') }}</span><b id="total_draft_tax">0.00</b></div>
                        </div>
                    </div>
                </div>

            </div>
        </div>

        <div class="shadow bdr-r-10 py-3 flex-grow-1">
            <div class="d-flex justify-content-between px-3 flex-shrink-0">
                {{--<div id="searchLabels" class="mb-3 d-flex flex-wrap gap-2"></div>--}}

                <div class="d-flex flex-wrap align-items-start">
                    <div id="filtered-data"></div>
                    @if(isset($job_no))
                        {{-- Opened from a job: the job is named once here, after the filter labels, so the table has no Job column. --}}
                        <div class="d-flex align-items-center gap-2 mb-2 ci-jobchip">
                            <span class="badge rounded-pill bg-primary-subtle text-primary-emphasis border border-primary-subtle px-3 py-2"><i class="bi bi-briefcase me-1"></i>{{ __('Job') }} {{ $job_no }}</span>
                            <a href="{{ url('/invoice/customer') }}" class="small text-decoration-none"><i class="bi bi-x-circle me-1"></i>{{ __('Show all job invoices') }}</a>
                        </div>
                    @endif
                </div>
            </div>

            <div class="">
                <table class="table align-middle dataTable list-head" id="dataTable" @if(userCan('finances.customer-invoices', 'approve')) data-bulk-approve="invoice/customer/bulk/approve" @endif data-min-height="min-height:75vh;" data-modal-height="90" data-title="Job" data-model-size="3xl">
                    <thead>
                    <tr class="text-muted text-uppercase" style="font-size: 0.7rem; letter-spacing: 0.03em;">
                        <th>{{ __('Invoice') }}</th>
                        <th>{{ __('Customer') }}</th>
                        @unless(isset($job_no))<th>{{ __('Job') }}</th>@endunless
                        @if(\App\Models\Job\CostSheet::enabled())<th>{{ __('Cost Sheet') }}</th>@endif
                        <th class="text-end">{{ __('Amount') }}</th>
                        <th class="text-end">{{ __('Balance') }}</th>
                        <th class="text-end">{{ __('Due') }}</th>
                        <th></th>
                    </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </main>

    <script>
        (function () {
            const KEY = 'customer_invoice_hide_summary';
            const box = document.getElementById('summary-cards');
            const btn = document.getElementById('toggle-summary');
            if (!box || !btn) return;
            const apply = (hide) => {
                box.classList.toggle('d-none', hide);
                btn.querySelector('i').className = 'bi ' + (hide ? 'bi-eye' : 'bi-eye-slash');
                const t = hide ? @json(__('Show Summary')) : @json(__('Hide Summary'));
                btn.title = t; btn.setAttribute('aria-label', t);
            };
            let hidden = false;
            try { hidden = localStorage.getItem(KEY) === '1'; } catch (e) {}
            apply(hidden);
            btn.addEventListener('click', () => {
                hidden = !hidden;
                try { localStorage.setItem(KEY, hidden ? '1' : '0'); } catch (e) {}
                apply(hidden);
            });
        })();
    </script>
    @include('modules.email.send-email')
    @include('modules.finance.customer-invoice.customer-invoice-view')
    @include('modules.common.linked-drawer', ['mainWidth' => 60, 'subWidth' => 35])



    @include('modules.workflows.customer-invoice')
    @include('modules.finance.customer-invoice._video')
</x-app-layout>
<style>
    /* Clean flat table — no floating row cards, just a thin divider
       between rows, matching a standard finance-app list. */
    #dataTable {
        border-collapse: collapse;
    }

    #dataTable thead th {
        background-color: #fff;
        color: #6c757d;
        font-weight: 600;
        border-bottom: 1px solid #e9ecef;
        padding: 0.65rem 1rem;
        white-space: nowrap;
    }

    #dataTable tbody td {
        padding: 0.65rem 1rem;
        border-bottom: 1px solid #f1f3f5;
        vertical-align: middle;
    }

    #dataTable tbody tr:hover td {
        background-color: #fafbfc;
    }

    #dataTable tbody tr:last-child td {
        border-bottom: none;
    }

    /* Two-line cell convention: bold primary line, muted small caption */
    .cell-primary {
        font-weight: 600;
        color: #212529;
        line-height: 1.3;
    }

    .cell-secondary {
        font-size: 0.75rem;
        color: #868e96;
        line-height: 1.3;
    }

    .x-small {
        font-size: 0.65rem;
    }
</style>

{{-- Deep link with ?customer=: the list is filtered and the filter chip above the table says so; the panel stays closed. --}}
