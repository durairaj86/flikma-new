{{--
    Credit note / debit note details (drawer), the same quiet document layout as the invoice drawers.
    $note, $p (tab id prefix: cn | dn), $lines, $party (customer | supplier model), $partyType ('customer' | 'supplier'),
    $invoiceType ('invoice' | 'supplier_invoice'), $printUrl, $printJs (page object with printPreview), $kind (__('Credit Note') ...),
    $statusEnum (enum class), $entrySource, $descriptions, $origin, $timeline, $activity, $history, optional $typeLabel and $reasonLabels (code => words).
--}}
@php
    $nRaw = $note->status instanceof \BackedEnum ? $note->status->value : $note->status;
    $nStatus = is_numeric($nRaw) ? (int) $nRaw : ($statusEnum::fromName((string) $nRaw) ?? 1);   // a few old rows keep the status as text
    $nInfo = [
        1 => ['label' => __('Draft'), 'class' => 'bg-warning-subtle text-warning'],
        2 => ['label' => __('Approved'), 'class' => 'bg-success-subtle text-success'],
        3 => ['label' => __('Cancelled'), 'class' => 'bg-danger-subtle text-danger'],
    ][$nStatus] ?? ['label' => __('Unknown'), 'class' => 'bg-secondary-subtle text-secondary'];
    $nCur = strtoupper((string) ($note->currency ?: 'SAR'));
    $nBase = strtoupper((string) (authUserCompany()?->base_currency ?: 'SAR'));
    $nDec = decimals();
    $nRate = (float) ($note->currency_rate ?: 1);
    $nDate = $note->getRawOriginal('posted_at') ? \Illuminate\Support\Carbon::parse($note->getRawOriginal('posted_at'))->format('d-m-Y') : '—';
    $nInv = $note->invoice;
    $nInvTotal = $nInv ? (float) $nInv->grand_total : null;
    $nPartyName = $party ? (($party->name ?? null) ?: $party->name_en) : null;
 $nHasDisc = $lines && $lines->contains(fn ($l) => (float) ($l->discount ?? 0) > 0);   // only credit notes carry a line discount (from the invoice line)
    $nUnits = \Illuminate\Support\Facades\DB::table('units')->where(fn ($q) => $q->where('company_id', companyId())->orWhereNull('company_id'))->get(['id', 'unit_symbol', 'unit_name'])->keyBy('id');
@endphp
<style>
    .ndv { --ndv-ink: #1f2933; --ndv-muted: #6b7280; --ndv-line: #e5e7eb; color: var(--ndv-ink); font-size: 13.5px; container-type: inline-size; }
    .ndv .num { font-variant-numeric: tabular-nums; }
    .ndv-label { font-size: 11px; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; color: var(--ndv-muted); }
    .ndv-section { margin-top: 1.5rem; }
    .ndv-section > .ndv-label { display: block; padding-bottom: .4rem; margin-bottom: .75rem; border-bottom: 1px solid var(--ndv-line); }
    .ndv-strip { display: grid; grid-template-columns: repeat(4, 1fr); border: 1px solid var(--ndv-line); border-radius: 6px; }
    .ndv-strip > div { padding: .7rem .9rem; border-inline-start: 1px solid var(--ndv-line); min-width: 0; }
    .ndv-strip > div:first-child { border-inline-start: 0; }
    .ndv-strip .v { font-size: 1.05rem; font-weight: 600; margin-top: .15rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .ndv-strip .v small { font-size: .72rem; font-weight: 500; color: var(--ndv-muted); }
    .ndv-strip .v a { color: #1d4ed8; text-decoration: none; }
    .ndv-strip .note { font-size: 11.5px; color: var(--ndv-muted); }
    .ndv-head { display: grid; grid-template-columns: 1fr 1.15fr; gap: 1.5rem; }
    .ndv-party .name { font-size: 15px; font-weight: 600; margin: .2rem 0 .15rem; color: var(--ndv-ink); }
    .ndv-party .name a { color: inherit; text-decoration: none; border-bottom: 1px dotted #9ca3af; }
    .ndv-party div { color: var(--ndv-muted); line-height: 1.6; overflow-wrap: anywhere; }
    .ndv-party .name { color: var(--ndv-ink); }
    .ndv-dl { display: grid; grid-template-columns: auto 1fr; gap: .35rem 1rem; margin: 0; }
    .ndv-dl dt { font-weight: 500; color: var(--ndv-muted); white-space: nowrap; }
    .ndv-dl dd { margin: 0; text-align: end; min-width: 0; }
    .ndv-dl a { color: #1d4ed8; text-decoration: none; }
    .ndv-reason { background: #f9fafb; border: 1px solid var(--ndv-line); border-radius: 6px; padding: .6rem .8rem; white-space: pre-line; }
    .ndv-lines { width: 100%; border-collapse: collapse; }
    .ndv-lines th { font-size: 10.5px; font-weight: 600; letter-spacing: .03em; text-transform: uppercase; color: var(--ndv-muted); padding: .45rem .4rem; border-bottom: 1px solid #d1d5db; vertical-align: bottom; line-height: 1.3; }
    .ndv-lines td { padding: .6rem .4rem; border-bottom: 1px solid var(--ndv-line); vertical-align: top; }
    .ndv-lines td.text-end { white-space: nowrap; }
    .ndv-lines tbody tr:last-child td { border-bottom: 0; }
    .ndv-lines .sub { font-size: 12px; color: var(--ndv-muted); margin-top: .1rem; }
    .ndv-totals { width: 100%; max-width: 340px; margin-inline-start: auto; border-collapse: collapse; margin-top: .5rem; }
    .ndv-totals td { padding: .3rem 0; }
    .ndv-totals td:last-child { text-align: end; }
    .ndv-totals .bal td { border-top: 2px solid var(--ndv-ink); padding-top: .55rem; font-size: 15px; font-weight: 700; }
    .ndv-totals .muted td { color: var(--ndv-muted); font-size: 12.5px; }
    .ndv-doc { display: flex; align-items: center; gap: .6rem; padding: .55rem .2rem; border-bottom: 1px solid var(--ndv-line); color: var(--ndv-ink); text-decoration: none; }
    .ndv-doc:hover { color: #1d4ed8; }
    .ndv-doc i { color: var(--ndv-muted); }
    @container (max-width: 640px) {
        .ndv-strip { grid-template-columns: repeat(2, 1fr); }
        .ndv-strip > div:nth-child(3) { border-inline-start: 0; }
        .ndv-strip > div:nth-child(n+3) { border-top: 1px solid var(--ndv-line); }
        .ndv-head { grid-template-columns: 1fr; gap: 1rem; }
    }
    /* drawer tabs: plain text, a thin underline on the active one (as in the invoice drawers) */
    .ci-tabs { border-bottom: 1px solid #e5e7eb; gap: .25rem; flex-wrap: nowrap; overflow-x: auto; scrollbar-width: none; }
    .ci-tabs::-webkit-scrollbar { display: none; }
    .ci-tabs .nav-link { border: 0; border-bottom: 2px solid transparent; border-radius: 0; background: transparent; color: #6b7280; padding: .6rem .7rem; margin-bottom: -1px; white-space: nowrap; font-size: .875rem; font-weight: 500 !important; }
    .ci-tabs .nav-link i { display: none; }
    .ci-tabs .nav-item.ms-auto .nav-link i { display: inline-block; }
    .ci-tabs .nav-link:hover { color: #1f2933; }
    .ci-tabs .nav-link.active { color: #1f2933; border-bottom-color: #1f2933; }
    .ci-tabs .nav-link .badge { background: #f3f4f6 !important; color: #4b5563 !important; font-weight: 500; }
    /* time frame (two-sided), quiet */
    .nd-timeline { list-style: none; margin: 0; padding: 0; position: relative; }
    .nd-timeline::before { content: ''; position: absolute; left: 50%; top: 0; bottom: 0; width: 1px; background: #e5e7eb; }
    .nd-timeline li { position: relative; width: 50%; padding: 0 1.75rem 1rem 0; text-align: right; }
    .nd-timeline li.side-r { margin-left: 50%; padding: 0 0 1rem 1.75rem; text-align: left; }
    .nd-timeline .dot { position: absolute; top: .2rem; right: -.4rem; width: .8rem; height: .8rem; border-radius: 50%; background: #fff; border: 2px solid #9ca3af; z-index: 1; }
    .nd-timeline .dot i { display: none; }
    .nd-timeline li.side-r .dot { right: auto; left: -.4rem; }
    .nd-timeline .t-mod { font-size: 11px; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; color: #6b7280; }
    .nd-timeline .t-label { font-weight: 500; color: #1f2933; }
    .nd-timeline .t-label a { color: #1d4ed8; text-decoration: none; }
    .nd-timeline .t-meta { color: #6b7280; font-size: 12.5px; }
</style>

<ul class="nav nav-tabs ci-tabs mb-3" role="tablist">
    <li class="nav-item">
        <button class="nav-link active fw-semibold" data-bs-toggle="tab" data-bs-target="#{{ $p }}DetailsTab" type="button" role="tab">
            <i class="bi bi-receipt-cutoff me-1"></i> {{ __('Details') }}
        </button>
    </li>
    <li class="nav-item">
        <button class="nav-link fw-semibold" data-bs-toggle="tab" data-bs-target="#{{ $p }}DocumentsTab" type="button" role="tab">
            <i class="bi bi-paperclip me-1"></i> {{ __('Documents') }}
            @if($note->documents && $note->documents->count())<span class="badge rounded-pill ms-1">{{ $note->documents->count() }}</span>@endif
        </button>
    </li>
    <li class="nav-item">
        <button class="nav-link fw-semibold" data-bs-toggle="tab" data-bs-target="#{{ $p }}EntriesTab" type="button" role="tab">
            <i class="bi bi-cash-stack me-1"></i> {{ __('Cash Flow') }}
        </button>
    </li>
    <li class="nav-item ms-auto">
        <button class="nav-link fw-semibold" data-bs-toggle="tab" data-bs-target="#{{ $p }}TimeFrameTab" type="button" role="tab"
                title="{{ __('Time Frame') }}" aria-label="{{ __('Time Frame') }}">
            <i class="bi bi-clock-history fs-5"></i>
        </button>
    </li>
</ul>
<div class="tab-content ndv">
<div class="tab-pane fade show active" id="{{ $p }}DetailsTab" role="tabpanel">

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div class="invoice-no-heading mb-0" data-no="{{ $note->row_no ?: ($note->draft_no ?: __('Draft')) }}">{{ $note->row_no ?: ($note->draft_no ?: __('Draft')) }}
        <span class="badge {{ $nInfo['class'] }} rounded-pill ms-2">{{ $nInfo['label'] }}</span>
    </div>
    <button type="button" class="btn btn-sm btn-outline-secondary linked-print" data-print-url="{{ $printUrl }}"
            onclick="if (window.{{ $printJs }} && {{ $printJs }}.printPreview && !this.closest('#linkedDrawer')) { {{ $printJs }}.printPreview('{{ $note->id }}'); }">
        <i class="bi bi-printer me-1"></i>{{ __('Print') }}
    </button>
</div>

<div class="ndv-strip num">
    <div><div class="ndv-label">{{ __(':doc Total', ['doc' => $kind]) }}</div><div class="v">{{ amountFormat($note->grand_total) }} <small>{{ $nCur }}</small></div></div>
    <div><div class="ndv-label">{{ __('VAT') }}</div><div class="v">{{ amountFormat($note->tax_total) }} <small>{{ $nCur }}</small></div></div>
    <div>
        <div class="ndv-label">{{ $invoiceType === 'invoice' ? __('Invoice') : __('Supplier Invoice') }}</div>
        <div class="v">@if($nInv)<a href="#" class="open-linked" data-type="{{ $invoiceType }}" data-id="{{ $nInv->id }}" data-title="{{ $nInv->row_no }}">{{ $nInv->row_no }}</a>@else — @endif</div>
        @if($nInvTotal !== null)<div class="note">{{ __('Total') }} {{ amountFormat($nInvTotal) }} {{ strtoupper((string) $nInv->currency) }}</div>@endif
    </div>
    <div><div class="ndv-label">{{ __('Date') }}</div><div class="v">{{ $nDate }}</div></div>
</div>

<div class="ndv-section ndv-head">
    <div class="ndv-party">
        <div class="ndv-label">{{ $partyType === 'customer' ? __('Customer') : __('Supplier') }}</div>
        <div class="name">@if($party)<a href="#" class="open-linked" data-type="{{ $partyType }}" data-id="{{ $party->id }}" data-title="{{ $nPartyName }}" dir="auto">{{ $nPartyName }}</a>@else — @endif</div>
        @if($party?->email)<div>{{ $party->email }}</div>@endif
        @if($party?->phone)<div dir="ltr" style="text-align:start">{{ $party->phone }}</div>@endif
        @if($party?->vat_number)<div>{{ __('VAT No') }}: {{ $party->vat_number }}</div>@endif
    </div>
    <dl class="ndv-dl">
        <dt>{{ __(':doc No.', ['doc' => $kind]) }}</dt><dd>{{ $note->row_no ?: ($note->draft_no ?: '—') }}</dd>
        <dt>{{ __('Date') }}</dt><dd>{{ $nDate }}</dd>
        <dt>{{ __('Job') }}</dt><dd>@if($note->job_id)<a href="#" class="open-linked" data-type="job" data-id="{{ $note->job_id }}" data-title="{{ $note->job_no }}">{{ $note->job_no }}</a>@else{{ $note->job_no ?: '—' }}@endif</dd>
        @if(!empty($typeLabel))<dt>{{ __('Type') }}</dt><dd>{{ $typeLabel }}</dd>@endif
        <dt>{{ __('Currency') }}</dt><dd>{{ $nCur }}@if($nRate != 1) · {{ __('rate') }} {{ rateFormat($nRate) }}@endif</dd>
        <dt>{{ __('Status') }}</dt><dd>{{ $nInfo['label'] }}</dd>
    </dl>
</div>

@if($note->reason)
    <div class="ndv-section">
        <span class="ndv-label">{{ __('Reason') }}</span>
        <div class="ndv-reason">{{ ($reasonLabels ?? [])[$note->reason] ?? $note->reason }}</div>
    </div>
@endif

<div class="ndv-section">
    <span class="ndv-label">{{ __('Line Items') }}</span>
    @if($lines && $lines->count())
        <div class="table-responsive">
            <table class="ndv-lines num">
                <thead>
                <tr>
                    <th>#</th>
                    <th>{{ __('Description') }}</th>
                    <th class="text-end">{{ __('Qty') }}</th>
                    <th class="text-end">{{ __('Unit Price') }}<br><span class="fw-normal">{{ $nCur }}</span></th>
                    @if($nHasDisc)<th class="text-end">{{ __('Discount') }}</th>@endif
                    <th class="text-end">{{ __('Amount') }}</th>
                    <th class="text-end">{{ __('VAT') }}</th>
                    <th class="text-end">{{ __('Total (Incl. Tax)') }}</th>
                </tr>
                </thead>
                <tbody>
                @foreach($lines as $item)
                    @php
                        $nU = optional($nUnits[$item->unit_id] ?? null)->unit_symbol ?: optional($nUnits[$item->unit_id] ?? null)->unit_name;
                    @endphp
                    <tr>
                        <td class="text-muted">{{ $loop->iteration }}</td>
                        <td>
                            <div class="fw-medium">{{ $descriptions[$item->description_id] ?? $item->description ?? '—' }}</div>
                            @if($item->comment)<div class="sub">{{ $item->comment }}</div>@endif
                        </td>
                        <td class="text-end">{{ rtrim(rtrim(number_format((float) $item->quantity, 2), '0'), '.') }}@if($nU)<div class="sub">{{ $nU }}</div>@endif</td>
                        <td class="text-end">{{ number_format((float) $item->unit_price, lineDecimals()) }}</td>
                        @if($nHasDisc)<td class="text-end">{{ (float) ($item->discount ?? 0) ? lineAmount($item->discount) : '—' }}</td>@endif
                        <td class="text-end">{{ number_format((float) ($item->total ?? $item->line_total ?? (float) $item->quantity * (float) $item->unit_price), lineDecimals()) }}</td>
                        <td class="text-end">{{ number_format((float) $item->tax_amount, lineDecimals()) }}<div class="sub">{{ rtrim(rtrim(number_format((float) $item->tax_percent, 2), '0'), '.') }}% · {{ vatLabel($item->tax_code ?? null) }}</div></td>
                        <td class="text-end fw-semibold">{{ number_format((float) ($item->total_with_tax ?? $item->total), lineDecimals()) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @else
        <div class="text-center py-4 text-muted">{{ __('No line items.') }}</div>
    @endif

    <table class="ndv-totals num">
        <tr><td>{{ __('Subtotal') }}</td><td>{{ amountFormat($note->sub_total) }}</td></tr>
        <tr><td>{{ __('VAT') }}</td><td>{{ amountFormat($note->tax_total) }}</td></tr>
        <tr class="bal"><td>{{ __('Total') }}</td><td>{{ amountFormat($note->grand_total) }} {{ $nCur }}</td></tr>
        @if($nCur !== $nBase)
            <tr class="muted"><td>{{ __('In :cur', ['cur' => $nBase]) }}</td><td>{{ amountFormat($note->base_grand_total ?: (float) $note->grand_total * $nRate) }} {{ $nBase }}</td></tr>
        @endif
    </table>
</div>

@if($note->notes)
    <div class="ndv-section">
        <span class="ndv-label">{{ __('Notes') }}</span>
        <p class="mb-0" style="white-space: pre-line;">{{ $note->notes }}</p>
    </div>
@endif
@if($note->terms)
    <div class="ndv-section">
        <span class="ndv-label">{{ __('Terms & Conditions') }}</span>
        <p class="mb-0" style="white-space: pre-line;">{{ $note->terms }}</p>
    </div>
@endif

</div>

<div class="tab-pane fade" id="{{ $p }}DocumentsTab" role="tabpanel">
    <div class="ndv-section mt-0">
        <span class="ndv-label">{{ __('Documents') }}</span>
        @forelse($note->documents ?? [] as $doc)
            <a href="{{ asset('storage/' . $doc->file_path) }}" target="_blank" class="ndv-doc">
                <i class="bi bi-file-earmark-text"></i><span>{{ $doc->file_name }}</span><i class="bi bi-box-arrow-up-right ms-auto small"></i>
            </a>
        @empty
            <div class="text-muted small">{{ __('No documents uploaded.') }}</div>
        @endforelse
    </div>
</div>

@include('modules.common.doc-entries', ['entrySource' => $entrySource, 'entrySourceId' => $note->id, 'entryPrefix' => $p])

<div class="tab-pane fade" id="{{ $p }}TimeFrameTab" role="tabpanel">
    <div class="ndv-section mt-0">
        <span class="ndv-label">{{ __('Time Frame') }}</span>
        <div class="text-muted small mb-3"><i class="bi bi-diagram-3 me-1"></i>{{ $origin }}</div>
        @php
            $sideRight = ['enquiry', 'job', 'credit_note', 'debit_note'];
            $modLabel = ['enquiry' => __('Enquiry'), 'quotation' => __('Quotation'), 'job' => __('Job'), 'invoice' => __('Invoice'),
                'supplier_invoice' => __('Supplier Invoice'), 'credit_note' => __('Credit Note'), 'debit_note' => __('Debit Note')];
        @endphp
        <ul class="nd-timeline">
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
