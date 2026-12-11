@php
    $siStatus = [
        1 => ['label' => __('Draft'), 'class' => 'bg-warning-subtle text-warning'],
        2 => ['label' => __('Sent'), 'class' => 'bg-info-subtle text-info'],
        3 => ['label' => __('Approved'), 'class' => 'bg-success-subtle text-success'],
        4 => ['label' => __('Rejected'), 'class' => 'bg-danger-subtle text-danger'],
        5 => ['label' => __('Cancelled'), 'class' => 'bg-danger-subtle text-danger'],
        6 => ['label' => __('Converted'), 'class' => 'bg-primary-subtle text-primary'],
    ];
    $siInfo = $siStatus[(int) ($supplierInvoice->status instanceof \BackedEnum ? $supplierInvoice->status->value : $supplierInvoice->status)] ?? ['label' => __('Unknown'), 'class' => 'bg-secondary-subtle text-secondary'];
@endphp
@php
    $siGrandTop = (float) ($supplierInvoice->grand_total ?? 0);
    $siPaidTop = (float) ($supplierInvoice->paid_amount ?? 0);
    if ((int) ($supplierInvoice->status instanceof \BackedEnum ? $supplierInvoice->status->value : $supplierInvoice->status) === 3) {
        $siInfo = ($siGrandTop > 0 && $siPaidTop >= $siGrandTop) ? ['label' => __('Fully Paid'), 'class' => 'bg-success-subtle text-success']
            : ($siPaidTop > 0 ? ['label' => __('Partially Paid'), 'class' => 'bg-warning-subtle text-warning'] : ['label' => __('Unpaid'), 'class' => 'bg-danger-subtle text-danger']);
    }
@endphp
<style>
    /* Supplier invoice preview: the same quiet, document-like layout as the customer invoice preview */
    .siv { --siv-ink: #1f2933; --siv-muted: #6b7280; --siv-line: #e5e7eb; color: var(--siv-ink); font-size: 13.5px; }
    .siv .num { font-variant-numeric: tabular-nums; }
    .siv-label { font-size: 11px; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; color: var(--siv-muted); }
    .siv-section { margin-top: 1.5rem; }
    .siv-section > .siv-label { display: block; padding-bottom: .4rem; margin-bottom: .75rem; border-bottom: 1px solid var(--siv-line); }
    .siv-strip { display: grid; grid-template-columns: repeat(4, 1fr); border: 1px solid var(--siv-line); border-radius: 6px; }
    .siv-strip > div { padding: .7rem .9rem; border-inline-start: 1px solid var(--siv-line); }
    .siv-strip > div:first-child { border-inline-start: 0; }
    .siv-strip .v { font-size: 1.05rem; font-weight: 600; margin-top: .15rem; }
    .siv-strip .v small { font-size: .72rem; font-weight: 500; color: var(--siv-muted); }
    .siv-due { color: #b42318; }
    .siv-head { display: grid; grid-template-columns: 1fr 1.15fr; gap: 1.5rem; }
    .siv-from .name { font-size: 15px; font-weight: 600; margin: .2rem 0 .15rem; }
    .siv-from div { color: var(--siv-muted); line-height: 1.6; }
    .siv-from .name { color: var(--siv-ink); }
    .siv-dl { display: grid; grid-template-columns: auto 1fr; gap: .35rem 1rem; margin: 0; }
    .siv-dl dt { font-weight: 500; color: var(--siv-muted); }
    .siv-dl dd { margin: 0; text-align: end; }
    .siv-dl a { color: #1d4ed8; text-decoration: none; }
    .siv-lines { width: 100%; border-collapse: collapse; }
    .siv-lines th { font-size: 10.5px; font-weight: 600; letter-spacing: .03em; text-transform: uppercase; color: var(--siv-muted); padding: .45rem .4rem; border-bottom: 1px solid #d1d5db; vertical-align: bottom; line-height: 1.3; }
    .siv-lines td { padding: .6rem .4rem; border-bottom: 1px solid var(--siv-line); vertical-align: top; }
    .siv-lines td.text-end { white-space: nowrap; }
    .siv-lines tbody tr:last-child td { border-bottom: 0; }
    .siv-lines .sub { font-size: 12px; color: var(--siv-muted); margin-top: .1rem; }
    .siv-totals { width: 100%; max-width: 340px; margin-inline-start: auto; border-collapse: collapse; margin-top: .5rem; }
    .siv-totals td { padding: .3rem 0; }
    .siv-totals td:last-child { text-align: end; }
    .siv-totals .sep td { border-top: 1px solid #d1d5db; padding-top: .55rem; font-weight: 600; }
    .siv-totals .bal td { border-top: 2px solid var(--siv-ink); padding-top: .55rem; font-size: 15px; font-weight: 700; }
    .siv-totals .muted td { color: var(--siv-muted); font-size: 12.5px; }
    .siv-tx { width: 100%; border-collapse: collapse; }
    .siv-tx th { font-size: 11px; font-weight: 600; letter-spacing: .04em; text-transform: uppercase; color: var(--siv-muted); padding: .45rem .5rem; border-bottom: 1px solid #d1d5db; white-space: nowrap; }
    .siv-tx td { padding: .55rem .5rem; border-bottom: 1px solid var(--siv-line); vertical-align: top; }
    .siv-tx .sub { font-size: 12px; color: var(--siv-muted); }
    .siv-tag { display: inline-block; font-size: 11.5px; padding: .05rem .45rem; border-radius: 4px; background: #f3f4f6; color: #374151; }
    @media (max-width: 640px) {
        .siv-strip { grid-template-columns: repeat(2, 1fr); }
        .siv-strip > div:nth-child(3) { border-inline-start: 0; }
        .siv-strip > div:nth-child(n+3) { border-top: 1px solid var(--siv-line); }
        .siv-head { grid-template-columns: 1fr; gap: 1rem; }
    }
    #linkedDrawerBody .siv-head { grid-template-columns: 1fr; gap: 1rem; }

    /* time frame (two-sided), quiet */
    .si-timeline { list-style: none; margin: 0; padding: 0; position: relative; }
    .si-timeline::before { content: ''; position: absolute; left: 50%; top: 0; bottom: 0; width: 1px; background: #e5e7eb; }
    .si-timeline li { position: relative; width: 50%; padding: 0 1.75rem 1rem 0; text-align: right; }
    .si-timeline li.side-r { margin-left: 50%; padding: 0 0 1rem 1.75rem; text-align: left; }
    .si-timeline .dot { position: absolute; top: .2rem; right: -.4rem; width: .8rem; height: .8rem; border-radius: 50%; background: #fff; border: 2px solid #9ca3af; z-index: 1; }
    .si-timeline .dot i { display: none; }
    .si-timeline li.side-r .dot { right: auto; left: -.4rem; }
    .si-timeline .t-mod { font-size: 11px; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; color: #6b7280; }
    .si-timeline .t-label { font-weight: 500; color: #1f2933; }
    .si-timeline .t-meta { color: #6b7280; font-size: 12.5px; }

    /* drawer tabs: plain text, a thin underline on the active one */
    .ci-tabs { border-bottom: 1px solid #e5e7eb; gap: .25rem; flex-wrap: nowrap; overflow-x: auto; scrollbar-width: none; }
    .ci-tabs::-webkit-scrollbar { display: none; }
    .ci-tabs .nav-link { border: 0; border-bottom: 2px solid transparent; border-radius: 0; background: transparent; color: #6b7280; padding: .6rem .7rem; margin-bottom: -1px; white-space: nowrap; font-size: .875rem; font-weight: 500 !important; }
    .ci-tabs .nav-link i { display: none; }
    .ci-tabs .nav-item.ms-auto .nav-link i { display: inline-block; }
    .ci-tabs .nav-link:hover { color: #1f2933; }
    .ci-tabs .nav-link.active { color: #1f2933; border-bottom-color: #1f2933; }
    .ci-tabs .nav-link .badge { background: #f3f4f6 !important; color: #4b5563 !important; font-weight: 500; }
</style>
<ul class="nav nav-tabs ci-tabs mb-3" role="tablist">
    <li class="nav-item">
        <button class="nav-link active fw-semibold" data-bs-toggle="tab" data-bs-target="#siDetailsTab" type="button" role="tab">
            <i class="bi bi-receipt me-1"></i> {{ __('Details') }}
        </button>
    </li>
    <li class="nav-item">
        <button class="nav-link fw-semibold" data-bs-toggle="tab" data-bs-target="#siTransactionsTab" type="button" role="tab">
            <i class="bi bi-arrow-left-right me-1"></i> {{ __('Transactions') }}
            <span class="badge rounded-pill bg-secondary-subtle text-secondary-emphasis ms-1">{{ count($transactions) }}</span>
        </button>
    </li>
    <li class="nav-item">
        <button class="nav-link fw-semibold" data-bs-toggle="tab" data-bs-target="#siEntriesTab" type="button" role="tab">
            <i class="bi bi-cash-stack me-1"></i> {{ __('Cash Flow') }}
        </button>
    </li>
    <li class="nav-item ms-auto">
        <button class="nav-link fw-semibold" data-bs-toggle="tab" data-bs-target="#siTimeFrameTab" type="button" role="tab"
                title="{{ __('Time Frame') }}" aria-label="{{ __('Time Frame') }}">
            <i class="bi bi-clock-history fs-5"></i>
        </button>
    </li>
</ul>
<div class="tab-content siv">
<div class="tab-pane fade show active" id="siDetailsTab" role="tabpanel">
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div class="invoice-no-heading mb-0">#{{ $supplierInvoice->row_no }}
        <span class="badge {{ $siInfo['class'] }} rounded-pill px-3 py-1 fw-semibold fs-6 align-middle ms-2">{{ $siInfo['label'] }}</span>
    </div>
    <button type="button" class="btn btn-sm btn-outline-secondary linked-print"
            data-print-url="{{ url('invoice/supplier/' . $supplierInvoice->id . '/print') }}"
            onclick="if (window.SUPPLIER_INVOICE && SUPPLIER_INVOICE.printPreview) { SUPPLIER_INVOICE.printPreview('{{ $supplierInvoice->id }}'); }">
        <i class="bi bi-printer me-1"></i>{{ __('Print') }}
    </button>
</div>
@php
    $siTotal = (float) ($supplierInvoice->grand_total ?? 0);
    $siPaid = (float) ($supplierInvoice->paid_amount ?? 0);
    $siDraftPaid = (float) collect($transactions ?? [])->where('kind', 'payment')->where('status_label', 'Draft')->sum('amount');
    $siRemaining = $siTotal - $siPaid;
    $siCur = strtoupper((string) $supplierInvoice->currency);
    $siBase = strtoupper((string) (authUserCompany()?->base_currency ?: 'SAR'));
    $siDec = decimals();
    $siApproved = (int) ($supplierInvoice->status instanceof \BackedEnum ? $supplierInvoice->status->value : $supplierInvoice->status) === 3;
    $siDueRaw = $supplierInvoice->getRawOriginal('due_at');
    $siOverdue = $siApproved && $siRemaining > 0.004 && $siDueRaw && \Illuminate\Support\Carbon::parse($siDueRaw)->lt(now()->startOfDay());
    $siUnitRows = \Illuminate\Support\Facades\DB::table('units')->where(fn ($q) => $q->where('company_id', companyId())->orWhereNull('company_id'))->get(['id', 'unit_symbol', 'unit_name'])->keyBy('id');
@endphp

<div class="siv-strip num">
    <div><div class="siv-label">{{ __('Balance Due') }}</div><div class="v {{ $siOverdue ? 'siv-due' : '' }}">{{ amountFormat($siRemaining) }} <small>{{ $siCur }}</small></div></div>
    <div><div class="siv-label">{{ __('Invoice Total') }}</div><div class="v">{{ amountFormat($siTotal) }} <small>{{ $siCur }}</small></div></div>
    <div><div class="siv-label">{{ __('Paid') }}</div><div class="v">{{ amountFormat($siPaid) }} <small>{{ $siCur }}</small></div></div>
    <div><div class="siv-label">{{ __('Due Date') }}</div><div class="v {{ $siOverdue ? 'siv-due' : '' }}">{{ $supplierInvoice->due_at ?: '—' }}@if($siOverdue) <small class="siv-due">{{ __('overdue') }}</small>@endif</div></div>
</div>

<div class="siv-section siv-head">
    <div class="siv-from">
        <div class="siv-label">{{ __('From') }}</div>
        <div class="name">@if($supplierInvoice->supplier_id)<a href="#" class="open-linked text-decoration-none" style="color:inherit;border-bottom:1px dotted #9ca3af" data-type="supplier" data-id="{{ $supplierInvoice->supplier_id }}" data-title="{{ $supplierInvoice->supplier->name ?? '' }}">{{ $supplierInvoice->supplier->name ?? '-' }}</a>@else - @endif</div>
        @if($supplierInvoice->supplier?->email)<div>{{ $supplierInvoice->supplier->email }}</div>@endif
        @if($supplierInvoice->supplier?->phone)<div>{{ $supplierInvoice->supplier->phone }}</div>@endif
        @if($supplierInvoice->supplier?->vat_number)<div>{{ __('VAT No') }}: {{ $supplierInvoice->supplier->vat_number }}</div>@endif
    </div>
    <dl class="siv-dl">
        <dt>{{ __('Supplier Invoice No.') }}</dt><dd>{{ $supplierInvoice->invoice_number ?: '—' }}</dd>
        <dt>{{ __('Invoice Date') }}</dt><dd>{{ $supplierInvoice->invoice_date }}</dd>
        <dt>{{ __('Due Date') }}</dt><dd>{{ $supplierInvoice->due_at ?: '—' }}</dd>
        <dt>{{ __('Job') }}</dt><dd>@if($supplierInvoice->job_id)<a href="#" class="open-linked" data-type="job" data-id="{{ $supplierInvoice->job_id }}" data-title="{{ $supplierInvoice->job_no }}">{{ $supplierInvoice->job_no }}</a>@else{{ __('General (without job)') }}@endif</dd>
        <dt>{{ __('Currency') }}</dt><dd>{{ $siCur }}@if((float) $supplierInvoice->currency_rate != 1) · {{ __('rate') }} {{ rateFormat($supplierInvoice->currency_rate) }}@endif</dd>
        <dt>{{ __('Status') }}</dt><dd>{{ \App\Enums\SupplierInvoiceEnum::tryFrom($supplierInvoice->status)?->label() ?? '-' }}</dd>
    </dl>
</div>

<div class="siv-section">
    <span class="siv-label">{{ __('Line Items') }}</span>
    @if($supplierInvoice->supplierInvoiceSubs && $supplierInvoice->supplierInvoiceSubs->count())
        <div class="table-responsive">
            <table class="siv-lines num">
                <thead>
                <tr>
                    <th>#</th>
                    <th>{{ __('Description') }}</th>
                    <th class="text-end">{{ __('Qty') }}</th>
                    <th class="text-end">{{ __('Unit Price') }}<br><span class="fw-normal">{{ $siCur }}</span></th>
                    <th class="text-end">{{ __('Amount') }}</th>
                    <th class="text-end">{{ __('VAT') }}</th>
                    <th class="text-end">{{ __('Total (Incl. Tax)') }}</th>
                </tr>
                </thead>
                <tbody>
                @foreach($supplierInvoice->supplierInvoiceSubs as $item)
                    @php
                        $siU = $item->unit ?: (optional($siUnitRows[$item->unit_id] ?? null)->unit_symbol ?: optional($siUnitRows[$item->unit_id] ?? null)->unit_name);
                    @endphp
                    <tr>
                        <td class="text-muted">{{ $loop->iteration }}</td>
                        <td>
                            <div class="fw-medium">{{ $descriptions[$item->description_id] ?? $item->description }}</div>
                            @if($item->comment)<div class="sub">{{ $item->comment }}</div>@endif
                        </td>
                        <td class="text-end">{{ rtrim(rtrim(number_format((float) $item->quantity, 2), '0'), '.') }}@if($siU)<div class="sub">{{ $siU }}</div>@endif</td>
                        <td class="text-end">{{ number_format((float) $item->unit_price, lineDecimals()) }}</td>
                        <td class="text-end">{{ number_format((float) ($item->total ?? (float) $item->quantity * (float) $item->unit_price), lineDecimals()) }}</td>
                        <td class="text-end">{{ number_format((float) $item->tax_amount, lineDecimals()) }}<div class="sub">{{ rtrim(rtrim(number_format((float) $item->tax_percent, 2), '0'), '.') }}% · {{ vatLabel($item->tax_code ?? null) }}</div></td>
                        <td class="text-end fw-semibold">{{ number_format((float) ($item->total_with_tax ?? $item->total), lineDecimals()) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @else
        <div class="text-center py-4 text-muted">{{ __('No line items on this invoice.') }}</div>
    @endif

    <table class="siv-totals num">
        <tr><td>{{ __('Subtotal') }}</td><td>{{ amountFormat($supplierInvoice->sub_total) }}</td></tr>
        <tr><td>{{ __('VAT') }}</td><td>{{ amountFormat($supplierInvoice->tax_total) }}</td></tr>
        <tr class="sep"><td>{{ __('Total') }}</td><td>{{ amountFormat($siTotal) }} {{ $siCur }}</td></tr>
        @if($siCur !== $siBase)
            <tr class="muted"><td>{{ __('In :cur', ['cur' => $siBase]) }} <small>· {{ __('rate') }} {{ rateFormat($supplierInvoice->currency_rate) }}</small></td><td>{{ amountFormat($siTotal * (float) $supplierInvoice->currency_rate) }} {{ $siBase }}</td></tr>
        @endif
        <tr><td>{{ __('Paid') }}</td><td>{{ $siPaid > 0 ? '−' : '' }}{{ amountFormat($siPaid) }}</td></tr>
        @if($siDraftPaid > 0)
            <tr class="muted"><td>{{ __('Draft Payments') }} ({{ __('not approved yet') }})</td><td>{{ amountFormat($siDraftPaid) }}</td></tr>
        @endif
        <tr class="bal"><td>{{ __('Balance Due') }}</td><td class="{{ $siOverdue ? 'siv-due' : '' }}">{{ amountFormat($siRemaining) }} {{ $siCur }}</td></tr>
    </table>
</div>

@if($supplierInvoice->terms)
    <div class="siv-section">
        <span class="siv-label">{{ __('Terms & Conditions') }}</span>
        <p class="mb-0" style="white-space: pre-line;">{{ $supplierInvoice->terms }}</p>
    </div>
@endif

</div>

<div class="tab-pane fade" id="siTransactionsTab" role="tabpanel">
<div class="siv-section mt-0">
    <span class="siv-label">{{ __('Payments & Debit Notes') }}</span>
    <div class="table-responsive">
        <table class="siv-tx num">
            <thead>
            <tr>
                <th>{{ __('Type') }}</th>
                <th>{{ __('Reference') }}</th>
                <th class="text-end">{{ __('Amount') }}</th>
                <th>{{ __('Created by') }}</th>
                <th>{{ __('Approved by') }}</th>
                <th>{{ __('Status') }}</th>
            </tr>
            </thead>
            <tbody>
            @forelse($transactions as $tx)
                <tr>
                    <td><span class="siv-tag">{{ $tx['type'] }}</span></td>
                    <td>
                        @if(!empty($tx['id']))
                            <a href="#" class="open-linked text-primary text-decoration-none" data-type="{{ $tx['kind'] }}" data-id="{{ $tx['id'] }}" data-title="{{ $tx['reference'] }}">{{ $tx['reference'] }}</a>
                        @elseif($tx['url'])
                            <a href="{{ $tx['url'] }}" target="_blank">{{ $tx['reference'] }}</a>
                        @else
                            {{ $tx['reference'] }}
                        @endif
                    </td>
                    <td class="text-end">
                        <div>{{ amountFormat($tx['amount']) }}</div>
                        @if(!empty($tx['note']))
                            <div class="small text-{{ $tx['note_color'] ?? 'muted' }}">{{ $tx['note'] }}</div>
                        @endif
                    </td>
                    <td>
                        <div>{{ $tx['by'] ?? '—' }}</div>
                        <div class="sub">{{ $tx['created_on'] ?? $tx['date'] }}</div>
                    </td>
                    <td>
                        <div>{{ $tx['approved_by'] ?? '—' }}</div>
                        <div class="sub">{{ $tx['approved_on'] ?? '—' }}</div>
                    </td>
                    <td><span class="badge bg-{{ $tx['status_color'] }}-subtle text-{{ $tx['status_color'] }}-emphasis">{{ $tx['status_label'] }}</span></td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="text-center text-muted py-4">{{ __('No payments or debit notes recorded against this invoice yet.') }}</td>
                </tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
</div>

@include('modules.common.doc-entries', ['entrySource' => 'supplier_invoice', 'entrySourceId' => $supplierInvoice->id, 'entryPrefix' => 'si'])

<div class="tab-pane fade" id="siTimeFrameTab" role="tabpanel">
    <div class="siv-section mt-0">
        <span class="siv-label">{{ __('Time Frame') }}</span>
        <div class="text-muted small mb-3"><i class="bi bi-diagram-3 me-1"></i>{{ $origin }}</div>
        <ul class="si-timeline">
            @php
                $sideRight = ['enquiry', 'job', 'customer_invoice'];
                $modLabel = ['enquiry' => __('Enquiry'), 'quotation' => __('Quotation'), 'job' => __('Job'), 'invoice' => __('Supplier Invoice'), 'customer_invoice' => __('Customer Invoice'), 'payment' => __('Payment')];
            @endphp
            @foreach($timeline as $step)
                <li class="{{ in_array($step['module'], $sideRight) ? 'side-r' : 'side-l' }}">
                    <span class="dot"><i class="bi {{ $step['icon'] }}"></i></span>
                    <div class="t-mod">{{ $modLabel[$step['module']] ?? '' }}</div>
                    <div class="t-label">{{ $step['label'] }}@if($step['meta']) <span class="text-muted fw-normal">· {{ $step['meta'] }}</span>@endif</div>
                    <div class="t-meta">
                        {{ \Carbon\Carbon::parse($step['at'])->format('d-m-Y H:i') }}
                        @if($step['by']) &middot; {{ __('by') }} {{ $step['by'] }} @endif
                    </div>
                </li>
            @endforeach
        </ul>
        @include('modules.common._activity-history', ['extra' => [[__('Approved'), $audit['approved_by'] ?? null, $audit['approved_at'] ?? null]]])
    </div>
</div>
</div>
