<style>
    /* Invoice preview: a quiet, document-like layout (hairline rules, small uppercase labels, tabular figures) */
    .civ { --civ-ink: #1f2933; --civ-muted: #6b7280; --civ-line: #e5e7eb; --civ-soft: #f9fafb; color: var(--civ-ink); font-size: 13.5px; }
    .civ .civ-num { font-variant-numeric: tabular-nums; }
    .civ-label { font-size: 11px; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; color: var(--civ-muted); }
    .civ-section { margin-top: 1.5rem; }
    .civ-section > .civ-label { display: block; padding-bottom: .4rem; margin-bottom: .75rem; border-bottom: 1px solid var(--civ-line); }

    /* summary strip */
    .civ-strip { display: grid; grid-template-columns: repeat(4, 1fr); border: 1px solid var(--civ-line); border-radius: 6px; margin-top: .25rem; }
    .civ-strip > div { padding: .7rem .9rem; border-inline-start: 1px solid var(--civ-line); }
    .civ-strip > div:first-child { border-inline-start: 0; }
    .civ-strip .civ-v { font-size: 1.05rem; font-weight: 600; margin-top: .15rem; }
    .civ-strip .civ-v small { font-size: .72rem; font-weight: 500; color: var(--civ-muted); }
    .civ-due { color: #b42318; }

    /* bill to + details */
    .civ-head { display: grid; grid-template-columns: 1fr 1.15fr; gap: 1.5rem; }
    .civ-billto .civ-name { font-size: 15px; font-weight: 600; margin: .2rem 0 .15rem; }
    .civ-billto .civ-name a { color: var(--civ-ink); text-decoration: none; border-bottom: 1px dotted #9ca3af; }
    .civ-billto .civ-name a:hover { color: #1d4ed8; border-bottom-color: #1d4ed8; }
    .civ-billto div { color: var(--civ-muted); line-height: 1.6; }
    .civ-dl { display: grid; grid-template-columns: auto 1fr; gap: .35rem 1rem; margin: 0; }
    .civ-dl dt { font-weight: 500; color: var(--civ-muted); }
    .civ-dl dd { margin: 0; text-align: end; }
    .civ-dl a { color: #1d4ed8; text-decoration: none; }
    .civ-dl a:hover { text-decoration: underline; }

    /* profit line */
    .civ-profit { display: flex; flex-wrap: wrap; gap: .4rem 1.5rem; padding: .55rem .9rem; background: var(--civ-soft); border: 1px solid var(--civ-line); border-radius: 6px; margin-top: 1rem; }
    .civ-profit span { color: var(--civ-muted); }
    .civ-profit b { font-weight: 600; color: var(--civ-ink); margin-inline-start: .3rem; }
    .civ-profit b.civ-neg { color: #b42318; }

    /* lines */
    .civ-lines { width: 100%; border-collapse: collapse; }
    /* headers may wrap so the table fits the drawer without a sideways scroll */
    .civ-lines th { font-size: 10.5px; font-weight: 600; letter-spacing: .03em; text-transform: uppercase; color: var(--civ-muted); padding: .45rem .4rem; border-bottom: 1px solid #d1d5db; vertical-align: bottom; line-height: 1.3; background: none; }
    .civ-lines td { padding: .6rem .4rem; border-bottom: 1px solid var(--civ-line); vertical-align: top; }
    .civ-lines td.text-end { white-space: nowrap; }
    .civ-lines .civ-sub { white-space: nowrap; }
    .civ-lines tbody tr:last-child td { border-bottom: 0; }
    .civ-lines .civ-desc { font-weight: 500; }
    .civ-lines .civ-sub { font-size: 12px; color: var(--civ-muted); margin-top: .1rem; }
    .civ-lines .civ-src { font-size: 11.5px; color: var(--civ-muted); }
    .civ-lines .civ-src i { margin-inline-end: .25rem; }
    .civ-lines .civ-neg { color: #b42318; }

    /* totals */
    .civ-totals { width: 100%; max-width: 340px; margin-inline-start: auto; border-collapse: collapse; margin-top: .5rem; }
    .civ-totals td { padding: .3rem 0; }
    .civ-totals td:last-child { text-align: end; }
    .civ-totals .civ-sep td { border-top: 1px solid #d1d5db; padding-top: .55rem; }
    .civ-totals .civ-strong td { font-weight: 600; }
    .civ-totals .civ-balance td { border-top: 2px solid var(--civ-ink); padding-top: .55rem; font-size: 15px; font-weight: 700; }
    .civ-note { font-size: 12.5px; color: #1e40af; background: #eff6ff; border: 1px solid #dbeafe; border-radius: 6px; padding: .5rem .75rem; margin-top: .75rem; }

    /* activity + change log */
    .civ-act { display: grid; grid-template-columns: repeat(3, 1fr); gap: .6rem; }
    .civ-act > div { border: 1px solid var(--civ-line); border-radius: 6px; padding: .5rem .7rem; }
    .civ-act label { display: block; font-size: 12px; color: var(--civ-muted); }
    .civ-act b { display: block; font-weight: 600; }
    .civ-act small { color: var(--civ-muted); }
    .civ-log { list-style: none; margin: 0; padding: 0; }
    .civ-log > li { padding: .6rem 0; border-bottom: 1px solid var(--civ-line); }
    .civ-log > li:last-child { border-bottom: 0; }
    .civ-log .civ-what { font-weight: 500; margin-top: .1rem; }
    .civ-log table { margin-top: .35rem; font-size: 12px; border-collapse: collapse; }
    .civ-log td { padding: .15rem .75rem .15rem 0; vertical-align: top; }
    .civ-log td:first-child { color: var(--civ-muted); white-space: nowrap; }
    .civ-was { color: #9ca3af; text-decoration: line-through; }
    #linkedDrawerBody .civ-act { grid-template-columns: 1fr; }

    /* transactions */
    .civ-tx { width: 100%; border-collapse: collapse; }
    .civ-tx th { font-size: 11px; font-weight: 600; letter-spacing: .04em; text-transform: uppercase; color: var(--civ-muted); padding: .45rem .5rem; border-bottom: 1px solid #d1d5db; white-space: nowrap; }
    .civ-tx td { padding: .55rem .5rem; border-bottom: 1px solid var(--civ-line); vertical-align: top; }
    .civ-tx .civ-sub { font-size: 12px; color: var(--civ-muted); }
    .civ-tag { display: inline-block; font-size: 11.5px; padding: .05rem .45rem; border-radius: 4px; background: #f3f4f6; color: #374151; }

    @media (max-width: 640px) {
        .civ-strip { grid-template-columns: repeat(2, 1fr); }
        .civ-strip > div:nth-child(3) { border-inline-start: 0; border-top: 1px solid var(--civ-line); }
        .civ-strip > div:nth-child(4) { border-top: 1px solid var(--civ-line); }
        .civ-head { grid-template-columns: 1fr; gap: 1rem; }
        .civ-act { grid-template-columns: 1fr; }
    }
    #linkedDrawerBody .civ-head { grid-template-columns: 1fr; gap: 1rem; }

    /* time frame (two-sided), in the same quiet colours */
    .ci-timeline { list-style: none; margin: 0; padding: 0; position: relative; }
    .ci-timeline::before { content: ''; position: absolute; left: 50%; top: 0; bottom: 0; width: 1px; background: #e5e7eb; }
    .ci-timeline li { position: relative; width: 50%; padding: 0 1.75rem 1rem 0; text-align: right; }
    .ci-timeline li.side-r { margin-left: 50%; padding: 0 0 1rem 1.75rem; text-align: left; }
    .ci-timeline .dot { position: absolute; top: .2rem; right: -.4rem; width: .8rem; height: .8rem; border-radius: 50%; background: #fff; border: 2px solid #9ca3af; z-index: 1; }
    .ci-timeline .dot i { display: none; }
    .ci-timeline li.side-r .dot { right: auto; left: -.4rem; }
    .ci-timeline .t-mod { font-size: 11px; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; color: #6b7280; }
    .ci-timeline .t-label { font-weight: 500; color: #1f2933; }
    .ci-timeline .t-meta { color: #6b7280; font-size: 12.5px; }

    /* drawer tabs: plain text, a thin underline on the active one */
    .ci-tabs { border-bottom: 1px solid #e5e7eb; gap: .25rem; flex-wrap: nowrap; overflow-x: auto; scrollbar-width: none; }
    .ci-tabs::-webkit-scrollbar { display: none; }
    .ci-tabs .nav-link { border: 0; border-bottom: 2px solid transparent; border-radius: 0; background: transparent; color: #6b7280; padding: .6rem .7rem; margin-bottom: -1px; white-space: nowrap; font-size: .875rem; font-weight: 500 !important; }
    .ci-tabs .nav-link i { display: none; }
    .ci-tabs .nav-link:hover { color: #1f2933; }
    .ci-tabs .nav-link.active { color: #1f2933; border-bottom-color: #1f2933; }
    .ci-tabs .nav-link .badge { background: #f3f4f6 !important; color: #4b5563 !important; font-weight: 500; }
    .ci-tabs .nav-item.ms-auto .nav-link i { display: inline-block; }
</style>
<ul class="nav nav-tabs ci-tabs mb-3" role="tablist">
    <li class="nav-item">
        <button class="nav-link active fw-semibold" data-bs-toggle="tab" data-bs-target="#ciDetailsTab" type="button" role="tab">
            <i class="bi bi-receipt me-1"></i> {{ __('Details') }}
        </button>
    </li>
    <li class="nav-item">
        <button class="nav-link fw-semibold" data-bs-toggle="tab" data-bs-target="#ciTransactionsTab" type="button" role="tab">
            <i class="bi bi-arrow-left-right me-1"></i> {{ __('Transactions') }}
            <span class="badge rounded-pill bg-secondary-subtle text-secondary-emphasis ms-1">{{ count($transactions) }}</span>
        </button>
    </li>
    @if($customerInvoice->terms)
    <li class="nav-item">
        <button class="nav-link fw-semibold" data-bs-toggle="tab" data-bs-target="#ciTermsTab" type="button" role="tab">
            <i class="bi bi-file-earmark-text me-1"></i> {{ __('Terms & Conditions') }}
        </button>
    </li>
    @endif
    <li class="nav-item">
        <button class="nav-link fw-semibold" data-bs-toggle="tab" data-bs-target="#ciEntriesTab" type="button" role="tab">
            <i class="bi bi-cash-stack me-1"></i> {{ __('Cash Flow') }}
        </button>
    </li>
    <li class="nav-item ms-auto">
        <button class="nav-link fw-semibold" data-bs-toggle="tab" data-bs-target="#ciTimeFrameTab" type="button" role="tab"
                title="{{ __('Time Frame') }}" aria-label="{{ __('Time Frame') }}">
            <i class="bi bi-clock-history fs-5"></i>
        </button>
    </li>
</ul>
<div class="tab-content civ">
<div class="tab-pane fade show active" id="ciDetailsTab" role="tabpanel">
@php
    $ciBalance = (float) $customerInvoice->grand_total - (float) ($customerInvoice->paid_amount ?? 0);
    $ciApproved = (int) $customerInvoice->status === 3;
    $ciGrandTop = (float) $customerInvoice->grand_total;
    $ciPaidTop = (float) ($customerInvoice->paid_amount ?? 0);
    if ($ciApproved) {
        $ciChip = ($ciGrandTop > 0 && $ciPaidTop >= $ciGrandTop) ? [__('Fully Paid'), 'bg-success-subtle text-success']
            : ($ciPaidTop > 0 ? [__('Partially Paid'), 'bg-warning-subtle text-warning'] : [__('Unpaid'), 'bg-danger-subtle text-danger']);
    } else {
        $ciChip = [\App\Enums\CustomerInvoiceEnum::tryFrom((int) $customerInvoice->status)?->label() ?? '-', (int) $customerInvoice->status === 1 ? 'bg-warning-subtle text-warning' : 'bg-danger-subtle text-danger'];
    }
    $ciHasDisc = $customerInvoice->customerInvoiceSubs->contains(fn ($l) => (float) $l->discount > 0);
@endphp
<div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
    <div class="invoice-no-heading" data-no="{{ $customerInvoice->row_no }}">{{ docNumber($customerInvoice, '#') }}<span class="badge {{ $ciChip[1] }} rounded-pill px-3 py-1 fw-semibold fs-6 align-middle ms-2">{{ $ciChip[0] }}</span></div>
    {{-- Print (any status); Collection opens the Collection form for this invoice; Credit Note opens the New Credit Note form for it --}}
    <div class="d-flex gap-2">
        <button type="button" class="btn btn-sm btn-outline-secondary linked-print"
                data-print-url="{{ url('invoice/customer/' . $customerInvoice->id . '/print') }}"
                onclick="if (window.CUSTOMER_INVOICE && CUSTOMER_INVOICE.printPreview) { CUSTOMER_INVOICE.printPreview('{{ $customerInvoice->id }}'); }">
            <i class="bi bi-printer me-1"></i>{{ __('Print') }}
        </button>
        @if((int) $customerInvoice->status === 1)
            @if(userCan('finances', 'edit'))
            <button type="button" class="btn btn-sm btn-success" onclick="CUSTOMER_INVOICE.drawerApprove('{{ $customerInvoice->id }}')">
                <i class="bi bi-check-circle me-1"></i>{{ __('Mark as Approved') }}
            </button>
            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="CUSTOMER_INVOICE.drawerEdit('{{ $customerInvoice->id }}')">
                <i class="bi bi-pencil-square me-1"></i>{{ __('Edit') }}
            </button>
            @endif
            @if(userCan('finances', 'delete'))
            <button type="button" class="btn btn-sm btn-outline-danger" onclick="CUSTOMER_INVOICE.drawerDelete('{{ $customerInvoice->id }}', @js($customerInvoice->row_no))">
                <i class="bi bi-trash3 me-1"></i>{{ __('Delete') }}
            </button>
            @endif
        @endif
        @if($ciApproved)
            @if($ciBalance > 0)
                <button type="button" class="btn btn-sm btn-success" onclick="CUSTOMER_INVOICE.recordPayment('{{ $customerInvoice->id }}')">
                    <i class="bi bi-cash-coin me-1"></i>{{ __('Collection') }}
                </button>
            @endif
            <button type="button" class="btn btn-sm btn-outline-danger" onclick="CUSTOMER_INVOICE.newCreditNote('{{ $customerInvoice->id }}')">
                <i class="bi bi-receipt-cutoff me-1"></i>{{ __('Credit Note') }}
            </button>
            @if(userCan('finances.customer-debit-notes', 'create'))
            <button type="button" class="btn btn-sm btn-outline-primary" onclick="CUSTOMER_INVOICE.newDebitNote('{{ $customerInvoice->id }}')"
                    title="{{ __('Add a missed charge to this invoice') }}">
                <i class="bi bi-file-earmark-plus me-1"></i>{{ __('Debit Note') }}
            </button>
            @endif
        @endif
    </div>
</div>


@php
    $ciCur = strtoupper((string) $customerInvoice->currency);
    $ciBase = strtoupper((string) (authUserCompany()?->base_currency ?: authUserCompany()?->currency ?: 'SAR'));
    // this company's units and the shared ones
    $ciUnitRows = \Illuminate\Support\Facades\DB::table('units')->where(fn ($q) => $q->where('company_id', companyId())->orWhereNull('company_id'))->get(['id', 'unit_symbol', 'unit_name']);
    $ciUnits = $ciUnitRows->pluck('unit_symbol', 'id');
    $ciUnitNames = $ciUnitRows->pluck('unit_name', 'id');
    $ciSubs = $customerInvoice->customerInvoiceSubs ?? collect();
    // cost tax comes from the supplier invoice line the cost was taken from
    $ciSrcSubs = \App\Models\Finance\SupplierInvoice\SupplierInvoiceSub::withoutGlobalScopes()
        ->whereIn('id', $ciSubs->where('source_type', 'supplier_invoice')->pluck('source_sub_id')->filter()->all())->get()->keyBy('id');
    // the currency chosen on the invoice is the main one; the company-currency amounts sit under it when they differ
    $ciRate = (float) $customerInvoice->currency_rate ?: 1.0;
    $ciForeign = $ciCur !== $ciBase;
    $ciHead = $ciForeign ? $ciCur : $ciBase;
    $ciSrcBillCur = \Illuminate\Support\Facades\DB::table('supplier_invoices')->whereIn('id', $ciSrcSubs->pluck('supplier_invoice_id')->unique()->all())->pluck('currency', 'id');
    // the cost of a line in the invoice currency: the supplier's own amount when that supplier invoice is in this currency, else the company-currency cost at the invoice rate
    $ciCostDoc = function ($item) use ($ciSrcSubs, $ciSrcBillCur, $ciCur, $ciRate) {
        if ($item->cost_base_amount === null) {
            return null;
        }
        $src = $ciSrcSubs[$item->source_sub_id] ?? null;
        if ($src && (float) $src->base_total > 0) {
            $ownCur = strtoupper((string) ($src->currency ?: ($ciSrcBillCur[$src->supplier_invoice_id] ?? '')));
            $ownTotal = (float) ($src->currency && $src->fcy_total !== null ? $src->fcy_total : $src->total);
            if ($ownCur === $ciCur) {
                return round($ownTotal * (float) $item->cost_base_amount / (float) $src->base_total, 4);
            }
        }
        return round((float) $item->cost_base_amount / $ciRate, 4);
    };
    $ciCostDocSum = (float) $ciSubs->sum(fn ($i) => $ciCostDoc($i) ?? 0);
    $ciSaleDocOfCost = (float) $ciSubs->filter(fn ($i) => $i->cost_base_amount !== null)->sum('total');
    $ciGpDoc = $ciSaleDocOfCost - $ciCostDocSum;
    $ciGpPctDoc = $ciSaleDocOfCost > 0 ? $ciGpDoc / $ciSaleDocOfCost * 100 : 0;
    $ciMarkupDoc = $ciCostDocSum > 0 ? $ciGpDoc / $ciCostDocSum * 100 : 0;
    $ciSale = (float) $ciSubs->sum('base_total');
    $ciCostLines = $ciSubs->filter(fn ($i) => $i->cost_base_amount !== null);
    $ciCost = (float) $ciCostLines->sum('cost_base_amount');
    $ciGp = (float) $ciCostLines->sum(fn ($i) => (float) $i->base_total - (float) $i->cost_base_amount);
    $ciGpSale = (float) $ciCostLines->sum('base_total');
    $ciGpPct = $ciGpSale > 0 ? $ciGp / $ciGpSale * 100 : 0;
    $ciMarkup = $ciCost > 0 ? $ciGp / $ciCost * 100 : 0;
    $grand = (float) $customerInvoice->grand_total;
    $ciDec = decimals();
    $ciDue = $customerInvoice->due_at ? \Carbon\Carbon::parse($customerInvoice->getRawOriginal('due_at') ?: $customerInvoice->due_at) : null;
    $ciOverdue = $ciApproved && $balance > 0.004 && $ciDue && $ciDue->lt(now()->startOfDay());
@endphp

{{-- summary strip: what matters first --}}
<div class="civ-strip">
    <div>
        <div class="civ-label">{{ $balance < 0 ? __('Customer Credit') : __('Balance Due') }}</div>
        <div class="civ-v civ-num {{ $ciOverdue ? 'civ-due' : '' }}">{{ amountFormat(abs($balance)) }} <small>{{ $ciCur }}</small></div>
    </div>
    <div>
        <div class="civ-label">{{ __('Invoice Total') }}</div>
        <div class="civ-v civ-num">{{ amountFormat($grand) }} <small>{{ $ciCur }}</small></div>
    </div>
    <div>
        <div class="civ-label">{{ __('Collected') }}</div>
        <div class="civ-v civ-num">{{ amountFormat(($collected ?? 0) + ($credited ?? 0)) }} <small>{{ $ciCur }}</small></div>
    </div>
    <div>
        <div class="civ-label">{{ __('Due Date') }}</div>
        <div class="civ-v {{ $ciOverdue ? 'civ-due' : '' }}">{{ $customerInvoice->due_at ?: '—' }}@if($ciOverdue) <small class="civ-due">{{ __('overdue') }}</small>@endif</div>
    </div>
</div>

{{-- bill to + invoice details --}}
<div class="civ-section civ-head">
    <div class="civ-billto">
        <div class="civ-label">{{ __('Bill To') }}</div>
        <div class="civ-name">
            @if($customerInvoice->customer_id)
                <a href="#" class="open-linked" data-type="customer" data-id="{{ $customerInvoice->customer_id }}" data-title="{{ $customerInvoice->customer->name ?? '' }}">{{ $customerInvoice->customer->name ?? '-' }}</a>
            @else - @endif
        </div>
        @if($customerInvoice->customer?->email)<div>{{ $customerInvoice->customer->email }}</div>@endif
        @if($customerInvoice->customer?->phone)<div>{{ $customerInvoice->customer->phone }}</div>@endif
    </div>
    <dl class="civ-dl">
        <dt>{{ __('Invoice Date') }}</dt><dd>{{ $customerInvoice->invoice_date }}</dd>
        <dt>{{ __('Due Date') }}</dt><dd>{{ $customerInvoice->due_at ?: '—' }}</dd>
        <dt>{{ __('Job') }}</dt>
        <dd>@if($customerInvoice->job_id)<a href="#" class="open-linked" data-type="job" data-id="{{ $customerInvoice->job_id }}" data-title="{{ $customerInvoice->job_no }}">{{ $customerInvoice->job_no }}</a>@else{{ __('General (without job)') }}@endif</dd>
        @if($customerInvoice->costSheet)
            {{-- made from a cost sheet: its read-only preview opens in the linked drawer --}}
            <dt>{{ __('Cost Sheet') }}</dt>
            <dd><a href="#" class="open-linked" data-type="cost_sheet" data-id="{{ $customerInvoice->costSheet->id }}" data-title="{{ $customerInvoice->costSheet->row_no }}">{{ $customerInvoice->costSheet->row_no ?: '#' . $customerInvoice->costSheet->id }}</a></dd>
        @endif
        <dt>{{ __('Currency') }}</dt><dd>{{ $ciCur }}@if((float) $customerInvoice->currency_rate != 1) · {{ __('rate') }} {{ rateFormat($customerInvoice->currency_rate) }}@endif</dd>
        <dt>{{ __('Status') }}</dt><dd>{{ \App\Enums\CustomerInvoiceEnum::tryFrom($customerInvoice->status)?->label() ?? '-' }}</dd>
    </dl>
</div>

@if($ciCostLines->count())
    {{-- profitability of the lines that carry a cost (company currency, excl. VAT) --}}
    <div class="civ-profit civ-num">
        <div><span>{{ __('Cost') }}</span><b>{{ amountFormat($ciForeign ? $ciCostDocSum : $ciCost) }}</b>@if($ciForeign)<small class="civ-sub d-block">{{ $ciBase }} {{ amountFormat($ciCost) }}</small>@endif</div>
        <div><span>{{ __('Sale') }}</span><b>{{ amountFormat($ciForeign ? $ciSaleDocOfCost : $ciSale) }}</b>@if($ciForeign)<small class="civ-sub d-block">{{ $ciBase }} {{ amountFormat($ciSale) }}</small>@endif</div>
        <div><span>{{ __('Gross Profit') }}</span><b class="{{ ($ciForeign ? $ciGpDoc : $ciGp) < 0 ? 'civ-neg' : '' }}">{{ amountFormat($ciForeign ? $ciGpDoc : $ciGp) }}</b>@if($ciForeign)<small class="civ-sub d-block">{{ $ciBase }} {{ amountFormat($ciGp) }}</small>@endif</div>
        <div><span>{{ __('Sale GP%') }}</span><b class="{{ ($ciForeign ? $ciGpDoc : $ciGp) < 0 ? 'civ-neg' : '' }}">{{ number_format($ciForeign ? $ciGpPctDoc : $ciGpPct, 2) }}%</b></div>
        <div><span>{{ __('Cost GP%') }}</span><b class="{{ ($ciForeign ? $ciGpDoc : $ciGp) < 0 ? 'civ-neg' : '' }}">{{ number_format($ciForeign ? $ciMarkupDoc : $ciMarkup, 2) }}%</b></div>
        <div class="ms-auto"><span>{{ $ciHead }}, {{ __('excl. VAT') }}</span></div>
    </div>
@endif

<div class="civ-section">
    <span class="civ-label">{{ __('Line Items') }}</span>
    @if($ciSubs->count())
        <div class="table-responsive">
            <table class="civ-lines civ-num">
                <thead>
                <tr>
                    <th>#</th>
                    <th>{{ __('Description') }}</th>
                    <th class="text-end">{{ __('Qty') }}</th>
                    <th class="text-end">{{ __('Unit Price') }}<br><span class="fw-normal">{{ $ciCur }}</span></th>
                    @if($ciHasDisc)<th class="text-end">{{ __('Discount') }}<br><span class="fw-normal">{{ $ciCur }}</span></th>@endif
                    @if($ciCostLines->count())<th class="text-end">{{ __('Cost') }}<br><span class="fw-normal">{{ $ciHead }}</span></th>@endif
                    <th class="text-end">{{ __('Amount') }}<br><span class="fw-normal">{{ $ciHead }}</span></th>
                    @if($ciCostLines->count())<th class="text-end">{{ __('GP') }}<br><span class="fw-normal">{{ $ciHead }}</span></th>@endif
                    <th class="text-end">{{ __('Total (Incl. Tax)') }}<br><span class="fw-normal">{{ $ciHead }}</span></th>
                </tr>
                </thead>
                <tbody>
                @foreach($ciSubs as $item)
                    @php
                        $hasCost = $item->cost_base_amount !== null;
                        $lineGp = $hasCost ? (float) $item->base_total - (float) $item->cost_base_amount : null;
                        $costDoc = $ciCostDoc($item);
                        $lineGpDoc = $hasCost ? (float) $item->total - $costDoc : null;
                        $costTaxPct = $hasCost ? (float) ($ciSrcSubs[$item->source_sub_id]->tax_percent ?? 0) : null;
                        $costTax = $hasCost ? round((float) $item->cost_base_amount * $costTaxPct / 100, 2) : null;
                        $costTaxDoc = $hasCost ? round((float) $costDoc * $costTaxPct / 100, 2) : null;
                        $ld = lineDecimals();
                        $ciEx = vatExemption($item->tax_code);
                        // what was saved on the line wins over the current tax list
                        if ($ciEx && $item->exemption_code) { $ciEx['code'] = $item->exemption_code; $ciEx['text'] = $item->exemption_code_text ?: $ciEx['text']; }
                        $ciUnit = $item->unit ?: ($ciUnits[$item->unit_id] ?? $ciUnitNames[$item->unit_id] ?? '');
                    @endphp
                    <tr>
                        <td class="text-muted">{{ $loop->iteration }}</td>
                        <td>
                            <div class="civ-desc">{{ $descriptions[$item->description_id] ?? $item->description }}</div>
                            @if($item->comment)<div class="civ-sub">{{ $item->comment }}</div>@endif
                            @if($item->source_type)
                                <div class="civ-src"><i class="bi {{ $item->source_type === 'quotation' ? 'bi-file-earmark-text' : 'bi-receipt' }}"></i>{{ $item->source_no ?: ($item->source_type === 'quotation' ? __('Quotation') : __('Supplier Invoice')) }}</div>
                            @endif
                        </td>
                        <td class="text-end text-nowrap">{{ rtrim(rtrim(number_format((float) $item->quantity, 2), '0'), '.') }}@if($ciUnit)<div class="civ-sub">{{ $ciUnit }}</div>@endif</td>
                        <td class="text-end">{{ number_format($item->unit_price, lineDecimals()) }}</td>
                        @if($ciHasDisc)<td class="text-end">{{ (float) $item->discount ? number_format((float) $item->discount, lineDecimals()) : '—' }}</td>@endif
                        @if($ciCostLines->count())
                            <td class="text-end">
                                @if($hasCost)
                                    {{ number_format($ciForeign ? $costDoc : $item->cost_base_amount, $ld) }}
                                    @if($ciForeign)<div class="civ-sub">{{ $ciBase }} {{ number_format($item->cost_base_amount, $ld) }}</div>@endif
                                    @if(isset($ciSrcSubs[$item->source_sub_id]))   {{-- the cost tax is only known for a cost taken from a supplier invoice line --}}
                                        <div class="civ-sub">{{ __('VAT') }} {{ rtrim(rtrim(number_format($costTaxPct, 2), '0'), '.') }}% · {{ number_format($ciForeign ? $costTaxDoc : $costTax, $ld) }}@if($ciForeign) ({{ $ciBase }} {{ number_format($costTax, $ld) }})@endif</div>
                                    @endif
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                        @endif
                        <td class="text-end">
                            {{ number_format($ciForeign ? $item->total : $item->base_total, $ld) }}
                            @if($ciForeign)<div class="civ-sub">{{ $ciBase }} {{ number_format($item->base_total, $ld) }}</div>@endif
                            <div class="civ-sub">{{ __('VAT') }} {{ rtrim(rtrim(number_format((float) $item->tax_percent, 2), '0'), '.') }}% · {{ number_format($ciForeign ? $item->tax_amount : $item->base_tax_amount, $ld) }}@if($ciForeign) ({{ $ciBase }} {{ number_format($item->base_tax_amount, $ld) }})@endif</div>
                            @if($ciEx)<div class="civ-sub" title="{{ $ciEx['text'] }}">{{ $ciEx['category'] }}@if($ciEx['code']) · {{ $ciEx['code'] }}@endif</div>@endif
                        </td>
                        @if($ciCostLines->count())
                            <td class="text-end {{ $lineGp !== null && $lineGp < 0 ? 'civ-neg' : '' }}">{{ $lineGp === null ? '—' : number_format($ciForeign ? $lineGpDoc : $lineGp, $ld) }}@if($ciForeign && $lineGp !== null)<div class="civ-sub">{{ $ciBase }} {{ number_format($lineGp, $ld) }}</div>@endif</td>
                        @endif
                        <td class="text-end fw-semibold">{{ number_format($ciForeign ? $item->total_with_tax : $item->base_total_with_tax, $ld) }}@if($ciForeign)<div class="civ-sub fw-normal">{{ $ciBase }} {{ number_format($item->base_total_with_tax, $ld) }}</div>@endif</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @else
        <div class="text-center py-4 text-muted">{{ __('No line items on this invoice.') }}</div>
    @endif

    <table class="civ-totals civ-num">
        @if((float) $customerInvoice->discount_total > 0)
            {{-- the discount is taken off before tax: VAT is on the subtotal after it --}}
            <tr><td>{{ __('Subtotal Before Discount') }}</td><td>{{ amountFormat((float) $customerInvoice->sub_total + (float) $customerInvoice->discount_total) }}</td></tr>
            <tr><td>{{ __('Discount') }} <small class="text-muted">({{ __('before tax') }})</small></td><td>−{{ amountFormat($customerInvoice->discount_total) }}</td></tr>
        @endif
        <tr><td>{{ __('Subtotal') }}</td><td>{{ amountFormat($customerInvoice->sub_total) }}</td></tr>
        <tr><td>{{ __('VAT') }}</td><td>{{ amountFormat($customerInvoice->tax_total) }}</td></tr>
        @if($customerInvoice->discount_total > 0)
            <tr><td>{{ __('Discount') }}</td><td>−{{ amountFormat($customerInvoice->discount_total) }}</td></tr>
        @endif
        <tr class="civ-sep civ-strong"><td>{{ __('Total') }}</td><td>{{ amountFormat($grand) }} {{ $ciCur }}</td></tr>
        <tr><td>{{ __('Collected') }}</td><td>{{ ($collected ?? 0) > 0 ? '−' : '' }}{{ amountFormat($collected ?? 0) }}</td></tr>
        <tr><td>{{ __('Credit Notes') }}</td><td>{{ ($credited ?? 0) > 0 ? '−' : '' }}{{ amountFormat($credited ?? 0) }}</td></tr>
        @if(abs($creditMoved ?? 0) > 0.004)
            <tr><td>{{ ($creditMoved ?? 0) > 0 ? __('Customer Credit Applied') : __('Customer Credit Moved Out') }}</td><td>{{ ($creditMoved ?? 0) > 0 ? '−' : '+' }}{{ amountFormat(abs($creditMoved)) }}</td></tr>
        @endif
        <tr class="civ-balance"><td>{{ $balance < 0 ? __('Customer Credit') : __('Balance Due') }}</td><td class="{{ $ciOverdue ? 'civ-due' : '' }}">{{ amountFormat(abs($balance)) }} {{ $ciCur }}</td></tr>
    </table>
    @if($balance < 0)
        <div class="civ-note">
            {{ __('Collections and credit notes together are more than this invoice. The extra :amount :cur is owed back to the customer (refund it, or keep it as a credit for their next invoice).', ['amount' => amountFormat(abs($balance)), 'cur' => $customerInvoice->currency]) }}
        </div>
    @endif
</div>

{{-- who created / approved / last changed it, then every change --}}
<div class="civ-section">
    <span class="civ-label">{{ __('Activity') }}</span>
    <div class="civ-act">
        <div><label>{{ __('Created') }}</label><b>{{ $activity['created'][1] ?? '—' }}</b><small>{{ $activity['created'][0] ? \Carbon\Carbon::parse($activity['created'][0])->format('d-m-Y H:i') : '' }}</small></div>
        <div>
            <label>{{ __('Approved') }}</label>
            @if($activity['approved'])
                <b>{{ $activity['approved'][1] ?? '—' }}</b><small>{{ $activity['approved'][0] ? \Carbon\Carbon::parse($activity['approved'][0])->format('d-m-Y H:i') : '' }}</small>
            @else
                <b class="fw-normal text-muted">{{ __('Not approved yet') }}</b>
            @endif
        </div>
        <div><label>{{ __('Last updated') }}</label><b>{{ $activity['updated'][1] ?? '—' }}</b><small>{{ $activity['updated'][0] ? \Carbon\Carbon::parse($activity['updated'][0])->format('d-m-Y H:i') : '' }}</small></div>
        @if($activity['cancelled'])
            <div><label>{{ __('Cancelled') }}</label><b>{{ $activity['cancelled'][1] ?? '—' }}</b><small>{{ \Carbon\Carbon::parse($activity['cancelled'][0])->format('d-m-Y H:i') }}</small></div>
        @endif
    </div>
</div>

<div class="civ-section">
    <span class="civ-label">{{ __('History') }}</span>
    @if(count($history))
        <ul class="civ-log">
            @foreach($history as $h)
                <li>
                    <div class="civ-sub">{{ \Carbon\Carbon::parse($h['at'])->format('d-m-Y H:i') }} · {{ $h['by'] }}</div>
                    <div class="civ-what">{{ $h['title'] }}</div>
                    @if($h['items'])
                        <table>
                            @foreach($h['items'] as $it)
                                <tr><td>{{ $it['field'] }}</td><td><span class="civ-was">{{ $it['old'] }}</span> → {{ $it['new'] }}</td></tr>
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

<div class="tab-pane fade" id="ciTransactionsTab" role="tabpanel">
<div class="civ-section mt-0">
    <span class="civ-label">{{ __('Collections & Credit Notes') }}</span>
    <div class="table-responsive">
        <table class="civ-tx civ-num">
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
                    <td><span class="civ-tag">{{ $tx['type'] }}</span></td>
                    <td>
                        @if(!empty($tx['id']))
                            <a href="#" class="open-linked text-decoration-none" data-type="{{ $tx['kind'] }}" data-id="{{ $tx['id'] }}" data-title="{{ $tx['reference'] }}">{{ $tx['reference'] }}</a>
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
                        <div class="civ-sub">{{ $tx['created_on'] ?? $tx['date'] }}</div>
                    </td>
                    <td>
                        <div>{{ $tx['approved_by'] ?? '—' }}</div>
                        <div class="civ-sub">{{ $tx['approved_on'] ?? '—' }}</div>
                    </td>
                    <td><span class="badge bg-{{ $tx['status_color'] }}-subtle text-{{ $tx['status_color'] }}-emphasis">{{ $tx['status_label'] }}</span></td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="text-center text-muted py-4">{{ __('No collections or credit notes recorded against this invoice yet.') }}</td>
                </tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
</div>

@if($customerInvoice->terms)
<div class="tab-pane fade" id="ciTermsTab" role="tabpanel">
    <div class="civ-section mt-0">
        <span class="civ-label">{{ __('Terms & Conditions') }}</span>
        <p class="mb-0" style="white-space: pre-line;">{{ $customerInvoice->terms }}</p>
    </div>
</div>
@endif

@include('modules.common.doc-entries', ['entrySource' => 'customer_invoice', 'entrySourceId' => $customerInvoice->id, 'entryPrefix' => 'ci'])

<div class="tab-pane fade" id="ciTimeFrameTab" role="tabpanel">
    <div class="civ-section mt-0">
        <span class="civ-label">{{ __('Time Frame') }}</span>
        <div class="text-muted small mb-3"><i class="bi bi-diagram-3 me-1"></i>{{ $origin }}</div>
        <ul class="ci-timeline">
            @php
                $sideRight = ['enquiry', 'job', 'credit_note'];
                $modLabel = ['enquiry' => __('Enquiry'), 'quotation' => __('Quotation'), 'job' => __('Job'), 'invoice' => __('Invoice'), 'credit_note' => __('Credit Note'), 'collection' => __('Collection')];
            @endphp
            @foreach($timeline as $step)
                <li class="{{ in_array($step['module'], $sideRight) ? 'side-r' : 'side-l' }}">
                    <span class="dot"><i class="bi {{ $step['icon'] }}"></i></span>
                    <div class="t-mod">{{ $modLabel[$step['module']] ?? '' }}</div>
                    <div class="t-label">@if(!empty($step['link']))<a href="#" class="open-linked text-primary text-decoration-none" data-type="{{ $step['link'][0] }}" data-id="{{ $step['link'][1] }}" data-title="{{ $step['link'][2] }}">{{ $step['label'] }}</a>@else{{ $step['label'] }}@endif@if($step['meta']) <span class="text-muted fw-normal">· {{ $step['meta'] }}</span>@endif</div>
                    <div class="t-meta">
                        {{ \Carbon\Carbon::parse($step['at'])->format('d-m-Y H:i') }}
                        @if($step['by']) &middot; {{ __('by') }} {{ $step['by'] }} @endif
                    </div>
                </li>
            @endforeach
        </ul>
    </div>
</div>
</div>
