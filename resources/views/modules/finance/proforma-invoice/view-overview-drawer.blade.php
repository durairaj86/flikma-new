{{-- Proforma invoice preview: the same quiet, document-like layout as the customer invoice preview --}}
@php
    $pfStatus = \App\Enums\ProformaInvoiceEnum::tryFrom((int) ($proforma->status instanceof \BackedEnum ? $proforma->status->value : $proforma->status));
    $pfCur = strtoupper((string) $proforma->currency);
    $pfDec = decimals();
    $pfGrand = (float) $proforma->grand_total;
    $pfExpiry = $proforma->getRawOriginal('expiry_at');
    $pfExpired = $pfExpiry && \Illuminate\Support\Carbon::parse($pfExpiry)->lt(now()->startOfDay());
    $pfUnits = \Illuminate\Support\Facades\DB::table('units')->where(fn ($q) => $q->where('company_id', companyId())->orWhereNull('company_id'))->get(['id', 'unit_symbol', 'unit_name'])->keyBy('id');
@endphp
<style>
    .pfv { --pfv-ink: #1f2933; --pfv-muted: #6b7280; --pfv-line: #e5e7eb; color: var(--pfv-ink); font-size: 13.5px; }
    .pfv .num { font-variant-numeric: tabular-nums; }
    .pfv-label { font-size: 11px; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; color: var(--pfv-muted); }
    .pfv-section { margin-top: 1.5rem; }
    .pfv-section > .pfv-label { display: block; padding-bottom: .4rem; margin-bottom: .75rem; border-bottom: 1px solid var(--pfv-line); }
    .pfv-strip { display: grid; grid-template-columns: repeat(3, 1fr); border: 1px solid var(--pfv-line); border-radius: 6px; }
    .pfv-strip > div { padding: .7rem .9rem; border-inline-start: 1px solid var(--pfv-line); }
    .pfv-strip > div:first-child { border-inline-start: 0; }
    .pfv-strip .v { font-size: 1.05rem; font-weight: 600; margin-top: .15rem; }
    .pfv-strip .v small { font-size: .72rem; font-weight: 500; color: var(--pfv-muted); }
    .pfv-warn { color: #b54708; }
    .pfv-head { display: grid; grid-template-columns: 1fr 1.15fr; gap: 1.5rem; }
    .pfv-to .name { font-size: 15px; font-weight: 600; margin: .2rem 0 .15rem; color: var(--pfv-ink); }
    .pfv-to div { color: var(--pfv-muted); line-height: 1.6; }
    .pfv-dl { display: grid; grid-template-columns: auto 1fr; gap: .35rem 1rem; margin: 0; }
    .pfv-dl dt { font-weight: 500; color: var(--pfv-muted); }
    .pfv-dl dd { margin: 0; text-align: end; }
    .pfv-dl a { color: #1d4ed8; text-decoration: none; }
    .pfv-lines { width: 100%; border-collapse: collapse; }
    .pfv-lines th { font-size: 10.5px; font-weight: 600; letter-spacing: .03em; text-transform: uppercase; color: var(--pfv-muted); padding: .45rem .4rem; border-bottom: 1px solid #d1d5db; vertical-align: bottom; line-height: 1.3; }
    .pfv-lines td { padding: .6rem .4rem; border-bottom: 1px solid var(--pfv-line); vertical-align: top; }
    .pfv-lines td.text-end { white-space: nowrap; }
    .pfv-lines tbody tr:last-child td { border-bottom: 0; }
    .pfv-lines .sub { font-size: 12px; color: var(--pfv-muted); margin-top: .1rem; }
    .pfv-totals { width: 100%; max-width: 340px; margin-inline-start: auto; border-collapse: collapse; margin-top: .5rem; }
    .pfv-totals td { padding: .3rem 0; }
    .pfv-totals td:last-child { text-align: end; }
    .pfv-totals .tot td { border-top: 2px solid var(--pfv-ink); padding-top: .55rem; font-size: 15px; font-weight: 700; }
    .pfv-tabs { border-bottom: 1px solid #e5e7eb; gap: .25rem; }
    .pfv-tabs .nav-link { border: 0; border-bottom: 2px solid transparent; border-radius: 0; color: #6b7280; padding: .55rem .7rem; margin-bottom: -1px; font-size: .875rem; font-weight: 500; background: none; }
    .pfv-tabs .nav-link.active { color: #1f2933; border-bottom-color: #1f2933; }
    @media (max-width: 640px) {
        .pfv-strip { grid-template-columns: 1fr 1fr; }
        .pfv-strip > div:nth-child(3) { grid-column: 1 / -1; border-inline-start: 0; border-top: 1px solid var(--pfv-line); }
        .pfv-head { grid-template-columns: 1fr; gap: 1rem; }
    }
    #linkedDrawerBody .pfv-head { grid-template-columns: 1fr; gap: 1rem; }
</style>

{{-- number + status + Print: the drawer moves this row into its header --}}
<div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
    <div class="invoice-no-heading" data-no="{{ $proforma->row_no }}" style="font-size:1rem;margin:0;">{{ $proforma->row_no }}<span class="badge rounded-pill ms-2 fw-semibold bg-secondary-subtle text-secondary">{{ $pfStatus?->label() ?? '-' }}</span></div>
    <div class="d-flex gap-2">
        <button type="button" class="btn btn-sm btn-outline-secondary linked-print" data-print-url="{{ url('invoice/proforma/' . $proforma->id . '/print') }}"
                onclick="if (window.PROFORMA_INVOICE && PROFORMA_INVOICE.printPreview && !this.closest('#linkedDrawer')) { PROFORMA_INVOICE.printPreview('{{ $proforma->id }}'); }">
            <i class="bi bi-printer me-1"></i>{{ __('Print') }}
        </button>
    </div>
</div>

<ul class="nav pfv-tabs mb-3" role="tablist">
    <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#pfDetails{{ $proforma->id }}" type="button" role="tab">{{ __('Details') }}</button></li>
    <li class="nav-item ms-auto"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#pfTime{{ $proforma->id }}" type="button" role="tab" title="{{ __('Time Frame') }}" aria-label="{{ __('Time Frame') }}"><i class="bi bi-clock-history fs-5"></i></button></li>
</ul>
<div class="tab-content pfv">
<div class="tab-pane fade show active" id="pfDetails{{ $proforma->id }}" role="tabpanel">

<div class="pfv-strip num">
    <div><div class="pfv-label">{{ __('Total') }}</div><div class="v">{{ amountFormat($pfGrand) }} <small>{{ $pfCur }}</small></div></div>
    <div><div class="pfv-label">{{ __('Date') }}</div><div class="v">{{ $proforma->posted_at ?: '—' }}</div></div>
    <div><div class="pfv-label">{{ __('Valid Until') }}</div><div class="v {{ $pfExpired ? 'pfv-warn' : '' }}">{{ $proforma->expiry_at ?: '—' }}@if($pfExpired) <small class="pfv-warn">{{ __('expired') }}</small>@endif</div></div>
</div>

<div class="pfv-section pfv-head">
    <div class="pfv-to">
        <div class="pfv-label">{{ __('Bill To') }}</div>
        <div class="name">@if($proforma->customer_id)<a href="#" class="open-linked text-decoration-none" style="color:inherit;border-bottom:1px dotted #9ca3af" data-type="customer" data-id="{{ $proforma->customer_id }}" data-title="{{ $proforma->customer->name ?? '' }}">{{ $proforma->customer->name ?? '-' }}</a>@else - @endif</div>
        @if($proforma->customer?->email)<div>{{ $proforma->customer->email }}</div>@endif
        @if($proforma->customer?->phone)<div>{{ $proforma->customer->phone }}</div>@endif
    </div>
    <dl class="pfv-dl">
        <dt>{{ __('Job') }}</dt><dd>@if($proforma->job_id)<a href="#" class="open-linked" data-type="job" data-id="{{ $proforma->job_id }}" data-title="{{ $proforma->job_no }}">{{ $proforma->job_no }}</a>@else — @endif</dd>
        <dt>{{ __('Reference No') }}</dt><dd>{{ $proforma->reference_no ?: '—' }}</dd>
        <dt>{{ __('Currency') }}</dt><dd>{{ $pfCur }}@if((float) $proforma->currency_rate != 1) · {{ __('rate') }} {{ rateFormat($proforma->currency_rate) }}@endif</dd>
        <dt>{{ __('Status') }}</dt><dd>{{ $pfStatus?->label() ?? '-' }}</dd>
    </dl>
</div>

<div class="pfv-section">
    <span class="pfv-label">{{ __('Line Items') }}</span>
    @if($proforma->proformaInvoiceSubs && $proforma->proformaInvoiceSubs->count())
        <div class="table-responsive">
            <table class="pfv-lines num">
                <thead>
                <tr>
                    <th>#</th>
                    <th>{{ __('Description') }}</th>
                    <th class="text-end">{{ __('Qty') }}</th>
                    <th class="text-end">{{ __('Unit Price') }}<br><span class="fw-normal">{{ $pfCur }}</span></th>
                    <th class="text-end">{{ __('Amount') }}</th>
                    <th class="text-end">{{ __('VAT') }}</th>
                    <th class="text-end">{{ __('Total (Incl. Tax)') }}</th>
                </tr>
                </thead>
                <tbody>
                @foreach($proforma->proformaInvoiceSubs as $item)
                    @php
                        $pfU = $item->unit ?? null ?: (optional($pfUnits[$item->unit_id ?? 0] ?? null)->unit_symbol ?: optional($pfUnits[$item->unit_id ?? 0] ?? null)->unit_name);
                    @endphp
                    <tr>
                        <td class="text-muted">{{ $loop->iteration }}</td>
                        <td>
                            <div class="fw-medium">{{ $descriptions[$item->description_id] ?? $item->description }}</div>
                            @if($item->comment)<div class="sub">{{ $item->comment }}</div>@endif
                        </td>
                        <td class="text-end">{{ rtrim(rtrim(number_format((float) $item->quantity, 2), '0'), '.') }}@if($pfU)<div class="sub">{{ $pfU }}</div>@endif</td>
                        <td class="text-end">{{ number_format($item->unit_price, lineDecimals()) }}</td>
                        <td class="text-end">{{ number_format((float) ($item->line_total ?? $item->total ?? (float) $item->quantity * (float) $item->unit_price), lineDecimals()) }}</td>
                        <td class="text-end">{{ number_format($item->tax_amount, lineDecimals()) }}<div class="sub">{{ rtrim(rtrim(number_format((float) $item->tax_percent, 2), '0'), '.') }}% · {{ vatLabel($item->tax_code ?? null) }}</div></td>
                        <td class="text-end fw-semibold">{{ number_format($item->total_with_tax ?? $item->total, lineDecimals()) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @else
        <div class="text-center py-4 text-muted">{{ __('No line items on this proforma invoice.') }}</div>
    @endif

    <table class="pfv-totals num">
        <tr><td>{{ __('Subtotal') }}</td><td>{{ amountFormat($proforma->sub_total) }}</td></tr>
        <tr><td>{{ __('VAT') }}</td><td>{{ amountFormat($proforma->tax_total) }}</td></tr>
        @if($proforma->discount > 0)<tr><td>{{ __('Discount') }}</td><td>−{{ amountFormat($proforma->discount) }}</td></tr>@endif
        @if($proforma->shipping_charge > 0)<tr><td>{{ __('Shipping Charge') }}</td><td>{{ amountFormat($proforma->shipping_charge) }}</td></tr>@endif
        <tr class="tot"><td>{{ __('Total') }}</td><td>{{ amountFormat($pfGrand) }} {{ $pfCur }}</td></tr>
    </table>
</div>

@if($proforma->notes)
    <div class="pfv-section"><span class="pfv-label">{{ __('Notes') }}</span><p class="mb-0" style="white-space: pre-line;">{{ $proforma->notes }}</p></div>
@endif
@if($proforma->terms)
    <div class="pfv-section"><span class="pfv-label">{{ __('Terms & Conditions') }}</span><p class="mb-0" style="white-space: pre-line;">{{ $proforma->terms }}</p></div>
@endif
</div>

<div class="tab-pane fade" id="pfTime{{ $proforma->id }}" role="tabpanel">
    @include('modules.common._activity-history', ['extra' => [[__('Approved'), $approvedBy, $proforma->approved_at]]])
</div>
</div>
