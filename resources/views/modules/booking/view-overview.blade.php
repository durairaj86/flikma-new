@php
    $bkStatus = [
        1 => ['label' => __('Pending'), 'class' => 'bg-warning-subtle text-warning'],
        2 => ['label' => __('Confirmed'), 'class' => 'bg-success-subtle text-success'],
        3 => ['label' => __('Shipped'), 'class' => 'bg-primary-subtle text-primary'],
        4 => ['label' => __('Cancelled'), 'class' => 'bg-danger-subtle text-danger'],
    ];
    $bkInfo = $bkStatus[$booking->status] ?? ['label' => __('Unknown'), 'class' => 'bg-secondary-subtle text-secondary'];
    $modeLabel = ['sea' => __('Sea'), 'air' => __('Air'), 'road' => __('Road')][$booking->shipment_mode] ?? $booking->shipment_mode;
    $cut = fn($d) => $d ? $d->format('d-m-Y H:i') : '-';
    $soon = fn($d) => $d && in_array((int) $booking->status, [1, 2], true) && $d->between(now(), now()->addDays(3));
    $bkDash = fn ($v) => ($v === null || trim((string) $v) === '') ? '—' : $v;
    $bkModeIcon = ['sea' => 'bi-water', 'air' => 'bi-airplane', 'road' => 'bi-truck'][$booking->shipment_mode] ?? 'bi-box';
    $bkCustomer = $booking->customer ? ($booking->customer->name ?: $booking->customer->name_en) : null;
    // cut-off already passed while the booking is still open
    $bkLate = fn ($d) => $d && in_array((int) $booking->status, [1, 2], true) && $d->lt(now());
    $bkCutNote = function ($d) use ($soon, $bkLate) {
        if ($bkLate($d)) return ['bk-bad', __('Passed')];
        if ($soon($d)) return ['bk-bad', $d->diffForHumans()];
        return ['', ''];
    };
@endphp
<style>
    .bkv { --bkv-ink: #1f2933; --bkv-muted: #6b7280; --bkv-line: #e5e7eb; color: var(--bkv-ink); font-size: 13.5px; container-type: inline-size; }
    .bkv .num { font-variant-numeric: tabular-nums; }
    .bkv-label { font-size: 11px; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; color: var(--bkv-muted); }
    .bkv-strip { display: grid; grid-template-columns: repeat(4, 1fr); border: 1px solid var(--bkv-line); border-radius: 6px; }
    .bkv-strip > div { padding: .7rem .9rem; border-inline-start: 1px solid var(--bkv-line); min-width: 0; }
    .bkv-strip > div:first-child { border-inline-start: 0; }
    .bkv-strip .v { font-size: 1.05rem; font-weight: 600; margin-top: .15rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .bkv-strip .v small { font-size: .78rem; font-weight: 500; color: var(--bkv-muted); }
    .bkv-strip .note { font-size: 11.5px; color: var(--bkv-muted); }
    .bk-bad { color: #b42318 !important; }
    .bkv-route { margin-top: 1.4rem; display: grid; grid-template-columns: 1fr auto 1fr; align-items: start; gap: 1rem; }
    .bkv-route .code { font-size: 16px; font-weight: 700; line-height: 1.25; overflow-wrap: anywhere; }
    .bkv-route .end { text-align: end; }
    .bkv-route .mid { color: var(--bkv-muted); text-align: center; padding-top: .2rem; font-size: 12px; max-width: 160px; }
    .bkv-route .mid i.bi-arrow-right { display: block; font-size: 1.1rem; }
    [dir="rtl"] .bkv-route .mid i.bi-arrow-right { transform: scaleX(-1); }
    .bkv-head { display: grid; grid-template-columns: 1fr 1.15fr; gap: 1.5rem; margin-top: 1.5rem; }
    .bkv-party .name { font-size: 15px; font-weight: 600; margin: .2rem 0 .15rem; }
    .bkv-party .name a { color: inherit; text-decoration: none; border-bottom: 1px dotted #9ca3af; }
    .bkv-party div { color: var(--bkv-muted); line-height: 1.6; overflow-wrap: anywhere; }
    .bkv-party .name { color: var(--bkv-ink); }
    .bkv-section { margin-top: 1.5rem; }
    .bkv-section > .bkv-label { display: block; padding-bottom: .4rem; margin-bottom: .7rem; border-bottom: 1px solid var(--bkv-line); }
    .bkv-dl { display: grid; grid-template-columns: auto 1fr; gap: .4rem 1rem; margin: 0; }
    .bkv-dl dt { font-weight: 500; color: var(--bkv-muted); white-space: nowrap; }
    .bkv-dl dd { margin: 0; text-align: end; min-width: 0; overflow-wrap: break-word; }
    .bkv-dl dd.empty { color: #9ca3af; }
    .bkv-dl a { color: #1d4ed8; text-decoration: none; }
    .bkv-cols { display: grid; grid-template-columns: 1fr 1fr; gap: .4rem 2rem; }
    .bkv-note { background: #f9fafb; border: 1px solid var(--bkv-line); border-radius: 6px; padding: .6rem .8rem; white-space: pre-line; }
    @container (max-width: 620px) {
        .bkv-strip { grid-template-columns: repeat(2, 1fr); }
        .bkv-strip > div:nth-child(3) { border-inline-start: 0; }
        .bkv-strip > div:nth-child(n+3) { border-top: 1px solid var(--bkv-line); }
        .bkv-head, .bkv-cols { grid-template-columns: 1fr; }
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
    .bk-timeline { list-style: none; margin: 0; padding: 0; position: relative; }
    .bk-timeline::before { content: ''; position: absolute; left: 50%; top: 0; bottom: 0; width: 1px; background: #e5e7eb; }
    .bk-timeline li { position: relative; width: 50%; padding: 0 1.75rem 1rem 0; text-align: right; }
    .bk-timeline li.side-r { margin-left: 50%; padding: 0 0 1rem 1.75rem; text-align: left; }
    .bk-timeline .dot { position: absolute; top: .2rem; right: -.4rem; width: .8rem; height: .8rem; border-radius: 50%; background: #fff; border: 2px solid #9ca3af; z-index: 1; }
    .bk-timeline .dot i { display: none; }
    .bk-timeline li.side-r .dot { right: auto; left: -.4rem; }
    .bk-timeline .t-mod { font-size: 11px; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; color: #6b7280; }
    .bk-timeline .t-label { font-weight: 500; color: #1f2933; }
    .bk-timeline .t-label a { color: #1d4ed8; text-decoration: none; }
    .bk-timeline .t-meta { color: #6b7280; font-size: 12.5px; }
</style>
<ul class="nav nav-tabs ci-tabs mb-3" role="tablist">
    <li class="nav-item">
        <button class="nav-link active fw-semibold" data-bs-toggle="tab" data-bs-target="#bkDetailsTab" type="button" role="tab">
            <i class="bi bi-journal-check me-1"></i> {{ __('Details') }}
        </button>
    </li>
    <li class="nav-item ms-auto">
        <button class="nav-link fw-semibold" data-bs-toggle="tab" data-bs-target="#bkTimeFrameTab" type="button" role="tab"
                title="{{ __('Time Frame') }}" aria-label="{{ __('Time Frame') }}">
            <i class="bi bi-clock-history fs-5"></i>
        </button>
    </li>
</ul>
<div class="tab-content bkv">
<div class="tab-pane fade show active" id="bkDetailsTab" role="tabpanel">

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div class="invoice-no-heading mb-0" data-no="{{ $booking->row_no }}">{{ $booking->row_no }}
        <span class="badge {{ $bkInfo['class'] }} rounded-pill ms-2">{{ $bkInfo['label'] }}</span>
    </div>
</div>

@php
    [$bkCargoCls, $bkCargoNote] = $bkCutNote($booking->cargo_cutoff);
    [$bkDocCls, $bkDocNote] = $bkCutNote($booking->doc_cutoff);
@endphp
<div class="bkv-strip num">
    <div><div class="bkv-label">{{ __('ETD') }}</div><div class="v">{{ $booking->etd?->format('d-m-Y') ?? '—' }}</div></div>
    <div><div class="bkv-label">{{ __('ETA') }}</div><div class="v">{{ $booking->eta?->format('d-m-Y') ?? '—' }}</div></div>
    <div>
        <div class="bkv-label">{{ __('Cargo Cut-off') }}</div>
        <div class="v {{ $bkCargoCls }}">{{ $booking->cargo_cutoff?->format('d-m-Y') ?? '—' }} @if($booking->cargo_cutoff)<small>{{ $booking->cargo_cutoff->format('H:i') }}</small>@endif</div>
        @if($bkCargoNote)<div class="note {{ $bkCargoCls }}">{{ $bkCargoNote }}</div>@endif
    </div>
    <div>
        <div class="bkv-label">{{ __('Document Cut-off') }}</div>
        <div class="v {{ $bkDocCls }}">{{ $booking->doc_cutoff?->format('d-m-Y') ?? '—' }} @if($booking->doc_cutoff)<small>{{ $booking->doc_cutoff->format('H:i') }}</small>@endif</div>
        @if($bkDocNote)<div class="note {{ $bkDocCls }}">{{ $bkDocNote }}</div>@endif
    </div>
</div>

<div class="bkv-route">
    <div><div class="bkv-label">{{ __('Loading') }}</div><div class="code">{{ $bkDash($booking->pol) }}</div></div>
    <div class="mid"><i class="bi {{ $bkModeIcon }}"></i><i class="bi bi-arrow-right"></i>{{ $booking->vessel_flight ?: $modeLabel }}@if($booking->voyage_no)<div>{{ $booking->voyage_no }}</div>@endif</div>
    <div class="end"><div class="bkv-label">{{ __('Discharge') }}</div><div class="code">{{ $bkDash($booking->pod) }}</div></div>
</div>

<div class="bkv-head">
    <div class="bkv-party">
        <div class="bkv-label">{{ __('Customer') }}</div>
        <div class="name">@if($booking->customer_id)<a href="#" class="open-linked" data-type="customer" data-id="{{ $booking->customer_id }}" data-title="{{ $bkCustomer }}" dir="auto">{{ $bkCustomer ?? '—' }}</a>@else — @endif</div>
        @if($booking->customer?->row_no)<div>{{ $booking->customer->row_no }}</div>@endif
        @if($booking->customer?->email)<div>{{ $booking->customer->email }}</div>@endif
    </div>
    <dl class="bkv-dl">
        <dt>{{ __('Job') }}</dt><dd>@if($booking->job_id)<a href="#" class="open-linked" data-type="job" data-id="{{ $booking->job_id }}" data-title="{{ $booking->job->row_no ?? '' }}">{{ $booking->job->row_no ?? '—' }}</a>@else — @endif</dd>
        <dt>{{ __('Booking Date') }}</dt><dd>{{ $booking->booking_date?->format('d-m-Y') ?? '—' }}</dd>
        <dt>{{ __('Mode') }}</dt><dd>{{ $modeLabel ?: '—' }}</dd>
        <dt>{{ __('Status') }}</dt><dd>{{ $bkInfo['label'] }}</dd>
    </dl>
</div>

<div class="bkv-section">
    <span class="bkv-label">{{ __('Carrier') }}</span>
    <div class="bkv-cols">
        <dl class="bkv-dl">
            <dt>{{ __('Carrier') }}</dt><dd class="{{ $booking->carrier ? '' : 'empty' }}">{{ $booking->carrier->name ?? '—' }}</dd>
            <dt>{{ __('Carrier Booking No') }}</dt><dd class="{{ $booking->booking_ref ? '' : 'empty' }}"><span dir="ltr">{{ $bkDash($booking->booking_ref) }}</span></dd>
        </dl>
        <dl class="bkv-dl">
            <dt>{{ __('Vessel / Flight') }}</dt><dd class="{{ $booking->vessel_flight ? '' : 'empty' }}">{{ $bkDash($booking->vessel_flight) }}</dd>
            <dt>{{ __('Voyage / Flight No') }}</dt><dd class="{{ $booking->voyage_no ? '' : 'empty' }}"><span dir="ltr">{{ $bkDash($booking->voyage_no) }}</span></dd>
        </dl>
    </div>
</div>

<div class="bkv-section">
    <span class="bkv-label">{{ __('Cargo') }}</span>
    <div class="bkv-cols">
        <dl class="bkv-dl">
            <dt>{{ __('Container Type') }}</dt><dd class="{{ $booking->container_type ? '' : 'empty' }}">{{ $bkDash($booking->container_type) }}</dd>
            <dt>{{ __('Containers / Pieces') }}</dt><dd class="{{ $booking->container_qty ? '' : 'empty' }}">{{ $bkDash($booking->container_qty) }}</dd>
        </dl>
        <dl class="bkv-dl num">
            <dt>{{ __('Gross Weight (kg)') }}</dt><dd class="{{ $booking->gross_weight !== null ? '' : 'empty' }}">{{ $booking->gross_weight !== null ? number_format((float) $booking->gross_weight, 2) : '—' }}</dd>
            <dt>{{ __('Volume (CBM)') }}</dt><dd class="{{ $booking->volume !== null ? '' : 'empty' }}">{{ $booking->volume !== null ? number_format((float) $booking->volume, 3) : '—' }}</dd>
        </dl>
    </div>
    @if($booking->cargo_description)
        <div class="bkv-note mt-3"><div class="bkv-label mb-1">{{ __('Description') }}</div>{{ $booking->cargo_description }}</div>
    @endif
</div>

@if($booking->remarks)
    <div class="bkv-section">
        <span class="bkv-label">{{ __('Remarks') }}</span>
        <div class="bkv-note">{{ $booking->remarks }}</div>
    </div>
@endif

</div>

<div class="tab-pane fade" id="bkTimeFrameTab" role="tabpanel">
    <div class="bkv-section mt-0">
        <span class="bkv-label">{{ __('Time Frame') }}</span>
        <div class="text-muted small mb-3"><i class="bi bi-diagram-3 me-1"></i>{{ $origin }}</div>
        @php
            $sideRight = ['enquiry', 'job'];
            $modLabel = ['enquiry' => __('Enquiry'), 'quotation' => __('Quotation'), 'job' => __('Job'), 'booking' => __('Booking')];
        @endphp
        <ul class="bk-timeline">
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
