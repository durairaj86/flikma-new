{{-- Cost sheet preview in the side drawer: the same Cost | Sale | GP grid and summary card as the cost sheet modal, read only --}}
@php
    $dec = decimals();
    $money = fn ($v) => number_format((float) $v, $dec);
    $qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 4), '0'), '.');
    $rate = (float) $sheet->currency_rate ?: 1.0;
    $cur = strtoupper((string) $sheet->currency);
    $vat = collect(vat())->keyBy('code');
    $taxOf = fn ($code) => $code ? ($vat[$code] ?? null) : null;
    // the modal's own figures: every amount in the sheet's currency × rate, tax per line from its tax code; an unbilled line adds its cost only
    $rows = $sheet->subs->map(function ($l) use ($rate, $taxOf) {
        // the sale after its discount (taken off before tax)
        $disc = $l->bill ? (float) $l->discount : 0.0;
        $sAmt = $l->bill ? round((float) $l->quantity * (float) $l->unit_price - $disc, 4) * $rate : 0.0;
        $cAmt = (float) $l->cost_quantity * (float) $l->cost_unit_price * $rate;
        $sTax = $taxOf($l->tax_code); $cTax = $taxOf($l->cost_tax_code);
        return ['l' => $l, 'sAmt' => $sAmt, 'disc' => $disc * $rate, 'cAmt' => $cAmt, 'sTax' => $sTax, 'cTax' => $cTax,
            'sTaxAmt' => round($sAmt * (float) ($sTax['percent'] ?? 0) / 100, 4), 'cTaxAmt' => round($cAmt * (float) ($cTax['percent'] ?? 0) / 100, 4)];
    });
    $t = ['sale' => round($rows->sum('sAmt'), 2), 'cost' => round($rows->sum('cAmt'), 2), 'sTax' => round($rows->sum('sTaxAmt'), 2), 'cTax' => round($rows->sum('cTaxAmt'), 2)];
    $gp = round($t['sale'] - $t['cost'], 2);
    $t['disc'] = round($rows->sum('disc'), 2);
    $hasDisc = $t['disc'] > 0;
@endphp
<style>
    .csv { color: #1f2933; font-size: 13px; }
    .csv .num { font-variant-numeric: tabular-nums; }
    .csv-top { display: flex; justify-content: space-between; align-items: baseline; gap: .75rem; flex-wrap: wrap; margin-bottom: .9rem; }
    .csv-top h5 { font-size: 1.15rem; font-weight: 600; margin: 0; }
    .csv-state { font-size: 12px; color: #6b7280; }
    .csv-state b { font-weight: 600; color: #1f2933; }
    .csv-fields { display: grid; grid-template-columns: repeat(4, 1fr); gap: .6rem 1rem; margin-bottom: 1rem; }
    .csv-fields label { display: block; font-size: 12px; color: #6b7280; margin-bottom: .15rem; }
    .csv-fields div > div { padding: .35rem .6rem; border: 1px solid #e2e8f0; border-radius: .4rem; background: #f8fafc; min-height: 2rem; }
    .csv-fields a { color: #1d4ed8; text-decoration: none; }

    /* the modal's grid: Cost on dark slate, Sale on indigo */
    .csv-grid { overflow-x: auto; }
    .csv-grid table { border-collapse: collapse; width: 100%; min-width: 760px; font-size: 12.5px; }
    .csv-grid th, .csv-grid td { border: 1px solid #dee2e6; padding: 5px 7px; vertical-align: top; }
    .csv-grid thead th { text-align: center; font-weight: 700; background: #fff; white-space: nowrap; }
    .csv-grid thead th.cost { background: #334155; color: #fff; }
    .csv-grid thead th.sale { background: #6366F1; color: #fff; }
    .csv-grid td.cost { background: #f1f5f9; text-align: right; }
    .csv-grid td.sale { background: #eef2ff; color: #312e81; text-align: right; }
    .csv-grid td.gp { text-align: right; font-weight: 700; white-space: nowrap; }
    .csv-grid .tax { font-size: 11.5px; color: #64748b; display: flex; justify-content: space-between; gap: 6px; white-space: nowrap; }
    .csv-grid .sub { font-size: 11.5px; color: #64748b; }
    .csv-grid tr.nobill td.sale { opacity: .45; }
    .csv-pos { color: #008000; } .csv-neg { color: #e00000; }
    [dir="rtl"] .csv-grid td.cost, [dir="rtl"] .csv-grid td.sale, [dir="rtl"] .csv-grid td.gp { text-align: left; }

    /* the modal's summary card: cost on the left half, sale on the right half */
    .csv-card { border: 1px solid #e2e8f0; border-radius: .6rem; overflow: hidden; background: #fff; max-width: 520px; margin: 1rem 0 0 auto; }
    [dir="rtl"] .csv-card { margin: 1rem auto 0 0; }
    .csv-sum-h, .csv-sum-r { display: grid; grid-template-columns: 1fr 1fr; }
    .csv-sum-h > div { padding: 5px 14px; font-size: .78rem; font-weight: 700; border-bottom: 2px solid #e5e7eb; }
    .csv-sum-h .cost { border-bottom-color: #334155; }
    .csv-sum-h .sale { text-align: right; border-bottom-color: #6366F1; }
    .csv-sum-r { border-bottom: 1px dotted #e5e7eb; font-size: .78rem; }
    .csv-sum-r .c { display: flex; justify-content: space-between; align-items: center; gap: 10px; padding: 4px 14px; }
    .csv-sum-r .c.sale { flex-direction: row-reverse; border-left: 1px solid #eef0f3; }
    .csv-sum-r .c span { color: #64748b; }
    .csv-sum-r .c b { font-variant-numeric: tabular-nums; }
    .csv-sum-r.tot .c.cost { background: #f1f5f9; }
    .csv-sum-r.tot .c.sale { background: #eef2ff; }
    .csv-sum-r.tot .c.sale b { color: #4338ca; }
    .csv-sum-r.gp { border-bottom: 0; border-top: 2px solid #e5e7eb; }
    .csv-sum-r.gp .c { grid-column: 1 / -1; padding-top: 6px; padding-bottom: 6px; }
    .csv-sum-r.gp .c span { color: #1e293b; font-weight: 700; font-size: .82rem; }
    .csv-foot { font-size: 12px; color: #6b7280; margin-top: .75rem; }
    .csv-tabs { border-bottom: 1px solid #e5e7eb; gap: .25rem; }
    .csv-tabs .nav-link { border: 0; border-bottom: 2px solid transparent; border-radius: 0; color: #6b7280; padding: .55rem .7rem; margin-bottom: -1px; font-size: .875rem; font-weight: 500; background: none; }
    .csv-tabs .nav-link.active { color: #1f2933; border-bottom-color: #1f2933; }

    /* activity + change log */
    .csv-h { font-size: 11px; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; color: #6b7280; padding-bottom: .4rem; margin: 1.5rem 0 .75rem; border-bottom: 1px solid #e5e7eb; }
    .csv-act { display: grid; grid-template-columns: repeat(3, 1fr); gap: .6rem; }
    .csv-act > div { border: 1px solid #e2e8f0; border-radius: .4rem; background: #f8fafc; padding: .5rem .7rem; }
    .csv-act label { display: block; font-size: 12px; color: #6b7280; }
    .csv-act b { display: block; font-weight: 600; }
    .csv-act small { color: #6b7280; }
    .csv-log { list-style: none; margin: 0; padding: 0; }
    .csv-log > li { padding: .6rem 0; border-bottom: 1px solid #eef0f3; }
    .csv-log > li:last-child { border-bottom: 0; }
    .csv-log .meta { font-size: 12px; color: #6b7280; }
    .csv-log .what { font-weight: 500; margin-top: .1rem; }
    .csv-log table { margin-top: .35rem; font-size: 12px; border-collapse: collapse; }
    .csv-log td { padding: .15rem .75rem .15rem 0; vertical-align: top; }
    .csv-log td:first-child { color: #6b7280; white-space: nowrap; }
    .csv-log .was { color: #9ca3af; text-decoration: line-through; }
    #linkedDrawerBody .csv-act { grid-template-columns: 1fr; }
    @media (max-width: 640px) { .csv-act { grid-template-columns: 1fr; } }

    #linkedDrawerBody .csv-fields { grid-template-columns: 1fr 1fr; }
    @media (max-width: 640px) { .csv-fields { grid-template-columns: 1fr 1fr; } }
</style>
<div class="csv">
    {{-- number + status + Print: the drawer moves this row into its header (like the invoice preview) --}}
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
        <div class="invoice-no-heading" data-no="{{ $sheet->row_no ?: '#' . $sheet->id }}" style="font-size:1.15rem;font-weight:600;margin:0;">{{ $sheet->row_no ?: '#' . $sheet->id }}<span class="badge rounded-pill ms-2 fw-semibold {{ $sheet->locked() ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' }}">{{ $sheet->locked() ? __('Invoiced') : __('Open') }}</span></div>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-sm btn-outline-secondary linked-print" data-print-url="{{ url('invoice/cost-sheets/' . $sheet->id . '/print') }}">
                <i class="bi bi-printer me-1"></i>{{ __('Print') }}
            </button>
        </div>
    </div>

    {{-- Details, and the clock tab: who did what and every change --}}
    <ul class="nav csv-tabs mb-3" role="tablist">
        <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#csDetails{{ $sheet->id }}" type="button" role="tab">{{ __('Details') }}</button></li>
        <li class="nav-item ms-auto"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#csTime{{ $sheet->id }}" type="button" role="tab" title="{{ __('Time Frame') }}" aria-label="{{ __('Time Frame') }}"><i class="bi bi-clock-history fs-5"></i></button></li>
    </ul>
    <div class="tab-content">
    <div class="tab-pane fade show active" id="csDetails{{ $sheet->id }}" role="tabpanel">

    {{-- the modal's header fields --}}
    <div class="csv-fields">
        <div><label>{{ __('Job') }}</label><div>@if($sheet->job_id)<a href="#" class="open-linked" data-type="job" data-id="{{ $sheet->job_id }}" data-title="{{ $sheet->job->row_no ?? '' }}">{{ $sheet->job->row_no ?? '—' }}</a>@else — @endif</div></div>
        <div><label>{{ __('Customer') }}</label><div>{{ $sheet->job->customer->name_en ?? '—' }}</div></div>
        <div><label>{{ __('Cost Sheet Date') }}</label><div>{{ $sheet->cost_sheet_date?->format('d-m-Y') ?? '—' }}</div></div>
        <div><label>{{ __('Currency') }} / {{ __('Ex. Rate') }}</label><div>{{ $cur }} · {{ $rate + 0 }}</div></div>
        @if($sheet->invoice)
            <div><label>{{ __('Customer Invoice') }}</label><div><a href="#" class="open-linked" data-type="invoice" data-id="{{ $sheet->invoice->id }}" data-title="{{ $sheet->invoice->row_no }}">{{ $sheet->invoice->row_no }}</a></div></div>
        @endif
        <div><label>{{ __('Updated') }}</label><div>{{ $sheet->updated_at?->format('d-m-Y H:i') }}@if($updatedBy) · {{ $updatedBy }}@endif</div></div>
    </div>

    <div class="csv-grid num">
        <table>
            <thead>
            <tr>
                <th style="width:34px">#</th>
                <th style="width:46px">{{ __('Bill') }}</th>
                <th>{{ __('Description') }}</th>
                <th>{{ __('Unit') }}</th>
                <th class="cost">{{ __('Cost') }}</th>
                <th class="cost">{{ __('Amount') }}<br>({{ $cur }})</th>
                <th class="cost">{{ __('Tax') }}</th>
                <th class="sale">{{ __('Sale') }}</th>
                @if($hasDisc)<th class="sale">{{ __('Discount') }}<br>({{ $cur }})</th>@endif
                <th class="sale">{{ __('Amount') }}<br>({{ $cur }})</th>
                <th class="sale">{{ __('Tax') }}</th>
                <th>{{ __('GP') }}</th>
            </tr>
            </thead>
            <tbody>
            @forelse($rows as $i => $r)
                @php($l = $r['l'])
                @php($lineGp = round($r['sAmt'] - $r['cAmt'], 4))
                <tr class="{{ $l->bill ? '' : 'nobill' }}">
                    <td class="text-center">{{ $i + 1 }}</td>
                    <td class="text-center">@if($l->bill)<i class="bi bi-check-square-fill text-primary" title="{{ __('Bill to customer') }}"></i>@else<i class="bi bi-square text-muted" title="{{ __('Cost only, not billed') }}"></i>@endif</td>
                    <td>
                        <div class="fw-semibold">{{ $descriptions[$l->description_id] ?? '—' }}</div>
                        @if($l->comment)<div class="sub">{{ $l->comment }}</div>@endif
                        @if($l->source_label)<div class="sub text-primary">{{ $l->source_label }}</div>@endif
                    </td>
                    <td>{{ $units[$l->unit_id] ?? '—' }}</td>
                    <td class="cost text-nowrap">{{ $qty($l->cost_quantity) }} × {{ $money($l->cost_unit_price) }}</td>
                    <td class="cost">{{ $money($r['cAmt']) }}</td>
                    <td class="cost">
                        <div class="sub text-start">{{ $r['cTax']['option'] ?? '—' }}</div>
                        <div class="tax"><span>{{ $money($r['cTaxAmt']) }}</span><span>Dr(+)</span></div>
                    </td>
                    <td class="sale text-nowrap">@if($l->bill){{ $qty($l->quantity) }} × {{ $money($l->unit_price) }}@else — @endif</td>
                    @if($hasDisc)<td class="sale">{{ (float) $l->discount ? lineAmount($l->discount) : '—' }}</td>@endif
                    <td class="sale">{{ $money($r['sAmt']) }}</td>
                    <td class="sale">
                        @if($l->bill)
                            <div class="sub text-start">{{ $r['sTax']['option'] ?? '—' }}</div>
                            <div class="tax"><span>{{ $money($r['sTaxAmt']) }}</span><span>Cr(+)</span></div>
                        @else — @endif
                    </td>
                    <td class="gp {{ $lineGp < 0 ? 'csv-neg' : 'csv-pos' }}">{{ $money($lineGp) }}</td>
                </tr>
            @empty
                <tr><td colspan="11" class="text-center text-muted py-3">{{ __('No lines.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    {{-- the modal's summary card --}}
    <div class="csv-card num">
        <div class="csv-sum-h">
            <div class="cost">{{ __('Cost') }} <small class="fw-normal text-muted">({{ $cur }})</small></div>
            <div class="sale">{{ __('Sale') }} <small class="fw-normal text-muted">({{ $cur }})</small></div>
        </div>
        @if($hasDisc)
            <div class="csv-sum-r"><div class="c cost"></div><div class="c sale"><span>{{ __('Sale Before Discount') }}</span><b>{{ $money($t['sale'] + $t['disc']) }}</b></div></div>
            <div class="csv-sum-r"><div class="c cost"></div><div class="c sale"><span>{{ __('Discount') }} <small>({{ __('before tax') }})</small></span><b>−{{ $money($t['disc']) }}</b></div></div>
            @endif
            <div class="csv-sum-r">
            <div class="c cost"><span>{{ __('Total Cost') }}</span><b>{{ $money($t['cost']) }}</b></div>
            <div class="c sale"><span>{{ __('Total Sale') }}</span><b>{{ $money($t['sale']) }}</b></div>
        </div>
        <div class="csv-sum-r">
            <div class="c cost"><span>{{ __('Cost Tax Amount') }}</span><b>{{ $money($t['cTax']) }}</b></div>
            <div class="c sale"><span>{{ __('Sale Tax Amount') }}</span><b>{{ $money($t['sTax']) }}</b></div>
        </div>
        <div class="csv-sum-r tot">
            <div class="c cost"><span>{{ __('Cost With Tax') }}</span><b>{{ $money($t['cost'] + $t['cTax']) }}</b></div>
            <div class="c sale"><span>{{ __('Sale With Tax') }}</span><b>{{ $money($t['sale'] + $t['sTax']) }}</b></div>
        </div>
        <div class="csv-sum-r">
            <div class="c cost"></div>
            <div class="c sale"><span>{{ __('Sale GP%') }}</span><b>{{ $t['sale'] ? number_format($gp / $t['sale'] * 100, 2) : '0.00' }}%</b></div>
        </div>
        <div class="csv-sum-r gp">
            <div class="c"><span>{{ __('Gross Profit') }} ({{ $cur }})</span><b class="{{ $gp < 0 ? 'csv-neg' : 'csv-pos' }}">{{ $money($gp) }}</b></div>
        </div>
    </div>
    <div class="csv-foot">{{ __('Read only. To change the cost sheet, open Invoices › Cost Sheet.') }}</div>
    </div>

    <div class="tab-pane fade" id="csTime{{ $sheet->id }}" role="tabpanel">
    {{-- who created / changed / invoiced it --}}
    <div class="csv-h mt-0">{{ __('Activity') }}</div>
    <div class="csv-act">
        <div><label>{{ __('Created') }}</label><b>{{ $activity['created'][1] ?? '—' }}</b><small>{{ $activity['created'][0]?->format('d-m-Y H:i') }}</small></div>
        <div><label>{{ __('Last updated') }}</label><b>{{ $activity['updated'][1] ?? '—' }}</b><small>{{ $activity['updated'][0]?->format('d-m-Y H:i') }}</small></div>
        <div>
            <label>{{ __('Invoiced') }}</label>
            @if($activity['invoiced'])
                <b>{{ $activity['invoiced'][1] ?? '—' }}</b><small>{{ $activity['invoiced'][0] ? \Carbon\Carbon::parse($activity['invoiced'][0])->format('d-m-Y H:i') : '' }}@if($sheet->invoice) · {{ $sheet->invoice->row_no }}@endif</small>
            @else
                <b class="fw-normal text-muted">{{ __('Not invoiced yet') }}</b>
            @endif
        </div>
    </div>

    {{-- every change, newest first --}}
    <div class="csv-h">{{ __('History') }}</div>
    @if(count($history))
        <ul class="csv-log">
            @foreach($history as $h)
                <li>
                    <div class="meta">{{ \Carbon\Carbon::parse($h['at'])->format('d-m-Y H:i') }} · {{ $h['by'] }}</div>
                    <div class="what">{{ $h['title'] }}</div>
                    @if($h['items'])
                        <table>
                            @foreach($h['items'] as $it)
                                <tr><td>{{ $it['field'] }}</td><td><span class="was">{{ $it['old'] }}</span> → {{ $it['new'] }}</td></tr>
                            @endforeach
                        </table>
                    @endif
                </li>
            @endforeach
        </ul>
    @else
        <div class="text-muted small">{{ __('No changes recorded.') }}</div>
    @endif
    </div>
    </div>
</div>
