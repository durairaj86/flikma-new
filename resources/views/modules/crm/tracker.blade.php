@section('page-title', __('Customer Tracker'))
@section('js','crm_tracker')
@section('hide-topbar', true)
@php($statusCategory = ['Prospect' => 'outreach', 'Following Up' => 'outreach', 'RFQ Received' => 'quote', 'Quoted' => 'quote', 'Negotiating' => 'quote',
    'Confirmed' => 'won', 'Active' => 'won', 'On Hold' => 'lost', 'Lost' => 'lost', 'Inactive' => 'waiting'])
<x-app-layout>
    <style>
        #dataTable thead th:first-child { border-top-left-radius: 10px; }
        #dataTable thead th:last-child { border-top-right-radius: 10px; }
        #dataTable td { font-size: .82rem; vertical-align: top; }
        .trk-kpi { border: 1px solid #e5e7eb; border-radius: 10px; padding: 6px 14px; font-size: .8rem; color: #6b7280; }
        .trk-kpi b { color: #111827; font-size: .95rem; }
        .trk-rank { display: inline-block; min-width: 1.6rem; text-align: center; border-radius: 6px; font-weight: 700; padding: 1px 6px; background: #eef2ff; color: #3730a3; }
        .trk-rank.r-A { background: #dcfce7; color: #166534; } .trk-rank.r-B { background: #dbeafe; color: #1e40af; }
        .trk-rank.r-C { background: #fef3c7; color: #92400e; } .trk-rank.r-D { background: #f3f4f6; color: #4b5563; }
        .trk-late { color: #b91c1c; font-weight: 600; }
        .trk-card { position: relative; display: flex; flex-wrap: wrap; align-items: center; gap: 10px 14px; border-radius: 14px; padding: 16px 18px; height: 100%; overflow: hidden; border: 1px solid transparent; }
        .trk-card .trk-ico { width: 46px; height: 46px; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 22px; flex: none; background: #fff; }
        .trk-card .trk-body { min-width: 0; flex: 1; }
        .trk-card .trk-lbl { font-size: 12px; font-weight: 600; text-transform: uppercase; letter-spacing: .04em; opacity: .85; }
        .trk-card .trk-val { font-size: 30px; font-weight: 700; line-height: 1.1; }
        .trk-card .trk-val-sm { font-size: 22px; }
        .trk-card .trk-note { font-size: 12px; opacity: .8; }
        .trk-blue { background: #eff6ff; border-color: #bfdbfe; color: #1e40af; } .trk-blue .trk-ico { color: #2563eb; }
        .trk-red { background: #fef2f2; border-color: #fecaca; color: #991b1b; } .trk-red .trk-ico { color: #dc2626; }
        .trk-amber { background: #fffbeb; border-color: #fde68a; color: #92400e; } .trk-amber .trk-ico { color: #d97706; }
        .trk-rose { background: #fdf2f8; border-color: #fbcfe8; color: #9d174d; } .trk-rose .trk-ico { color: #db2777; }
        .trk-green { background: #f0fdf4; border-color: #bbf7d0; color: #166534; } .trk-green .trk-ico { color: #16a34a; }
        .trk-spark { display: flex; align-items: flex-end; justify-content: space-between; gap: 6px; height: 44px; width: 100%; padding-top: 4px; border-top: 1px dashed #bfdbfe; }
        .trk-spark span { flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: flex-end; gap: 2px; font-size: 10px; }
        .trk-spark i { display: block; width: 100%; max-width: 22px; border-radius: 3px 3px 0 0; background: #3b82f6; min-height: 3px; }
        .trk-ring { position: absolute; top: 12px; right: 12px; width: 46px; height: 46px; border-radius: 50%; display: flex; align-items: center; justify-content: center; background: conic-gradient(#dc2626 var(--p, 0%), #fee2e2 0); }
        .trk-ring span { width: 34px; height: 34px; border-radius: 50%; background: #fef2f2; display: flex; align-items: center; justify-content: center; font-size: 11px; font-weight: 700; }
        #trkTiles > div { min-width: 0; }
        .trk-card { min-width: 0; padding: 10px 12px; gap: 8px 10px; border-radius: 12px; flex-wrap: nowrap; }
        .trk-card .trk-ico { width: 34px; height: 34px; border-radius: 9px; font-size: 17px; }
        .trk-card .trk-lbl { font-size: 10.5px; line-height: 1.2; padding-right: 30px; }
        .trk-card .trk-val { font-size: 22px; }
        .trk-card .trk-val-sm { font-size: 18px; }
        .trk-card .trk-note { font-size: 11px; line-height: 1.2; }
        .trk-card .trk-ring { top: 8px; right: 8px; width: 34px; height: 34px; }
        .trk-card .trk-ring span { width: 25px; height: 25px; font-size: 9px; }
        .trk-card .trk-spark { position: absolute; right: 10px; bottom: 8px; width: auto; height: 30px; border: 0; padding: 0; gap: 3px; }
        .trk-card .trk-spark span { flex: none; font-size: 9px; }
        .trk-card .trk-spark i { width: 8px; }
        #trkStatusTabs .nav-link { border-radius: 99px; padding: .4rem .9rem; background: #f1f3f5; color: #495057; font-size: .85rem; display: flex; align-items: center; gap: .4rem; }
        #trkStatusTabs .nav-link.active { background: rgb(13, 110, 253); color: #fff; }
        #trkStatusTabs .nav-link .n { opacity: .75; }
        #dataTable thead th { background-color: #f8f9fa !important; color: #6c757d; font-weight: 600; text-transform: uppercase; border-bottom: 1px solid #e9ecef; padding: .65rem .5rem; font-size: 12.5px; letter-spacing: .02em; white-space: normal; }
        #dataTable tbody td { padding: .8rem .5rem; border-bottom: 1px solid #f1f3f5; white-space: normal; word-break: break-word; }
        #dataTable thead th.trk-hl-h { background: #eef2ff !important; color: #3b4bb8; }
        #dataTable tbody td.trk-hl { background: #fafbff; }
        .trk-av { width: 38px; height: 38px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: 600; font-size: 12.5px; flex: none; }
        .trk-sub { font-size: 12px; color: #6c757d; }
        .trk-chip { font-size: 11px; border-radius: 99px; padding: 2px 8px; display: inline-block; }
        .trk-wrap { overflow-x: auto; }
        /* the five cards share one row when there is room and wrap evenly when not (no lone card on its own row) */
        #trkTiles { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; margin: 0 0 1rem; }
        #trkTiles > div { width: auto; max-width: none; padding: 0; }
        #trkTiles > div:last-child { grid-column: 1 / -1; }
        @media (min-width: 1100px) { #trkTiles { grid-template-columns: repeat(5, minmax(0, 1fr)); } #trkTiles > div:last-child { grid-column: auto; } }
        /* a narrow screen scrolls the table sideways instead of squeezing the names one letter per line */
        #dataTable { min-width: 1080px; }
        #dataTable tbody td { word-break: normal; overflow-wrap: anywhere; }
        #dataTable th:first-child, #dataTable td:first-child { min-width: 220px; }
        #dataTable th:nth-child(2), #dataTable td:nth-child(2) { min-width: 92px; }
        #dataTable th:nth-child(3), #dataTable td:nth-child(3) { min-width: 96px; }
        #dataTable th:nth-child(8), #dataTable td:nth-child(8), #dataTable th:nth-child(9), #dataTable td:nth-child(9) { min-width: 130px; }

    </style>
    <main class="gmail-content bg-white px-3">
        <div class="d-flex align-items-center justify-content-between gap-2 flex-wrap pt-2 pb-2">
            <h4 class="fw-bold text-dark mb-0">@yield('page-title')</h4>
            <div class="d-flex align-items-center gap-2 ms-auto">
                <a href="/sales/pipeline" class="btn btn-outline-secondary rounded-pill px-3"><i class="bi bi-kanban me-1"></i>{{ __('Pipeline') }}</a>
                <button type="button" class="btn btn-outline-success rounded-pill px-3" id="trkExport"><i class="bi bi-file-excel me-1"></i>{{ __('Excel') }}</button>
            </div>
        </div>
        <div id="trkTiles">
            <div class="col-6 col-xl"><div class="trk-card trk-blue">
                <div class="trk-ico"><i class="bi bi-people"></i></div>
                <div class="trk-body"><div class="trk-lbl">{{ __('Lines') }}</div><div class="trk-val" id="kpiLines">0</div><div class="trk-note" id="kpiRankA">&nbsp;</div></div>
                <div class="trk-spark" id="kpiRanks" aria-label="{{ __('Lines by rank') }}"></div>
            </div></div>
            <div class="col-6 col-xl"><div class="trk-card trk-red">
                <div class="trk-ico"><i class="bi bi-exclamation-triangle"></i></div>
                <div class="trk-body"><div class="trk-lbl">{{ __('Needs attention') }}</div><div class="trk-val" id="kpiAttention">0</div><div class="trk-note">{{ __('no contact or overdue') }}</div></div>
                <div class="trk-ring" id="kpiRing"><span id="kpiRingText"></span></div>
            </div></div>
            <div class="col-6 col-xl"><div class="trk-card trk-amber">
                <div class="trk-ico"><i class="bi bi-hourglass-split"></i></div>
                <div class="trk-body"><div class="trk-lbl">{{ __('No contact :n+ days', ['n' => \App\Services\Crm\CrmSettings::get('stale_days')]) }}</div><div class="trk-val" id="kpiStale">0</div><div class="trk-note" id="kpiNever">&nbsp;</div></div>
            </div></div>
            <div class="col-6 col-xl"><div class="trk-card trk-rose">
                <div class="trk-ico"><i class="bi bi-alarm"></i></div>
                <div class="trk-body"><div class="trk-lbl">{{ __('Planned, overdue') }}</div><div class="trk-val" id="kpiOverdue">0</div><div class="trk-note" id="kpiAvg">&nbsp;</div></div>
            </div></div>
            <div class="col-12 col-xl"><div class="trk-card trk-green">
                <div class="trk-ico"><i class="bi bi-cash-coin"></i></div>
                <div class="trk-body"><div class="trk-lbl">{{ __('Approx Selling') }}</div><div class="trk-val trk-val-sm" id="kpiSelling">0</div><div class="trk-note" id="kpiMargin">&nbsp;</div></div>
            </div></div>
        </div>
        <ul class="nav gap-2 pb-3 flex-wrap" id="trkStatusTabs" role="tablist" aria-label="{{ __('Status') }}"></ul>
        <div class="d-flex align-items-center gap-2 flex-wrap pb-3" id="trkFilters">
            <div style="width:190px"><select id="trkShow" class="tom-select" aria-label="{{ __('Show') }}">
                <option value="open">{{ __('Open lines') }}</option>
                <option value="attention">{{ __('Needs attention') }}</option>
                <option value="all">{{ __('All, incl. lost / inactive') }}</option>
            </select></div>
            <div style="width:180px"><select id="trkSalesperson" class="tom-select" data-live-search="true" aria-label="{{ __('Salesperson') }}">
                @if(!$own || count($salespersons) > 1)
                    <option value="">{{ $own ? __('All mine') : __('All Salesmen') }}</option>
                @endif
                @foreach($salespersons as $sp)
                    <option value="{{ $sp->id }}">{{ $sp->name }}</option>
                @endforeach
            </select></div>
            <div style="width:130px"><select id="trkRank" class="tom-select" aria-label="{{ __('Rank') }}">
                <option value="">{{ __('All ranks') }}</option>
                @foreach(array_keys(\App\Services\Crm\CrmSettings::RANKS) as $r)
                    <option value="{{ $r }}">{{ __('Rank') }} {{ $r }}</option>
                @endforeach
            </select></div>
            <input type="hidden" id="trkStatus" value="">
            <div class="search-box position-relative ms-auto">
                <i class="bi bi-search position-absolute top-50 start-0 translate-middle-y ms-3 text-muted"></i>
                <input type="text" id="customSearch" class="form-control rounded-pill ps-5" style="width:220px"
                       placeholder="{{ __('Search name, contact, route...') }}" aria-label="{{ __('Search name, contact, route...') }}">
            </div>
        </div>
        <script>
            window.TRACKER_STATUS_STYLE = @json(collect($statusCategory)->map(fn($c) => \App\Models\Crm\CrmAction::badgeStyle($c)));
            window.TRACKER_STATUSES = @json(collect(\App\Services\Crm\CustomerTracker::STATUSES)->map(fn($st) => ['key' => $st, 'label' => __($st)])->values());
        </script>
        <div class="border bdr-r-10 pb-3 flex-grow-1 trk-wrap">
            <table class="table align-middle custom-table mb-0" id="dataTable" data-title="{{ __('Customer Tracker') }}">
                <thead>
                <tr>
                    <th class="ps-3">{{ __('Customer / Company') }}</th>
                    <th>{{ __('Rank') }}</th>
                    <th>{{ __('Status') }}</th>
                    <th>{{ __('Sector / Route') }}</th>
                    <th>{{ __('Handled By') }}</th>
                    <th class="text-end trk-hl-h">{{ __('Selling / Margin') }}</th>
                    <th class="trk-hl-h" title="{{ __('Touches x :t + RFQs x :r + Jobs x :j', ['t' => \App\Services\Crm\CrmSettings::get('points_touch'), 'r' => \App\Services\Crm\CrmSettings::get('points_rfq'), 'j' => \App\Services\Crm\CrmSettings::get('points_job')]) }}">{{ __('Score') }}</th>
                    <th class="trk-hl-h">{{ __('Last Entry') }}</th>
                    <th class="trk-hl-h">{{ __('Next Planned') }}</th>
                    <th class="pe-3"></th>
                </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </main>
</x-app-layout>
