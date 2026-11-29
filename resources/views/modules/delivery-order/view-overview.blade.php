@php
    $dlvStatus = [
        1 => ['label' => __('Pending'), 'class' => 'bg-warning-subtle text-warning'],
        2 => ['label' => __('Dispatched'), 'class' => 'bg-primary-subtle text-primary'],
        3 => ['label' => __('Delivered'), 'class' => 'bg-success-subtle text-success'],
        4 => ['label' => __('Cancelled'), 'class' => 'bg-danger-subtle text-danger'],
    ];
    $dlvInfo = $dlvStatus[$order->status] ?? ['label' => __('Unknown'), 'class' => 'bg-secondary-subtle text-secondary'];
    $late = in_array((int) $order->status, [1, 2], true) && $order->delivery_date && $order->delivery_date->lt(today());
    $dvDash = fn ($v) => ($v === null || trim((string) $v) === '') ? '—' : $v;
    $dvCustomer = $order->customer ? ($order->customer->name ?: $order->customer->name_en) : null;
    $dvLateDays = $late ? (int) $order->delivery_date->diffInDays(today()) : 0;
@endphp
<style>
    .dvv { --dvv-ink: #1f2933; --dvv-muted: #6b7280; --dvv-line: #e5e7eb; color: var(--dvv-ink); font-size: 13.5px; container-type: inline-size; }
    .dvv .num { font-variant-numeric: tabular-nums; }
    .dvv-label { font-size: 11px; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; color: var(--dvv-muted); }
    .dvv-strip { display: grid; grid-template-columns: repeat(4, 1fr); border: 1px solid var(--dvv-line); border-radius: 6px; }
    .dvv-strip > div { padding: .7rem .9rem; border-inline-start: 1px solid var(--dvv-line); min-width: 0; }
    .dvv-strip > div:first-child { border-inline-start: 0; }
    .dvv-strip .v { font-size: 1.05rem; font-weight: 600; margin-top: .15rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .dvv-strip .v small { font-size: .78rem; font-weight: 500; color: var(--dvv-muted); }
    .dvv-strip .note { font-size: 11.5px; color: var(--dvv-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .dv-bad { color: #b42318 !important; }
    .dv-good { color: #15803d !important; }
    .dvv-route { margin-top: 1.4rem; display: grid; grid-template-columns: 1fr auto 1fr; align-items: start; gap: 1rem; }
    .dvv-route .place { font-size: 14.5px; font-weight: 600; line-height: 1.35; margin-top: .15rem; white-space: pre-line; overflow-wrap: anywhere; }
    .dvv-route .end { text-align: end; }
    .dvv-route .mid { color: var(--dvv-muted); text-align: center; padding-top: .9rem; font-size: 12px; max-width: 150px; }
    .dvv-route .mid i.bi-arrow-right { display: block; font-size: 1.1rem; }
    [dir="rtl"] .dvv-route .mid i.bi-arrow-right { transform: scaleX(-1); }
    .dvv-head { display: grid; grid-template-columns: 1fr 1.15fr; gap: 1.5rem; margin-top: 1.5rem; }
    .dvv-party .name { font-size: 15px; font-weight: 600; margin: .2rem 0 .15rem; color: var(--dvv-ink); }
    .dvv-party .name a { color: inherit; text-decoration: none; border-bottom: 1px dotted #9ca3af; }
    .dvv-party div { color: var(--dvv-muted); line-height: 1.6; overflow-wrap: anywhere; }
    .dvv-party .name { color: var(--dvv-ink); }
    .dvv-section { margin-top: 1.5rem; }
    .dvv-section > .dvv-label { display: block; padding-bottom: .4rem; margin-bottom: .7rem; border-bottom: 1px solid var(--dvv-line); }
    .dvv-dl { display: grid; grid-template-columns: auto 1fr; gap: .4rem 1rem; margin: 0; }
    .dvv-dl dt { font-weight: 500; color: var(--dvv-muted); white-space: nowrap; }
    .dvv-dl dd { margin: 0; text-align: end; min-width: 0; overflow-wrap: break-word; }
    .dvv-dl dd.empty { color: #9ca3af; }
    .dvv-dl a { color: #1d4ed8; text-decoration: none; }
    .dvv-cols { display: grid; grid-template-columns: 1fr 1fr; gap: .4rem 2rem; }
    .dvv-note { background: #f9fafb; border: 1px solid var(--dvv-line); border-radius: 6px; padding: .6rem .8rem; white-space: pre-line; overflow-wrap: anywhere; }
    .dvv-pod { border: 1px solid #bbf7d0; background: #f0fdf4; border-radius: 6px; padding: .7rem .9rem; }
    @container (max-width: 620px) {
        .dvv-strip { grid-template-columns: repeat(2, 1fr); }
        .dvv-strip > div:nth-child(3) { border-inline-start: 0; }
        .dvv-strip > div:nth-child(n+3) { border-top: 1px solid var(--dvv-line); }
        .dvv-head, .dvv-cols { grid-template-columns: 1fr; }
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
    .dlv-timeline { list-style: none; margin: 0; padding: 0; position: relative; }
    .dlv-timeline::before { content: ''; position: absolute; left: 50%; top: 0; bottom: 0; width: 1px; background: #e5e7eb; }
    .dlv-timeline li { position: relative; width: 50%; padding: 0 1.75rem 1rem 0; text-align: right; }
    .dlv-timeline li.side-r { margin-left: 50%; padding: 0 0 1rem 1.75rem; text-align: left; }
    .dlv-timeline .dot { position: absolute; top: .2rem; right: -.4rem; width: .8rem; height: .8rem; border-radius: 50%; background: #fff; border: 2px solid #9ca3af; z-index: 1; }
    .dlv-timeline .dot i { display: none; }
    .dlv-timeline li.side-r .dot { right: auto; left: -.4rem; }
    .dlv-timeline .t-mod { font-size: 11px; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; color: #6b7280; }
    .dlv-timeline .t-label { font-weight: 500; color: #1f2933; }
    .dlv-timeline .t-label a { color: #1d4ed8; text-decoration: none; }
    .dlv-timeline .t-meta { color: #6b7280; font-size: 12.5px; }
</style>
<ul class="nav nav-tabs ci-tabs mb-3" role="tablist">
    <li class="nav-item">
        <button class="nav-link active fw-semibold" data-bs-toggle="tab" data-bs-target="#dlvDetailsTab" type="button" role="tab">
            <i class="bi bi-truck me-1"></i> {{ __('Details') }}
        </button>
    </li>
    <li class="nav-item ms-auto">
        <button class="nav-link fw-semibold" data-bs-toggle="tab" data-bs-target="#dlvTimeFrameTab" type="button" role="tab"
                title="{{ __('Time Frame') }}" aria-label="{{ __('Time Frame') }}">
            <i class="bi bi-clock-history fs-5"></i>
        </button>
    </li>
</ul>
<div class="tab-content dvv">
<div class="tab-pane fade show active" id="dlvDetailsTab" role="tabpanel">

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div class="invoice-no-heading mb-0" data-no="{{ $order->row_no }}">{{ $order->row_no }}
        <span class="badge {{ $dlvInfo['class'] }} rounded-pill ms-2">{{ $dlvInfo['label'] }}</span>
    </div>
    <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3 linked-print"
            data-print-url="{{ url('operation/delivery-order/' . $order->id . '/print') }}"
            onclick="if (window.DELIVERY_ORDER && DELIVERY_ORDER.printPreview && !this.closest('#linkedDrawer')) { DELIVERY_ORDER.printPreview('{{ $order->id }}'); }">
        <i class="bi bi-printer me-1"></i> {{ __('Print') }}
    </button>
</div>

<div class="dvv-strip num">
    <div><div class="dvv-label">{{ __('Order Date') }}</div><div class="v">{{ $order->do_date?->format('d-m-Y') ?? '—' }}</div></div>
    <div>
        <div class="dvv-label">{{ __('Planned Delivery') }}</div>
        <div class="v {{ $late ? 'dv-bad' : '' }}">{{ $order->delivery_date?->format('d-m-Y') ?? '—' }}</div>
        @if($late)<div class="note dv-bad">{{ trans_choice('{1} Late by :n day|[2,*] Late by :n days', $dvLateDays, ['n' => $dvLateDays]) }}</div>@endif
    </div>
    <div>
        <div class="dvv-label">{{ __('Delivered At') }}</div>
        <div class="v {{ $order->delivered_at ? 'dv-good' : '' }}">{{ $order->delivered_at?->format('d-m-Y') ?? '—' }} @if($order->delivered_at)<small>{{ $order->delivered_at->format('H:i') }}</small>@endif</div>
    </div>
    <div>
        <div class="dvv-label">{{ __('Packages') }}</div>
        <div class="v">{{ $dvDash($order->packages) }}</div>
        @if($order->weight !== null)<div class="note">{{ number_format((float) $order->weight, 2) }} {{ __('kg') }}</div>@endif
    </div>
</div>

<div class="dvv-route">
    <div><div class="dvv-label">{{ __('Pickup Location') }}</div><div class="place">{{ $dvDash($order->pickup_location) }}</div></div>
    <div class="mid"><i class="bi bi-truck"></i><i class="bi bi-arrow-right"></i>@if($order->vehicle_no)<span dir="ltr">{{ $order->vehicle_no }}</span>@endif</div>
    <div class="end"><div class="dvv-label">{{ __('Delivery Address') }}</div><div class="place">{{ $dvDash($order->delivery_address) }}</div></div>
</div>

<div class="dvv-head">
    <div class="dvv-party">
        <div class="dvv-label">{{ __('Customer') }}</div>
        <div class="name">@if($order->customer_id)<a href="#" class="open-linked" data-type="customer" data-id="{{ $order->customer_id }}" data-title="{{ $dvCustomer }}" dir="auto">{{ $dvCustomer ?? '—' }}</a>@else — @endif</div>
        @if($order->customer?->row_no)<div>{{ $order->customer->row_no }}</div>@endif
    </div>
    <dl class="dvv-dl">
        <dt>{{ __('Job') }}</dt><dd>@if($order->job_id)<a href="#" class="open-linked" data-type="job" data-id="{{ $order->job_id }}" data-title="{{ $order->job->row_no ?? '' }}">{{ $order->job->row_no ?? '—' }}</a>@else — @endif</dd>
        <dt>{{ __('Consignee') }}</dt><dd class="{{ $order->consignee ? '' : 'empty' }}">{{ $dvDash($order->consignee) }}</dd>
        <dt>{{ __('Contact Person') }}</dt><dd class="{{ $order->contact_person ? '' : 'empty' }}">{{ $dvDash($order->contact_person) }}</dd>
        <dt>{{ __('Contact Phone') }}</dt><dd class="{{ $order->contact_phone ? '' : 'empty' }}">@if($order->contact_phone)<a href="tel:{{ $order->contact_phone }}"><span dir="ltr">{{ $order->contact_phone }}</span></a>@else — @endif</dd>
        <dt>{{ __('Status') }}</dt><dd>{{ $dlvInfo['label'] }}</dd>
    </dl>
</div>

<div class="dvv-section">
    <span class="dvv-label">{{ __('Transport') }}</span>
    <div class="dvv-cols">
        <dl class="dvv-dl">
            <dt>{{ __('Transporter') }}</dt><dd class="{{ $order->transporter ? '' : 'empty' }}">{{ $dvDash($order->transporter) }}</dd>
            <dt>{{ __('Vehicle No') }}</dt><dd class="{{ $order->vehicle_no ? '' : 'empty' }}"><span dir="ltr">{{ $dvDash($order->vehicle_no) }}</span></dd>
        </dl>
        <dl class="dvv-dl">
            <dt>{{ __('Driver') }}</dt><dd class="{{ $order->driver_name ? '' : 'empty' }}">{{ $dvDash($order->driver_name) }}</dd>
            <dt>{{ __('Driver Phone') }}</dt><dd class="{{ $order->driver_phone ? '' : 'empty' }}">@if($order->driver_phone)<a href="tel:{{ $order->driver_phone }}"><span dir="ltr">{{ $order->driver_phone }}</span></a>@else — @endif</dd>
        </dl>
    </div>
</div>

<div class="dvv-section">
    <span class="dvv-label">{{ __('Cargo') }}</span>
    <div class="dvv-cols">
        <dl class="dvv-dl">
            <dt>{{ __('Container No(s)') }}</dt><dd class="{{ $order->container_no ? '' : 'empty' }}"><span dir="ltr">{{ $dvDash($order->container_no) }}</span></dd>
        </dl>
        <dl class="dvv-dl num">
            <dt>{{ __('Packages') }}</dt><dd class="{{ $order->packages ? '' : 'empty' }}">{{ $dvDash($order->packages) }}</dd>
            <dt>{{ __('Weight (kg)') }}</dt><dd class="{{ $order->weight !== null ? '' : 'empty' }}">{{ $order->weight !== null ? number_format((float) $order->weight, 2) : '—' }}</dd>
        </dl>
    </div>
    @if($order->cargo_description)
        <div class="dvv-note mt-3"><div class="dvv-label mb-1">{{ __('Description') }}</div>{{ $order->cargo_description }}</div>
    @endif
</div>

@if($order->received_by || $order->pod_notes)
    <div class="dvv-section">
        <span class="dvv-label">{{ __('Proof of Delivery') }}</span>
        <div class="dvv-pod">
            <dl class="dvv-dl">
                <dt>{{ __('Received By') }}</dt><dd class="{{ $order->received_by ? '' : 'empty' }}">{{ $dvDash($order->received_by) }}</dd>
                @if($order->delivered_at)<dt>{{ __('Delivered At') }}</dt><dd>{{ $order->delivered_at->format('d-m-Y H:i') }}</dd>@endif
            </dl>
            @if($order->pod_notes)<div class="mt-2" style="white-space: pre-line;">{{ $order->pod_notes }}</div>@endif
        </div>
    </div>
@endif

@if($order->remarks)
    <div class="dvv-section">
        <span class="dvv-label">{{ __('Remarks') }}</span>
        <div class="dvv-note">{{ $order->remarks }}</div>
    </div>
@endif

</div>

<div class="tab-pane fade" id="dlvTimeFrameTab" role="tabpanel">
    <div class="dvv-section mt-0">
        <span class="dvv-label">{{ __('Time Frame') }}</span>
        <div class="text-muted small mb-3"><i class="bi bi-diagram-3 me-1"></i>{{ $origin }}</div>
        @php
            $sideRight = ['enquiry', 'job'];
            $modLabel = ['enquiry' => __('Enquiry'), 'quotation' => __('Quotation'), 'job' => __('Job'), 'delivery' => __('Delivery')];
        @endphp
        <ul class="dlv-timeline">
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
