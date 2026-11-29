@php
    $v = $rate->validity();
    $vMap = [
        'active' => ['label' => __('Active'), 'class' => 'bg-success-subtle text-success'],
        'expiring' => ['label' => __('Expiring'), 'class' => 'bg-warning-subtle text-warning'],
        'expired' => ['label' => __('Expired'), 'class' => 'bg-danger-subtle text-danger'],
        'upcoming' => ['label' => __('Upcoming'), 'class' => 'bg-info-subtle text-info'],
        'inactive' => ['label' => __('Inactive'), 'class' => 'bg-secondary-subtle text-secondary'],
    ];
    $vInfo = $vMap[$v];
    $modeLabel = ['sea' => __('Sea'), 'air' => __('Air'), 'road' => __('Road')][$rate->shipment_mode] ?? $rate->shipment_mode;
    $margin = (float) $rate->sell_rate - (float) $rate->buy_rate;
    $pct = (float) $rate->sell_rate > 0 ? round($margin / (float) $rate->sell_rate * 100, 1) : 0;
    $daysLeft = $rate->valid_to ? (int) today()->diffInDays($rate->valid_to, false) : null;
    $cur = $rate->currency;
    $dec = 2;
    // "MAA - Chennai International Airport": code + name
    $place = function ($v) { $t = trim((string) $v); $i = strpos($t, ' - '); return $i ? [substr($t, 0, $i), substr($t, $i + 3)] : [$t, '']; };
    [$oCode, $oName] = $place($rate->origin);
    [$dCode, $dName] = $place($rate->destination);
    $modeIcon = ['sea' => 'bi-water', 'air' => 'bi-airplane', 'road' => 'bi-truck'][$rate->shipment_mode] ?? 'bi-box';
    $basis = __(\App\Models\Sales\RateSheet::BASIS[$rate->basis] ?? $rate->basis);
@endphp
<style>
    .rtv { --rtv-ink: #1f2933; --rtv-muted: #6b7280; --rtv-line: #e5e7eb; color: var(--rtv-ink); font-size: 13.5px; container-type: inline-size; }
    .rtv .num { font-variant-numeric: tabular-nums; }
    .rtv-label { font-size: 11px; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; color: var(--rtv-muted); }
    .rtv-strip { display: grid; grid-template-columns: repeat(4, 1fr); border: 1px solid var(--rtv-line); border-radius: 6px; }
    .rtv-strip > div { padding: .7rem .9rem; border-inline-start: 1px solid var(--rtv-line); min-width: 0; }
    .rtv-strip > div:first-child { border-inline-start: 0; }
    .rtv-strip .v { font-size: 1.05rem; font-weight: 600; margin-top: .15rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .rtv-strip .v small { font-size: .72rem; font-weight: 500; color: var(--rtv-muted); }
    .rtv-strip .note { font-size: 11.5px; color: var(--rtv-muted); }
    .rtv-good { color: #15803d !important; }
    .rtv-bad { color: #b42318 !important; }
    .rtv-warn { color: #b45309 !important; }
    .rtv-lane { margin-top: 1.4rem; display: grid; grid-template-columns: 1fr auto 1fr; align-items: start; gap: 1rem; }
    .rtv-lane .code { font-size: 18px; font-weight: 700; line-height: 1.2; }
    .rtv-lane .name { color: var(--rtv-muted); font-size: 12.5px; margin-top: .15rem; }
    .rtv-lane .end { text-align: end; }
    .rtv-lane .mid { color: var(--rtv-muted); text-align: center; padding-top: .2rem; font-size: 12px; white-space: nowrap; }
    .rtv-lane .mid i.bi-arrow-right { display: block; font-size: 1.1rem; }
    [dir="rtl"] .rtv-lane .mid i.bi-arrow-right { transform: scaleX(-1); }
    .rtv-section { margin-top: 1.5rem; }
    .rtv-section > .rtv-label { display: block; padding-bottom: .4rem; margin-bottom: .7rem; border-bottom: 1px solid var(--rtv-line); }
    .rtv-dl { display: grid; grid-template-columns: auto 1fr; gap: .4rem 1rem; margin: 0; }
    .rtv-dl dt { font-weight: 500; color: var(--rtv-muted); white-space: nowrap; }
    .rtv-dl dd { margin: 0; text-align: end; min-width: 0; overflow-wrap: break-word; }
    .rtv-dl dd.empty { color: #9ca3af; }
    .rtv-cols { display: grid; grid-template-columns: 1fr 1fr; gap: .4rem 2rem; }
    .rtv-money { width: 100%; max-width: 340px; margin-inline-start: auto; border-collapse: collapse; }
    .rtv-money td { padding: .3rem 0; }
    .rtv-money td:last-child { text-align: end; }
    .rtv-money .sep td { border-top: 1px solid #d1d5db; padding-top: .55rem; font-weight: 600; }
    .rtv-note { background: #f9fafb; border: 1px solid var(--rtv-line); border-radius: 6px; padding: .6rem .8rem; white-space: pre-line; }
    .rtv-foot { margin-top: 1.5rem; color: var(--rtv-muted); font-size: 12px; }
    @container (max-width: 560px) {
        .rtv-strip { grid-template-columns: repeat(2, 1fr); }
        .rtv-strip > div:nth-child(3) { border-inline-start: 0; }
        .rtv-strip > div:nth-child(n+3) { border-top: 1px solid var(--rtv-line); }
        .rtv-cols { grid-template-columns: 1fr; }
    }
    /* drawer tabs: plain text, a thin underline on the active one (as in the invoice drawers) */
    .ci-tabs { border-bottom: 1px solid #e5e7eb; gap: .25rem; flex-wrap: nowrap; overflow-x: auto; scrollbar-width: none; }
    .ci-tabs::-webkit-scrollbar { display: none; }
    .ci-tabs .nav-link { border: 0; border-bottom: 2px solid transparent; border-radius: 0; background: transparent; color: #6b7280; padding: .6rem .7rem; margin-bottom: -1px; white-space: nowrap; font-size: .875rem; font-weight: 500 !important; }
    .ci-tabs .nav-link i { display: none; }
    .ci-tabs .nav-item.ms-auto .nav-link i { display: inline-block; }
    .ci-tabs .nav-link:hover { color: #1f2933; }
    .ci-tabs .nav-link.active { color: #1f2933; border-bottom-color: #1f2933; }
    /* time frame: one line down the start, newest last */
    .rt-timeline { list-style: none; margin: 0; padding: 0; position: relative; }
    .rt-timeline::before { content: ''; position: absolute; inset-inline-start: .75rem; top: 0; bottom: 0; width: 2px; background: #e5e7eb; }
    .rt-timeline li { position: relative; padding-inline-start: 2.2rem; padding-bottom: .9rem; font-size: 13.5px; }
    .rt-timeline .dot { position: absolute; top: 0; inset-inline-start: 0; width: 1.5rem; height: 1.5rem; border-radius: 50%; background: #f3f4f6; color: #4b5563; display: inline-flex; align-items: center; justify-content: center; font-size: .75rem; z-index: 1; }
    .rt-timeline .t-label { font-weight: 500; color: #1f2933; }
    .rt-timeline .t-meta { color: #6b7280; font-size: 12.5px; }
</style>
<ul class="nav nav-tabs ci-tabs mb-3" role="tablist">
    <li class="nav-item">
        <button class="nav-link active fw-semibold" data-bs-toggle="tab" data-bs-target="#rtDetailsTab" type="button" role="tab">
            <i class="bi bi-tags me-1"></i> {{ __('Details') }}
        </button>
    </li>
    <li class="nav-item ms-auto">
        <button class="nav-link fw-semibold" data-bs-toggle="tab" data-bs-target="#rtTimeFrameTab" type="button" role="tab"
                title="{{ __('Time Frame') }}" aria-label="{{ __('Time Frame') }}">
            <i class="bi bi-clock-history fs-5"></i>
        </button>
    </li>
</ul>
<div class="tab-content">
<div class="tab-pane fade show active" id="rtDetailsTab" role="tabpanel">

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div class="invoice-no-heading mb-0" data-no="{{ $rate->row_no }}">{{ $rate->row_no }}
        <span class="badge {{ $vInfo['class'] }} rounded-pill ms-2">{{ $vInfo['label'] }}</span>
    </div>
</div>

<div class="rtv">
    <div class="rtv-strip">
        <div><div class="rtv-label">{{ __('Buy Rate') }}</div><div class="v num">{{ number_format((float) $rate->buy_rate, $dec) }} <small>{{ $cur }}</small></div></div>
        <div><div class="rtv-label">{{ __('Sell Rate') }}</div><div class="v num">{{ number_format((float) $rate->sell_rate, $dec) }} <small>{{ $cur }}</small></div></div>
        <div>
            <div class="rtv-label">{{ __('Margin') }}</div>
            <div class="v num {{ $margin < 0 ? 'rtv-bad' : 'rtv-good' }}">{{ number_format($margin, $dec) }} <small>{{ $cur }}</small></div>
            <div class="note">{{ $pct }}%</div>
        </div>
        <div>
            <div class="rtv-label">{{ __('Valid To') }}</div>
            <div class="v num {{ $v === 'expired' ? 'rtv-bad' : ($v === 'expiring' ? 'rtv-warn' : '') }}">{{ $rate->valid_to?->format('d-m-Y') ?? '—' }}</div>
            @if($daysLeft !== null && $v !== 'inactive')
                <div class="note {{ $daysLeft < 0 ? 'rtv-bad' : ($daysLeft <= 30 ? 'rtv-warn' : '') }}">{{ $daysLeft < 0 ? __(':n days ago', ['n' => abs($daysLeft)]) : __(':n days left', ['n' => $daysLeft]) }}</div>
            @elseif(!$rate->valid_to)
                <div class="note">{{ __('No end date') }}</div>
            @endif
        </div>
    </div>

    <div class="rtv-lane">
        <div><div class="rtv-label">{{ __('Origin') }}</div><div class="code">{{ $oCode ?: '—' }}</div>@if($oName)<div class="name">{{ $oName }}</div>@endif</div>
        <div class="mid"><i class="bi {{ $modeIcon }}"></i><i class="bi bi-arrow-right"></i>@if($rate->transit_days){{ trans_choice('{1} :n day|[2,*] :n days', (int) $rate->transit_days, ['n' => (int) $rate->transit_days]) }}@endif</div>
        <div class="end"><div class="rtv-label">{{ __('Destination') }}</div><div class="code">{{ $dCode ?: '—' }}</div>@if($dName)<div class="name">{{ $dName }}</div>@endif</div>
    </div>

    <div class="rtv-section">
        <span class="rtv-label">{{ __('Shipment') }}</span>
        <div class="rtv-cols">
            <dl class="rtv-dl">
                <dt>{{ __('Mode') }}</dt><dd>{{ $modeLabel ?: '—' }}</dd>
                <dt>{{ __('Carrier') }}</dt><dd class="{{ $rate->carrier ? '' : 'empty' }}">{{ $rate->carrier->name ?? __('Any carrier') }}</dd>
            </dl>
            <dl class="rtv-dl">
                <dt>{{ __('Container / Equipment') }}</dt><dd class="{{ $rate->container_type ? '' : 'empty' }}">{{ $rate->container_type ?: '—' }}</dd>
                <dt>{{ __('Transit Days') }}</dt><dd class="{{ $rate->transit_days ? '' : 'empty' }}">{{ $rate->transit_days ?: '—' }}</dd>
            </dl>
        </div>
    </div>

    <div class="rtv-section">
        <span class="rtv-label">{{ __('Rate') }}</span>
        <table class="rtv-money num">
            <tr><td>{{ __('Charged') }}</td><td>{{ $basis }}</td></tr>
            <tr><td>{{ __('Buy Rate') }}</td><td>{{ number_format((float) $rate->buy_rate, $dec) }} {{ $cur }}</td></tr>
            <tr><td>{{ __('Sell Rate') }}</td><td>{{ number_format((float) $rate->sell_rate, $dec) }} {{ $cur }}</td></tr>
            @if($rate->min_charge)<tr><td>{{ __('Minimum Charge') }}</td><td>{{ number_format((float) $rate->min_charge, $dec) }} {{ $cur }}</td></tr>@endif
            <tr class="sep"><td>{{ __('Margin') }}</td><td class="{{ $margin < 0 ? 'rtv-bad' : 'rtv-good' }}">{{ number_format($margin, $dec) }} {{ $cur }} ({{ $pct }}%)</td></tr>
        </table>
    </div>

    <div class="rtv-section">
        <span class="rtv-label">{{ __('Validity') }}</span>
        <dl class="rtv-dl">
            <dt>{{ __('Valid From') }}</dt><dd class="{{ $rate->valid_from ? '' : 'empty' }}">{{ $rate->valid_from?->format('d-m-Y') ?? '—' }}</dd>
            <dt>{{ __('Valid To') }}</dt><dd class="{{ $rate->valid_to ? '' : 'empty' }}">{{ $rate->valid_to?->format('d-m-Y') ?? __('No end date') }}</dd>
            <dt>{{ __('Status') }}</dt><dd>{{ $vInfo['label'] }}</dd>
        </dl>
    </div>

    @if($rate->remarks)
        <div class="rtv-section"><span class="rtv-label">{{ __('Remarks') }}</span><div class="rtv-note">{{ $rate->remarks }}</div></div>
    @endif

    <div class="rtv-foot">
        {{ __('Created') }} {{ $rate->created_at?->format('d-m-Y H:i') ?? '—' }} · {{ __('Last updated') }} {{ $rate->updated_at?->format('d-m-Y H:i') ?? '—' }}
    </div>
</div>

</div>

<div class="tab-pane fade" id="rtTimeFrameTab" role="tabpanel">
    <div class="rtv">
        <div class="rtv-label pb-2 mb-3" style="border-bottom:1px solid #e5e7eb">{{ __('Time Frame') }}</div>
        <ul class="rt-timeline">
            @foreach($timeline as $step)
                <li>
                    <span class="dot"><i class="bi {{ $step['icon'] }}"></i></span>
                    <div class="t-label">{{ $step['label'] }}@if(!empty($step['meta'])) <span class="text-muted fw-normal">· {{ $step['meta'] }}</span>@endif</div>
                    <div class="t-meta">
                        {{ \Carbon\Carbon::parse($step['at'])->format('d-m-Y H:i') }}
                        @if(!empty($step['by'])) &middot; {{ __('by') }} {{ $step['by'] }} @endif
                    </div>
                </li>
            @endforeach
        </ul>
    </div>
</div>
</div>
