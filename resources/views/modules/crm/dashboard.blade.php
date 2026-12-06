@section('page-title', __('CRM Dashboard'))
@section('hide-topbar', true)
@php
    use App\Models\Crm\CrmAction;
    $staleDays = \App\Services\Crm\CrmSettings::get('stale_days');
    $num = fn($v) => $v ? amountFormat($v) : '—';
    $pct = fn($v) => $v === null ? '—' : $v . '%';
@endphp
<x-app-layout>
    <style>
        .cd-page { padding: 1rem 1rem 3rem; }
        .cd-tile { border: 1px solid #e8ecf1; border-radius: 12px; padding: .8rem 1rem; background: #fff; height: 100%; color: inherit; text-decoration: none; display: block; }
        a.cd-tile:hover, a.cd-tile:focus { border-color: #93c5fd; outline: none; color: inherit; }
        .cd-tile .v { font-size: 1.5rem; font-weight: 700; color: #111827; line-height: 1.2; }
        .cd-tile .l { font-size: .78rem; color: #6b7280; }
        .cd-tile.warn .v { color: #b91c1c; }
        .cd-card { border: 1px solid #e8ecf1; border-radius: 12px; background: #fff; margin-bottom: 1rem; }
        .cd-card h6 { font-size: .78rem; font-weight: 600; text-transform: uppercase; letter-spacing: .05em; color: #6b7280; margin: 0; padding: .8rem 1rem; border-bottom: 1px solid #eef0f3; }
        .cd-card table { margin: 0; font-size: .82rem; }
        .cd-card td, .cd-card th { padding: .45rem .7rem; white-space: nowrap; }
        .cd-card th { color: #6b7280; font-weight: 600; background: #f9fafb; }
        .cd-cat { display: inline-block; border-radius: 999px; padding: 1px 9px; font-weight: 600; font-size: .75rem; }
        .cd-zero { color: #c4c9d2; }
        .cd-action td:first-child { padding-inline-start: 2rem; color: #4b5563; }
        .cd-toggle { border: 0; background: none; padding: 0; color: inherit; font: inherit; }
        .cd-toggle i { transition: transform .15s; display: inline-block; }
        .cd-toggle[aria-expanded="true"] i { transform: rotate(90deg); }
        [dir="rtl"] .cd-toggle[aria-expanded="false"] i { transform: scaleX(-1); }
        .cd-print-head { display: none; }
        .cd-print-img { display: none; }
        /* the charts are drawn at load even while the list view is shown (parked off-screen at a real width), so Print can include them */
        .cd-offscreen { position: fixed; left: 0; top: -10000px; width: 1200px; visibility: hidden; pointer-events: none; }
        @media print {
            @page { size: A4 landscape; margin: 10mm 10mm 14mm;
                @bottom-left { content: "{{ addslashes(optional(authUserCompany())->name) }} · {{ __('CRM Dashboard') }}"; font-size: 8px; color: #777; font-family: Arial, Helvetica, sans-serif; }
                @bottom-right { content: "{{ __('Page') }} " counter(page) " / " counter(pages); font-size: 8px; color: #777; font-family: Arial, Helvetica, sans-serif; } }
            body { -webkit-print-color-adjust: exact; print-color-adjust: exact; background: #fff !important; }
            .cd-page { padding: 0 !important; background: #fff !important; font-size: 11px; }
            a[href]::after { content: none !important; }          /* never print the link addresses under the tiles */
            .cd-screen-head { display: none !important; }
            .cd-print-head { display: flex; justify-content: space-between; align-items: flex-end; gap: 16px; border-bottom: 2px solid #111827; padding-bottom: 8px; margin-bottom: 10px; }
            .cd-print-head img { max-height: 46px; max-width: 160px; }
            .cd-print-head .co { font-size: 14px; font-weight: 700; color: #111827; }
            .cd-print-head .sub { font-size: 9.5px; color: #4b5563; line-height: 1.5; }
            .cd-print-head .ttl { font-size: 18px; font-weight: 700; text-align: right; color: #111827; line-height: 1.1; }
            /* the glance tiles: one tidy row of four, two rows */
            .cd-page > .row.g-2 { display: grid !important; grid-template-columns: repeat(4, 1fr); gap: 6px; margin: 0 0 10px !important; }
            .cd-page > .row.g-2 > [class*="col"] { width: auto; max-width: none; padding: 0; margin: 0; }
            .cd-tile { padding: .4rem .65rem; border-radius: 6px; break-inside: avoid; }
            .cd-tile .v { font-size: 1.15rem; } .cd-tile .l { font-size: 9.5px; }
            .cd-card { border-radius: 6px; margin-bottom: 8px; break-inside: avoid; box-shadow: none; }
            .cd-card h6 { padding: .45rem .7rem; font-size: 9.5px; color: #111827; background: #f3f4f6; border-radius: 6px 6px 0 0; }
            .cd-card table { font-size: 10px; }
            .cd-card td, .cd-card th { padding: .22rem .5rem; border-bottom: 1px solid #e5e7eb; }
            .cd-card th { background: #f9fafb; color: #374151; font-size: 9px; text-transform: uppercase; }
            .cd-card .cd-note, .cd-card .small.text-muted { font-size: 9px; }
            .cd-toggle i { display: none; }
            .table-responsive { overflow: visible !important; }
            #cdListView { display: block !important; }
            /* order on paper: heading, tiles, charts, then the tables (the charts come first in the page) */
            #cdGraphView.cd-offscreen { position: static; top: auto; left: auto; width: auto; pointer-events: auto; visibility: visible; display: block !important; margin-bottom: 8px; }
            #cdGraphView > .row { display: grid !important; grid-template-columns: repeat(2, 1fr); gap: 8px; margin: 0 !important; }
            #cdGraphView > .row > [class*="col"] { width: auto; max-width: none; padding: 0; margin: 0; }
            #cdGraphView .cd-card { margin-bottom: 0; height: auto !important; }
            #cdGraphView .cd-card .p-3 { padding: .5rem .7rem !important; }
            /* a chart prints as the picture made at a fixed size (see the script), so it never depends on the sheet's width */
            #cdGraphView canvas { display: none !important; }
            #cdGraphView .p-3 > div[style*="height"] { height: auto !important; }
            #cdGraphView .cd-print-img { display: block; width: 100%; height: auto; }
            #cdListView { break-before: page; }   /* the tables start on a new sheet after the charts */
        }
    </style>
    <main class="cd-page bg-light">
        {{-- the sheet heading on paper: company, title, whose numbers and as of which day --}}
        @php($pCompany = authUserCompany())
        <div class="cd-print-head">
            <div class="d-flex align-items-center gap-3">
                @if($pCompany?->logo)<img src="{{ companyLogo() }}" alt="">@endif
                <div><div class="co">{{ $pCompany->name ?? '' }}</div>
                    <div class="sub">{{ collect([$pCompany->address ?? null, $pCompany->city ?? null])->filter()->implode(', ') }}@if($pCompany?->phone) · {{ $pCompany->phone }}@endif</div></div>
            </div>
            <div>
                <div class="ttl">{{ __('CRM Dashboard') }}</div>
                <div class="sub text-end">{{ $asOf->translatedFormat('l, d M Y') }} · {{ $picked ? ($salespersons->firstWhere('id', $picked)->name ?? '') : ($own ? __('All mine') : __('All Salesmen')) }}</div>
                <div class="sub text-end">{{ __('Printed') }} {{ now()->format('d-m-Y H:i') }} · {{ auth()->user()->name ?? '' }}</div>
            </div>
        </div>
        <div class="d-flex align-items-center justify-content-between gap-2 flex-wrap mb-3 cd-screen-head">
            <div>
                <h4 class="fw-bold text-dark mb-0">@yield('page-title')</h4>
                <div class="small text-muted">{{ __('Where do I stand?') }} · {{ $asOf->translatedFormat('l, d M Y') }}
                    @unless($isToday)<span class="badge bg-warning text-dark ms-1">{{ __('Viewing another date') }}</span>@endunless
                    {{-- on paper the filters are hidden: say whose numbers these are --}}
                    <span class="d-none d-print-inline"> · {{ $picked ? ($salespersons->firstWhere('id', $picked)->name ?? '') : ($own ? __('All mine') : __('All Salesmen')) }}</span>
                </div>
            </div>
            <form method="GET" class="d-flex align-items-center gap-2 flex-wrap d-print-none" id="cdFilters">
                <div style="width:150px"><input type="text" name="date" class="form-control datepicker" value="{{ $asOf->format('d-m-Y') }}"
                                                aria-label="{{ __('Viewing date') }}" data-min-date="01-01-2020" data-max-date="31-12-2099"></div>
                <div style="width:190px"><select name="salesperson_id" class="tom-select" data-live-search="true" aria-label="{{ __('Salesperson') }}">
                    @if(!$own || count($salespersons) > 1)
                        <option value="">{{ $own ? __('All mine') : __('All Salesmen') }}</option>
                    @endif
                    @foreach($salespersons as $sp)
                        <option value="{{ $sp->id }}" @selected($picked === $sp->id)>{{ $sp->name }}</option>
                    @endforeach
                </select></div>
                <div class="btn-group" role="group" aria-label="{{ __('View') }}" id="cdViewSwitch">
                    <button type="button" class="btn btn-outline-primary rounded-start-pill px-3 active" data-view="list"><i class="bi bi-list-ul me-1"></i>{{ __('List view') }}</button>
                    <button type="button" class="btn btn-outline-primary rounded-end-pill px-3" data-view="graph"><i class="bi bi-bar-chart-line me-1"></i>{{ __('Graph view') }}</button>
                </div>
                @unless($isToday)<a href="{{ url('sales/crm-dashboard') . ($picked ? '?salesperson_id=' . $picked : '') }}" class="btn btn-outline-secondary rounded-pill px-3">{{ __('Today') }}</a>@endunless
                @php($exportQuery = http_build_query(array_filter(['date' => $isToday ? null : $asOf->format('d-m-Y'), 'salesperson_id' => $picked])))
                <a href="{{ url('sales/crm-dashboard/export') . ($exportQuery ? '?' . $exportQuery : '') }}"
                   class="btn btn-outline-success rounded-pill px-3"><i class="bi bi-file-excel me-1"></i>{{ __('Excel') }}</a>
                <button type="button" class="btn btn-outline-secondary rounded-pill px-3" onclick="window.print()"><i class="bi bi-printer me-1"></i>{{ __('Print') }}</button>
            </form>
        </div>

        {{-- AT A GLANCE --}}
        <div class="row g-2 mb-3">
            @foreach([
                ['lines', __('Customer lines'), '/sales/tracker', false],
                ['jobs_running', __('Jobs running'), '/operation/jobs', false],
                ['rfqs', __('RFQs received (this month)'), '/sales/enquiries', false],
                ['quotes', __('Quotes sent (this month)'), '/sales/quotations', false],
                ['confirmed', __('Confirmed (this month)'), '/sales/quotations', false],
                ['overdue', __('Overdue: planned, not updated'), '/sales/follow-ups', true],
                ['next7', __('Planned next 7 days'), '/sales/follow-ups', false],
                ['stale', __('No contact :n+ days', ['n' => $staleDays]), '/sales/tracker', true],
            ] as [$k, $label, $href, $warn])
                <div class="col-6 col-md-3 col-xl">
                    <a href="{{ url($href) }}" class="cd-tile {{ $warn && $glance[$k] ? 'warn' : '' }}">
                        <div class="v">{{ $glance[$k] }}</div>
                        <div class="l">{{ $label }}</div>
                    </a>
                </div>
            @endforeach
        </div>

        {{-- GRAPH VIEW: the same figures drawn as charts (the list view above keeps every table) --}}
        <div id="cdGraphView" class="cd-offscreen">
            <div class="row g-3">
                <div class="col-12 col-xxl-7">
                    <div class="cd-card h-100"><h6>{{ __('Sales funnel — this year') }}</h6>
                        <div class="p-3"><div style="height:230px"><canvas id="cdFunnel"></canvas></div>
                            <div class="small text-muted mt-2">{{ __('Prospects to confirmed') }}@if($charts['quote_rate'] !== null) · <b class="text-success">{{ $charts['quote_rate'] }}%</b> {{ __('of quotes confirmed') }}@endif</div></div></div>
                </div>
                <div class="col-12 col-xxl-5">
                    <div class="cd-card h-100"><h6>{{ __('Pipeline by status') }}</h6>
                        <div class="p-3"><div style="height:230px"><canvas id="cdStatus"></canvas></div></div></div>
                </div>
                <div class="col-12 col-xxl-7">
                    <div class="cd-card h-100"><h6>{{ __('Activity — last 6 months') }}</h6>
                        <div class="p-3">@if(count($charts['categories']))<div style="height:240px"><canvas id="cdMonths"></canvas></div>@else<div class="text-muted small py-5 text-center">{{ __('No activity recorded yet.') }}</div>@endif</div></div>
                </div>
                <div class="col-12 col-xxl-5">
                    <div class="cd-card h-100"><h6>{{ __('Why deals are lost') }}</h6>
                        <div class="p-3">@if(count($charts['lost']))<div style="height:240px"><canvas id="cdLost"></canvas></div>@else<div class="text-muted small py-5 text-center">{{ __('No lost deals with a reason yet.') }}</div>@endif</div></div>
                </div>
                <div class="col-12 col-xxl-6">
                    <div class="cd-card h-100"><h6>{{ __('Follow-ups to do') }} <span class="text-muted fw-normal text-lowercase">· {{ __('overdue first, then the next 7 days') }}</span></h6>
                        <div class="table-responsive"><table class="table align-middle">
                            <thead><tr><th>{{ __('Who') }}</th><th>{{ __('Action') }}</th><th>{{ __('Due') }}</th></tr></thead>
                            <tbody>
                            @forelse($charts['follow_ups'] as $f)
                                <tr><td><span class="fw-medium">{{ $f['name'] }}</span> <span class="text-muted">{{ $f['no'] }}</span></td><td>{{ $f['action'] }}</td>
                                    <td>{{ $f['due'] }} @if($f['late_days'] > 0)<span class="badge bg-danger-subtle text-danger">{{ $f['late_days'] }} {{ __('days overdue') }}</span>@endif</td></tr>
                            @empty
                                <tr><td colspan="3" class="text-muted text-center py-4">{{ __('Nothing planned.') }}</td></tr>
                            @endforelse
                            </tbody></table></div></div>
                </div>
                <div class="col-12 col-xxl-6">
                    <div class="cd-card h-100"><h6>{{ __('Needs attention') }} <span class="text-muted fw-normal text-lowercase">· {{ __('No contact :n+ days', ['n' => $staleDays]) }}</span></h6>
                        <div class="table-responsive"><table class="table align-middle">
                            <thead><tr><th>{{ __('Customer / prospect') }}</th><th>{{ __('Status') }}</th><th class="text-end">{{ __('Days') }}</th></tr></thead>
                            <tbody>
                            @forelse($charts['stale'] as $s)
                                <tr><td><span class="fw-medium">{{ $s['name'] }}</span> <span class="text-muted">{{ $s['no'] }}</span></td><td>{{ $s['status'] }}</td>
                                    <td class="text-end fw-semibold {{ $s['days'] === null ? 'text-muted' : 'text-danger' }}">{{ $s['days'] ?? __('Never') }}</td></tr>
                            @empty
                                <tr><td colspan="3" class="text-muted text-center py-4">{{ __('Everyone has been contacted recently.') }}</td></tr>
                            @endforelse
                            @if($charts['stale_total'] > count($charts['stale']))
                                <tr><td colspan="3" class="text-muted"><a href="{{ url('/sales/tracker') }}">{{ __('Show all') }} {{ $charts['stale_total'] }} ›</a></td></tr>
                            @endif
                            </tbody></table></div></div>
                </div>
            </div>
        </div>

        <div id="cdListView">
        {{-- ACTIVITY SNAPSHOT + ACTION DETAIL --}}
        <div class="cd-card">
            <h6>{{ __('Activity snapshot — how many of each action') }}</h6>
            <div class="table-responsive">
                <table class="table align-middle">
                    <thead><tr>
                        <th>{{ __('Category') }}</th>
                        @foreach($periods as [$label, $from, $to])
                            <th class="text-end" title="{{ $from->format('d-m-Y') }} – {{ $to->format('d-m-Y') }}">{{ $label }}</th>
                        @endforeach
                    </tr></thead>
                    <tbody>
                    @foreach(CrmAction::CATEGORIES as $cat => $c)
                        <tr>
                            <td>
                                <button type="button" class="cd-toggle" aria-expanded="false" data-bs-toggle="collapse" data-bs-target=".cd-a-{{ $cat }}">
                                    <i class="bi bi-chevron-right small me-1"></i><span class="cd-cat" style="{{ CrmAction::badgeStyle($cat) }}">{{ __($c['label']) }}</span>
                                </button>
                            </td>
                            @foreach($periods as $key => $p)
                                @php($n = $snapshot['categories'][$cat][$key] ?? 0)
                                <td class="text-end fw-semibold {{ $n ? '' : 'cd-zero' }}">{{ $n }}</td>
                            @endforeach
                        </tr>
                        @foreach($snapshot['actions'][$cat] ?? [] as $name => $counts)
                            <tr class="collapse cd-action cd-a-{{ $cat }}">
                                <td>{{ $name }}</td>
                                @foreach($periods as $key => $p)
                                    <td class="text-end {{ ($counts[$key] ?? 0) ? '' : 'cd-zero' }}">{{ $counts[$key] ?? 0 }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    @endforeach
                    <tr class="fw-bold border-top">
                        <td>{{ __('All entries') }}</td>
                        @foreach($periods as $key => $p)
                            <td class="text-end">{{ $snapshot['total'][$key] }}</td>
                        @endforeach
                    </tr>
                    </tbody>
                </table>
            </div>
            <div class="small text-muted px-3 pb-2">{{ __('Click a category to see each action. Planned actions count on their due date.') }}</div>
        </div>

        <div class="row g-3">
            {{-- PIPELINE BY STATUS / RANK / SERVICE --}}
            @foreach([[__('Pipeline by status'), $byStatus, __('Status')], [__('By rank'), $byRank, __('Rank')], [__('By pricing executive (handled by)'), $byHandler, __('Handled By')], [__('By service type'), $byService, __('Service Type')]] as [$title, $rows, $first])
                <div class="col-12 col-xxl-6">
                    <div class="cd-card">
                        <h6>{{ $title }}</h6>
                        <div class="table-responsive">
                            <table class="table align-middle">
                                <thead><tr>
                                    <th>{{ $first }}</th><th class="text-end">{{ __('Lines') }}</th><th class="text-end">{{ __('RFQs') }}</th><th class="text-end">{{ __('Jobs') }}</th>
                                    <th class="text-end">{{ __('Approx Cost') }}</th><th class="text-end">{{ __('Approx Selling') }}</th><th class="text-end">{{ __('Margin') }}</th><th class="text-end">{{ __('Margin %') }}</th>
                                </tr></thead>
                                <tbody>
                                @forelse($rows as $r)
                                    <tr>
                                        <td>{{ $r['label'] }}</td><td class="text-end">{{ $r['lines'] }}</td><td class="text-end">{{ $r['rfqs'] }}</td><td class="text-end">{{ $r['jobs'] }}</td>
                                        <td class="text-end">{{ $num($r['cost']) }}</td><td class="text-end">{{ $num($r['selling']) }}</td>
                                        <td class="text-end {{ ($r['margin'] ?? 0) < 0 ? 'text-danger' : '' }}">{{ $num($r['margin']) }}</td><td class="text-end">{{ $pct($r['margin_pct']) }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="8" class="text-center text-muted py-3">{{ __('No customer lines yet.') }}</td></tr>
                                @endforelse
                                </tbody>
                                @if(count($rows))
                                    <tfoot><tr class="fw-bold">
                                        <td>{{ __('Total') }}</td><td class="text-end">{{ collect($rows)->sum('lines') }}</td><td class="text-end">{{ collect($rows)->sum('rfqs') }}</td><td class="text-end">{{ collect($rows)->sum('jobs') }}</td>
                                        <td class="text-end">{{ $num(collect($rows)->sum('cost')) }}</td><td class="text-end">{{ $num(collect($rows)->sum('selling')) }}</td>
                                        <td class="text-end">{{ $num(collect($rows)->sum('margin')) }}</td>
                                        <td class="text-end">{{ $pct(\App\Services\Crm\CrmDashboard::marginPct($rows)) }}</td>
                                    </tr></tfoot>
                                @endif
                            </table>
                        </div>
                    </div>
                </div>
            @endforeach

            {{-- CONVERSION --}}
            <div class="col-12 col-xxl-6">
                <div class="cd-card">
                    <h6>{{ __('Conversion — RFQ to Quote to Confirmed') }}</h6>
                    <div class="table-responsive">
                        <table class="table align-middle">
                            <thead><tr>
                                <th>{{ __('Period') }}</th><th class="text-end">{{ __('RFQs received') }}</th><th class="text-end">{{ __('Quotes sent') }}</th>
                                <th class="text-end">{{ __('Confirmed') }}</th><th class="text-end">{{ __('RFQ > Confirmed') }}</th><th class="text-end">{{ __('Quote > Confirmed') }}</th>
                            </tr></thead>
                            <tbody>
                            @foreach($conversion as $c)
                                <tr>
                                    <td>{{ $c['label'] }}</td><td class="text-end">{{ $c['rfqs'] }}</td><td class="text-end">{{ $c['quotes'] }}</td><td class="text-end">{{ $c['confirmed'] }}</td>
                                    <td class="text-end">{{ $pct($c['rfq_rate']) }}</td><td class="text-end">{{ $pct($c['quote_rate']) }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="small text-muted px-3 pb-2">{{ __('From the enquiries and quotations themselves; confirmed counts on the day the quotation was accepted.') }}</div>
                </div>
            </div>
        </div>
        </div>

    </main>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <script>
        (function () {
            const data = @json($charts);
            const palette = ['#6366f1', '#f59e0b', '#3b82f6', '#0ea5e9', '#10b981', '#14b8a6', '#cbd5e1', '#f43f5e', '#8b5cf6'];
            let drawn = false;

            function draw() {
                if (drawn || typeof Chart === 'undefined') return;
                drawn = true;
                Chart.defaults.animation = false;   // drawn at once, so a print or PDF never catches a half-grown chart
                const funnelColors = ['#6366f1', '#3b82f6', '#0ea5e9', '#10b981'];
                const donut = (labels, values, colors) => ({
                    type: 'doughnut',
                    data: {labels: labels, datasets: [{data: values, backgroundColor: colors, borderWidth: 2}]},
                    options: {maintainAspectRatio: false, cutout: '62%', plugins: {legend: {position: 'right', labels: {boxWidth: 10, usePointStyle: true}}}}
                });
                const configs = {
                    cdFunnel: () => ({
                        type: 'bar',
                        data: {labels: data.funnel.map(f => f.label), datasets: [{data: data.funnel.map(f => f.value), backgroundColor: funnelColors, borderRadius: 6}]},
                        options: {indexAxis: 'y', maintainAspectRatio: false, plugins: {legend: {display: false}}, scales: {x: {beginAtZero: true, ticks: {precision: 0}, grid: {color: '#eef0f3'}}, y: {grid: {display: false}}}}
                    }),
                    cdStatus: () => donut(data.status.map(s => s.label), data.status.map(s => s.value), palette),
                    cdMonths: () => ({
                        type: 'bar',
                        data: {labels: data.months, datasets: data.categories.map(c => ({label: c.label, data: c.values, backgroundColor: c.color, borderColor: c.border, borderWidth: 1}))},
                        options: {maintainAspectRatio: false, plugins: {legend: {position: 'bottom', labels: {boxWidth: 10, usePointStyle: true}}},
                            scales: {x: {stacked: true, grid: {display: false}}, y: {stacked: true, beginAtZero: true, ticks: {precision: 0}, grid: {color: '#eef0f3'}}}}
                    }),
                    cdLost: () => donut(data.lost.map(s => s.label), data.lost.map(s => s.value), ['#f43f5e', '#f59e0b', '#8b5cf6', '#3b82f6', '#14b8a6', '#cbd5e1', '#0ea5e9']),
                };
                Object.keys(configs).forEach(function (id) {
                    const canvas = document.getElementById(id);
                    if (!canvas) return;
                    new Chart(canvas, configs[id]());
                    // the same chart as a picture at a fixed size for the printed sheet
                    try {
                        const off = document.createElement('canvas');
                        const holder = document.createElement('div');
                        holder.style.cssText = 'position:fixed;left:0;top:-10000px;width:520px;height:190px;';
                        off.width = 520; off.height = 190; holder.appendChild(off); document.body.appendChild(holder);
                        const cfg = configs[id]();
                        cfg.options = Object.assign({}, cfg.options, {responsive: false, animation: false, devicePixelRatio: 2});
                        const copy = new Chart(off, cfg);
                        const img = document.createElement('img');
                        img.className = 'cd-print-img'; img.alt = '';
                        img.src = copy.toBase64Image();
                        canvas.parentElement.appendChild(img);
                        copy.destroy(); holder.remove();
                    } catch (e) { /* the chart still shows on screen; only the print picture is missing */ }
                });
            }

            // List view (the tables) or Graph view (the charts); the choice is remembered in this browser
            function show(view) {
                const graph = view === 'graph';
                document.getElementById('cdListView').classList.toggle('d-none', graph);
                document.getElementById('cdGraphView').classList.toggle('cd-offscreen', !graph);
                document.querySelectorAll('#cdViewSwitch [data-view]').forEach(b => b.classList.toggle('active', b.dataset.view === view));
                try { localStorage.setItem('crmDashboardView', view); } catch (e) {}
                draw();
            }
            document.querySelectorAll('#cdViewSwitch [data-view]').forEach(b => b.addEventListener('click', () => show(b.dataset.view)));
            let saved = 'list';
            try { saved = localStorage.getItem('crmDashboardView') || 'list'; } catch (e) {}
            window.addEventListener('load', () => show(saved === 'graph' ? 'graph' : 'list'));
        })();
    </script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            if (typeof datepicker === 'function') datepicker();
            if (typeof initTomSelectForm === 'function') initTomSelectForm($('#cdFilters'));
            // a new date or salesperson reloads the page
            $('#cdFilters').on('change', 'select, input[name=date]', function () { this.form.submit(); });
            // the arrow turns when a category opens
            document.querySelectorAll('.cd-toggle').forEach(function (b) {
                const rows = document.querySelectorAll(b.dataset.bsTarget);
                rows.forEach(r => {
                    r.addEventListener('shown.bs.collapse', () => b.setAttribute('aria-expanded', 'true'));
                    r.addEventListener('hidden.bs.collapse', () => b.setAttribute('aria-expanded', 'false'));
                });
            });
        });
    </script>
</x-app-layout>
