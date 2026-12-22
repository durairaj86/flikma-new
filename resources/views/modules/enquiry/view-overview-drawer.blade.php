<style>
    /* Enquiry drawer: quiet sections, scoped to this drawer's tabs (the old rules were global and reached other previews) */
    .tab-pane[id^="enquiry"] { color: #1f2933; }
    .tab-pane[id^="enquiry"] .section { margin-bottom: 1.5rem; }
    .tab-pane[id^="enquiry"] .section > p { font-size: 13.5px; margin: .5rem 0 0; white-space: pre-line; }
    .tab-pane[id^="enquiry"] .section h6 { font-size: 11px; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; color: #6b7280; margin: 0 0 .25rem; padding-bottom: .4rem; border-bottom: 1px solid #e5e7eb; }
    .tab-pane[id^="enquiry"] .info-grid { display: grid; grid-template-columns: repeat(2, 1fr); column-gap: 2rem; font-size: 13.5px; }
    .tab-pane[id^="enquiry"] .info-grid div { display: flex; justify-content: space-between; gap: 1rem; padding: .42rem 0; border-bottom: 1px solid #f1f2f4; }
    .tab-pane[id^="enquiry"] .info-grid strong { color: #6b7280; font-weight: 500; white-space: nowrap; }
    .tab-pane[id^="enquiry"] .info-grid span { color: #1f2933; font-weight: 500; text-align: end; overflow-wrap: anywhere; }
    .tab-pane[id^="enquiry"] .info-grid span.is-empty { color: #c3c7d0; font-weight: 400; }
    .tab-pane[id^="enquiry"] .info-grid .col-span-2 { grid-column: span 2; }
    .tab-pane[id^="enquiry"] .info-grid .col-span-2 span { text-align: start; white-space: pre-line; }
    /* summary strip: number, status, linked quotation / job */
    .tab-pane[id^="enquiry"] .enq-strip { display: grid; grid-template-columns: repeat(4, 1fr); border: 1px solid #e5e7eb; border-radius: 6px; margin-bottom: 1.5rem; }
    .tab-pane[id^="enquiry"] .enq-strip > div { padding: .65rem .85rem; border-inline-start: 1px solid #e5e7eb; min-width: 0; }
    .tab-pane[id^="enquiry"] .enq-strip > div:first-child { border-inline-start: 0; }
    .tab-pane[id^="enquiry"] .enq-strip small { display: block; font-size: 11px; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; color: #6b7280; }
    .tab-pane[id^="enquiry"] .enq-strip b { font-weight: 600; font-size: .98rem; }
    .tab-pane[id^="enquiry"] .enq-strip a { color: #1d4ed8; text-decoration: none; font-weight: 600; }
    .tab-pane[id^="enquiry"] .qtn-timeline { list-style: none; margin: .4rem 0 0; padding: 0; }
    .tab-pane[id^="enquiry"] .qtn-timeline li { position: relative; padding: 0 0 .85rem 1.6rem; font-size: 13.5px; }
    .tab-pane[id^="enquiry"] .qtn-timeline li:last-child { padding-bottom: 0; }
    .tab-pane[id^="enquiry"] .qtn-timeline li::before { content: ''; position: absolute; left: .36rem; top: 1rem; bottom: 0; width: 1px; background: #e5e7eb; }
    .tab-pane[id^="enquiry"] .qtn-timeline li:last-child::before { display: none; }
    .tab-pane[id^="enquiry"] .qtn-timeline .dot { position: absolute; left: 0; top: .3rem; width: .8rem; height: .8rem; border-radius: 50%; background: #fff; border: 2px solid #9ca3af; }
    .tab-pane[id^="enquiry"] .qtn-timeline .dot i { display: none; }
    .tab-pane[id^="enquiry"] .qtn-timeline .t-label { font-weight: 500; }
    .tab-pane[id^="enquiry"] .qtn-timeline .t-meta { color: #6b7280; font-size: 12.5px; }
    @media (max-width: 700px) {
        .tab-pane[id^="enquiry"] .info-grid { grid-template-columns: 1fr; }
        .tab-pane[id^="enquiry"] .info-grid .col-span-2 { grid-column: span 1; }
        .tab-pane[id^="enquiry"] .enq-strip { grid-template-columns: repeat(2, 1fr); }
        .tab-pane[id^="enquiry"] .enq-strip > div:nth-child(3) { border-inline-start: 0; }
        .tab-pane[id^="enquiry"] .enq-strip > div:nth-child(n+3) { border-top: 1px solid #e5e7eb; }
    }
    /* the enquiry drawer is narrower than the others: follow its own width, not the screen's */
    .tab-pane[id^="enquiry"] { container-type: inline-size; }
    @container (max-width: 560px) {
        .info-grid { grid-template-columns: 1fr !important; }
        .info-grid .col-span-2 { grid-column: span 1 !important; }
        .enq-strip { grid-template-columns: repeat(2, 1fr) !important; }
        .enq-strip > div:nth-child(3) { border-inline-start: 0 !important; }
        .enq-strip > div:nth-child(n+3) { border-top: 1px solid #e5e7eb; }
    }
    .tab-pane[id^="enquiry"] .enq-strip a, .tab-pane[id^="enquiry"] .enq-strip b { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    #linkedDrawerBody .tab-pane[id^="enquiry"] .info-grid { grid-template-columns: 1fr; }
    #linkedDrawerBody .tab-pane[id^="enquiry"] .info-grid .col-span-2 { grid-column: span 1; }
</style>

@php
    $party = $enquiry->customer_id ? $enquiry->customer : $enquiry->prospect;
@endphp

<!-- General Tab -->
<div class="tab-pane fade show active" id="enquiryGeneralTab" role="tabpanel">

@php($enqStatus = \App\Enums\EnquiryEnum::tryFrom($enquiry->status)?->label() ?? '-')
@if($autoMail)
    <div class="small text-info-emphasis bg-info-subtle rounded px-2 py-1 mb-2 d-flex gap-2 align-items-center" style="font-size:11.5px"
         title="{{ __('Subject') }}: {{ $autoMail->subject }}">
        <i class="bi bi-robot"></i>
        <span class="text-truncate"><b>{{ __('Auto created from an email') }}</b> &middot; {{ $autoMail->from_name ?: $autoMail->from_email }}@if($autoMail->received_at) &middot; {{ \Illuminate\Support\Carbon::parse($autoMail->received_at)->format('d-m-Y H:i') }}@endif</span>
    </div>
@endif
<div class="enq-strip">
    <div><small>{{ __('Enquiry No') }}</small><b>{{ $enquiry->row_no }}</b></div>
    <div><small>{{ __('Status') }}</small><b>{{ $enqStatus }}</b></div>
    <div><small>{{ __('Quotation') }}</small>@if($quotationNo)<a href="#" class="open-linked" data-type="quotation" data-id="{{ $quotationId }}" data-title="{{ $quotationNo }}" title="{{ __('Open quotation') }}">{{ $quotationNo }}</a>@else<b class="text-muted fw-normal">—</b>@endif</div>
    <div><small>{{ __('Job') }}</small>@if($jobNo)<a href="#" class="open-linked" data-type="job" data-id="{{ $jobId }}" data-title="{{ $jobNo }}" title="{{ __('Open job') }}">{{ $jobNo }}</a>@else<b class="text-muted fw-normal">—</b>@endif</div>
</div>

<div class="section">
    <h6>{{ __('Party & Enquiry Information') }}</h6>
    <div class="info-grid">
        <div><strong>{{ __('Party:') }}</strong><span>{{ $party->name ?? '-' }}</span></div>
        <div><strong>{{ __('Enquiry No:') }}</strong><span>#{{ $enquiry->row_no }}</span></div>
        <div><strong>{{ __('Email:') }}</strong><span>{{ $party->email ?? '-' }}</span></div>
        <div><strong>{{ __('Enquiry Date:') }}</strong><span>{{ showDate($enquiry->created_at) }}</span></div>
        <div><strong>{{ __('Phone:') }}</strong><span>{{ $party->phone ?? '-' }}</span></div>
        <div><strong>{{ __('Expiry Date:') }}</strong><span>{{ showDate($enquiry->expiry_date) }}</span></div>
        <div><strong>{{ __('Department:') }}</strong><span>{{ $enquiry->activity->name ?? '-' }}</span></div>
        <div><strong>{{ __('Services:') }}</strong><span>{{ $enquiry->services ? (function ($v) { $l = is_array($v) ? $v : (json_decode((string) $v, true) ?: []); return $l ? services($l) : '-'; })($enquiry->services) : '-' }}</span></div>
        <div><strong>{{ __('Salesperson:') }}</strong><span>{{ $people[$enquiry->salesperson_id] ?? '-' }}</span></div>
        <div><strong>{{ __('Handled By:') }}</strong><span>{{ $people[$enquiry->handled_by] ?? '-' }}</span></div>
        <div><strong>{{ __('Status:') }}</strong><span>{{ \App\Enums\EnquiryEnum::tryFrom($enquiry->status)?->label() ?? '-' }}</span></div>
    </div>
</div>

<div class="section">
    <h6>{{ __('Shipment Details') }}</h6>
    <div class="info-grid">
        <div><strong>{{ __('Shipment Mode:') }}</strong><span>{{ ucfirst($enquiry->shipment_mode ?? '-') }}</span></div>
        <div><strong>{{ __('Category:') }}</strong><span>{{ ucfirst($enquiry->shipment_category ?? '-') }}</span></div>
        <div><strong>{{ __('Weight:') }}</strong><span>{{ $enquiry->weight ?? '-' }} {{ __('kg') }}</span></div>
        <div><strong>{{ __('Volume:') }}</strong><span>{{ $enquiry->volume ?? '-' }} m&sup3;</span></div>
        <div><strong>{{ __('Pickup Date:') }}</strong><span>{{ showDate($enquiry->pickup_date) }}</span></div>
        <div><strong>{{ __('Shipper:') }}</strong><span>{{ $enquiry->shipper ?? '-' }}</span></div>
        <div><strong>{{ __('Incoterm:') }}</strong><span>{{ $enquiry->incoterm ?? '-' }}</span></div>
        <div><strong>{{ __('Reference No:') }}</strong><span>{{ $enquiry->reference_no ?: '-' }}</span></div>
        <div><strong>{{ __('Commodity:') }}</strong><span>{{ $enquiry->commodity ?: '-' }}</span></div>
        <div><strong>{{ __('Service Type:') }}</strong><span>{{ $enquiry->service_type ? __(ucwords(str_replace('_', ' ', $enquiry->service_type))) : '-' }}</span></div>
    </div>
</div>

<div class="section">
    <h6>{{ __('POL & POD') }}</h6>
    <div class="info-grid">
        {{-- the address takes the whole row; then the cities side by side (origin, destination), then the ports (POL, POD) --}}
        <div style="grid-column:1 / -1"><strong>{{ __('Place of Receipt:') }}</strong><span>{{ $enquiry->place_of_receipt ?? '-' }}</span></div>
        <div><strong>{{ __('Origin City:') }}</strong><span>{{ $enquiry->origin_city ?? '-' }}</span></div>
        <div><strong>{{ __('Destination City:') }}</strong><span>{{ $enquiry->destination_city ?: '-' }}</span></div>
        <div><strong>{{ __('POL:') }}</strong><span>{{ $enquiry->pol ?? '-' }}</span></div>
        <div><strong>{{ __('POD:') }}</strong><span>{{ $enquiry->pod ?? '-' }}</span></div>
    </div>
</div>

@if((float) $enquiry->approx_cost || (float) $enquiry->approx_selling)
<div class="section">
    <h6>{{ __('Estimate') }}</h6>
    <div class="info-grid">
        <div><strong>{{ __('Approx. Cost:') }}</strong><span>{{ number_format((float) $enquiry->approx_cost, decimals()) }}</span></div>
        <div><strong>{{ __('Approx. Selling:') }}</strong><span>{{ number_format((float) $enquiry->approx_selling, decimals()) }}</span></div>
        <div><strong>{{ __('Approx. Margin:') }}</strong><span>{{ number_format((float) $enquiry->approx_selling - (float) $enquiry->approx_cost, decimals()) }}</span></div>
    </div>
</div>
@endif

@if($enquiry->lost_note)
<div class="section">
    <h6>{{ __('Lost Reason') }}</h6>
    <p>{{ $enquiry->lost_note }}</p>
</div>
@endif

@if($enquiry->remark)
    <div class="section">
        <h6>{{ __('Notes') }}</h6>
        <p class="mb-0">{{ $enquiry->remark }}</p>
    </div>
@endif

</div>

<!-- Time Frame Tab -->
<!-- Carrier rates Tab: loaded when the tab is opened (enquiry.js) -->
<div class="tab-pane fade" id="enquiryRatesTab" role="tabpanel" data-enquiry="{{ $enquiry->id }}"></div>

<div class="tab-pane fade" id="enquiryEmailsTab" role="tabpanel" data-enquiry="{{ $enquiry->id }}"></div>

<div class="tab-pane fade" id="enquiryTimeFrameTab" role="tabpanel">
    <div class="section">
        <h6>{{ __('Time Frame') }}</h6>
        <ul class="qtn-timeline">
            @foreach($timeline as $step)
                <li>
                    <span class="dot"><i class="bi {{ $step['icon'] }}"></i></span>
                    <div class="t-label">{{ $step['label'] }}</div>
                    <div class="t-meta">
                        {{ $step['at'] ? \Carbon\Carbon::parse($step['at'])->format('d-m-Y H:i') : '-' }}
                        @if($step['by']) &middot; {{ __('by') }} {{ $step['by'] }} @endif
                    </div>
                </li>
            @endforeach
        </ul>
        @include('modules.common._activity-history')
    </div>
</div>

<script>
    (function () {
        document.querySelectorAll('.tab-pane[id^="enquiry"] .info-grid span').forEach(function (el) {
            if (el.textContent.trim() === '-' || el.textContent.trim() === '- kg' || el.textContent.trim() === '- m³') el.classList.add('is-empty');
        });
    })();
</script>
