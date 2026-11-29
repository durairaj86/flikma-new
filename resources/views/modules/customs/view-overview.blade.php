@php
    $ccStatus = [
        'pending' => ['label' => __('Pending'), 'class' => 'bg-warning-subtle text-warning'],
        'under-process' => ['label' => __('Under Process'), 'class' => 'bg-info-subtle text-info'],
        'cleared' => ['label' => __('Cleared'), 'class' => 'bg-success-subtle text-success'],
        'on-hold' => ['label' => __('On Hold'), 'class' => 'bg-danger-subtle text-danger'],
    ];
    $key = $clearance->clearance_status ?: 'pending';
    $ccInfo = $ccStatus[$key] ?? ['label' => ucfirst($key), 'class' => 'bg-secondary-subtle text-secondary'];
    $typeLabel = ['import' => __('Import'), 'export' => __('Export'), 'transit' => __('Transit')][$clearance->type_of_clearance] ?? ($clearance->type_of_clearance ?: '—');
    $yn = fn($v) => $v ? __('Yes') : __('No');
@endphp
@php
    $ccDash = fn ($v) => ($v === null || trim((string) $v) === '') ? '—' : $v;
    $ccDec = decimals();
    $ccCost = (float) $clearance->duty_amount;
    $ccClient = (float) $clearance->duty_amount_client;
    $ccCleared = $key === 'cleared';
    // demurrage: running once its start date has passed and the goods are not cleared yet
    $ccDem = $clearance->demurrage_date ? \Illuminate\Support\Carbon::createFromFormat('d-m-Y', $clearance->demurrage_date)->startOfDay() : null;
    $ccDemRunning = $ccDem && !$ccCleared && $ccDem->lt(now()->startOfDay());
    $ccDemDays = $ccDemRunning ? (int) $ccDem->diffInDays(now()->startOfDay()) : 0;
    $ccCustomer = $job?->customer ? ($job->customer->name ?: $job->customer->name_en) : null;
    $ccDates = [
        [__('Docs Copy Received'), $clearance->doc_received],
        [__('BL Received'), $clearance->bl_receive_date],
        [__('Original Docs Received'), $clearance->original_doc_received],
        [__('Saber Certificate'), $clearance->saber_certificate_date],
        [__('Bayan Date'), $clearance->bayan_date],
        [__('D.O Date'), $clearance->do_date],
        [__('Clearance Date'), $clearance->clearance_date],
    ];
    $ccDone = collect($ccDates)->filter(fn ($d) => $d[1])->count();
@endphp
<style>
    .ccv { --ccv-ink: #1f2933; --ccv-muted: #6b7280; --ccv-line: #e5e7eb; color: var(--ccv-ink); font-size: 13.5px; container-type: inline-size; }
    .ccv .num { font-variant-numeric: tabular-nums; }
    .ccv-label { font-size: 11px; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; color: var(--ccv-muted); }
    .ccv-strip { display: grid; grid-template-columns: repeat(4, 1fr); border: 1px solid var(--ccv-line); border-radius: 6px; }
    .ccv-strip > div { padding: .7rem .9rem; border-inline-start: 1px solid var(--ccv-line); min-width: 0; }
    .ccv-strip > div:first-child { border-inline-start: 0; }
    .ccv-strip .v { font-size: 1.05rem; font-weight: 600; margin-top: .15rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .ccv-strip .v small { font-size: .72rem; font-weight: 500; color: var(--ccv-muted); }
    .ccv-strip .note { font-size: 11.5px; color: var(--ccv-muted); }
    .ccv-bad { color: #b42318 !important; }
    .ccv-head { display: grid; grid-template-columns: 1fr 1.15fr; gap: 1.5rem; margin-top: 1.4rem; }
    .ccv-party .name { font-size: 15px; font-weight: 600; margin: .2rem 0 .15rem; }
    .ccv-party .name a { color: inherit; text-decoration: none; border-bottom: 1px dotted #9ca3af; }
    .ccv-party div { color: var(--ccv-muted); line-height: 1.6; }
    .ccv-party .name { color: var(--ccv-ink); }
    .ccv-section { margin-top: 1.5rem; }
    .ccv-section > .ccv-label { display: block; padding-bottom: .4rem; margin-bottom: .7rem; border-bottom: 1px solid var(--ccv-line); }
    .ccv-section > .ccv-label .cnt { float: inline-end; font-weight: 500; letter-spacing: 0; text-transform: none; }
    .ccv-dl { display: grid; grid-template-columns: auto 1fr; gap: .4rem 1rem; margin: 0; }
    .ccv-dl dt { font-weight: 500; color: var(--ccv-muted); white-space: nowrap; }
    .ccv-dl dd { margin: 0; text-align: end; min-width: 0; overflow-wrap: break-word; }
    .ccv-dl dd.empty { color: #9ca3af; }
    .ccv-dl a { color: #1d4ed8; text-decoration: none; }
    .ccv-cols { display: grid; grid-template-columns: 1fr 1fr; gap: .4rem 2rem; }
    .ccv-flag { display: inline-flex; align-items: center; gap: .3rem; }
    .ccv-flag i { font-size: .9rem; }
    .ccv-flag.on { color: #b45309; }
    .ccv-dates { width: 100%; border-collapse: collapse; }
    .ccv-dates td { padding: .45rem 0; border-bottom: 1px solid var(--ccv-line); }
    .ccv-dates tr:last-child td { border-bottom: 0; }
    .ccv-dates td:first-child { color: var(--ccv-muted); font-weight: 500; }
    .ccv-dates td:last-child { text-align: end; }
    .ccv-dates .tick { color: #16a34a; margin-inline-end: .35rem; }
    .ccv-dates .wait { color: #d1d5db; margin-inline-end: .35rem; }
    .ccv-duty { width: 100%; max-width: 340px; margin-inline-start: auto; border-collapse: collapse; }
    .ccv-duty td { padding: .3rem 0; }
    .ccv-duty td:last-child { text-align: end; }
    .ccv-duty .sep td { border-top: 1px solid #d1d5db; padding-top: .55rem; font-weight: 600; }
    .ccv-note { background: #f9fafb; border: 1px solid var(--ccv-line); border-radius: 6px; padding: .6rem .8rem; white-space: pre-line; }
    .ccv-note + .ccv-note { margin-top: .5rem; }
    .ccv-foot { margin-top: 1.5rem; color: var(--ccv-muted); font-size: 12px; }
    @container (max-width: 620px) {
        .ccv-strip { grid-template-columns: repeat(2, 1fr); }
        .ccv-strip > div:nth-child(3) { border-inline-start: 0; }
        .ccv-strip > div:nth-child(n+3) { border-top: 1px solid var(--ccv-line); }
        .ccv-head, .ccv-cols { grid-template-columns: 1fr; }
    }
    /* drawer tabs: plain text, a thin underline on the active one (as in the invoice drawers) */
    .ci-tabs { border-bottom: 1px solid #e5e7eb; gap: .25rem; flex-wrap: nowrap; overflow-x: auto; scrollbar-width: none; }
    .ci-tabs::-webkit-scrollbar { display: none; }
    .ci-tabs .nav-link { border: 0; border-bottom: 2px solid transparent; border-radius: 0; background: transparent; color: #6b7280; padding: .6rem .7rem; margin-bottom: -1px; white-space: nowrap; font-size: .875rem; font-weight: 500 !important; }
    .ci-tabs .nav-link i { display: none; }
    .ci-tabs .nav-item.ms-auto .nav-link i { display: inline-block; }
    .ci-tabs .nav-link:hover { color: #1f2933; }
    .ci-tabs .nav-link.active { color: #1f2933; border-bottom-color: #1f2933; }
    /* two-sided time frame: Enquiry / Job on the right, Quotation / Customs on the left */
    .cc-timeline { list-style: none; margin: 0; padding: 0; position: relative; }
    .cc-timeline::before { content: ''; position: absolute; left: 50%; top: 0; bottom: 0; width: 2px; margin-left: -1px; background: #e2e8f0; }
    .cc-timeline li { position: relative; width: 50%; padding: 0 2rem .9rem 0; font-size: 13.5px; text-align: right; }
    .cc-timeline li.side-r { margin-left: 50%; padding: 0 0 .9rem 2rem; text-align: left; }
    .cc-timeline .dot { position: absolute; top: 0; right: -.75rem; width: 1.5rem; height: 1.5rem; border-radius: 50%; background: #e7f0fe; color: #0d6efd; display: inline-flex; align-items: center; justify-content: center; font-size: .75rem; z-index: 1; }
    .cc-timeline li.side-r .dot { right: auto; left: -.75rem; }
    .cc-timeline .t-mod { display: inline-block; font-size: 10.5px; text-transform: uppercase; letter-spacing: .04em; color: #0d6efd; background: #e7f0fe; border-radius: 10px; padding: 0 .5rem; margin-bottom: .15rem; }
    .cc-timeline .t-label { font-weight: 600; color: #0f172a; }
    .cc-timeline .t-meta { color: #64748b; font-size: 12.5px; }
</style>
<ul class="nav nav-tabs ci-tabs mb-3" role="tablist">
    <li class="nav-item">
        <button class="nav-link active fw-semibold" data-bs-toggle="tab" data-bs-target="#ccDetailsTab" type="button" role="tab">
            <i class="bi bi-shield-check me-1"></i> {{ __('Details') }}
        </button>
    </li>
    <li class="nav-item ms-auto">
        <button class="nav-link fw-semibold" data-bs-toggle="tab" data-bs-target="#ccTimeFrameTab" type="button" role="tab"
                title="{{ __('Time Frame') }}" aria-label="{{ __('Time Frame') }}">
            <i class="bi bi-clock-history fs-5"></i>
        </button>
    </li>
</ul>
<div class="tab-content">
<div class="tab-pane fade show active" id="ccDetailsTab" role="tabpanel">

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div class="invoice-no-heading mb-0" data-no="{{ $job->row_no ?? '' }}">{{ $job->row_no ?? '-' }}
        <span class="badge {{ $ccInfo['class'] }} rounded-pill ms-2">{{ $ccInfo['label'] }}</span>
    </div>
</div>

<div class="ccv">
    <div class="ccv-strip">
        <div><div class="ccv-label">{{ __('Type of Clearance') }}</div><div class="v">{{ $typeLabel }}</div></div>
        <div><div class="ccv-label">{{ __('Port of Clearance') }}</div><div class="v">{{ $clearance->port_clearance ? ucfirst($clearance->port_clearance) : '—' }}</div></div>
        <div>
            <div class="ccv-label">{{ __('Clearance Date') }}</div>
            <div class="v num">{{ $clearance->clearance_date ?: '—' }}</div>
            @if(!$clearance->clearance_date)<div class="note">{{ __(':done of :all steps done', ['done' => $ccDone, 'all' => count($ccDates)]) }}</div>@endif
        </div>
        <div>
            <div class="ccv-label">{{ __('Demurrage Starts') }}</div>
            <div class="v num {{ $ccDemRunning ? 'ccv-bad' : '' }}">{{ $clearance->demurrage_date ?: '—' }}</div>
            @if($ccDemRunning)<div class="note ccv-bad">{{ trans_choice('{1} Running for :n day|[2,*] Running for :n days', $ccDemDays, ['n' => $ccDemDays]) }}</div>@endif
        </div>
    </div>

    <div class="ccv-head">
        <div class="ccv-party">
            <div class="ccv-label">{{ __('Customer') }}</div>
            <div class="name">@if($job && $job->customer_id)<a href="#" class="open-linked" data-type="customer" data-id="{{ $job->customer_id }}" data-title="{{ $ccCustomer }}">{{ $ccCustomer ?? '—' }}</a>@else — @endif</div>
            @if($job?->customer?->row_no)<div>{{ $job->customer->row_no }}</div>@endif
        </div>
        <dl class="ccv-dl">
            <dt>{{ __('Job') }}</dt><dd>@if($job)<a href="#" class="open-linked" data-type="job" data-id="{{ $job->id }}" data-title="{{ $job->row_no }}">{{ $job->row_no }}</a>@else — @endif</dd>
            <dt>{{ __('Customs Broker') }}</dt><dd class="{{ $clearance->customs_broker ? '' : 'empty' }}">{{ $ccDash($clearance->customs_broker) }}</dd>
        </dl>
    </div>

    <div class="ccv-section">
        <span class="ccv-label">{{ __('Declaration') }}</span>
        <div class="ccv-cols">
            <dl class="ccv-dl">
                <dt>{{ __('Declaration No') }}</dt><dd class="{{ $clearance->declaration_no ? '' : 'empty' }}"><span dir="ltr">{{ $ccDash($clearance->declaration_no) }}</span></dd>
                <dt>{{ __('Bayan No') }}</dt><dd class="{{ $clearance->bayan_no ? '' : 'empty' }}"><span dir="ltr">{{ $ccDash($clearance->bayan_no) }}</span></dd>
                <dt>{{ __('HS Code') }}</dt><dd class="{{ $clearance->hs_code ? '' : 'empty' }}"><span dir="ltr">{{ $ccDash($clearance->hs_code) }}</span></dd>
            </dl>
            <dl class="ccv-dl">
                <dt>{{ __('D.O No') }}</dt><dd class="{{ $clearance->do_no ? '' : 'empty' }}"><span dir="ltr">{{ $ccDash($clearance->do_no) }}</span></dd>
                <dt>{{ __('Lab Clearance') }}</dt><dd><span class="ccv-flag {{ $clearance->lab_clearance ? 'on' : '' }}"><i class="bi {{ $clearance->lab_clearance ? 'bi-exclamation-circle' : 'bi-dash-circle text-muted' }}"></i>{{ $yn($clearance->lab_clearance) }}</span></dd>
                <dt>{{ __('Inspection') }}</dt><dd><span class="ccv-flag {{ $clearance->inspection ? 'on' : '' }}"><i class="bi {{ $clearance->inspection ? 'bi-exclamation-circle' : 'bi-dash-circle text-muted' }}"></i>{{ $yn($clearance->inspection) }}</span></dd>
            </dl>
        </div>
    </div>

    <div class="ccv-section">
        <span class="ccv-label">{{ __('Documents & Dates') }}<span class="cnt">{{ __(':done of :all', ['done' => $ccDone, 'all' => count($ccDates)]) }}</span></span>
        <table class="ccv-dates">
            @foreach($ccDates as [$ccLbl, $ccVal])
                <tr>
                    <td><i class="bi {{ $ccVal ? 'bi-check-circle-fill tick' : 'bi-circle wait' }}"></i>{{ $ccLbl }}</td>
                    <td class="num {{ $ccVal ? '' : 'text-muted' }}">{{ $ccVal ?: '—' }}</td>
                </tr>
            @endforeach
        </table>
    </div>

    <div class="ccv-section">
        <span class="ccv-label">{{ __('Duty') }}</span>
        <table class="ccv-duty num">
            <tr><td>{{ __('Duty Amount (Our Cost)') }}</td><td>{{ number_format($ccCost, $ccDec) }}</td></tr>
            <tr><td>{{ __('Duty Amount (Client)') }}</td><td>{{ number_format($ccClient, $ccDec) }}</td></tr>
            <tr class="sep"><td>{{ __('Difference') }}</td><td class="{{ $ccClient - $ccCost < 0 ? 'ccv-bad' : '' }}">{{ number_format($ccClient - $ccCost, $ccDec) }}</td></tr>
        </table>
    </div>

    @if($clearance->clearance_remarks || $clearance->do_remarks)
        <div class="ccv-section">
            <span class="ccv-label">{{ __('Remarks') }}</span>
            @if($clearance->clearance_remarks)<div class="ccv-note"><div class="ccv-label mb-1">{{ __('Clearance') }}</div>{{ $clearance->clearance_remarks }}</div>@endif
            @if($clearance->do_remarks)<div class="ccv-note"><div class="ccv-label mb-1">{{ __('D.O') }}</div>{{ $clearance->do_remarks }}</div>@endif
        </div>
    @endif

    <div class="ccv-foot">
        {{ __('Created') }} {{ $clearance->created_at?->format('d-m-Y H:i') ?? '—' }} · {{ __('Last updated') }} {{ $clearance->updated_at?->format('d-m-Y H:i') ?? '—' }}
    </div>
</div>

</div>

<div class="tab-pane fade" id="ccTimeFrameTab" role="tabpanel">
    <div class="ccv">
        <div class="ccv-label pb-2 mb-2" style="border-bottom:1px solid #e5e7eb">{{ __('Time Frame') }}</div>
        <div class="text-muted small mb-3"><i class="bi bi-diagram-3 me-1"></i>{{ $origin }}</div>
        @php
            $sideRight = ['enquiry', 'job'];
            $modLabel = ['enquiry' => __('Enquiry'), 'quotation' => __('Quotation'), 'job' => __('Job'), 'customs' => __('Customs')];
        @endphp
        <ul class="cc-timeline">
            @foreach($timeline as $step)
                <li class="{{ in_array($step['module'], $sideRight) ? 'side-r' : 'side-l' }}">
                    <span class="dot"><i class="bi {{ $step['icon'] }}"></i></span>
                    <div class="t-mod">{{ $modLabel[$step['module']] ?? '' }}</div>
                    <div class="t-label">@if(!empty($step['link']))<a href="#" class="open-linked text-primary text-decoration-none" data-type="{{ $step['link'][0] }}" data-id="{{ $step['link'][1] }}" data-title="{{ $step['link'][2] }}">{{ $step['label'] }}</a>@else{{ $step['label'] }}@endif @if($step['meta'])<span class="text-muted fw-normal">· {{ $step['meta'] }}</span>@endif</div>
                    <div class="t-meta">{{ \Carbon\Carbon::parse($step['at'])->format('d-m-Y') }}</div>
                </li>
            @endforeach
        </ul>
    </div>
</div>
</div>
