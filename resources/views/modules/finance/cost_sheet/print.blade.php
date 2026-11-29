@php
    $dec = decimals();
    $money = fn ($v) => number_format((float) $v, $dec);
    $qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 4), '0'), '.');
    $rate = (float) $sheet->currency_rate ?: 1.0;
    $cur = strtoupper((string) $sheet->currency);
    $sum = fn ($v) => printMoney($v, $cur, $dec);   // summary rows: with the currency sign
    $company = authUserCompany();
    $vat = collect(vat())->keyBy('code');
    $pct = fn ($code) => (float) ($code ? ($vat[$code]['percent'] ?? 0) : 0);
    $rows = $sheet->subs->map(function ($l) use ($rate, $pct) {
        $d = $l->bill ? (float) $l->discount : 0.0;   // taken off the sale before tax
        $s = $l->bill ? round((float) $l->quantity * (float) $l->unit_price - $d, 4) * $rate : 0.0;
        $c = (float) $l->cost_quantity * (float) $l->cost_unit_price * $rate;
        return ['l' => $l, 's' => $s, 'd' => $d * $rate, 'c' => $c, 'sTax' => $s * $pct($l->tax_code) / 100, 'cTax' => $c * $pct($l->cost_tax_code) / 100];
    });
    $sale = round($rows->sum('s'), 2); $cost = round($rows->sum('c'), 2);
    $sTax = round($rows->sum('sTax'), 2); $cTax = round($rows->sum('cTax'), 2);
    $gp = $sale - $cost;
    $disc = round($rows->sum('d'), 2);
    $isRtl = app()->getLocale() === 'ar';
@endphp
<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ $isRtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <title>{{ __('Cost Sheet') }} {{ $sheet->row_no }}</title>
    <style>
        @page { size: A4; margin: 14mm 12mm; }
        * { box-sizing: border-box; }
        body { font-family: Arial, Helvetica, sans-serif; color: #1f2933; font-size: 12px; margin: 0; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .top { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; padding-bottom: 10px; border-bottom: 2px solid #1f2933; }
        .company { font-size: 15px; font-weight: 700; }
        .muted { color: #6b7280; }
        h1 { margin: 0; font-size: 20px; letter-spacing: .02em; }
        .doc-no { text-align: end; }
        .doc-no .no { font-size: 14px; font-weight: 700; margin-top: 2px; }
        .grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px 18px; margin: 14px 0; }
        .grid .l { font-size: 10px; text-transform: uppercase; letter-spacing: .05em; color: #6b7280; }
        .grid .v { font-weight: 600; margin-top: 1px; }
        table { width: 100%; border-collapse: collapse; }
        th { font-size: 10px; text-transform: uppercase; letter-spacing: .04em; color: #374151; text-align: start; padding: 6px 6px; border-bottom: 1px solid #1f2933; background: #f3f4f6; }
        td { padding: 6px; border-bottom: 1px solid #e5e7eb; vertical-align: top; }
        .r { text-align: end; white-space: nowrap; font-variant-numeric: tabular-nums; }
        .sub { font-size: 10.5px; color: #6b7280; }
        tr.nobill td { color: #6b7280; }
        .totals { display: flex; justify-content: flex-end; margin-top: 12px; }
        .totals table { width: 330px; }
        .totals td { border: 0; padding: 3px 6px; }
        .totals .sep td { border-top: 1px solid #d1d5db; }
        .totals .gp td { border-top: 2px solid #1f2933; font-weight: 700; font-size: 13px; padding-top: 6px; }
        .neg { color: #b42318; }
        .foot { margin-top: 22px; display: grid; grid-template-columns: repeat(3, 1fr); gap: 18px; font-size: 11px; }
        .foot .line { border-top: 1px solid #9ca3af; padding-top: 4px; margin-top: 34px; }
        .note { margin-top: 14px; font-size: 10.5px; color: #6b7280; }
    </style>
</head>
<body>
<div class="top">
    <div>
        <div class="company">{{ $company->name ?? config('app.name') }}</div>
        @if(!empty($company->vat_number))<div class="muted">{{ __('VAT No') }}: {{ $company->vat_number }}</div>@endif
        @if(!empty($company->phone) || !empty($company->email))<div class="muted">{{ trim(($company->phone ?? '') . ' · ' . ($company->email ?? ''), ' ·') }}</div>@endif
    </div>
    <div class="doc-no">
        <h1>{{ __('Cost Sheet') }}</h1>
        <div class="no">{{ $sheet->row_no ?: '#' . $sheet->id }}</div>
        <div class="muted">{{ $sheet->locked() ? __('Invoiced') . ' · ' . ($sheet->invoice->row_no ?? '') : __('Open') }}</div>
    </div>
</div>

<div class="grid">
    <div><div class="l">{{ __('Cost Sheet Date') }}</div><div class="v">{{ $sheet->cost_sheet_date?->format('d-m-Y') ?? '—' }}</div></div>
    <div><div class="l">{{ __('Job') }}</div><div class="v">{{ $sheet->job->row_no ?? '—' }}</div></div>
    <div><div class="l">{{ __('Customer') }}</div><div class="v">{{ $sheet->job->customer->name_en ?? '—' }}</div></div>
    <div><div class="l">{{ __('Currency') }} / {{ __('Ex. Rate') }}</div><div class="v">{{ $cur }} · {{ $rate + 0 }}</div></div>
</div>

<table>
    <thead>
    <tr>
        <th style="width:24px">#</th>
        <th>{{ __('Description') }}</th>
        <th>{{ __('Unit') }}</th>
        <th class="r">{{ __('Cost') }}</th>
        <th class="r">{{ __('Cost Amount') }}</th>
        <th class="r">{{ __('Sale') }}</th>
        @if($disc > 0)<th class="r">{{ __('Discount') }}</th>@endif
        <th class="r">{{ __('Sale Amount') }}</th>
        <th class="r">{{ __('GP') }}</th>
    </tr>
    </thead>
    <tbody>
    @forelse($rows as $i => $r)
        @php($l = $r['l'])
        <tr class="{{ $l->bill ? '' : 'nobill' }}">
            <td>{{ $i + 1 }}</td>
            <td>
                {{ $descriptions[$l->description_id] ?? '—' }}
                @if($l->comment)<div class="sub">{{ $l->comment }}</div>@endif
                @unless($l->bill)<div class="sub">{{ __('Cost only, not billed') }}</div>@endunless
            </td>
            <td>{{ $units[$l->unit_id] ?? '' }}</td>
            <td class="r">{{ $qty($l->cost_quantity) }} × {{ lineAmount($l->cost_unit_price) }}</td>
            <td class="r">{{ lineAmount($r['c']) }}</td>
            <td class="r">@if($l->bill){{ $qty($l->quantity) }} × {{ lineAmount($l->unit_price) }}@else — @endif</td>
            @if($disc > 0)<td class="r">{{ (float) $l->discount ? lineAmount($l->discount) : '—' }}</td>@endif
            <td class="r">{{ lineAmount($r['s']) }}</td>
            <td class="r {{ $r['s'] - $r['c'] < 0 ? 'neg' : '' }}">{{ lineAmount($r['s'] - $r['c']) }}</td>
        </tr>
    @empty
        <tr><td colspan="8" class="muted" style="text-align:center">{{ __('No lines.') }}</td></tr>
    @endforelse
    </tbody>
</table>

<div class="totals">
    <table>
        @if($disc > 0)
            <tr><td>{{ __('Sale Before Discount') }}</td><td class="r">{!! $sum($sale + $disc) !!}</td></tr>
            <tr><td>{{ __('Discount') }} <span class="muted">({{ __('before tax') }})</span></td><td class="r">−{!! $sum($disc) !!}</td></tr>
        @endif
        <tr><td>{{ __('Total Sale') }}</td><td class="r">{!! $sum($sale) !!}</td></tr>
        <tr><td>{{ __('Total Cost') }}</td><td class="r">{!! $sum($cost) !!}</td></tr>
        <tr class="sep"><td class="muted">{{ __('Sale Tax Amount') }}</td><td class="r muted">{!! $sum($sTax) !!}</td></tr>
        <tr><td class="muted">{{ __('Cost Tax Amount') }}</td><td class="r muted">{!! $sum($cTax) !!}</td></tr>
        <tr class="gp"><td>{{ __('Gross Profit') }}</td><td class="r {{ $gp < 0 ? 'neg' : '' }}">{!! $sum($gp) !!}@if($sale > 0) <span class="muted" style="font-weight:400">({{ number_format($gp / $sale * 100, 1) }}%)</span>@endif</td></tr>
    </table>
</div>

<div class="foot">
    <div><div class="line">{{ __('Prepared by') }}: {{ $activity['created'][1] ?? '' }}</div></div>
    <div><div class="line">{{ __('Checked by') }}</div></div>
    <div><div class="line">{{ __('Approved by') }}</div></div>
</div>
<div class="note">{{ __('Amounts excl. VAT. Printed :date.', ['date' => now()->format('d-m-Y H:i')]) }}</div>
</body>
</html>
