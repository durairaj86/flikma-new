@section('page-title', __('Rate Sheets'))
@section('page-subtitle', __('Buy and sell rates per lane, with validity'))
@section('js','rate_sheet')
@section('hide-topbar', true)
<x-app-layout>
    <main class="gmail-content bg-white px-3">
        <style>
            .rt-title { display: none; }
            body:not(.has-top-header) .rt-title { display: block; }
            #dataTable thead th { background-color: #f8f9fa !important; }
            #dataTable thead th:first-child { border-top-left-radius: 8px; }
            #dataTable thead th:last-child { border-top-right-radius: 8px; }
            #listTabs .status-btn:not(.active) { background: #f1f3f5; color: #495057; }
            #listTabs .status-btn:not(.active) > span:first-child > i { color: var(--bs-warning) !important; }
            #listTabs .status-btn.active { background: rgb(13, 110, 253) !important; color: #fff !important; }
            #listTabs .status-btn.active > span:first-child > i { color: #fff !important; }
            /* white summary tiles, the same as the Customers and Quotations lists */
            .rt-tile { border: 1px solid #e9ecef; border-radius: 10px; padding: 9px 14px; background: #fff; height: 100%; }
            .rt-tile small { display: block; color: #6c757d; font-size: 11px; text-transform: uppercase; letter-spacing: .04em; font-weight: 600; }
            .rt-tile b { font-size: 19px; font-variant-numeric: tabular-nums; white-space: nowrap; }
            .rt-tile em { font-style: normal; font-size: 11px; color: #94a3b8; margin-left: 4px; }
            #dataTable thead th { color: #6c757d; font-weight: 600; text-transform: uppercase; font-size: 12px; letter-spacing: .01em; white-space: nowrap; border-bottom: 1px solid #e9ecef; }
            #dataTable thead th.rt-hl { background-color: #eef4ff !important; color: #0d6efd; }
            #dataTable tbody td.rt-hl { background: #fafcff; }
            .rt-mode { font-size: 10px; font-weight: 700; letter-spacing: .04em; border-radius: 4px; padding: 1px 6px; margin-right: 5px; }
            .rt-mode.sea { background: #e0f2fe; color: #0369a1; } .rt-mode.air { background: #ede9fe; color: #6d28d9; } .rt-mode.road { background: #fef3c7; color: #92400e; }
            .rt-bar { height: 5px; border-radius: 3px; background: #e9ecef; margin-top: 4px; width: 90px; } .rt-bar i { display: block; height: 5px; border-radius: 3px; background: #198754; }
            .rt-bar.neg i { background: #dc3545; }
            #dataTable tbody tr.rt-warn td { background: #fffdf5; }
            .rt-chips { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; font-size: 12px; color: #6c757d; }
            .rt-chip { border: 1px solid #dee2e6; border-radius: 16px; padding: 3px 12px; color: #495057; background: #fff; cursor: pointer; }
            .rt-chip.active { background: #e7f1ff; border-color: #0d6efd; color: #0d6efd; font-weight: 600; }
            .rt-chips .ts-wrapper { min-width: 170px; } .rt-chips #rt-currency + .ts-wrapper { min-width: 90px; }
            .rt-chips .ts-control { min-height: 30px; padding: 2px 10px; font-size: 12px; border-radius: 16px; }
            .rt-route { white-space: nowrap; }
            .rt-names { white-space: normal; min-width: 190px; max-width: 340px; }
            .rt-no-link { white-space: nowrap; }
            [dir="rtl"] .rt-route .bi-arrow-right, [dir="rtl"] .rt-names .bi-arrow-right { transform: scaleX(-1); display: inline-block; }
            .cell-primary { font-weight: 600; color: #212529; line-height: 1.3; }
            .cell-secondary { font-size: .75rem; color: #868e96; line-height: 1.3; }
            .expiring-soon { color: #dc2626; font-weight: 600; }
        </style>

        <div class="d-flex align-items-center justify-content-between gap-2 flex-wrap pt-2 pb-0">
            <div class="d-flex align-items-center gap-2 rt-title">
                <h4 class="fw-bold text-dark mb-0">@yield('page-title')</h4>
            </div>
            <div class="d-flex align-items-center gap-2 ms-auto">
                <button class="btn btn-primary rounded-pill px-4" id="new">{{ __('New Rate') }}</button>
            </div>
        </div>

        {{-- Filters --}}
        <div id="filterPanel" class="card shadow-sm border-0 d-none filter-panel-card mt-3">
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
                        <div class="col-md-6 col-xl-3 form-filter">
                            <label class="form-label fw-medium filter-label-row">{{ __('Origin') }}</label>
                            <input type="text" class="form-control" name="origin" id="filter-origin" placeholder="{{ __('Port / airport / city') }}">
                        </div>
                        <div class="col-md-6 col-xl-3 form-filter">
                            <label class="form-label fw-medium filter-label-row">{{ __('Destination') }}</label>
                            <input type="text" class="form-control" name="destination" id="filter-destination" placeholder="{{ __('Port / airport / city') }}">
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

        {{-- Tabs + search --}}
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 py-3">
            <ul class="nav align-items-center" id="listTabs" role="tablist">
                <li class="nav-item me-2">
                    <button class="nav-link px-3 py-2 d-flex align-items-center justify-content-between status-btn active"
                            data-bs-toggle="tab" data-bs-target="#tab-basic" type="button" id="all">
                        <span><i class="bi bi-collection me-1"></i> {{ __('All') }} -</span>
                        <span class="status-count ms-2" id="allCount">0</span>
                    </button>
                </li>
                <li class="nav-item me-2">
                    <button class="nav-link px-3 py-2 d-flex align-items-center justify-content-between status-btn"
                            data-bs-toggle="tab" data-bs-target="#tab-basic" type="button" id="active">
                        <span><i class="bi bi-check-circle me-1"></i> {{ __('Active') }} -</span>
                        <span class="status-count ms-2" id="activeCount">0</span>
                    </button>
                </li>
                <li class="nav-item me-2">
                    <button class="nav-link px-3 py-2 d-flex align-items-center justify-content-between status-btn"
                            data-bs-toggle="tab" data-bs-target="#tab-basic" type="button" id="expiring">
                        <span><i class="bi bi-hourglass-split me-1"></i> {{ __('Expiring') }} -</span>
                        <span class="status-count ms-2" id="expiringCount">0</span>
                    </button>
                </li>
                <li class="nav-item me-2">
                    <button class="nav-link px-3 py-2 d-flex align-items-center justify-content-between status-btn"
                            data-bs-toggle="tab" data-bs-target="#tab-basic" type="button" id="expired">
                        <span><i class="bi bi-calendar-x me-1"></i> {{ __('Expired') }} -</span>
                        <span class="status-count ms-2" id="expiredCount">0</span>
                    </button>
                </li>
                <li class="nav-item">
                    <button class="nav-link px-3 py-2 d-flex align-items-center justify-content-between status-btn"
                            data-bs-toggle="tab" data-bs-target="#tab-basic" type="button" id="inactive">
                        <span><i class="bi bi-pause-circle me-1"></i> {{ __('Inactive') }} -</span>
                        <span class="status-count ms-2" id="inactiveCount">0</span>
                    </button>
                </li>
            </ul>
            <div class="d-flex align-items-center gap-2">
                <div class="search-box position-relative">
                    <i class="bi bi-search position-absolute top-50 start-0 translate-middle-y ms-3 text-muted"></i>
                    <input type="text" id="customSearch" class="form-control rounded-pill ps-5"
                           placeholder="{{ __('Search...') }}" aria-label="{{ __('Search...') }}">
                </div>
                <button class="btn btn-icon-search rounded-circle" id="toggle-summary" type="button"
                        title="{{ __('Hide Summary') }}" aria-label="{{ __('Hide Summary') }}"><i class="bi bi-eye-slash"></i></button>
                <button class="btn btn-icon-search rounded-circle" id="filter-box" type="button"
                        title="{{ __('Filter') }}" aria-label="{{ __('Filter') }}"><i class="bi bi-funnel"></i></button>
            </div>
        </div>

        {{-- Summary tiles --}}
        <div class="container-fluid pb-3" id="summary-cards">
            <div class="row g-3">
                <div class="col-6 col-lg"><div class="rt-tile"><small>{{ __('Total Rates') }}</small><b id="cardAllCount">0</b></div></div>
                <div class="col-6 col-lg"><div class="rt-tile"><small>{{ __('Active') }}</small><b class="text-success" id="cardActiveCount">0</b></div></div>
                <div class="col-6 col-lg"><div class="rt-tile"><small>{{ __('Expiring in 30 days') }}</small><b style="color:#d97706" id="cardExpiringCount">0</b></div></div>
                <div class="col-6 col-lg"><div class="rt-tile"><small>{{ __('Lanes covered') }}</small><b id="cardLanes">0</b><em id="cardLaneModes"></em></div></div>
                <div class="col-6 col-lg"><div class="rt-tile"><small>{{ __('Average Margin') }}</small><b class="text-success" id="cardMargin">0%</b></div></div>
            </div>
        </div>

        {{-- Mode / carrier / currency --}}
        <div class="rt-chips px-1 pb-3" id="rtChips">
            {{ __('Mode') }}:
            <span class="rt-chip active" data-mode="">{{ __('All') }}</span>
            <span class="rt-chip" data-mode="sea">{{ __('Sea') }}</span>
            <span class="rt-chip" data-mode="air">{{ __('Air') }}</span>
            <span class="rt-chip" data-mode="road">{{ __('Road') }}</span>
            <span class="ms-2">{{ __('Carrier') }}:</span>
            <select id="rt-carrier" class="tom-select avoid-filter" data-live-search="true" aria-label="{{ __('Carrier') }}">
                <option value="">{{ __('All carriers') }}</option>
                @foreach(\App\Models\Master\CarrierLine::where('is_active', 1)->orderBy('name')->get(['id', 'name']) as $carrier)
                    <option value="{{ $carrier->id }}">{{ $carrier->name }}</option>
                @endforeach
            </select>
            <span class="ms-2">{{ __('Currency') }}:</span>
            <select id="rt-currency" class="tom-select avoid-filter" aria-label="{{ __('Currency') }}">
                <option value="">{{ __('All') }}</option>
                @foreach(\App\Models\Sales\RateSheet::query()->whereNotNull('currency')->distinct()->orderBy('currency')->pluck('currency') as $cur)
                    <option value="{{ $cur }}">{{ $cur }}</option>
                @endforeach
            </select>
        </div>

        <div class="shadow bdr-r-10 pb-3 flex-grow-1">
            <div id="filtered-data" class="px-3 pt-3"></div>
            <div class="table-responsive">
                <table class="table align-middle dataTable list-head" id="dataTable" data-title="Rate" data-model-size="xl">
                    <thead>
                    <tr>
                        <th>{{ __('Rate') }}</th>
                        <th class="rt-hl">{{ __('Lane') }}</th>
                        <th>{{ __('Carrier') }}</th>
                        <th>{{ __('Equipment / Basis') }}</th>
                        <th class="text-end rt-hl">{{ __('Buy') }}</th>
                        <th class="text-end rt-hl">{{ __('Sell') }}</th>
                        <th class="rt-hl">{{ __('Margin') }}</th>
                        <th class="rt-hl">{{ __('Validity') }}</th>
                        <th></th>
                    </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </main>

    @include('modules.rate-sheet.rate-sheet-view')
    @include('modules.common.linked-drawer', ['mainWidth' => 45, 'subWidth' => 40])
    <script>
        (function () {
            const KEY = 'rate_sheet_hide_summary';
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
</x-app-layout>
