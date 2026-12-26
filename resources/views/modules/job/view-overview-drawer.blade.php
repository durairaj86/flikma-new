<style>
    /* Job drawer: quiet document-like sections (small uppercase labels on a hairline, label / value rows); the violet job card is kept as it was */
    .tab-pane[id^="job"] { --jv-ink: #1f2933; --jv-muted: #6b7280; --jv-line: #e5e7eb; color: var(--jv-ink); }
    .tab-pane[id^="job"] .section { margin-bottom: 1.5rem; }
    .tab-pane[id^="job"] .section h6 { font-size: 11px; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; color: var(--jv-muted); margin: 0 0 .25rem; padding-bottom: .4rem; border-bottom: 1px solid var(--jv-line); }
    .tab-pane[id^="job"] .section h6 .sec-ico { display: none; }
    .tab-pane[id^="job"] .info-grid { display: grid; grid-template-columns: repeat(2, 1fr); column-gap: 2rem; font-size: 13.5px; }
    .tab-pane[id^="job"] .info-grid div { display: flex; justify-content: space-between; gap: 1rem; padding: .42rem 0; border-bottom: 1px solid #f1f2f4; }
    .tab-pane[id^="job"] .info-grid strong { color: var(--jv-muted); font-weight: 500; white-space: nowrap; }
    .tab-pane[id^="job"] .info-grid span { color: var(--jv-ink); font-weight: 500; text-align: end; overflow-wrap: anywhere; }
    .tab-pane[id^="job"] .info-grid span.is-empty { color: #c3c7d0; font-weight: 400; }
    .tab-pane[id^="job"] .info-grid span a { color: #1d4ed8; text-decoration: none; }
    .tab-pane[id^="job"] .info-grid .col-span-2 { grid-column: span 2; }
    .tab-pane[id^="job"] .info-grid .col-span-2 span { text-align: start; white-space: pre-line; }

    /* figures strip (General and Financials) */
    .tab-pane[id^="job"] .jv-strip { display: grid; grid-template-columns: repeat(4, 1fr); border: 1px solid var(--jv-line); border-radius: 6px; margin-bottom: 1.5rem; }
    .tab-pane[id^="job"] .jv-strip > div { padding: .65rem .85rem; border-inline-start: 1px solid var(--jv-line); }
    .tab-pane[id^="job"] .jv-strip > div:nth-child(4n+1) { border-inline-start: 0; }
    .tab-pane[id^="job"] .jv-strip > div:nth-child(n+5) { border-top: 1px solid var(--jv-line); }
    .tab-pane[id^="job"] .jv-strip small { display: block; font-size: 11px; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; color: var(--jv-muted); }
    .tab-pane[id^="job"] .jv-strip b { font-size: 1.02rem; font-weight: 600; font-variant-numeric: tabular-nums; }
    .tab-pane[id^="job"] .jv-neg { color: #b42318; }
    .tab-pane[id^="job"] .jv-due { color: #b54708; }

    /* tables: light headers, hairlines */
    .tab-pane[id^="job"] table.table { font-size: 13px; }
    .tab-pane[id^="job"] table.table th { background: none; color: var(--jv-muted); font-weight: 600; font-size: 10.5px; letter-spacing: .04em; text-transform: uppercase; border: 0; border-bottom: 1px solid #d1d5db; white-space: nowrap; }
    .tab-pane[id^="job"] table.table td { border-color: var(--jv-line); font-variant-numeric: tabular-nums; }
    .tab-pane[id^="job"] table.table-bordered, .tab-pane[id^="job"] table.table-bordered td, .tab-pane[id^="job"] table.table-bordered th { border-left: 0; border-right: 0; }
    .tab-pane#jobContainerTab table.table th, .tab-pane#jobContainerTab table.table td,
    .tab-pane#jobPackageTab table.table th, .tab-pane#jobPackageTab table.table td { white-space: nowrap; padding: .45rem .6rem; }
    /* columns size to their content: number, date and amounts stay on one line, only the party name wraps */
    .tab-pane[id^="job"] .fin-tbl table { table-layout: auto; }
    .tab-pane[id^="job"] .fin-tbl td:not(:nth-child(3)) { white-space: nowrap; }
    .tab-pane[id^="job"] .fin-tbl th:nth-child(3) { width: 100%; }
    /* group heading (Customer Invoices, Collections ...): stands out from the table, its count in a small label */
    .tab-pane[id^="job"] .fin-group { font-size: 13px; font-weight: 600; color: var(--jv-ink); display: flex; align-items: center; gap: .5rem; margin: 1.25rem 0 .4rem; padding-inline-start: .6rem; border-inline-start: 3px solid #4f46e5; line-height: 1.3; }
    .tab-pane[id^="job"] .fin-group .cnt { display: inline-flex; align-items: center; justify-content: center; min-width: 1.4rem; height: 1.25rem; padding: 0 .4rem; border-radius: 999px; background: #eef2ff; color: #4338ca; font-size: 11px; font-weight: 600; }
    .tab-pane[id^="job"] .fin-group .cnt.zero { background: #f3f4f6; color: #9ca3af; }
    .tab-pane[id^="job"] .jv-tag { display: inline-block; font-size: 11.5px; padding: .05rem .45rem; border-radius: 4px; background: #f3f4f6; color: #374151; }
    .tab-pane[id^="job"] .jv-tag.ok { background: #ecfdf3; color: #067647; }
    .tab-pane[id^="job"] .jv-tag.no { background: #fef3f2; color: #b42318; }
    .tab-pane[id^="job"] .jv-box { border: 1px solid var(--jv-line); border-radius: 6px; padding: .85rem 1rem; margin-bottom: 1.5rem; }
    .tab-pane[id^="job"] .list-group-item { font-size: 13.5px; padding: .6rem 0; border-color: var(--jv-line); }

    /* activity + history */
    .tab-pane[id^="job"] .jv-act { display: grid; grid-template-columns: repeat(3, 1fr); gap: .6rem; margin-top: .6rem; }
    .tab-pane[id^="job"] .jv-act > div { border: 1px solid var(--jv-line); border-radius: 6px; padding: .5rem .7rem; }
    .tab-pane[id^="job"] .jv-act label { display: block; font-size: 12px; color: var(--jv-muted); }
    .tab-pane[id^="job"] .jv-act b { display: block; font-weight: 600; }
    .tab-pane[id^="job"] .jv-act small { color: var(--jv-muted); }
    .tab-pane[id^="job"] .jv-log { list-style: none; margin: .4rem 0 0; padding: 0; }
    .tab-pane[id^="job"] .jv-log > li { padding: .55rem 0; border-bottom: 1px solid var(--jv-line); font-size: 13px; }
    .tab-pane[id^="job"] .jv-log > li:last-child { border-bottom: 0; }
    .tab-pane[id^="job"] .jv-log .meta { font-size: 12px; color: var(--jv-muted); }
    .tab-pane[id^="job"] .jv-log .what { font-weight: 500; }
    .tab-pane[id^="job"] .jv-log table { margin-top: .3rem; font-size: 12px; }
    .tab-pane[id^="job"] .jv-log td { padding: .1rem .75rem .1rem 0; vertical-align: top; }
    .tab-pane[id^="job"] .jv-log td:first-child { color: var(--jv-muted); white-space: nowrap; }
    .tab-pane[id^="job"] .jv-was { color: #9ca3af; text-decoration: line-through; }

    @media (max-width: 700px) {
        .tab-pane[id^="job"] .info-grid { grid-template-columns: 1fr; }
        .tab-pane[id^="job"] .info-grid .col-span-2 { grid-column: span 1; }
        .tab-pane[id^="job"] .jv-strip { grid-template-columns: repeat(2, 1fr); }
        .tab-pane[id^="job"] .jv-strip > div:nth-child(odd) { border-inline-start: 0; }
        .tab-pane[id^="job"] .jv-strip > div:nth-child(n+3) { border-top: 1px solid var(--jv-line); }
        .tab-pane[id^="job"] .jv-act { grid-template-columns: 1fr; }
    }
    #linkedDrawerBody .tab-pane[id^="job"] .info-grid { grid-template-columns: 1fr; }
    #linkedDrawerBody .tab-pane[id^="job"] .info-grid .col-span-2 { grid-column: span 1; }
    #linkedDrawerBody .tab-pane[id^="job"] .jv-act { grid-template-columns: 1fr; }

    /* the violet job card (unchanged) */
    .tab-pane[id^="job"] .job-hero {
        position: relative; overflow: hidden; margin-bottom: 1.25rem; padding: 18px 20px 16px;
        border-radius: 14px; color: #fff;
        background: linear-gradient(135deg, #2d3a4f 0%, #4f46e5 70%, #8b5cf6 100%);
        box-shadow: 0 8px 22px rgba(79, 70, 229, .28);
    }
    .tab-pane[id^="job"] .job-hero::after {
        content: ''; position: absolute; right: -60px; top: -60px; width: 220px; height: 220px;
        border-radius: 50%; background: rgba(255, 255, 255, .08);
    }
    .tab-pane[id^="job"] .job-hero .jh-top { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; position: relative; z-index: 1; }
    .tab-pane[id^="job"] .job-hero .jh-no { font-size: 1.35rem; font-weight: 800; letter-spacing: .01em; }
    .tab-pane[id^="job"] .job-hero .jh-cust { opacity: .85; font-size: .9rem; }
    .tab-pane[id^="job"] .job-hero .jh-chip {
        display: inline-flex; align-items: center; gap: 6px; padding: 3px 12px; border-radius: 999px;
        font-size: .72rem; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; background: rgba(255, 255, 255, .18);
    }
    .tab-pane[id^="job"] .job-hero .jh-chip i { font-size: .5rem; }
    .tab-pane[id^="job"] .job-hero .jh-chip.s-pending i { color: #fbbf24; }
    .tab-pane[id^="job"] .job-hero .jh-chip.s-completed i { color: #34d399; }
    .tab-pane[id^="job"] .job-hero .jh-chip.s-cancelled i,
    .tab-pane[id^="job"] .job-hero .jh-chip.s-trashed i { color: #f87171; }
    .tab-pane[id^="job"] .job-hero .jh-route { display: flex; align-items: center; gap: 12px; margin: 16px 0 14px; position: relative; z-index: 1; }
    .tab-pane[id^="job"] .job-hero .jh-port { font-weight: 700; font-size: .95rem; }
    .tab-pane[id^="job"] .job-hero .jh-port small { display: block; font-weight: 500; opacity: .7; font-size: .7rem; text-transform: uppercase; letter-spacing: .05em; }
    .tab-pane[id^="job"] .job-hero .jh-line { flex: 1; position: relative; border-top: 2px dashed rgba(255, 255, 255, .45); min-width: 40px; }
    .tab-pane[id^="job"] .job-hero .jh-line i {
        position: absolute; left: 50%; top: -15px; transform: translateX(-50%); width: 28px; height: 28px; border-radius: 50%;
        display: flex; align-items: center; justify-content: center; background: #fff; color: #4f46e5; font-size: .9rem;
        box-shadow: 0 3px 10px rgba(0, 0, 0, .25);
    }
    .tab-pane[id^="job"] .job-hero .jh-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(110px, 1fr)); gap: 10px; position: relative; z-index: 1; }
    .tab-pane[id^="job"] .job-hero .jh-stat { background: rgba(255, 255, 255, .13); border-radius: 10px; padding: 8px 12px; backdrop-filter: blur(2px); }
    .tab-pane[id^="job"] .job-hero .jh-stat small { display: block; font-size: .66rem; text-transform: uppercase; letter-spacing: .06em; opacity: .75; font-weight: 600; }
    .tab-pane[id^="job"] .job-hero .jh-stat b { font-size: .98rem; font-weight: 700; }
</style>

<!-- General Tab -->
<div class="tab-pane fade show active" id="jobGeneralTab" role="tabpanel">
    <?php
        $v = fn($x) => filled($x) ? $x : '-';
        $d = function ($x) { try { return filled($x) ? \Illuminate\Support\Carbon::parse($x)->translatedFormat('d-M-Y') : '-'; } catch (\Throwable) { return $x ?: '-'; } };
        $c = $job->clearance;
        $people = \App\Models\User::withoutGlobalScopes()->whereIn('id', array_filter([$job->salesperson_id, $job->prepared_by, $job->created_by]))->pluck('name', 'id');
        $jobStatus = ['1' => 'Pending', '2' => 'Completed', '3' => 'Cancelled', '4' => 'Trashed'][(string) (int) $job->status] ?? 'Pending';
    ?>

    <?php
        $mode = strtolower((string) $job->shipment_mode);
        $modeIcon = ['sea' => 'bi-water', 'air' => 'bi-airplane-fill', 'land' => 'bi-truck', 'road' => 'bi-truck'][$mode] ?? 'bi-box-seam';
        $sm0 = $fin['summary'] ?? [];
        $kg = filled($job->weight) && (float) $job->weight ? number_format((float) $job->weight, 2).' kg' : '-';
        $cbm = filled($job->volume) && (float) $job->volume ? number_format((float) $job->volume, 3).' CBM' : '-';
    ?>
    {{-- number + status + Print: the drawer moves this row into its header (the same as the invoice preview) --}}
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
        <div class="invoice-no-heading" data-no="{{ $job->row_no }}" style="font-size:1rem;margin:0;">{{ $job->row_no }}<span class="badge rounded-pill ms-2 fw-semibold {{ $jobStatus === 'Completed' ? 'bg-success-subtle text-success' : ($jobStatus === 'Pending' ? 'bg-warning-subtle text-warning' : 'bg-danger-subtle text-danger') }}">{{ __($jobStatus) }}</span></div>
        <div class="d-flex gap-2">
            @if(auth()->user() && app(\Durai\TeamChat\Contracts\ChatHost::class)->canChat(auth()->user()))
                {{-- the job's group chat with the job team, opened in the team chat panel (App\Services\TeamChat\JobThread) --}}
                <button type="button" class="btn btn-sm btn-outline-primary" data-team-chat-thread="{{ url('operation/job/' . $job->id . '/team-chat') }}"
                        title="{{ __('Chat with the job team') }}">
                    <i class="bi bi-chat-dots me-1"></i>{{ __('Team chat') }}
                </button>
            @endif
            {{-- on the Jobs page JOB.printPreview prints it; anywhere else (a linked drawer) the drawer prints the page from data-print-url --}}
            <button type="button" class="btn btn-sm btn-outline-secondary linked-print" data-print-url="{{ url('operation/job/' . $job->id . '/print') }}"
                    onclick="if (window.JOB && JOB.printPreview && !this.closest('#linkedDrawer')) { JOB.printPreview('{{ $job->id }}'); }">
                <i class="bi bi-printer me-1"></i>{{ __('Print') }}
            </button>
        </div>
    </div>
    <div class="job-hero">
        <div class="jh-top">
            <div>
                <div class="jh-no">{{ $job->row_no ?: '-' }}</div>
                <div class="jh-cust">@if($job->customer_id)<a href="#" class="open-linked text-white" data-type="customer" data-id="{{ $job->customer_id }}" data-title="{{ $job->customer->name_en ?? '' }}">{{ $job->customer->name_en ?? '-' }} <i class="bi bi-box-arrow-up-right small"></i></a>@else-@endif</div>
            </div>
            <span class="jh-chip s-{{ strtolower($jobStatus) }}"><i class="bi bi-circle-fill"></i>{{ __($jobStatus) }}</span>
        </div>
        <div class="jh-route">
            <div class="jh-port"><small>{{ __('POL') }}</small>{{ $v($job->pol_name ?: $job->pol) }}</div>
            <div class="jh-line"><i class="bi {{ $modeIcon }}"></i></div>
            <div class="jh-port text-end"><small>{{ __('POD') }}</small>{{ $v($job->pod_name ?: $job->pod) }}</div>
        </div>
        <div class="jh-stats">
            <div class="jh-stat"><small>{{ __('ETD') }}</small><b>{{ $d($job->etd) }}</b></div>
            <div class="jh-stat"><small>{{ __('ETA') }}</small><b>{{ $d($job->eta) }}</b></div>
            <div class="jh-stat"><small>{{ __('Weight') }}</small><b>{{ $kg }}</b></div>
            <div class="jh-stat"><small>{{ __('Volume') }}</small><b>{{ $cbm }}</b></div>
            <div class="jh-stat"><small>{{ __('No. of Pieces') }}</small><b>{{ $v($job->no_of_pieces) }}</b></div>
        </div>
    </div>
    @if($sm0)
        <div class="jv-strip">
            <div><small>{{ __('Invoiced') }}</small><b>{{ number_format($sm0['invoiced'] ?? 0, 2) }}</b></div>
            <div><small>{{ __('Collected') }}</small><b>{{ number_format($sm0['collected'] ?? 0, 2) }}</b></div>
            <div><small>{{ __('Outstanding') }}</small><b class="{{ ($sm0['outstanding'] ?? 0) > 0 ? 'jv-due' : '' }}">{{ number_format($sm0['outstanding'] ?? 0, 2) }}</b></div>
            <div><small>{{ __('Profit') }}</small><b class="{{ ($sm0['profit'] ?? 0) < 0 ? 'jv-neg' : '' }}">{{ number_format($sm0['profit'] ?? 0, 2) }}</b></div>
        </div>
    @endif

    <div class="section">
        <h6><span class="sec-ico"><i class="bi bi-person-vcard"></i></span>{{ __('Customer & Job Information') }}</h6>
        <div class="info-grid">
            <div><strong>{{ __('Customer:') }}</strong><span>@if($job->customer_id)<a href="#" class="open-linked text-primary text-decoration-none" data-type="customer" data-id="{{ $job->customer_id }}" data-title="{{ $job->customer->name_en ?? '' }}">{{ $job->customer->name_en ?? '-' }}</a>@else-@endif</span></div>
            <div><strong>{{ __('Job No:') }}</strong><span>{!! e($job->row_no ? '#'.$job->row_no : '-') !!}</span></div>
            <div><strong>{{ __('Email:') }}</strong><span>{!! e($v($job->customer->email ?? null)) !!}</span></div>
            <div><strong>{{ __('Phone:') }}</strong><span>{!! e($v($job->customer->phone ?? null)) !!}</span></div>
            <div><strong>{{ __('Job Date:') }}</strong><span>{!! e($d($job->job_date ?: $job->posted_at)) !!}</span></div>
            <div><strong>{{ __('Posting Date:') }}</strong><span>{!! e($d($job->posted_at)) !!}</span></div>
            <div><strong>{{ __('Other Job No:') }}</strong><span>{!! e($v($job->other_job_no)) !!}</span></div>
            <div><strong>{{ __('Shipment Type:') }}</strong><span>{!! e($v(ucfirst((string) $job->shipment_type))) !!}</span></div>
            <div><strong>{{ __('Status:') }}</strong><span>{!! e(__($jobStatus)) !!}</span></div>
            <div><strong>{{ __('Department:') }}</strong><span>{!! e($v($job->activity->name ?? null)) !!}</span></div>
            <div><strong>{{ __('Shipment Mode:') }}</strong><span>{!! e($v(ucfirst((string) $job->shipment_mode))) !!}</span></div>
            <div><strong>{{ __('Shipment Category:') }}</strong><span>{!! e($v(ucfirst((string) $job->shipment_category))) !!}</span></div>
            <div><strong>{{ __('Cargo Type:') }}</strong><span>{!! e($v($job->cargo_type)) !!}</span></div>
            <div class="col-span-2"><strong>{{ __('Services:') }}</strong><span>{!! e($job->services ? services($job->services) : "-") !!}</span></div>
            <div><strong>{{ __('Salesperson:') }}</strong><span>{!! e($v($people[$job->salesperson_id] ?? null)) !!}</span></div>
            <div><strong>{{ __('Prepared By:') }}</strong><span>{!! e($v($people[$job->prepared_by] ?? $people[$job->created_by] ?? null)) !!}</span></div>
            <div><strong>{{ __('Customer Reference:') }}</strong><span>{!! e($v($job->client_ref ?: $job->client_reference_no)) !!}</span></div>
            <div><strong>{{ __('Quotation:') }}</strong><span>@if($job->quotation)<a href="#" class="open-linked text-primary text-decoration-none" data-type="quotation" data-id="{{ $job->quotation->id }}" data-title="{{ $job->quotation->row_no }}">{{ $job->quotation->row_no }}</a>@else-@endif</span></div>
            <div><strong>{{ __('Tracking No:') }}</strong><span>{!! e($v($job->tracking_number)) !!}</span></div>
            <div><strong>{{ __('Currency:') }}</strong><span>{!! e($job->currency ? strtoupper($job->currency) . ((float) $job->currency_rate && (float) $job->currency_rate != 1 ? ' · ' . __('rate') . ' ' . (float) $job->currency_rate : '') : '-') !!}</span></div>
            <div><strong>{{ __('Containers:') }}</strong><span>{!! e($job->containers->count() ? $job->containers->count() . ' · ' . $job->containers->pluck('container_number')->filter()->take(4)->implode(', ') : ($job->container_no ?: '-')) !!}</span></div>
            <div class="col-span-2"><strong>{{ __('Description:') }}</strong><span>{!! e($v($job->description)) !!}</span></div>
        </div>
    </div>

    <div class="section">
        <h6><span class="sec-ico"><i class="bi bi-people"></i></span>{{ __('Shipment Parties') }}</h6>
        <div class="info-grid">
            <div><strong>{{ __('Shipper:') }}</strong><span>{!! e($v($job->shipper)) !!}</span></div>
            <div><strong>{{ __('Consignee:') }}</strong><span>{!! e($v($job->consignee)) !!}</span></div>
            <div class="col-span-2"><strong>{{ __('Shipper Address:') }}</strong><span>{!! e($v($job->shipper_address)) !!}</span></div>
            <div class="col-span-2"><strong>{{ __('Consignee Address:') }}</strong><span>{!! e($v($job->consignee_address)) !!}</span></div>
            <div class="col-span-2"><strong>{{ __('Pickup Address:') }}</strong><span>{!! e($v($job->pickup_address)) !!}</span></div>
            <div class="col-span-2"><strong>{{ __('Delivery Address:') }}</strong><span>{!! e($v($job->delivery_address)) !!}</span></div>
        </div>
    </div>

    <div class="section">
        <h6><span class="sec-ico"><i class="bi bi-box-seam"></i></span>{{ __('Cargo & Transport') }}</h6>
        <div class="info-grid">
            <div><strong>{{ __('Commodity:') }}</strong><span>{!! e($v($job->commodity)) !!}</span></div>
            <div><strong>{{ __('Incoterm:') }}</strong><span>{!! e($v($job->incoterm ?: $job->incoterms)) !!}</span></div>
            <div><strong>{{ __('Weight:') }}</strong><span>{!! e(filled($job->weight) && (float) $job->weight ? number_format((float) $job->weight, 2).' kg' : '-') !!}</span></div>
            <div><strong>{{ __('Volume:') }}</strong><span>{!! e(filled($job->volume) && (float) $job->volume ? number_format((float) $job->volume, 3).' CBM' : '-') !!}</span></div>
            <div><strong>{{ __('No. of Pieces:') }}</strong><span>{!! e($v($job->no_of_pieces)) !!}</span></div>
            <div><strong>{{ __('Carrier:') }}</strong><span>{!! e($v($job->carrier)) !!}</span></div>
            <div><strong>{{ __('Vessel / Flight No:') }}</strong><span>{!! e($v($job->voyage_flight_no)) !!}</span></div>
            <div><strong>{{ __('B/L No:') }}</strong><span>{!! e($v($job->hbl_number)) !!}</span></div>
            <div><strong>{{ __('AWB No:') }}</strong><span>{!! e($v($job->awb_number)) !!}</span></div>
            <div><strong>{{ __('Shipping Ref:') }}</strong><span>{!! e($v($job->shipping_ref)) !!}</span></div>
            <div class="col-span-2"><strong>{{ __('Requirements:') }}</strong><span>{!! e(is_array($job->cargo_requirements) && $job->cargo_requirements ? implode(", ", $job->cargo_requirements) : $v($job->requirements)) !!}</span></div>
        </div>
    </div>

    <div class="section">
        <h6><span class="sec-ico"><i class="bi bi-signpost-split"></i></span>{{ __('Routing & Schedule') }}</h6>
        <div class="info-grid">
            <div><strong>{{ __('Origin:') }}</strong><span>{!! e($v($job->origin)) !!}</span></div>
            <div><strong>{{ __('Destination:') }}</strong><span>{!! e($v($job->destination)) !!}</span></div>
            <div><strong>{{ __('Place of Receipt:') }}</strong><span>{!! e($v($job->place_of_receipt)) !!}</span></div>
            <div><strong>{{ __('POL:') }}</strong><span>{!! e($v($job->pol_name ?: $job->pol)) !!}</span></div>
            <div><strong>{{ __('POD:') }}</strong><span>{!! e($v($job->pod_name ?: $job->pod)) !!}</span></div>
            <div><strong>{{ __('Place of Delivery:') }}</strong><span>{!! e($v($job->place_of_delivery)) !!}</span></div>
            <div><strong>{{ __('Final Destination:') }}</strong><span>{!! e($v($job->final_destination)) !!}</span></div>
            <div><strong>{{ __('Transshipment Port:') }}</strong><span>{!! e($v($job->transshipment_port)) !!}</span></div>
            <div><strong>{{ __('ETD:') }}</strong><span>{!! e($d($job->etd)) !!}</span></div>
            <div><strong>{{ __('ETA:') }}</strong><span>{!! e($d($job->eta)) !!}</span></div>
            <div><strong>{{ __('ATD (Actual):') }}</strong><span>{!! e($d($job->atd)) !!}</span></div>
            <div><strong>{{ __('ATA (Actual):') }}</strong><span>{!! e($d($job->ata)) !!}</span></div>
            <div><strong>{{ __('Pickup Date:') }}</strong><span>{!! e($d($job->pickup_date)) !!}</span></div>
            <div><strong>{{ __('Delivery Date:') }}</strong><span>{!! e($d($job->delivery_date)) !!}</span></div>
        </div>
    </div>

    <div class="section">
        <h6><span class="sec-ico"><i class="bi bi-chat-left-text"></i></span>{{ __('Remarks') }}</h6>
        <div class="info-grid">
            <div class="col-span-2"><strong>{{ __('Remarks:') }}</strong><span>{!! e($v($job->remarks)) !!}</span></div>
            <div class="col-span-2"><strong>{{ __('Terms:') }}</strong><span>{!! e($v($job->terms)) !!}</span></div>
        </div>
    </div>

    {{-- who created / last changed the job, then every change --}}
    <div class="section">
        <h6>{{ __('Activity') }}</h6>
        <div class="jv-act">
            <div><label>{{ __('Created') }}</label><b>{{ $activity['created'][1] ?? '—' }}</b><small>{{ $activity['created'][0] ? \Illuminate\Support\Carbon::parse($activity['created'][0])->format('d-m-Y H:i') : '' }}</small></div>
            <div><label>{{ __('Last updated') }}</label><b>{{ $activity['updated'][1] ?? '—' }}</b><small>{{ $activity['updated'][0] ? \Illuminate\Support\Carbon::parse($activity['updated'][0])->format('d-m-Y H:i') : '' }}</small></div>
            <div><label>{{ __('Status') }}</label><b>{{ $activity['status'] }}</b><small>{{ __('Salesperson') }}: {{ $people[$job->salesperson_id] ?? '—' }}</small></div>
        </div>
    </div>
    <div class="section">
        <h6>{{ __('History') }}</h6>
        @if(count($history))
            <ul class="jv-log">
                @foreach($history as $h)
                    <li>
                        <div class="meta">{{ \Illuminate\Support\Carbon::parse($h['at'])->format('d-m-Y H:i') }} · {{ $h['by'] }}</div>
                        <div class="what">{{ $h['title'] }}</div>
                        @if($h['items'])
                            <table>
                                @foreach($h['items'] as $it)
                                    <tr><td>{{ $it['field'] }}</td><td><span class="jv-was">{{ $it['old'] }}</span> → {{ $it['new'] }}</td></tr>
                                @endforeach
                            </table>
                        @endif
                    </li>
                @endforeach
            </ul>
        @else
            <div class="text-muted small mt-2">{{ __('No changes recorded.') }}</div>
        @endif
    </div>

</div>

<!-- Clearance Tab -->
<div class="tab-pane fade" id="jobClearanceTab" role="tabpanel">
    <?php $cst = strtolower((string) ($job->clearance->clearance_status ?? '')); ?>
    <div class="d-flex align-items-center gap-2 mb-3">
        <span class="fw-semibold">{{ __('Clearance Status') }}</span>
        <span class="jv-tag {{ $cst === 'cleared' ? 'ok' : ($cst === 'on-hold' ? 'no' : '') }}">{{ $cst ? \Illuminate\Support\Str::headline($cst) : __('Not started') }}</span>
        <a href="/operation/customs" class="ms-auto small">{{ __('Open Customs Clearance') }}</a>
    </div>
    <div class="section">
        <h6><span class="sec-ico"><i class="bi bi-shield-check"></i></span>{{ __('Customs & Clearance') }}</h6>
        <div class="info-grid">
            <div><strong>{{ __('Clearance Status:') }}</strong><span>{!! e(\Illuminate\Support\Str::headline((string) ($c->clearance_status ?? '')) ?: '-') !!}</span></div>
            <div><strong>{{ __('Clearance Date:') }}</strong><span>{!! e($d($c->clearance_date ?? null)) !!}</span></div>
            <div><strong>{{ __('Type of Clearance:') }}</strong><span>{!! e($v($c->type_of_clearance ?? $job->type_of_clearance)) !!}</span></div>
            <div><strong>{{ __('Customs Broker:') }}</strong><span>{!! e($v($c->customs_broker ?? $job->customs_broker)) !!}</span></div>
            <div><strong>{{ __('Port Clearance:') }}</strong><span>{!! e($v($c->port_clearance ?? $job->port_clearance)) !!}</span></div>
            <div><strong>{{ __('HS Code:') }}</strong><span>{!! e($v($c->hs_code ?? $job->hs_code)) !!}</span></div>
            <div><strong>{{ __('Declaration No:') }}</strong><span>{!! e($v($c->declaration_no ?? $job->declaration_no)) !!}</span></div>
            <div><strong>{{ __('Documents Received:') }}</strong><span>{!! e($d($c->doc_received ?? $job->doc_received)) !!}</span></div>
            <div><strong>{{ __('B/L Received:') }}</strong><span>{!! e($d($c->bl_receive_date ?? $job->bl_receive_date)) !!}</span></div>
            <div><strong>{{ __('Original Docs Received:') }}</strong><span>{!! e($d($c->original_doc_received ?? $job->original_doc_received)) !!}</span></div>
            <div><strong>{{ __('SABER Certificate:') }}</strong><span>{!! e($d($c->saber_certificate_date ?? $job->saber_certificate_date)) !!}</span></div>
            <div><strong>{{ __('Bayan Date:') }}</strong><span>{!! e($d($c->bayan_date ?? $job->bayan_date)) !!}</span></div>
            <div><strong>{{ __('Bayan No:') }}</strong><span>{!! e($v($c->bayan_no ?? $job->bayan_no)) !!}</span></div>
            <div><strong>{{ __('D/O Date:') }}</strong><span>{!! e($d($c->do_date ?? $job->do_date)) !!}</span></div>
            <div><strong>{{ __('D/O No:') }}</strong><span>{!! e($v($c->do_no ?? $job->do_no)) !!}</span></div>
            <div><strong>{{ __('Demurrage Date:') }}</strong><span>{!! e($d($c->demurrage_date ?? $job->demurrage_date)) !!}</span></div>
            <div><strong>{{ __('Duty Amount:') }}</strong><span>{!! e(number_format((float) ($c->duty_amount ?? $job->duty_amount ?? 0), 2)) !!}</span></div>
            <div><strong>{{ __('Duty (Client):') }}</strong><span>{!! e(number_format((float) ($c->duty_amount_client ?? $job->duty_amount_client ?? 0), 2)) !!}</span></div>
            <div><strong>{{ __('Lab Clearance:') }}</strong><span>{!! e(($c->lab_clearance ?? $job->lab_clearance) ? __('Yes') : __('No')) !!}</span></div>
            <div><strong>{{ __('Inspection:') }}</strong><span>{!! e(($c->inspection ?? $job->inspection) ? __('Yes') : __('No')) !!}</span></div>
            <div class="col-span-2"><strong>{{ __('D/O Remarks:') }}</strong><span>{!! e($v($c->do_remarks ?? $job->do_remarks)) !!}</span></div>
            <div class="col-span-2"><strong>{{ __('Clearance Remarks:') }}</strong><span>{!! e($v($c->clearance_remarks ?? null)) !!}</span></div>
        </div>
    </div>

</div>

<!-- Container Tab -->
<div class="tab-pane fade" id="jobContainerTab" role="tabpanel">
    @if($job->containers->count())
        <div class="table-responsive">
            <table class="table table-bordered table-sm align-middle">
                <thead>
                <tr>
                    <th>#</th><th>{{ __('Size') }}</th><th>{{ __('Type') }}</th><th>{{ __('Container No') }}</th><th>{{ __('Seal No') }}</th>
                    <th>{{ __('Carrier') }}</th><th>{{ __('Vessel / Voyage') }}</th><th>{{ __('Qty') }}</th><th>{{ __('Pcs') }}</th><th>{{ __('HS Code') }}</th><th>{{ __('Gross') }}</th><th>{{ __('Net') }}</th><th>{{ __('Volume') }}</th><th>{{ __('Hazardous') }}</th><th>{{ __('Temp Ctrl') }}</th><th>{{ __('Discharged') }}</th><th>{{ __('Gate Out') }}</th><th>{{ __('Returned') }}</th><th>{{ __('Free Days') }}</th><th>{{ __('Return Depot') }}</th><th>{{ __('Remarks') }}</th>
                </tr>
                </thead>
                <tbody>
                @foreach($job->containers as $i => $c)
                    <tr>
                        <td>{{ $i+1 }}</td>
                        <td>{{ $c->container_size }}</td>
                        <td>{{ ucfirst($c->container_type ?? '') }}</td>
                        <td>{{ $c->container_number ?? '-' }}</td>
                        <td>{{ $c->seal_number ?? '-' }}</td>
                        <td>{{ $c->carrier ?: '-' }}</td>
                        <td>{{ trim(($c->vessel_name ?? '') . ' ' . ($c->voyage_no ?? '')) ?: '-' }}</td>
                        <td>{{ $c->qty ?? $c->quantity ?? '-' }} {{ $c->uom }}</td>
                        <td>{{ $c->no_of_pcs ?: '-' }}</td>
                        <td>{{ $c->hs_code ?: '-' }}</td>
                        <td>{{ $c->gross_weight }} {{ $c->weight_unit }}</td>
                        <td>{{ $c->net_weight }}</td>
                        <td>{{ $c->volume }}</td>
                        <td>{{ $c->hazardous == 'Yes' ? __('Yes') : __('No') }}</td>
                        <td>{{ $c->temp_controlled == 'Yes' ? __('Yes') : __('No') }}</td>
                        <td>{{ $c->discharged_at ? \Illuminate\Support\Carbon::parse($c->discharged_at)->translatedFormat('d-M-Y') : '-' }}</td>
                        <td>{{ $c->gate_out_at ? \Illuminate\Support\Carbon::parse($c->gate_out_at)->translatedFormat('d-M-Y') : '-' }}</td>
                        <td>{{ $c->returned_at ? \Illuminate\Support\Carbon::parse($c->returned_at)->translatedFormat('d-M-Y') : '-' }}</td>
                        <td>{{ $c->free_days ?: '-' }}</td>
                        <td>{{ $c->return_depot ?: '-' }}</td>
                        <td>{{ $c->remarks ?? $c->consignment_remarks ?? '-' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @else
        <div class="text-center py-5 text-muted">
            <i class="bi bi-box-seam fs-2 mb-2 d-block"></i>
            {{ __('No containers added to this job.') }}
        </div>
    @endif
</div>

<!-- Package Tab -->
<div class="tab-pane fade" id="jobPackageTab" role="tabpanel">
    @if($job->packages->count())
        <div class="table-responsive">
            <table class="table table-bordered table-sm align-middle">
                <thead>
                <tr>
                    <th>#</th><th>{{ __('Commodity') }}</th><th>{{ __('Type') }}</th><th>{{ __('Description') }}</th><th>{{ __('HS Code') }}</th>
                    <th>{{ __('Qty') }}</th><th>{{ __('Dimensions') }}</th><th>{{ __('Weight') }}</th><th>{{ __('Total Weight') }}</th><th>{{ __('Chargeable') }}</th><th>{{ __('Volume') }}</th><th>{{ __('Unit Price') }}</th><th>{{ __('Line Total') }}</th>
                </tr>
                </thead>
                <tbody>
                @foreach($job->packages as $i => $p)
                    <tr>
                        <td>{{ $i+1 }}</td>
                        <td>{{ $p->commodity_type }}</td>
                        <td>{{ $p->package_type }}</td>
                        <td>{{ $p->description_goods }}</td>
                        <td>{{ $p->hs_code }}</td>
                        <td>{{ $p->quantity }}</td>
                        <td>{{ $p->length }} &times; {{ $p->width }} &times; {{ $p->height }}</td>
                        <td>{{ $p->package_weight }}</td>
                        <td>{{ $p->total_weight }}</td>
                        <td>{{ $p->chargeable_weight }}</td>
                        <td>{{ $p->volume }}</td>
                        <td>{{ $p->unit_price ? number_format($p->unit_price, 2) : '-' }}</td>
                        <td>{{ $p->line_total ? number_format($p->line_total, 2) : '-' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @else
        <div class="text-center py-5 text-muted">
            <i class="bi bi-boxes fs-2 mb-2 d-block"></i>
            {{ __('No packages added to this job.') }}
        </div>
    @endif
</div>

<!-- Documents Tab -->
<div class="tab-pane fade" id="jobFinanceTab" role="tabpanel">
    @php($sm = $fin['summary'])
    @if(\App\Models\Job\CostSheet::enabled() && userCan('finances.cost-sheets', 'view'))
        {{-- the cost sheet's expected sale / cost / margin (before every supplier bill is in); the actual figures follow below --}}
        @php($sheet = \App\Models\Job\CostSheet::where('job_id', $job->id)->first())
        @php([$eSale, $eCost] = [(float) ($sheet->sale_total ?? 0), (float) ($sheet->cost_total ?? 0)])
        @php($eMargin = $eSale - $eCost)
        <div class="jv-box">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                <h6 class="fin-group mb-0">{{ __('Cost Sheet') }}
                    @if($sheet?->locked())
                        <span class="badge bg-success-subtle text-success-emphasis ms-1"><i class="bi bi-lock-fill me-1"></i>{{ __('Invoiced') }} · {{ $sheet->invoice?->row_no }}</span>
                    @elseif($sheet)
                        <span class="badge bg-secondary-subtle text-secondary-emphasis ms-1">{{ __('Open') }}</span>
                    @else
                        <span class="badge bg-light text-muted border ms-1">{{ __('Not started') }}</span>
                    @endif
                </h6>
                <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3"
                        onclick="openModalFromDrawer(this, {title: trans('Cost Sheet') + ' - {{ $job->row_no }}', url: GLOBAL_FN.buildUrl('invoice/cost-sheets/job/{{ $job->id }}'), content: null, size: '3xl', scroll: true, heightPct: 90}, () => window.JOB?.list?.openDrawer ? JOB.list.openDrawer({{ $job->id }}, @js($job->row_no)) : null)">
                    <i class="bi bi-pencil-square me-1"></i>{{ $sheet ? __('Open Cost Sheet') : __('Start Cost Sheet') }}
                </button>
            </div>
            <div class="jv-strip mb-0" style="grid-template-columns: repeat(3, 1fr);">
                <div><small>{{ __('Expected Sale') }}</small><b>{{ number_format($eSale, 2) }}</b></div>
                <div><small>{{ __('Expected Cost') }}</small><b>{{ number_format($eCost, 2) }}</b></div>
                <div><small>{{ __('Expected Margin') }}</small><b class="{{ $eMargin < 0 ? 'jv-neg' : '' }}">{{ number_format($eMargin, 2) }}@if($eSale > 0) <span class="small fw-normal text-muted">({{ number_format($eMargin / $eSale * 100, 1) }}%)</span>@endif</b></div>
            </div>
            <div class="text-muted small mt-2">{{ __('Expected figures from the cost sheet, excl. VAT. Actual cost comes from supplier invoices and expenses below.') }}</div>
        </div>
    @endif
    <div class="jv-strip mb-2">
        @foreach([['Invoiced', $sm['invoiced'], ''], ['Credit Notes', $sm['credits'], ''], ['Collected', $sm['collected'], ''], ['Outstanding', $sm['outstanding'], $sm['outstanding'] > 0 ? 'jv-due' : ''],
                  ['Cost', $sm['cost'], ''], ['Paid Out', $sm['paid_out'], ''], ['Still to Pay', $sm['payable'], $sm['payable'] > 0 ? 'jv-due' : ''], ['Profit', $sm['profit'], $sm['profit'] < 0 ? 'jv-neg' : '']] as [$l, $val, $cls])
            <div><small>{{ __($l) }}</small><b class="{{ $cls }}">{{ number_format($val, 2) }}</b></div>
        @endforeach
    </div>
    <div class="text-muted small mb-3">{{ __('Amounts are in the company currency. Cancelled documents and drafts are not counted.') }}</div>
    @foreach($fin['groups'] as $gk => $g)
        <div class="mb-3">
            <h6 class="fin-group">{{ __($g['label']) }} <span class="cnt {{ count($g['rows']) ? '' : 'zero' }}">{{ count($g['rows']) }}</span></h6>
            @if(count($g['rows']))
                <div class="table-responsive fin-tbl">
                    <table class="table table-sm align-middle mb-0">
                        <thead><tr><th>#</th><th>{{ __('Date') }}</th><th>{{ __('Party') }}</th><th>{{ __('Status') }}</th><th class="text-end">{{ __('Amount') }}</th><th class="text-end">{{ __('Paid') }}</th><th></th></tr></thead>
                        <tbody>
                        @foreach($g['rows'] as $r)
                            <tr class="{{ $r['cancelled'] ? 'text-muted text-decoration-line-through' : '' }}">
                                <td>@if($r['type'])<a href="#" class="open-linked fw-semibold" data-type="{{ $r['type'] }}" data-id="{{ $r['id'] }}" data-title="{{ $r['no'] }}">{{ $r['no'] }}</a>@else<span class="fw-semibold">{{ $r['no'] }}</span>@endif</td>
                                <td>{{ $r['date']?->translatedFormat('d-M-Y') }}</td>
                                <td>{{ $r['party'] }}</td>
                                <td><span class="jv-tag {{ $r['approved'] ? 'ok' : ($r['cancelled'] ? 'no' : '') }}">{{ __($r['status']) }}</span></td>
                                <td class="text-end">{{ number_format($r['amount'], 2) }}</td>
                                <td class="text-end">{{ $r['paid'] !== null ? number_format($r['paid'], 2) : '' }}</td>
                                <td class="text-end">@if($r['files'])<i class="bi bi-paperclip" title="{{ $r['files'] }} {{ __('attachments') }}"></i> {{ $r['files'] }}@endif</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="text-muted small">{{ __('None for this job.') }}</div>
            @endif
        </div>
    @endforeach
</div>

<div class="tab-pane fade" id="jobTimelineTab" role="tabpanel">
    <style>
        .tl { position: relative; padding: .5rem 0; }
        .tl::before { content: ''; position: absolute; left: 50%; top: 0; bottom: 0; width: 1px; background: #e5e7eb; }
        .tl-item { position: relative; width: 50%; padding: 0 1.6rem .9rem 0; text-align: right; }
        .tl-item.right { margin-left: 50%; padding: 0 0 .9rem 1.6rem; text-align: left; }
        .tl-dot { position: absolute; top: .55rem; right: -6px; width: 12px; height: 12px; border-radius: 50%; background: #fff; border: 2px solid var(--c); z-index: 1; }
        .tl-dot i { display: none; }
        .tl-item.right .tl-dot { right: auto; left: -6px; }
        .tl-card { display: inline-block; max-width: 100%; border: 1px solid #e5e7eb; border-radius: 6px; padding: .45rem .75rem; background: #fff; text-align: start; }
        .tl-legend { display: flex; justify-content: space-between; font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: .06em; color: #6b7280; margin-bottom: .5rem; padding-bottom: .4rem; border-bottom: 1px solid #e5e7eb; }
        @media (max-width: 700px) { .tl::before { left: 12px; } .tl-item, .tl-item.right { width: 100%; margin-left: 0; padding: 0 0 .9rem 2.4rem; text-align: left; } .tl-dot, .tl-item.right .tl-dot { left: 0; right: auto; } }
    </style>
    <?php
        // Customer billing goes on the right, everything else (job life, tracking, customs, documents, costs) on the left.
        $rightKinds = ['customer_invoice', 'proforma', 'credit_note', 'collection'];
        $colors = ['job' => '#2563eb', 'tracking' => '#0891b2', 'customs' => '#7c3aed', 'document' => '#6b7280', 'supplier_invoice' => '#d97706', 'payment' => '#ea580c', 'expense' => '#b45309',
                   'customer_invoice' => '#16a34a', 'proforma' => '#65a30d', 'credit_note' => '#dc2626', 'collection' => '#059669'];
    ?>
    @if($fin['timeline']->count())
        <div class="tl-legend"><span>{{ __('Operations & costs') }}</span><span>{{ __('Customer billing') }}</span></div>
        <div class="tl">
            @foreach($fin['timeline'] as $t)
                @php($right = in_array($t['kind'], $rightKinds))
                <div class="tl-item {{ $right ? 'right' : '' }}" style="--c: {{ $colors[$t['kind']] ?? '#6b7280' }}">
                    <span class="tl-dot"><i class="bi {{ $t['icon'] }}"></i></span>
                    <div class="tl-card">
                        <div class="fw-semibold small">{{ $t['title'] }}</div>
                        @if(!empty($t['text']))<div class="text-muted small">{{ $t['text'] }}</div>@endif
                        <div class="text-muted" style="font-size:.72rem">{{ $t['at']->translatedFormat('d-M-Y H:i') }} · {{ $t['at']->diffForHumans() }}</div>
                    </div>
                </div>
            @endforeach
        </div>
    @else
        <div class="text-center py-5 text-muted">{{ __('Nothing recorded yet.') }}</div>
    @endif
</div>

<div class="tab-pane fade" id="jobDocumentsTab" role="tabpanel">
    @if($fin['docs']->count())
        <ul class="list-group list-group-flush">
            @foreach($fin['docs'] as $doc)
                <li class="list-group-item d-flex justify-content-between align-items-center px-0">
                    <div>
                        <strong><i class="bi bi-paperclip me-1"></i>{{ $doc['title'] }}</strong>
                        <small class="text-muted d-block">{{ $doc['source'] }} · {{ $doc['date']?->translatedFormat('d-M-Y') }}@if(!empty($doc['expiry'])) · {{ __('Expires') }} {{ $doc['expiry']->translatedFormat('d-M-Y') }}@endif</small>
                    </div>
                    @if($doc['path'])<a href="{{ Storage::url($doc['path']) }}" target="_blank" class="btn btn-outline-primary btn-sm">{{ __('View') }}</a>@endif
                </li>
            @endforeach
        </ul>
    @else
        <div class="text-center py-5 text-muted">
            <i class="bi bi-paperclip fs-2 mb-2 d-block"></i>
            {{ __('No documents uploaded for this job or its invoices.') }}
        </div>
    @endif
</div>

<script>
    (function () {
        document.querySelectorAll('.info-grid span').forEach(function (el) {
            if (el.textContent.trim() === '-') el.classList.add('is-empty');
        });
    })();
</script>
