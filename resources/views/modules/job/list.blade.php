@section('page-title', __('Jobs'))
@section('hide-topbar', true)
@section('js','job')
@section('extra-js','customer')
@push('page-title-action')
    <button class="btn btn-link btn-sm text-muted p-0 text-decoration-none lh-1"
            data-bs-toggle="modal" data-bs-target="#jobWorkflowModal"
            title="{{ __('How jobs work') }}">
        <i class="bi bi-info-circle fs-6"></i><span class="d-none d-md-inline ms-1" style="font-size:0.8rem;">{{ __('How it works') }}</span>
    </button>
    <button class="btn btn-link btn-sm p-0 text-decoration-none lh-1 ms-2" id="jobWatchVideo"
            data-bs-toggle="modal" data-bs-target="#jobVideoModal" title="{{ __('Watch video') }}">
        <i class="bi bi-play-circle-fill fs-6"></i><span class="d-none d-md-inline ms-1" style="font-size:0.8rem;">{{ __('Watch video') }}</span>
    </button>
@endpush
<x-app-layout>
    <main class="gmail-content bg-white px-3">
        <style>
            .job-title { display: none; }
            body:not(.has-top-header) .job-title { display: block; }
            /* Job cards (/operation/jobs rows, /operation/jobs/tracker): the table row becomes one card */
            .jl-mode #dataTable tbody td { background: transparent !important; border: 0 !important; padding: 0 !important; box-shadow: none !important; border-radius: 0 !important; }
            .jl-mode #dataTable tbody td:last-child { display: none; }   /* the row menu is inside the card */
            .jl-mode #dataTable { border-spacing: 0 12px; }
            .jr-card, .jt-card { position: relative; background: #fff; font-size: .8rem; color: #1f2937; }
            .jr-card:has(.dropdown-menu.show), .jt-card:has(.dropdown-menu.show) { z-index: 6; }
            .jl-no { font-size: .9rem; font-weight: 700; color: #1d4ed8; text-decoration: none; }
            .jl-tag { display: inline-block; background: #f6f7f9; border: 1px solid #e3e6ec; border-radius: 6px; padding: 0 .45rem; font-size: .7rem; color: #6b7280; line-height: 1.3rem; margin: 0 .25rem .15rem 0; white-space: nowrap; }
            .jl-sub { font-size: .72rem; color: #6b7280; margin-top: .2rem; }
            .jl-ok { color: #15803d !important; } .jl-warn { color: #b45309 !important; } .jl-bad { color: #b91c1c !important; font-weight: 600; }
            .jl-pill { display: inline-flex; align-items: center; gap: .35rem; padding: .1rem .6rem; border-radius: 999px; font-size: .72rem; white-space: nowrap; }
            .jl-pill::before { content: ''; width: 6px; height: 6px; border-radius: 50%; background: currentColor; }
            .jl-pill.jl-accent { background: #e7efff; color: #1d4ed8; } .jl-pill.jl-success { background: #e4f6ea; color: #15803d; } .jl-pill.jl-warning { background: #fdf0d5; color: #b45309; }
            .jl-pill.jl-danger { background: #fde8e8; color: #b91c1c; } .jl-pill.jl-muted { background: #eceef1; color: #4b5563; }
            .jl-ib { width: 26px; height: 26px; border: 1px solid #e3e6ec; border-radius: 7px; background: #fff; color: #6b7280; display: inline-flex; align-items: center; justify-content: center; text-decoration: none; cursor: pointer; font-size: .85rem; }
            .jl-ib:hover { background: #f3f4f6; color: #111827; }
            .jl-ib.btn { padding: 0; line-height: 1; }
            .jl-ib.btn:hover { border-color: #e3e6ec; }
            .jl-flag { width: 18px; height: 13.5px; object-fit: cover; border-radius: 2px; box-shadow: 0 0 0 1px rgba(0, 0, 0, .14); margin-right: .4rem; vertical-align: -1px; }
            .jt-city b .jl-flag { width: 22px; height: 16.5px; }
            .jl-cust { display: flex; align-items: center; gap: .45rem; }
            .jl-av { width: 22px; height: 22px; border-radius: 50%; background: #e7efff; color: #1d4ed8; font-size: .6rem; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; }
            .jl-route { display: flex; align-items: center; gap: .5rem; }
            .jl-route b { font-weight: 600; }
            .jl-route .jl-ln { flex: 1; position: relative; min-width: 36px; border-top: 1px dashed #c9ced6; }
            .jl-route .jl-ln i { position: absolute; left: 50%; top: -10px; transform: translateX(-50%); background: #fff; padding: 0 .3rem; color: #6b7280; }
            .jl-bar { height: 4px; border-radius: 2px; background: #eceef1; margin: .5rem 0 .3rem; overflow: hidden; }
            .jl-bar i { display: block; height: 4px; border-radius: 2px; }
            .jl-lnk { border: 0; background: transparent; padding: 0; color: #1d4ed8; font-size: .72rem; text-decoration: underline; }
            .jl-lnk-ok { color: #15803d; }
            .jl-acts { display: inline-flex; gap: .6rem; }

            /* Rows (default): accent bar, six zones, a facts line */
            .jr-card { border: 1px solid #e5e7eb; border-radius: 12px; overflow: visible; }
            .jr-card.jl-late { border-color: #f1b0b0; } .jr-card.jl-soon { border-color: #f1d28a; }
            .jr-row { display: grid; grid-template-columns: minmax(0, 1.2fr) minmax(0, 1.35fr) minmax(0, .85fr) minmax(0, 1.3fr) minmax(0, 1.35fr) 62px; gap: .8rem; align-items: start; padding: .8rem .85rem .65rem; }
            @media (max-width: 1200px) { .jr-row { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); } }
            .jl-mode #dataTable thead th.jr-hd { padding: 0 1px !important; border: 0 !important; background: transparent !important; }
            .jl-mode #dataTable thead th:last-child { display: none; }
            .jr-hd-row { padding: .65rem .85rem !important; font-size: 12px; font-weight: 600; text-transform: uppercase; letter-spacing: .01em; color: #6c757d; align-items: center !important; background: #f8f9fa; border-bottom: 1px solid #e9ecef; border-radius: 8px; }   /* the same header strip as the Customer list */
            .jl-mode.jc-mode #dataTable thead:has(.jr-hd) { display: table-header-group; }   /* the compact look hides every thead */
            @media (max-width: 1200px) { .jl-mode.jc-mode #dataTable thead:has(.jr-hd) { display: none; } }
            .jr-act { display: flex; gap: .35rem; justify-content: flex-end; }
            .jr-kv { display: flex; justify-content: space-between; gap: .5rem; font-size: .76rem; }
            .jr-kv > span:first-child { color: #6b7280; } .jr-kv small { color: #6b7280; }
            /* ETA / Delivery and Financials: labelled lines, state tags, and a payment bar */
            .jr-kv > span:first-child { color: #8a94a0; } .jr-dim { color: #8a94a0; }
            .jr-chip { display: inline-block; border-radius: 20px; padding: 0 8px; font-size: .68rem; font-weight: 600; margin: 3px 3px 0 0; }
            .jr-red { background: #fde8e8; color: #b42318; } .jr-grn { background: #d1e7dd; color: #0a3622; } .jr-amb { background: #fff3cd; color: #664d03; } .jr-gry { background: #e9ecef; color: #495057; }
            .jr-dot { display: inline-block; width: 9px; height: 9px; border-radius: 50%; margin: 0 3px 0 8px; vertical-align: middle; } .jr-g { background: #198754; } .jr-r { background: #dc3545; } .jr-dot.jr-off { background: #d1d5db; } .jr-cnt { display: inline-flex; align-items: center; width: 40px; } .jr-cnt .jr-dot { margin: 0 5px 0 0; flex-shrink: 0; }
            .jr-chip .jl-ok, .jr-chip .jl-warn, .jr-chip .jl-bad { color: inherit; }
            .jr-lbl { white-space: nowrap; flex-shrink: 0; } .jr-lbl .jr-chip { margin: 0 0 0 4px; font-size: .62rem; }
            .jr-val { display: flex; flex-wrap: wrap; justify-content: flex-end; align-items: center; gap: 2px 5px; text-align: right; min-width: 0; } .jr-val .jr-chip { margin: 0; font-size: .62rem; } .jr-amt { white-space: nowrap; }
            .jr-pbar { height: 6px; border-radius: 3px; background: #e9ecef; margin: 5px 0 2px; overflow: hidden; } .jr-pbar i { display: block; height: 6px; background: #198754; }
            .jr-leg { display: flex; justify-content: space-between; gap: .5rem; font-size: .68rem; color: #8a94a0; }
            .jr-facts { display: flex; flex-wrap: wrap; align-items: center; gap: .3rem 1.2rem; padding: .45rem .85rem .5rem; border-top: 1px solid #e5e7eb; background: #f8f9fb; border-radius: 0 0 12px 12px; font-size: .72rem; color: #6b7280; }
            .jr-facts span { display: inline-flex; align-items: center; gap: .35rem; }
            .jr-facts .jl-acts { margin-left: .25rem; } .jr-facts .jr-upd { margin-left: auto; }

            /* Tracker: icon tile, a stepper of the key tracking stages, four money tiles */
            .jt-card { border: 0; border-radius: 16px; box-shadow: 0 1px 2px rgba(16, 24, 40, .06), 0 2px 10px rgba(16, 24, 40, .07); padding: 1rem 1.1rem .85rem; }
            .jt-card.jl-late { box-shadow: 0 0 0 1px #f1b0b0, 0 2px 10px rgba(16, 24, 40, .07); }
            .jt-top { display: flex; justify-content: space-between; align-items: center; gap: .75rem; flex-wrap: wrap; }
            .jt-id { display: flex; gap: .75rem; align-items: center; }
            .jt-ic { width: 42px; height: 42px; border-radius: 12px; display: inline-flex; align-items: center; justify-content: center; font-size: 1.3rem; flex-shrink: 0; }
            .jt-r { display: flex; align-items: center; gap: .5rem; flex-wrap: wrap; }
            .jt-eta { display: inline-flex; align-items: center; gap: .35rem; font-size: .76rem; font-weight: 600; padding: .15rem .6rem; border-radius: 8px; background: #f3f4f6; color: #6b7280; }
            .jt-eta.jl-warn { background: #fdf0d5; } .jt-eta.jl-ok { background: #e4f6ea; } .jt-eta.jl-bad { background: #fde8e8; font-weight: 600; }
            .jt-route { display: grid; grid-template-columns: 110px minmax(0, 1fr) 110px; gap: .9rem; align-items: start; margin: 1rem 0 .85rem; }
            .jt-city { display: flex; flex-direction: column; gap: 1px; } .jt-city.end { text-align: right; }
            .jt-city small { font-size: .62rem; letter-spacing: .06em; color: #9ca3af; } .jt-city b { font-size: 1.05rem; } .jt-city span { font-size: .72rem; color: #6b7280; }
            .jt-steps { display: flex; padding-top: 4px; }
            .jt-st { flex: 1; display: flex; flex-direction: column; align-items: center; text-align: center; position: relative; gap: 2px; }
            .jt-st:not(:first-child)::before { content: ''; position: absolute; top: 10px; right: 50%; width: 100%; height: 3px; background: #e5e7eb; }
            .jt-st.done:not(:first-child)::before, .jt-st.cur:not(:first-child)::before { background: #16a34a; }
            .jt-dot { width: 20px; height: 20px; border-radius: 50%; background: #fff; border: 3px solid #d1d5db; z-index: 1; display: inline-flex; align-items: center; justify-content: center; color: #fff; font-size: .62rem; }
            .jt-st.done .jt-dot { background: #16a34a; border-color: #16a34a; }
            .jt-st.cur .jt-dot { border-color: #2563eb; box-shadow: 0 0 0 4px #dbe7ff; }
            .jt-st.skip .jt-dot { border-style: dashed; }
            .jt-st b { font-size: .72rem; font-weight: 600; margin-top: 3px; } .jt-st small { font-size: .68rem; color: #6b7280; } .jt-st.todo b, .jt-st.skip b { color: #9ca3af; }
            .jt-bot { display: grid; grid-template-columns: repeat(4, minmax(0, .7fr)) minmax(0, 2.4fr); gap: .6rem; align-items: stretch; border-top: 1px solid #e5e7eb; padding-top: .75rem; }
            .jt-mt { background: #f6f7f9; border-radius: 10px; padding: .4rem .65rem; display: flex; flex-direction: column; } .jt-mt small { font-size: .68rem; color: #6b7280; } .jt-mt b { font-size: .82rem; }
            .jt-info { display: flex; flex-wrap: wrap; gap: .3rem 1rem; align-items: center; justify-content: flex-end; font-size: .72rem; color: #6b7280; } .jt-info span { display: inline-flex; gap: .35rem; align-items: center; }
            @media (max-width: 1100px) { .jt-bot { grid-template-columns: repeat(4, 1fr); } .jt-info { grid-column: 1 / -1; justify-content: flex-start; } }
            /* phones: every look stacks to one column (Tracker keeps its metric tiles two a row) */
            @media (max-width: 575.98px) { .jr-row, .jc { grid-template-columns: minmax(0, 1fr); } .jt-bot { grid-template-columns: repeat(2, minmax(0, 1fr)); }
                .jt-route { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: .5rem; } .jt-steps { grid-column: 1 / -1; order: 3; } .jt-st b, .jt-st small { font-size: .6rem; overflow-wrap: anywhere; padding: 0 2px; } }
        </style>
        <div class="d-flex align-items-center justify-content-between gap-2 flex-wrap pt-2 pb-0">
            <div class="d-flex align-items-center gap-2 job-title">
                <h4 class="fw-bold text-dark mb-0">@yield('page-title')</h4>
                @stack('page-title-action')
            </div>
            <div class="d-flex align-items-center gap-2 ms-auto">
                @if($fixedColumns ?? false)
                    {{-- the same list in three looks: rows with more data (default), tracker cards, compact cards --}}
                    @php
                        $look = ($longCards ?? false) ? ($cardStyle ?? 'row') : 'compact';
                    @endphp
                    <div class="btn-group btn-group-sm jl-switch" role="group" aria-label="{{ __('View') }}">
                        <a href="{{ url('/operation/jobs') }}" class="btn btn-outline-secondary {{ $look === 'row' ? 'active' : '' }}"><i class="bi bi-list-ul me-1"></i>{{ __('Rows') }}</a>
                        <a href="{{ url('/operation/jobs/tracker') }}" class="btn btn-outline-secondary {{ $look === 'tracker' ? 'active' : '' }}"><i class="bi bi-diagram-3 me-1"></i>{{ __('Tracker') }}</a>
                        <a href="{{ url('/operation/jobs/compact') }}" class="btn btn-outline-secondary {{ $look === 'compact' ? 'active' : '' }}"><i class="bi bi-grid-3x2-gap me-1"></i>{{ __('Compact') }}</a>
                    </div>
                @endif
                <button class="btn btn-primary rounded-pill px-4" id="new">{{ __('New Job') }}</button>
            </div>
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

                        <div class="col-md-6 col-xl-2 form-filter">
                            <label class="form-label fw-medium filter-label-row">{{ __('Job Date') }}</label>
                            <div class="filter-date-range">
                                <input type="date" class="form-control datepicker from-date default-filter" id="filter-from-date" name="filter-from-date"
                                       value="{{ \Carbon\Carbon::today()->subMonth(6)->startOfMonth()->format('d-m-Y') }}">
                                <i class="bi bi-arrow-right filter-date-range-arrow"></i>
                                <input type="date" class="form-control datepicker to-date default-filter" id="filter-to-date" name="filter-to-date"
                                       value="{{ \Carbon\Carbon::today()->format('d-m-Y') }}">
                            </div>
                        </div>

                        <div class="col-md-6 col-xl-2 form-filter">
                            <label class="form-label fw-medium filter-label-row">{{ __('Customer') }}</label>
                            <x-common.customers multiple></x-common.customers>
                        </div>

                        <div class="col-md-6 col-xl-2 form-filter">
                            <label class="form-label fw-medium filter-label-row">{{ __('Carrier') }}</label>
                            <input type="text" class="form-control" id="filter-carrier" name="filter_carrier" placeholder="{{ __('Search carrier') }}">
                        </div>

                        <div class="col-md-6 col-xl-3 form-filter pol-pod-select">
                            <div class="d-flex align-items-center justify-content-between filter-label-row">
                                <label class="form-label fw-medium mb-0">
                                    {{ __('POL') }} <span class="text-muted fw-normal">({{ __('Port of Loading') }})</span>
                                </label>
                                <div class="shipment-toggle">
                                    <input type="radio" class="btn-check sync-sea avoid-filter" name="shipment_mode" id="polSea" value="sea" checked>
                                    <label for="polSea">{{ __('Sea') }}</label>
                                    <input type="radio" class="btn-check sync-air avoid-filter" name="shipment_mode" id="polAir" value="air">
                                    <label for="polAir">{{ __('Air') }}</label>
                                </div>
                            </div>
                            <select id="filter-pol" name="filter-pol" class="tom-select-search" data-placeholder="{{ __('Select Port of Loading') }}">
                                <option value=""></option>
                            </select>
                        </div>

                        <div class="col-md-6 col-xl-3 pol-pod-select">
                            <div class="d-flex align-items-center justify-content-between filter-label-row">
                                <label class="form-label fw-medium mb-0">
                                    {{ __('POD') }} <span class="text-muted fw-normal">({{ __('Port of Discharge') }})</span>
                                </label>
                                <div class="shipment-toggle">
                                    <input type="radio" class="btn-check sync-sea avoid-filter" name="shipment_mode_2" id="polSea2" checked value="sea">
                                    <label for="polSea2">{{ __('Sea') }}</label>
                                    <input type="radio" class="btn-check sync-air avoid-filter" name="shipment_mode_2" id="polAir2" value="air">
                                    <label for="polAir2">{{ __('Air') }}</label>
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
                <div class="gap-4">
                    <ul class="nav align-items-center" id="listTabs" role="tablist"
                        aria-label="Navigation 13">
                        <li class="nav-item me-2">
                            <button
                                class="nav-link px-3 py-2 d-flex align-items-center justify-content-between status-btn active"
                                data-bs-toggle="tab" data-bs-target="#tab-basic" type="button" id="pending">
                                <span><i class="bi bi-clock me-1"></i> {{ __('Pending') }} -</span>
                                <span class="status-count ms-2" id="pendingCount">0</span>
                            </button>
                        </li>
                        <li class="nav-item me-2">
                            <button
                                class="nav-link py-2 d-flex align-items-center justify-content-between status-btn"
                                data-bs-toggle="tab" data-bs-target="#tab-basic" type="button" id="completed">
                                <span><i class="bi bi-check-circle me-1"></i> {{ __('Completed') }} -</span>
                                <span class="status-count ms-2" id="completedCount">0</span>
                            </button>
                        </li>
                        <li class="nav-item me-2">
                            <button class="nav-link py-2 d-flex align-items-center justify-content-between status-btn"
                                    data-bs-toggle="tab" data-bs-target="#tab-basic" type="button" id="cancelled">
                                <span><i class="bi bi-x-circle me-1"></i> {{ __('Cancelled') }} -</span>
                                <span class="status-count ms-2" id="cancelledCount">0</span>
                            </button>
                        </li>
                        <li class="nav-item">
                            <button class="nav-link py-2 d-flex align-items-center justify-content-between status-btn"
                                    data-bs-toggle="tab" data-bs-target="#tab-basic" type="button" id="trashed">
                                <span><i class="bi bi bi-trash me-1"></i> {{ __('Trashed') }} -</span>
                                <span class="status-count ms-2" id="trashedCount">0</span>
                            </button>
                        </li>
                    </ul>
                </div>
            </div>
            <div class="d-flex align-items-center gap-2">
                <div class="search-box position-relative">
                    <i class="bi bi-search position-absolute top-50 start-0 translate-middle-y ms-3 text-muted"></i>
                    <input type="text" id="customSearch" class="form-control rounded-pill ps-5"
                           placeholder="{{ __('Search jobs...') }}" aria-label="{{ __('Search jobs...') }}">
                </div>
                <button class="btn btn-icon-search rounded-circle" id="filter-box" type="button"
                        title="{{ __('Filter') }}" aria-label="{{ __('Filter') }}"><i class="bi bi-funnel"></i></button>
@if($fixedColumns ?? false)
                <button class="btn btn-icon-search rounded-circle" id="jobAiBtn" type="button"
                        title="{{ __('AI Assistant') }}" aria-label="{{ __('AI Assistant') }}"><i class="bi bi-stars"></i></button>
@endif
@unless($fixedColumns ?? false)
                <button class="btn btn-icon-search rounded-circle" id="columnSettingsBtn" type="button"
                        title="{{ __('Column Settings') }}" aria-label="{{ __('Column Settings') }}"><i class="bi bi-columns-gap"></i></button>
@endunless
            </div>
        </div>

        @if($fixedColumns ?? false)
        <style>
            .jq { border: 1px solid #e9ecef; border-radius: 12px; padding: .7rem .9rem; background: #fff; cursor: pointer; text-align: left; width: 100%; transition: .15s; }
            .jq:hover { border-color: #adb5bd; transform: translateY(-1px); }
            .jq.active { border-color: #0d6efd; background: #f0f7ff; box-shadow: 0 0 0 2px rgba(13,110,253,.15); }
            .jq .jq-n { font-size: 1.5rem; font-weight: 700; line-height: 1.1; }
            .jq .jq-l { font-size: .72rem; font-weight: 600; text-transform: uppercase; letter-spacing: .03em; color: #6c757d; }
            .jq-delayed .jq-n { color: #dc2626; } .jq-arriving .jq-n { color: #d97706; } .jq-clearance .jq-n { color: #0d6efd; } .jq-unbilled .jq-n { color: #7c3aed; }
            #jobAiBtn.active { background: #ede9fe; color: #5b21b6; border-color: #c4b5fd; }
            .job-ai { border-radius: 14px; background: linear-gradient(135deg, #f5f3ff 0%, #eff6ff 100%); border: 1px solid #e0e7ff; padding: 1rem 1.25rem; }
            .job-ai-badge { display: inline-flex; align-items: center; gap: .35rem; font-weight: 700; font-size: .8rem; color: #5b21b6; }
            .job-ai-chip { border: 1px solid #ddd6fe; background: #fff; color: #5b21b6; border-radius: 50rem; font-size: .75rem; padding: .2rem .7rem; cursor: pointer; }
            .job-ai-chip:hover { background: #ede9fe; }
            #jobAiAnswer { background: #fff; border-radius: 10px; padding: .75rem 1rem; font-size: .88rem; border: 1px solid #e0e7ff; }
            .job-prog { min-width: 150px; }
            .job-prog-bar { height: 6px; border-radius: 6px; background: #e9ecef; overflow: hidden; }
            .job-prog-bar span { display: block; height: 100%; background: #198754; border-radius: 6px; }
            .job-health { font-weight: 600; }
            .jd { background: #f8fafc; border: 1px solid #eef0f4; border-radius: 10px; padding: .35rem .55rem; margin: .25rem 0 .4rem; }
            .jd-row { display: grid; grid-template-columns: auto 1fr; gap: .5rem; justify-items: end; align-items: center; text-align: center; font-size: .78rem; padding: .12rem 0; }
            .jd-row + .jd-row { border-top: 1px dashed #e5e7eb; }
            .jd-head { font-size: .62rem; text-transform: uppercase; letter-spacing: .04em; color: #9ca3af; font-weight: 700; border-bottom: 1px solid #e5e7eb; padding-bottom: .2rem; margin-bottom: .1rem; }
            .jd-head + .jd-row { border-top: 0; }
            .jd-l { text-align: left; color: #4b5563; font-weight: 600; white-space: nowrap; }
            .jd-l i { color: #9ca3af; margin-right: .35rem; }
            .jd-t { font-weight: 800; color: #111827; }
            .jd-z { color: #d1d5db; }
            .jd-n { display: inline-block; min-width: 20px; border-radius: 6px; font-weight: 700; font-size: .72rem; line-height: 1.5; }
            .jd-n.ok { background: #dcfce7; color: #166534; } .jd-n.dr { background: #fef3c7; color: #92400e; } .jd-n.cx { background: #fee2e2; color: #991b1b; }
            .jd-one { display: flex; flex-wrap: nowrap; gap: .5rem; justify-content: space-between; padding: .4rem .5rem; }
            .jd-one .jd-g { display: inline-flex; align-items: center; gap: .2rem; font-size: .75rem; white-space: nowrap; }
            .jd-k { position: relative; font-weight: 800; font-size: .68rem; letter-spacing: .04em; color: #6b7280; cursor: default; }
            .jd-k[data-tip]:hover::after { content: attr(data-tip); position: absolute; bottom: 135%; left: 0; background: #111827; color: #fff; font-size: .7rem; font-weight: 600; white-space: nowrap; padding: .2rem .5rem; border-radius: 6px; z-index: 20; pointer-events: none; letter-spacing: 0; }
            .jd-one .jd-empty { opacity: .55; }
            .jd-g { display: inline-flex; align-items: center; gap: .3rem; }
            .jd-sep { color: #d1d5db; margin: 0 .35rem; }
            .jd-row { grid-template-columns: auto 1fr auto auto; }
            .jd-row > .jd-g:first-of-type { justify-self: end; }
            .jd-empty .jd-l { color: #9ca3af; }
            .jd-n { position: relative; cursor: default; }
            .jd-n[data-tip]:hover::after { content: attr(data-tip); position: absolute; bottom: 135%; left: 50%; transform: translateX(-50%); background: #111827; color: #fff; font-size: .7rem; font-weight: 600; white-space: nowrap; padding: .2rem .5rem; border-radius: 6px; z-index: 20; pointer-events: none; }
            .jd-n[data-tip]:hover::before { content: ''; position: absolute; bottom: 115%; left: 50%; transform: translateX(-50%); border: 5px solid transparent; border-top-color: #111827; z-index: 20; pointer-events: none; }
            /* Badges on the cards: text centred both ways. */
            .jc .badge { display: inline-flex; align-items: center; justify-content: center; line-height: 1; min-height: 22px; padding: .347rem .65rem .253rem; }
            .jc-refs { display: flex; flex-wrap: wrap; gap: .1rem .8rem; justify-content: center; font-size: .72rem; color: #6b7280; margin-top: .5rem; }
            .jc-refs b { color: #374151; font-weight: 700; margin-right: .15rem; }
            .jc-refs i { color: #9ca3af; }
            .job-skel { height: 96px; border-radius: 12px; margin-bottom: 12px; background: linear-gradient(90deg, #f1f3f5 25%, #e9ecef 37%, #f1f3f5 63%); background-size: 400% 100%; animation: jobShimmer 1.3s ease infinite; }
            @keyframes jobShimmer { 0% { background-position: 100% 50%; } 100% { background-position: 0 50%; } }
            .job-stage { background: #eef2ff; color: #3730a3; border: 1px solid #c7d2fe; font-weight: 600; }
            @keyframes jcFlash { from { background: #dcfce7; } to { background: #fff; } }
            .jc-mode #dataTable tbody tr.jc-flash td { animation: jcFlash 1.8s ease-out; }
            .job-seg { display: flex; gap: 2px; height: 6px; }
            .job-seg span { flex: 1; border-radius: 3px; background: #e9ecef; }
            .job-seg span.done { background: #198754; }
            .job-seg span.skip { background: #f59e0b; }
            .jc-mode { box-shadow: none !important; background: transparent; }
            .jc-chip { border: 1px solid #dee2e6; background: #fff; border-radius: 8px; font-weight: 600; font-size: .8rem; padding: .25rem .9rem; }
            .jc-chip.active { background: #0d6efd; color: #fff; border-color: #0d6efd; }
            .jc-mode #dataTable { border-collapse: separate; border-spacing: 0 12px; }
            .jc-mode #dataTable thead { display: none; }
            .jc-mode #dataTable tbody td { background: #fff; border-top: 1px solid #e9ecf1; border-bottom: 1px solid #e9ecf1; padding: 1rem 1.25rem; vertical-align: middle; }
            .jc-mode #dataTable tbody td:first-child { border-left: 1px solid #e9ecf1; border-radius: 12px 0 0 12px; }
            .jc-mode #dataTable tbody td:last-child { border-right: 1px solid #e9ecf1; border-radius: 0 12px 12px 0; width: 56px; text-align: center; }
            .jc-mode #dataTable tbody tr:hover td { background: #fcfcfd; border-color: #dfe3ea; }
            .jc-mode #dataTable tbody tr.jc-delayed td:first-child { box-shadow: inset 3px 0 0 #f87171; }
            .jc-mode #dataTable tbody tr.jc-soon td:first-child { box-shadow: inset 3px 0 0 #fbbf24; }
            .jc-mode #dataTable tbody tr.jc-done td:first-child { box-shadow: inset 3px 0 0 #4ade80; }
            .jc { display: grid; grid-template-columns: 1.15fr 2.1fr 1fr 1.35fr; gap: 1.25rem; align-items: center; }
            @media (max-width: 1300px) { .jc { grid-template-columns: 1fr 1.6fr; } }
            .jc-no { font-size: 1.05rem; font-weight: 700; color: #1d4ed8; text-decoration: none; }
            .jc-dot { display: inline-flex; align-items: center; gap: .35rem; font-size: .75rem; font-weight: 600; }
            .jc-dot i { width: 8px; height: 8px; border-radius: 50%; display: inline-block; }
            .jc-route { display: flex; align-items: center; gap: .9rem; }
            .jc-city { font-size: 1.05rem; font-weight: 700; line-height: 1.15; max-width: 150px; }
            .jc-line { flex: 1; text-align: center; min-width: 120px; }
            .jc-line .jc-rail { position: relative; border-top: 2px solid #d1d5db; margin: .35rem 0; }
            .jc-line .jc-rail::before, .jc-line .jc-rail::after { content: ''; position: absolute; top: -5px; width: 8px; height: 8px; border-radius: 50%; background: #9ca3af; }
            .jc-line .jc-rail::before { left: 0; } .jc-line .jc-rail::after { right: 0; }
            .jc-line .jc-ico { position: absolute; left: 50%; top: -11px; transform: translateX(-50%); background: #fff; padding: 0 .35rem; color: #2563eb; }
            /* label on the left, value on the right: a long value (a carrier name) wraps on its own lines, right-aligned, and never runs into the label */
            .jc-stat { display: flex; justify-content: space-between; gap: .75rem; font-size: .8rem; color: #6b7280; padding: .1rem 0; }
            .jc-stat > span:first-child { flex-shrink: 0; }
            .jc-stat b { color: #111827; text-align: right; min-width: 0; overflow-wrap: anywhere; }
            .jd-line { display: flex; flex-wrap: nowrap; justify-content: space-between; gap: .3rem; font-size: .78rem; }
            .jd-line .jd-grp { display: inline-flex; align-items: center; gap: .25rem; white-space: nowrap; cursor: default; }
            .jd-line .jd-l { font-size: .72rem; color: #6b7280; }
            .jd-line .jd-n { min-width: 20px; padding: 0 .35rem; text-align: center; line-height: 1.55; }
            /* Revenue | Cost over Profit | Due: two columns, each "label … amount" with a clear gap; amounts are right-aligned
               with even digits, and very large ones are shortened (523.8M, full figure on hover) so they never run into the label */
            .jc-money { display: grid; grid-template-columns: 1fr 1fr; column-gap: 1.4rem; row-gap: .1rem; padding-top: .25rem; }
            .jc-money .jc-stat { display: flex; justify-content: space-between; align-items: baseline; gap: .5rem; min-width: 0; white-space: nowrap; }
            .jc-money .jc-stat > span { color: #6b7280; min-width: 0; overflow: hidden; text-overflow: ellipsis; }   /* the label gives way, never the amount */
            .jc-money .jc-stat > b { flex: none; text-align: right; font-variant-numeric: tabular-nums; overflow-wrap: normal; }
            .jc-stats { border-left: 1px solid #e5e7eb; padding-left: 1.1rem; }
            .jc-act { text-align: right; }

        </style>
        <div class="pb-3">
            <div class="job-ai mb-3 d-none" id="jobAiPanel">
                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
                    <div class="job-ai-badge"><i class="bi bi-stars"></i> {{ __('AI Assistant') }}</div>
                    <div id="jobAiSummary" class="small text-secondary flex-grow-1 ms-2">{{ __('Reading your jobs...') }}</div>
                </div>
                <form id="jobAiForm" class="d-flex gap-2 mt-3">
                    <input type="text" id="jobAiInput" class="form-control rounded-pill" maxlength="500" autocomplete="off"
                           placeholder="{{ __('Ask about your jobs... e.g. which jobs need action today?') }}">
                    <button class="btn btn-primary rounded-pill px-4" type="submit"><i class="bi bi-send me-1"></i>{{ __('Ask') }}</button>
                </form>
                <div class="d-flex flex-wrap gap-2 mt-2">
                    <button type="button" class="job-ai-chip">{{ __('What needs my attention today?') }}</button>
                    <button type="button" class="job-ai-chip">{{ __('Which jobs are late and what should I tell the customers?') }}</button>
                    <button type="button" class="job-ai-chip">{{ __('Which jobs have no invoice yet?') }}</button>
                    <button type="button" class="job-ai-chip">{{ __('Summarise this week arrivals') }}</button>
                </div>
                <div id="jobAiAnswer" class="d-none mt-3"></div>
            </div>
            <div class="row g-2" id="jobQuick">
                <div class="col-6 col-md"><button type="button" class="jq" id="jq-active" data-quick=""><div class="jq-n">0</div><div class="jq-l">{{ __('Open Jobs') }}</div></button></div>
                <div class="col-6 col-md"><button type="button" class="jq jq-delayed" id="jq-delayed" data-quick="delayed"><div class="jq-n">0</div><div class="jq-l">{{ __('Past ETA') }}</div></button></div>
                <div class="col-6 col-md"><button type="button" class="jq jq-arriving" id="jq-arriving" data-quick="arriving"><div class="jq-n">0</div><div class="jq-l">{{ __('Arriving This Week') }}</div></button></div>
                <div class="col-6 col-md"><button type="button" class="jq jq-clearance" id="jq-clearance" data-quick="clearance"><div class="jq-n">0</div><div class="jq-l">{{ __('In Clearance') }}</div></button></div>
                <div class="col-6 col-md"><button type="button" class="jq jq-unbilled" id="jq-unbilled" data-quick="unbilled"><div class="jq-n">0</div><div class="jq-l">{{ __('Not Invoiced') }}</div></button></div>
                <div class="col-6 col-md"><button type="button" class="jq" id="jq-noeta" data-quick="noeta"><div class="jq-n">0</div><div class="jq-l">{{ __('No ETA') }}</div></button></div>
            </div>
        </div>
        @else
        <div class="container-fluid pb-3">
            <div class="row g-3">

                <div class="col-12 col-lg-4">
                    <div class="rounded-3 bg-body-tertiary px-4 py-3 h-100">
                        <h6 class="text-uppercase text-muted fw-semibold small mb-3" style="letter-spacing:.03em;">{{ __('Summary') }}</h6>
                        <div class="row g-2 text-center">
                            <div class="col-4">
                                <div id="summaryTotalJobs" class="fs-4 fw-bold mb-0">0</div>
                                <small class="text-muted">{{ __('Total Jobs') }}</small>
                            </div>
                            <div class="col-4">
                                <div id="summaryPendingJobs" class="fs-4 fw-bold mb-0">0</div>
                                <small class="text-muted">{{ __('Pending') }}</small>
                            </div>
                            <div class="col-4">
                                <div id="summaryCompletedJobs" class="fs-4 fw-bold mb-0">0</div>
                                <small class="text-muted">{{ __('Completed') }}</small>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-12 col-lg-4">
                    <div class="rounded-3 bg-success-subtle px-4 py-3 h-100">
                        <h6 class="text-uppercase text-success-emphasis fw-semibold small mb-3" style="letter-spacing:.03em;">{{ __('Completed Jobs') }}</h6>
                        <div class="row g-2 text-center">
                            <div class="col-6">
                                <div id="completedJobsCount" class="fs-4 fw-bold mb-0">0</div>
                                <small class="text-muted">{{ __('Completed') }}</small>
                            </div>
                            <div class="col-6">
                                <div id="completionRate" class="fs-4 fw-bold mb-0">0%</div>
                                <small class="text-muted">{{ __('Completion Rate') }}</small>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-12 col-lg-4">
                    <div class="rounded-3 bg-warning-subtle px-4 py-3 h-100">
                        <h6 class="text-uppercase text-warning-emphasis fw-semibold small mb-3" style="letter-spacing:.03em;">{{ __('Needs Attention') }}</h6>
                        <div class="row g-2 text-center">
                            <div class="col-6">
                                <div id="cancelledJobsCount" class="fs-4 fw-bold mb-0">0</div>
                                <small class="text-muted">{{ __('Cancelled') }}</small>
                            </div>
                            <div class="col-6">
                                <div id="trashedJobsCount" class="fs-4 fw-bold mb-0">0</div>
                                <small class="text-muted">{{ __('Trashed') }}</small>
                            </div>
                        </div>
                    </div>
                </div>

            </div>
        </div>
        @endif

        <div class="shadow bdr-r-10 py-3 flex-grow-1 {{ ($fixedColumns ?? false) ? 'jc-mode' : '' }} {{ ($longCards ?? false) ? 'jl-mode' : '' }}">
            <!-- Search & New -->
            <div class="d-flex justify-content-between px-3 flex-shrink-0">
                @if($fixedColumns ?? false)
                <div class="d-flex align-items-center gap-2 flex-wrap" id="jobModeChips">
                    <span class="text-muted small fw-semibold">{{ __('Mode') }}</span>
                    @foreach(['' => 'All', 'fcl' => 'FCL', 'lcl' => 'LCL', 'air' => 'Air', 'road' => 'Road'] as $k => $l)
                        <button type="button" class="btn btn-sm jc-chip {{ $k === '' ? 'active' : '' }}" data-mode="{{ $k }}">{{ __($l) }}</button>
                    @endforeach
                </div>
                @endif
                <div id="filtered-data">
                {{--<div class="d-inline-flex align-items-center bg-light border rounded-pill px-2 py-1 me-2 mb-2 small" style="font-size: 0.8rem;">
                    <span class="me-2">Date: 10-12-2024 / 10-12-2025</span>
                    <button type="button" class="btn btn-sm btn-light p-0 border-0 d-flex align-items-center justify-content-center"
                            style="width: 16px; height: 16px; line-height: 1;" aria-label="Close">&times;</button>
                </div>
                <div class="d-inline-flex bg-light border rounded-pill px-2 py-1 me-2 mb-2 small" style="font-size: 0.8rem;">
                    <span class="me-2">Date: 10-12-2024 / 10-12-2025</span>
                    <button type="button" class="btn btn-sm btn-light p-0 border-0 d-flex align-items-center justify-content-center"
                            style="width: 16px; height: 16px; line-height: 1;" aria-label="Close">&times;</button>
                </div>--}}
                </div>


                <!-- Example static label -->
                <!-- Example tag that will be dynamically created
                <div class="d-inline-flex align-items-center bg-light border rounded-pill px-2 py-1 me-2 mb-2 small"
                     style="font-size: 0.8rem;">
                    <span class="me-2">Date: 10-12-2024 / 10-12-2025</span>
                    <button type="button"
                            class="btn btn-sm btn-light p-0 border-0 d-flex align-items-center justify-content-center"
                            style="width: 16px; height: 16px; line-height: 1;" aria-label="Close"
                            onclick="clearDateLabel()">
                        &times;
                    </button>
                </div>
                -->
                <div class="d-flex align-items-center gap-2">
                    @if($fixedColumns ?? false)
                    <span class="text-muted small fw-semibold">{{ __('Sort By') }}</span>
                    <select id="jobSort" class="form-select form-select-sm w-auto">
                        <option value="">{{ __('Newest') }}</option>
                        <option value="eta">{{ __('ETA (soonest)') }}</option>
                        <option value="oldest">{{ __('Oldest') }}</option>
                        <option value="job">{{ __('Job No') }}</option>
                    </select>
                    @endif
                    <select id="pageLength" class="form-select form-select-sm w-auto" aria-label="{{ __('Rows per page') }}">
                        <option value="25" selected>25</option>
                        <option value="50">50</option>
                        <option value="100">100</option>
                    </select>
                    @if(($longCards ?? false) && ($cardStyle ?? 'row') === 'row')
                        <button type="button" class="btn btn-sm btn-outline-primary rounded-pill fw-semibold ms-1 text-nowrap" id="alterCols"><i class="bi bi-gear me-1"></i>{{ __('Alter columns') }}</button>
                    @endif
                </div>
            </div>

            <!-- Empty / zero-records state (shown instead of table) -->
            <!-- Shown while a tab / filter is loading, so the empty state never flashes first. -->
            <div id="jobLoading" class="px-3 pt-2">
                @for($i = 0; $i < 4; $i++)
                    <div class="job-skel"></div>
                @endfor
            </div>

            <div id="jobEmptyState" class="d-none text-center py-5 px-4">
                <div id="emptyStateNoData">
                    <div class="mb-3">
                        <i class="bi bi-truck" style="font-size:3.5rem;color:#dde3ed;"></i>
                    </div>
                    <h5 class="fw-semibold text-muted mb-2">{{ __('No Jobs Yet') }}</h5>
                    <p class="text-muted small mb-4 mx-auto" style="max-width:400px;">
                        {{ __('Jobs created directly or converted from an accepted quotation will appear here.') }}
                    </p>
                    <div class="d-flex gap-2 justify-content-center flex-wrap">
                        <button class="btn btn-primary rounded-pill px-4" id="new-first">
                            <i class="bi bi-plus-lg me-1"></i> {{ __('Create First Job') }}
                        </button>
                        <button class="btn btn-outline-secondary rounded-pill px-4"
                                data-bs-toggle="modal" data-bs-target="#jobWorkflowModal">
                            <i class="bi bi-diagram-3 me-1"></i> {{ __('How It Works') }}
                        </button>
                    </div>
                </div>
                <div id="emptyStateNoResults" class="d-none">
                    <div class="mb-3">
                        <i class="bi bi-search" style="font-size:3rem;color:#dde3ed;"></i>
                    </div>
                    <h5 class="fw-semibold text-muted mb-2">{{ __('No Results Found') }}</h5>
                    <p class="text-muted small mb-0">{{ __('Try adjusting your search or filter criteria.') }}</p>
                </div>
            </div>

            <!-- Table with scroll -->
            {{--<div class="">
                <table class="table align-middle dataTable" id="dataTable" data-title="Job" data-model-size="lg"
                       data-min-height="min-height:75vh;">
                    <thead class="table-light bg-white">
                    <tr>
                        <th>Job No</th>
                        <th>Customer</th>
                        <th>Services</th>
                        <th>POL</th>
                        <th>POD</th>
                        <th>Carrier / Lines</th>
                        <th class="text-end">Cus Inv.</th>
                        <th class="text-end">Job Date</th>
                        <th></th>
                    </tr>
                    </thead>
                    <tbody>
                    </tbody>
                </table>
            </div>--}}
            <div class="flex-grow-1 d-none" id="tableWrapper">
                <table class="table align-middle dataTable no-footer list-head" id="dataTable" data-empty-noun="{{ __('jobs') }}" data-model-size="xl">
                    <thead>
                    <tr id="dtTheadRow" class="text-secondary small text-uppercase" style="font-size: 0.7rem; letter-spacing: 0.5px;"></tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
            <div id="dtFooter" class="d-none d-flex justify-content-between align-items-center px-3 py-2 border-top small text-muted flex-shrink-0"></div>

            <style>
                .cs-drag-over {
                    border-color: #0d6efd !important;
                    background-color: #f0f7ff !important;
                }
                .x-small { font-size: 0.7rem; }
                /* Tooltip for priority icon */
                [title]:hover::after {
                    content: attr(title);
                    position: absolute;
                    background: #333;
                    color: #fff;
                    padding: 4px 8px;
                    font-size: 10px;
                    border-radius: 4px;
                    margin-top: -25px;
                }
                /* Clean flat table — no floating row cards, just a thin divider
                   between rows, matching the Customer Invoice list. */
                #dataTable {
                    border-collapse: collapse;
                }

                #dataTable thead th {
                    background-color: #f8f9fa;   /* the same header grey as the Customer list */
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

                /* Workflow flowchart */
                .wf-box {
                    border: 2px solid;
                    border-radius: 10px;
                    padding: 10px 20px;
                    text-align: center;
                    min-width: 170px;
                    font-size: 0.875rem;
                    font-weight: 500;
                    line-height: 1.4;
                }
                .wf-box.wf-neutral  { border-color: #6c757d; background: #f8f9fa;  color: #495057; }
                .wf-box.wf-pending  { border-color: #ffc107; background: #fffbf0;  color: #856404; }
                .wf-box.wf-action   { border-color: #0d6efd; background: #f0f7ff;  color: #084298; }
                .wf-box.wf-success  { border-color: #198754; background: #f0fff4;  color: #0f5132; }
                .wf-box.wf-danger   { border-color: #dc3545; background: #fff5f5;  color: #842029; }
                .wf-box.wf-job      { border-color: #0dcaf0; background: #f0fdff;  color: #055160; }
                .wf-box.wf-decision { border-color: #6f42c1; background: #f8f0ff;  color: #432874; }
                .wf-arrow { color: #adb5bd; font-size: 1.3rem; line-height: 1.3; text-align: center; }
                .wf-badge { font-size: 0.7rem; border-radius: 20px; padding: 2px 8px; display: inline-block; margin-top: 4px; }
            </style>

            <!-- Rejected Quotes -->
            {{--<div class="rejected-box mt-4">
                <h6 class="fw-bold">Rejected Quotes List</h6>
                <p class="mb-1 text-muted">You rejected this quote & asked for edit.</p>
                <small class="text-muted">Date: 23 July, 2023 | ID: #241041080</small>
                <hr>
                <div class="d-flex align-items-center">
                    <div
                        class="rounded-circle bg-primary text-white d-flex align-items-center justify-content-center me-3"
                        style="width:40px; height:40px;">
                        H
                    </div>
                    <div>
                        <p class="mb-0 fw-bold">Himanshu Shrivastav</p>
                        <small class="text-muted">himanshu12@gmail.com</small>
                    </div>
                    <div class="ms-auto text-end">
                        <p class="mb-0">Quotation No<br><b>#131341</b></p>
                        <small class="text-muted">From DB Schenker</small>
                    </div>
                </div>
            </div>--}}
        </div>
    </main>
    @include('modules.email.send-email')
    @include('modules.job.job-view')
    @include('modules.common.linked-drawer', ['mainWidth' => 55, 'subWidth' => 40])

    @include('modules.workflows.job')

    @unless($fixedColumns ?? false)
    <!-- Column Settings Modal -->
    <div class="modal fade" id="columnSettingsModal" tabindex="-1" aria-labelledby="columnSettingsModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">

                <div class="modal-header border-0 pb-0">
                    <div>
                        <h5 class="modal-title fw-semibold" id="columnSettingsModalLabel">
                            <i class="bi bi-columns-gap text-primary me-2"></i>{{ __('Column Settings') }}
                        </h5>
                        <p class="text-muted small mb-0">{{ __('Choose and arrange the columns shown in the job list') }}</p>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body p-0" style="min-height:500px;">
                    <div class="row g-0 h-100">

                        <!-- Left: Available Fields -->
                        <div class="col-md-4 border-end d-flex flex-column" style="max-height:520px;">
                            <div class="p-3 border-bottom bg-light">
                                <h6 class="fw-semibold mb-2 small text-uppercase text-muted">{{ __('Available Fields') }}</h6>
                                <input type="text" id="csFieldSearch" class="form-control form-control-sm rounded-pill"
                                       placeholder="{{ __('Search fields…') }}">
                            </div>
                            <div id="csFieldList" class="flex-grow-1 overflow-auto p-2"></div>
                        </div>

                        <!-- Right: Column Order -->
                        <div class="col-md-8 d-flex flex-column" style="max-height:520px;">
                            <div class="p-3 border-bottom bg-light d-flex align-items-center justify-content-between">
                                <h6 class="fw-semibold mb-0 small text-uppercase text-muted">{{ __('Column Order') }}</h6>
                                <span class="text-muted" style="font-size:0.75rem;">
                                    <i class="bi bi-grip-vertical"></i> {{ __('Drag to reorder') }} &nbsp;·&nbsp;
                                    <i class="bi bi-chevron-down"></i> {{ __('Add sub-column') }}
                                </span>
                            </div>
                            <div id="csColumnList" class="flex-grow-1 overflow-auto p-3"></div>
                        </div>
                    </div>

                    <!-- Preview -->
                    <div class="border-top p-3 bg-light">
                        <h6 class="small fw-semibold text-muted text-uppercase mb-2">
                            <i class="bi bi-eye me-1"></i>{{ __('Preview') }}
                        </h6>
                        <div class="table-responsive" style="max-height:100px;overflow:auto;">
                            <table class="table table-sm table-bordered mb-0 text-nowrap" id="csPreviewTable">
                                <thead class="table-secondary">
                                    <tr id="csPreviewRow"></tr>
                                </thead>
                                <tbody>
                                    <tr id="csPreviewDataRow"></tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-outline-danger btn-sm rounded-pill me-auto" id="csResetBtn">
                        <i class="bi bi-arrow-counterclockwise me-1"></i>{{ __('Reset to Default') }}
                    </button>
                    <button type="button" class="btn btn-outline-secondary rounded-pill" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                    <button type="button" class="btn btn-primary rounded-pill px-4" id="csSaveBtn">
                        <i class="bi bi-check2 me-1"></i>{{ __('Save') }}
                    </button>
                </div>
            </div>
        </div>
    </div>
    @endunless
    @include('modules.job._video')
    @if(($longCards ?? false) && ($cardStyle ?? 'row') === 'row')
        @php
            $jobCards = \App\Http\Controllers\Job\JobCardColumnsController::cards();
            $cardDefs = [
                'eta' => ['label' => __('ETA / Delivery'), 'desc' => __('When it arrives and is delivered')],
                'finance_amount' => ['label' => __('Financials'), 'name' => __('Finance Amount'), 'desc' => __('Money: billed, cost, profit, due')],
                'finance_count' => ['label' => __('Finance Count'), 'desc' => __('How many invoices: green approved, red draft')],
                'stages' => ['label' => __('Stages'), 'name' => __('Stages & Next step'), 'desc' => __('Where the job is in its workflow')],
                'customs' => ['label' => __('Customs & Documents'), 'desc' => __('Clearance status and paperwork')],
                'free_days' => ['label' => __('Free days / Detention'), 'desc' => __('Container free time left')],
            ];
        @endphp
        <script>window.JOB_CARDS = {!! json_encode($jobCards) !!}; window.JOB_CARD_DEFS = {!! json_encode($cardDefs, JSON_UNESCAPED_UNICODE) !!};</script>
        <style>
            .ac-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: .6rem; }
            @media (max-width: 800px) { .ac-grid { grid-template-columns: 1fr; } }
            .ac-card { border: 1.5px solid #e5e7eb; border-radius: 10px; padding: .55rem .7rem; position: relative; background: #fff; cursor: pointer; min-height: 0; text-align: start; }
            .ac-card:hover { border-color: #93c5fd; }
            .ac-card.on { border-color: #0d6efd; background: #f5f9ff; box-shadow: 0 0 0 3px rgba(13,110,253,.08); }
            .ac-card h6 { margin: 0 0 1px; font-size: .82rem; font-weight: 700; padding-inline-end: 1.6rem; } .ac-card p { margin: 0 0 .35rem; font-size: .68rem; color: #8a94a0; line-height: 1.3; }
            .ac-mark { position: absolute; top: .5rem; inset-inline-end: .5rem; width: 20px; height: 20px; border-radius: 50%; border: 1.5px solid #ced4da; background: #fff; font-size: .75rem; font-weight: 700; display: flex; align-items: center; justify-content: center; }
            .ac-card.on .ac-mark { background: #0d6efd; border-color: #0d6efd; color: #fff; }
            .ac-ex { font-size: .68rem; } .ac-ex div { display: flex; justify-content: space-between; padding: 1px 0; } .ac-ex div span:first-child { color: #8a94a0; }
            .ac-dot { display: inline-block; width: 9px; height: 9px; border-radius: 50%; margin: 0 3px 0 6px; vertical-align: middle; } .ac-g { background: #198754; } .ac-r { background: #dc3545; } .ac-off { background: #d1d5db; } .ac-cnt { display: inline-flex; align-items: center; width: 34px; } .ac-cnt .ac-dot { margin: 0 4px 0 0; flex-shrink: 0; }
        </style>
        <div class="modal fade" id="alterColsModal" tabindex="-1" aria-labelledby="alterColsTitle" aria-hidden="true" data-max-title="{{ __('Alter columns') }}" data-max-msg="{{ __('You can choose max 2.') }}" data-ok="{{ __('OK') }}">
            <div class="modal-dialog modal-dialog-centered" style="max-width:700px;">
                <div class="modal-content">
                    <div class="modal-header py-2">
                        <div><h5 class="modal-title" id="alterColsTitle">{{ __('Alter columns') }}</h5>
                            <div class="small text-muted">{{ __('Choose up to 2 cards for the last two columns. The 1st you pick is the left column, the 2nd the right one.') }}</div></div>
                        <span class="badge rounded-pill bg-primary-subtle text-primary-emphasis ms-auto me-3" id="acCount">0</span>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
                    </div>
                    <div class="modal-body">
                        <div class="ac-grid">
                            <button type="button" class="ac-card" data-card="eta"><span class="ac-mark"></span><h6>{{ __('ETA / Delivery') }}</h6><p>{{ $cardDefs['eta']['desc'] }}</p>
                                <div class="ac-ex"><div><span>{{ __('ETD') }}</span><span>24-Jul-2026</span></div><div><span>{{ __('ETA') }}</span><span>17-Jul-2026</span></div><div><span>{{ __('Delivery') }}</span><span>21-Jul-2026</span></div></div></button>
                            <button type="button" class="ac-card" data-card="finance_amount"><span class="ac-mark"></span><h6>{{ $cardDefs['finance_amount']['name'] }}</h6><p>{{ $cardDefs['finance_amount']['desc'] }}</p>
                                <div class="ac-ex"><div><span>{{ __('Billed') }}</span><b>SAR 11,500</b></div><div><span>{{ __('Cost') }}</span><span>SAR 5,865</span></div><div><span>{{ __('Profit') }}</span><span class="text-success">SAR 5,635</span></div></div></button>
                            <button type="button" class="ac-card" data-card="finance_count"><span class="ac-mark"></span><h6>{{ __('Finance Count') }}</h6><p>{{ $cardDefs['finance_count']['desc'] }}</p>
                                <div class="ac-ex"><div><span>{{ __('Customer Invoice') }}</span><span><span class="ac-cnt"><i class="ac-dot ac-g"></i>4</span> <span class="ac-cnt"><i class="ac-dot ac-r"></i>1</span></span></div><div><span>{{ __('Supplier Invoice') }}</span><span><span class="ac-cnt"><i class="ac-dot ac-g"></i>1</span> <span class="ac-cnt"><i class="ac-dot ac-off"></i></span></span></div><div><span>{{ __('Credit Note') }}</span><span><span class="ac-cnt"><i class="ac-dot ac-g"></i>1</span> <span class="ac-cnt"><i class="ac-dot ac-off"></i></span></span></div></div></button>
                            <button type="button" class="ac-card" data-card="stages"><span class="ac-mark"></span><h6>{{ $cardDefs['stages']['name'] }}</h6><p>{{ $cardDefs['stages']['desc'] }}</p>
                                <div class="ac-ex"><div><span>{{ __('Stages') }}</span><b>3 {{ __('of') }} 8</b></div><div><span>{{ __('Last') }}</span><span>{{ __('Cargo received') }}</span></div><div><span>{{ __('Next') }}</span><span>{{ __('Flight departed') }}</span></div></div></button>
                            <button type="button" class="ac-card" data-card="customs"><span class="ac-mark"></span><h6>{{ __('Customs & Documents') }}</h6><p>{{ $cardDefs['customs']['desc'] }}</p>
                                <div class="ac-ex"><div><span>{{ __('Customs') }}</span><span>{{ __('Customs not started') }}</span></div><div><span>{{ __('Documents') }}</span><span>0</span></div><div><span>{{ __('B/L, AWB') }}</span><span>AUTO1234567</span></div></div></button>
                            <button type="button" class="ac-card" data-card="free_days"><span class="ac-mark"></span><h6>{{ __('Free days / Detention') }}</h6><p>{{ $cardDefs['free_days']['desc'] }}</p>
                                <div class="ac-ex"><div><span>{{ __('Free days') }}</span><span class="text-success">5d {{ __('left') }}</span></div><div><span>{{ __('Detention') }}</span><span>—</span></div></div></button>
                        </div>
                    </div>
                    <div class="modal-footer justify-content-between py-2">
                        <small class="text-muted">{{ __('Saved for your user only. Other users keep their own choice.') }}</small>
                        <div><button type="button" class="btn btn-light" id="acReset">{{ __('Reset to default') }}</button>
                            <button type="button" class="btn btn-light" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                            <button type="button" class="btn btn-primary" id="acApply">{{ __('Apply') }}</button></div>
                    </div>
                </div>
            </div>
        </div>
    @endif
    <script>window.JOB_FIXED_COLUMNS = {{ ($fixedColumns ?? false) ? 'true' : 'false' }}; window.JOB_LONG_CARDS = {{ ($longCards ?? false) ? 'true' : 'false' }}; window.JOB_CARD_STYLE = '{{ $cardStyle ?? '' }}';</script>
</x-app-layout>
