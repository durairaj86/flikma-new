@php
    $anStatus = [
        1 => ['label' => __('Draft'), 'class' => 'bg-warning-subtle text-warning'],
        2 => ['label' => __('Notified'), 'class' => 'bg-primary-subtle text-primary'],
        3 => ['label' => __('D.O Collected'), 'class' => 'bg-success-subtle text-success'],
        4 => ['label' => __('Cancelled'), 'class' => 'bg-danger-subtle text-danger'],
    ];
    $anInfo = $anStatus[$notice->status] ?? ['label' => __('Unknown'), 'class' => 'bg-secondary-subtle text-secondary'];
    $urgent = (int) $notice->status === 1 && $notice->eta && $notice->eta->lte(today()->addDays(3));
    $det = $notice->detentionTable();
    $anDash = fn ($v) => ($v === null || trim((string) $v) === '') ? '—' : $v;
    $anCustomer = $notice->customer ? ($notice->customer->name ?: $notice->customer->name_en) : null;
    $anNum = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
@endphp
<style>
    .anv { --anv-ink: #1f2933; --anv-muted: #6b7280; --anv-line: #e5e7eb; color: var(--anv-ink); font-size: 13.5px; container-type: inline-size; }
    .anv .num { font-variant-numeric: tabular-nums; }
    .anv-label { font-size: 11px; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; color: var(--anv-muted); }
    .anv-strip { display: grid; grid-template-columns: repeat(4, 1fr); border: 1px solid var(--anv-line); border-radius: 6px; }
    .anv-strip > div { padding: .7rem .9rem; border-inline-start: 1px solid var(--anv-line); min-width: 0; }
    .anv-strip > div:first-child { border-inline-start: 0; }
    .anv-strip .v { font-size: 1.05rem; font-weight: 600; margin-top: .15rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .anv-strip .note { font-size: 11.5px; color: var(--anv-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .an-bad { color: #b42318 !important; }
    .anv-route { margin-top: 1.4rem; display: grid; grid-template-columns: 1fr auto 1fr; align-items: start; gap: 1rem; }
    .anv-route .code { font-size: 16px; font-weight: 700; line-height: 1.25; overflow-wrap: anywhere; }
    .anv-route .end { text-align: end; }
    .anv-route .sub { color: var(--anv-muted); font-size: 12.5px; margin-top: .15rem; }
    .anv-route .mid { color: var(--anv-muted); text-align: center; padding-top: .2rem; font-size: 12px; max-width: 170px; }
    .anv-route .mid i.bi-arrow-right { display: block; font-size: 1.1rem; }
    [dir="rtl"] .anv-route .mid i.bi-arrow-right { transform: scaleX(-1); }
    .anv-head { display: grid; grid-template-columns: 1fr 1.15fr; gap: 1.5rem; margin-top: 1.5rem; }
    .anv-party .name { font-size: 15px; font-weight: 600; margin: .2rem 0 .15rem; color: var(--anv-ink); }
    .anv-party .name a { color: inherit; text-decoration: none; border-bottom: 1px dotted #9ca3af; }
    .anv-party div { color: var(--anv-muted); line-height: 1.6; overflow-wrap: anywhere; }
    .anv-party .name { color: var(--anv-ink); }
    .anv-section { margin-top: 1.5rem; }
    .anv-section > .anv-label { display: block; padding-bottom: .4rem; margin-bottom: .7rem; border-bottom: 1px solid var(--anv-line); }
    .anv-dl { display: grid; grid-template-columns: auto 1fr; gap: .4rem 1rem; margin: 0; }
    .anv-dl dt { font-weight: 500; color: var(--anv-muted); white-space: nowrap; }
    .anv-dl dd { margin: 0; text-align: end; min-width: 0; overflow-wrap: break-word; }
    .anv-dl dd.empty { color: #9ca3af; }
    .anv-dl a { color: #1d4ed8; text-decoration: none; }
    .anv-cols { display: grid; grid-template-columns: 1fr 1fr; gap: .4rem 2rem; }
    .anv-parties { display: grid; grid-template-columns: repeat(3, 1fr); gap: 1rem; }
    .anv-parties > div { min-width: 0; }
    .anv-parties .val { margin-top: .2rem; white-space: pre-line; overflow-wrap: anywhere; }
    .anv-parties .val.empty { color: #9ca3af; }
    .anv-note { background: #f9fafb; border: 1px solid var(--anv-line); border-radius: 6px; padding: .6rem .8rem; white-space: pre-line; overflow-wrap: anywhere; }
    .anv-det { width: 100%; border-collapse: collapse; }
    .anv-det th { font-size: 10.5px; font-weight: 600; letter-spacing: .03em; text-transform: uppercase; color: var(--anv-muted); padding: .45rem .4rem; border-bottom: 1px solid #d1d5db; text-align: end; white-space: nowrap; }
    .anv-det th:first-child, .anv-det td:first-child { text-align: start; }
    .anv-det td { padding: .55rem .4rem; border-bottom: 1px solid var(--anv-line); text-align: end; vertical-align: top; white-space: nowrap; }
    .anv-det tbody tr:last-child td { border-bottom: 0; }
    .anv-det .sub { font-size: 11.5px; color: var(--anv-muted); }
    @container (max-width: 640px) {
        .anv-strip { grid-template-columns: repeat(2, 1fr); }
        .anv-strip > div:nth-child(3) { border-inline-start: 0; }
        .anv-strip > div:nth-child(n+3) { border-top: 1px solid var(--anv-line); }
        .anv-head, .anv-cols, .anv-parties { grid-template-columns: 1fr; }
    }
    /* drawer tabs: plain text, a thin underline on the active one (as in the invoice drawers) */
    .ci-tabs { border-bottom: 1px solid #e5e7eb; gap: .25rem; flex-wrap: nowrap; overflow-x: auto; scrollbar-width: none; }
    .ci-tabs::-webkit-scrollbar { display: none; }
    .ci-tabs .nav-link { border: 0; border-bottom: 2px solid transparent; border-radius: 0; background: transparent; color: #6b7280; padding: .6rem .7rem; margin-bottom: -1px; white-space: nowrap; font-size: .875rem; font-weight: 500 !important; }
    .ci-tabs .nav-link i { display: none; }
    .ci-tabs .nav-item.ms-auto .nav-link i { display: inline-block; }
    .ci-tabs .nav-link:hover { color: #1f2933; }
    .ci-tabs .nav-link.active { color: #1f2933; border-bottom-color: #1f2933; }
    /* time frame (two-sided), quiet */
    .an-timeline { list-style: none; margin: 0; padding: 0; position: relative; }
    .an-timeline::before { content: ''; position: absolute; left: 50%; top: 0; bottom: 0; width: 1px; background: #e5e7eb; }
    .an-timeline li { position: relative; width: 50%; padding: 0 1.75rem 1rem 0; text-align: right; }
    .an-timeline li.side-r { margin-left: 50%; padding: 0 0 1rem 1.75rem; text-align: left; }
    .an-timeline .dot { position: absolute; top: .2rem; right: -.4rem; width: .8rem; height: .8rem; border-radius: 50%; background: #fff; border: 2px solid #9ca3af; z-index: 1; }
    .an-timeline .dot i { display: none; }
    .an-timeline li.side-r .dot { right: auto; left: -.4rem; }
    .an-timeline .t-mod { font-size: 11px; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; color: #6b7280; }
    .an-timeline .t-label { font-weight: 500; color: #1f2933; }
    .an-timeline .t-label a { color: #1d4ed8; text-decoration: none; }
    .an-timeline .t-meta { color: #6b7280; font-size: 12.5px; }
</style>
<ul class="nav nav-tabs ci-tabs mb-3" role="tablist">
    <li class="nav-item">
        <button class="nav-link active fw-semibold" data-bs-toggle="tab" data-bs-target="#anDetailsTab" type="button" role="tab">
            <i class="bi bi-megaphone me-1"></i> {{ __('Details') }}
        </button>
    </li>
    <li class="nav-item ms-auto">
        <button class="nav-link fw-semibold" data-bs-toggle="tab" data-bs-target="#anTimeFrameTab" type="button" role="tab"
                title="{{ __('Time Frame') }}" aria-label="{{ __('Time Frame') }}">
            <i class="bi bi-clock-history fs-5"></i>
        </button>
    </li>
</ul>
<div class="tab-content anv">
<div class="tab-pane fade show active" id="anDetailsTab" role="tabpanel">

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div class="invoice-no-heading mb-0" data-no="{{ $notice->row_no }}">{{ $notice->row_no }}
        <span class="badge {{ $anInfo['class'] }} rounded-pill ms-2">{{ $anInfo['label'] }}</span>
    </div>
    <div class="d-flex gap-2">
        <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3"
                onclick="if (window.ARRIVAL_NOTICE) { ARRIVAL_NOTICE.printPreview('{{ $notice->id }}', 'notice'); }">
            <i class="bi bi-printer me-1"></i> {{ __('Print Notice') }}
        </button>
        <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3"
                onclick="if (window.ARRIVAL_NOTICE) { ARRIVAL_NOTICE.printPreview('{{ $notice->id }}', 'notification'); }">
            <i class="bi bi-printer me-1"></i> {{ __('Print Notification') }}
        </button>
    </div>
</div>

<div class="anv-strip num">
    <div>
        <div class="anv-label">{{ __('ETA') }}</div>
        <div class="v {{ $urgent ? 'an-bad' : '' }}">{{ $notice->eta?->format('d-m-Y') ?? '—' }}</div>
        @if($urgent)<div class="note an-bad">{{ __('not notified yet') }}</div>@endif
    </div>
    <div>
        <div class="anv-label">{{ __('B/L No') }}</div>
        <div class="v" dir="auto">{{ $anDash($notice->bl_no) }}</div>
    </div>
    <div>
        <div class="anv-label">{{ __('Containers') }}</div>
        <div class="v">{{ (int) $notice->containers_20 }} × 20' · {{ (int) $notice->containers_40 }} × 40'</div>
        @if($notice->packages)<div class="note">{{ $notice->packages }} {{ __('Packages') }}</div>@endif
    </div>
    <div>
        <div class="anv-label">{{ __('Empty Return Within') }}</div>
        <div class="v">{{ $notice->free_days !== null ? trans_choice('{1} :n day|[2,*] :n days', (int) $notice->free_days, ['n' => (int) $notice->free_days]) : '—' }}</div>
        @if($notice->return_depot)<div class="note">{{ $notice->return_depot }}</div>@endif
    </div>
</div>

<div class="anv-route">
    <div><div class="anv-label">{{ __('Load Port') }}</div><div class="code">{{ $anDash($notice->pol) }}</div></div>
    <div class="mid"><i class="bi bi-water"></i><i class="bi bi-arrow-right"></i>{{ $notice->vessel_name ?: '—' }}@if($notice->voyage_no)<div>{{ $notice->voyage_no }}</div>@endif</div>
    <div class="end">
        <div class="anv-label">{{ __('Discharge Port') }}</div><div class="code">{{ $anDash($notice->pod) }}</div>
        @if($notice->final_destination)<div class="sub">{{ __('Final Destination') }}: {{ $notice->final_destination }}</div>@endif
    </div>
</div>

<div class="anv-head">
    <div class="anv-party">
        <div class="anv-label">{{ __('Customer') }}</div>
        <div class="name">@if($notice->customer_id)<a href="#" class="open-linked" data-type="customer" data-id="{{ $notice->customer_id }}" data-title="{{ $anCustomer }}" dir="auto">{{ $anCustomer ?? '—' }}</a>@else — @endif</div>
        @if($notice->to_mobile)<div><span dir="ltr">{{ $notice->to_mobile }}</span></div>@endif
        @if($notice->to_fax)<div>{{ __('Fax') }}: <span dir="ltr">{{ $notice->to_fax }}</span></div>@endif
    </div>
    <dl class="anv-dl">
        <dt>{{ __('Job') }}</dt><dd>@if($notice->job_id)<a href="#" class="open-linked" data-type="job" data-id="{{ $notice->job_id }}" data-title="{{ $notice->job->row_no ?? '' }}">{{ $notice->job->row_no ?? '—' }}</a>@else — @endif</dd>
        <dt>{{ __('Notice Date') }}</dt><dd>{{ $notice->notice_date?->format('d-m-Y') ?? '—' }}</dd>
        <dt>{{ __('Notified At') }}</dt><dd class="{{ $notice->notified_at ? '' : 'empty' }}">{{ $notice->notified_at?->format('d-m-Y H:i') ?? '—' }}@if($notice->notified_via) · {{ __(ucfirst($notice->notified_via)) }}@endif</dd>
        <dt>{{ __('Carrier / Line') }}</dt><dd class="{{ $notice->carrier_name ? '' : 'empty' }}">{{ $anDash($notice->carrier_name) }}</dd>
        <dt>{{ __('Status') }}</dt><dd>{{ $anInfo['label'] }}</dd>
    </dl>
</div>

@if($notice->subject)
    <div class="anv-section">
        <span class="anv-label">{{ __('Subject') }}</span>
        <div class="anv-note">{{ $notice->subject }}</div>
    </div>
@endif

<div class="anv-section">
    <span class="anv-label">{{ __('Parties') }}</span>
    <div class="anv-parties">
        <div><div class="anv-label">{{ __('Shipper') }}</div><div class="val {{ $notice->shipper ? '' : 'empty' }}">{{ $anDash($notice->shipper) }}</div></div>
        <div>
            <div class="anv-label">{{ __('Consignee') }}</div><div class="val {{ $notice->consignee ? '' : 'empty' }}">{{ $anDash($notice->consignee) }}</div>
            @if($notice->consignee_address)<div class="val text-muted small">{{ $notice->consignee_address }}</div>@endif
        </div>
        <div><div class="anv-label">{{ __('Notify Party') }}</div><div class="val {{ $notice->notify_party ? '' : 'empty' }}">{{ $anDash($notice->notify_party) }}</div></div>
    </div>
</div>

<div class="anv-section">
    <span class="anv-label">{{ __('Cargo') }}</span>
    <dl class="anv-dl">
        <dt>{{ __('Commodity') }}</dt><dd class="{{ $notice->commodity ? '' : 'empty' }}">{{ $anDash($notice->commodity) }}</dd>
        <dt>{{ __('Packages') }}</dt><dd class="{{ $notice->packages ? '' : 'empty' }}">{{ $anDash($notice->packages) }}</dd>
        <dt>{{ __('Container Numbers') }}</dt><dd class="{{ $notice->container_nos ? '' : 'empty' }}"><span dir="ltr">{{ $anDash($notice->container_nos) }}</span></dd>
    </dl>
</div>

<div class="anv-section">
    <span class="anv-label">{{ __('Free Time & Line Detention') }}</span>
    <div class="table-responsive">
        <table class="anv-det num">
            <thead><tr><th>{{ __('Container') }}</th><th>{{ __('Free Time') }}</th><th>{{ __('Next 1') }}</th><th>{{ __('Next 2') }}</th><th>{{ __('Next 3') }}</th><th>{{ __('Thereafter') }}</th></tr></thead>
            <tbody>
            @foreach(['standard' => __('Standard'), 'special' => __('Special'), 'reefer' => __('Reefer')] as $k => $label)
                <tr>
                    <td class="fw-medium">{{ $label }}</td>
                    <td>{{ $det[$k]['free'] }} {{ __('days') }}</td>
                    @foreach($det[$k]['tiers'] as $t)
                        <td>{{ $anNum($t['r20']) }} / {{ $anNum($t['r40']) }}@if($t['days'])<div class="sub">{{ $t['days'] }} {{ __('days') }}</div>@endif</td>
                    @endforeach
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    <div class="text-muted small mt-2">{{ __('Rates per day: 20\' / 40\' container') }}</div>
</div>

<div class="anv-section">
    <span class="anv-label">{{ __('Contact') }}</span>
    <div class="anv-cols">
        <dl class="anv-dl">
            <dt>{{ __('Contact Person') }}</dt><dd class="{{ $notice->contact_person ? '' : 'empty' }}">{{ $anDash($notice->contact_person) }}</dd>
            <dt>{{ __('Email') }}</dt><dd class="{{ $notice->contact_email ? '' : 'empty' }}">@if($notice->contact_email)<a href="mailto:{{ $notice->contact_email }}">{{ $notice->contact_email }}</a>@else — @endif</dd>
        </dl>
        <dl class="anv-dl">
            <dt>{{ __('Tel') }}</dt><dd class="{{ $notice->contact_tel ? '' : 'empty' }}"><span dir="ltr">{{ $anDash($notice->contact_tel) }}</span></dd>
            <dt>{{ __('Fax') }}</dt><dd class="{{ $notice->contact_fax ? '' : 'empty' }}"><span dir="ltr">{{ $anDash($notice->contact_fax) }}</span></dd>
        </dl>
    </div>
</div>

@if($notice->remarks)
    <div class="anv-section">
        <span class="anv-label">{{ __('Remarks') }}</span>
        <div class="anv-note">{{ $notice->remarks }}</div>
    </div>
@endif

</div>

<div class="tab-pane fade" id="anTimeFrameTab" role="tabpanel">
    <div class="anv-section mt-0">
        <span class="anv-label">{{ __('Time Frame') }}</span>
        <div class="text-muted small mb-3"><i class="bi bi-diagram-3 me-1"></i>{{ $origin }}</div>
        @php
            $sideRight = ['enquiry', 'job'];
            $modLabel = ['enquiry' => __('Enquiry'), 'quotation' => __('Quotation'), 'job' => __('Job'), 'arrival' => __('Arrival Notice')];
        @endphp
        <ul class="an-timeline">
            @foreach($timeline as $step)
                <li class="{{ in_array($step['module'], $sideRight) ? 'side-r' : 'side-l' }}">
                    <span class="dot"><i class="bi {{ $step['icon'] }}"></i></span>
                    <div class="t-mod">{{ $modLabel[$step['module']] ?? '' }}</div>
                    <div class="t-label">@if(!empty($step['link']))<a href="#" class="open-linked" data-type="{{ $step['link'][0] }}" data-id="{{ $step['link'][1] }}" data-title="{{ $step['link'][2] }}">{{ $step['label'] }}</a>@else{{ $step['label'] }}@endif @if(!empty($step['meta']))<span class="text-muted fw-normal">· {{ $step['meta'] }}</span>@endif</div>
                    <div class="t-meta">
                        {{ \Carbon\Carbon::parse($step['at'])->format('d-m-Y H:i') }}
                        @if(!empty($step['by'])) &middot; {{ __('by') }} {{ $step['by'] }} @endif
                    </div>
                </li>
            @endforeach
        </ul>
        @include('modules.common._activity-history')
    </div>
</div>
</div>
