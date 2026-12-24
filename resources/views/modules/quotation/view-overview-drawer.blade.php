<style>
    /* Quotation drawer: quiet sections (small uppercase labels on a hairline, label / value rows); the violet header card is kept as it was */
    .tab-pane[id^="quotation"] { color: #1f2933; }
    .tab-pane[id^="quotation"] .section { margin-bottom: 1.5rem; }
    .tab-pane[id^="quotation"] .section > p { font-size: 13.5px; margin: .5rem 0 0; }
    .tab-pane[id^="quotation"] .section h6 { font-size: 11px; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; color: #6b7280; margin: 0 0 .25rem; padding-bottom: .4rem; border-bottom: 1px solid #e5e7eb; }
    .tab-pane[id^="quotation"] .section h6 .sec-ico { display: none; }
    .tab-pane[id^="quotation"] .info-grid { display: grid; grid-template-columns: repeat(2, 1fr); column-gap: 2rem; font-size: 13.5px; }
    .tab-pane[id^="quotation"] .info-grid div { display: flex; justify-content: space-between; gap: 1rem; padding: .42rem 0; border-bottom: 1px solid #f1f2f4; }
    .tab-pane[id^="quotation"] .info-grid strong { color: #6b7280; font-weight: 500; white-space: nowrap; }
    .tab-pane[id^="quotation"] .info-grid span { color: #1f2933; font-weight: 500; text-align: end; overflow-wrap: anywhere; }
    .tab-pane[id^="quotation"] .info-grid span.is-empty { color: #c3c7d0; font-weight: 400; }
    .tab-pane[id^="quotation"] .info-grid span a { color: #1d4ed8; text-decoration: none; }
    .tab-pane[id^="quotation"] .info-grid .col-span-2 { grid-column: span 2; }
    .tab-pane[id^="quotation"] .info-grid .col-span-2 span { text-align: start; white-space: pre-line; }
    .tab-pane[id^="quotation"] table.table { font-size: 13px; margin: 0; }
    .tab-pane[id^="quotation"] table.table th { background: none; color: #6b7280; font-weight: 600; white-space: nowrap; font-size: 10.5px; letter-spacing: .04em; text-transform: uppercase; border: 0; border-bottom: 1px solid #d1d5db; }
    .tab-pane[id^="quotation"] table.table td { border-color: #e5e7eb; font-variant-numeric: tabular-nums; }
    .tab-pane[id^="quotation"] table.table tfoot td { background: none; color: #1f2933; font-size: 14px; border-top: 2px solid #1f2933; }
    .tab-pane[id^="quotation"] .qtn-timeline { list-style: none; margin: .4rem 0 0; padding: 0; position: relative; }
    .tab-pane[id^="quotation"] .qtn-timeline li { position: relative; padding: 0 0 .85rem 1.6rem; font-size: 13.5px; }
    .tab-pane[id^="quotation"] .qtn-timeline li:last-child { padding-bottom: 0; }
    .tab-pane[id^="quotation"] .qtn-timeline li::before { content: ''; position: absolute; left: .36rem; top: 1rem; bottom: 0; width: 1px; background: #e5e7eb; }
    .tab-pane[id^="quotation"] .qtn-timeline li:last-child::before { display: none; }
    .tab-pane[id^="quotation"] .qtn-timeline .dot { position: absolute; left: 0; top: .3rem; width: .8rem; height: .8rem; border-radius: 50%; background: #fff; border: 2px solid #9ca3af; }
    .tab-pane[id^="quotation"] .qtn-timeline .dot i { display: none; }
    .tab-pane[id^="quotation"] .qtn-timeline .t-label { font-weight: 500; color: #1f2933; }
    .tab-pane[id^="quotation"] .qtn-timeline .t-meta { color: #6b7280; font-size: 12.5px; }
    @media (max-width: 700px) { .tab-pane[id^="quotation"] .info-grid { grid-template-columns: 1fr; } .tab-pane[id^="quotation"] .info-grid .col-span-2 { grid-column: span 1; } }
    #linkedDrawerBody .tab-pane[id^="quotation"] .info-grid { grid-template-columns: 1fr; }
    #linkedDrawerBody .tab-pane[id^="quotation"] .info-grid .col-span-2 { grid-column: span 1; }

    /* the violet header card (unchanged) */
    .tab-pane[id^="quotation"] .qh {
        position: relative; overflow: hidden; margin-bottom: 1.25rem; padding: 18px 20px 16px; border-radius: 14px; color: #fff;
        background: linear-gradient(135deg, #2d3a4f 0%, #4f46e5 70%, #8b5cf6 100%); box-shadow: 0 8px 22px rgba(79, 70, 229, .28);
    }
    .tab-pane[id^="quotation"] .qh::after { content: ''; position: absolute; right: -60px; top: -60px; width: 220px; height: 220px; border-radius: 50%; background: rgba(255, 255, 255, .08); }
    .tab-pane[id^="quotation"] .qh-top { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; position: relative; z-index: 1; }
    .tab-pane[id^="quotation"] .qh-no { font-size: 1.35rem; font-weight: 800; }
    .tab-pane[id^="quotation"] .qh-party { opacity: .85; font-size: .9rem; }
    .tab-pane[id^="quotation"] .qh-chip { display: inline-flex; align-items: center; gap: 6px; padding: 3px 12px; border-radius: 999px; font-size: .72rem; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; background: rgba(255, 255, 255, .18); }
    .tab-pane[id^="quotation"] .qh-chip i { font-size: .5rem; color: #fbbf24; }
    .tab-pane[id^="quotation"] .qh-refs { display: flex; gap: .4rem; flex-wrap: wrap; margin-top: 8px; position: relative; z-index: 1; }
    .tab-pane[id^="quotation"] .qh-refs a, .tab-pane[id^="quotation"] .qh-refs span.qh-ref { background: rgba(255, 255, 255, .16); color: #fff; border-radius: 999px; padding: 2px 10px; font-size: .74rem; font-weight: 600; text-decoration: none; }
    .tab-pane[id^="quotation"] .qh-refs a:hover { background: rgba(255, 255, 255, .3); }
    .tab-pane[id^="quotation"] .qh-route { display: flex; align-items: center; gap: 12px; margin: 16px 0 14px; position: relative; z-index: 1; }
    .tab-pane[id^="quotation"] .qh-port { font-weight: 700; font-size: .95rem; }
    .tab-pane[id^="quotation"] .qh-port small { display: block; font-weight: 500; opacity: .7; font-size: .7rem; text-transform: uppercase; letter-spacing: .05em; }
    .tab-pane[id^="quotation"] .qh-line { flex: 1; position: relative; border-top: 2px dashed rgba(255, 255, 255, .45); min-width: 40px; }
    .tab-pane[id^="quotation"] .qh-line i { position: absolute; left: 50%; top: -15px; transform: translateX(-50%); width: 28px; height: 28px; border-radius: 50%; display: flex; align-items: center; justify-content: center; background: #fff; color: #4f46e5; font-size: .9rem; box-shadow: 0 3px 10px rgba(0, 0, 0, .25); }
    .tab-pane[id^="quotation"] .qh-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(110px, 1fr)); gap: 10px; position: relative; z-index: 1; }
    .tab-pane[id^="quotation"] .qh-stat { background: rgba(255, 255, 255, .13); border-radius: 10px; padding: 8px 12px; }
    .tab-pane[id^="quotation"] .qh-stat small { display: block; font-size: .66rem; text-transform: uppercase; letter-spacing: .06em; opacity: .75; font-weight: 600; }
    .tab-pane[id^="quotation"] .qh-stat b { font-size: .98rem; font-weight: 700; }
    .tab-pane[id^="quotation"] .qh-stat.total { background: #fff; color: #4338ca; }
</style>

<!-- General Tab -->
<div class="tab-pane fade show active" id="quotationGeneralTab" role="tabpanel">

    <?php
        $mode = strtolower((string) $quotation->shipment_mode);
        $modeIcon = ['sea' => 'bi-water', 'air' => 'bi-airplane-fill', 'land' => 'bi-truck', 'road' => 'bi-truck'][$mode] ?? 'bi-box-seam';
        $qStatus = \App\Enums\QuotationEnum::tryFrom($quotation->status)?->label() ?? '-';
        $pc = $quotation->customer; $pp = $quotation->prospect;
        $partyName = $pc->name_en ?? $pp->name ?? '-';
        $partyEmail = $pc->email ?? $pp->email ?? '-';
        $partyPhone = $pc->phone ?? $pp->phone ?? '-';
        $qTotal = $quotation->chargesTotal();
    ?>
    <div class="qh">
        <div class="qh-top">
            <div>
                <div class="qh-no">{{ $quotation->row_no }}</div>
                <div class="qh-party">@if($quotation->customer_id)<a href="#" class="open-linked text-white" data-type="customer" data-id="{{ $quotation->customer_id }}" data-title="{{ $partyName }}">{{ $partyName }} <i class="bi bi-box-arrow-up-right small"></i></a>@else{{ $partyName }}@endif</div>
            </div>
            <span class="qh-chip"><i class="bi bi-circle-fill"></i>{{ $qStatus }}</span>
        </div>
        @if($enquiryNo || $jobNo)
            <div class="qh-refs">
                @if($enquiryNo)
                    @if($quotation->enquiry_id)<a href="#" class="open-linked" data-type="enquiry" data-id="{{ $quotation->enquiry_id }}" data-title="{{ $enquiryNo }}" title="{{ __('Open enquiry') }}">{{ __('Enquiry') }}: {{ $enquiryNo }} <i class="bi bi-box-arrow-up-right small"></i></a>@else<span class="qh-ref">{{ __('Enquiry') }}: {{ $enquiryNo }}</span>@endif
                @endif
                @if($jobNo)
                    @if($quotation->job_id)<a href="#" class="open-linked" data-type="job" data-id="{{ $quotation->job_id }}" data-title="{{ $jobNo }}" title="{{ __('Open job') }}">{{ __('Job') }}: {{ $jobNo }} <i class="bi bi-box-arrow-up-right small"></i></a>@else<span class="qh-ref">{{ __('Job') }}: {{ $jobNo }}</span>@endif
                @endif
            </div>
        @endif
        <div class="qh-route">
            <div class="qh-port"><small>{{ __('POL') }}</small>{{ $quotation->pol ?: '-' }}</div>
            <div class="qh-line"><i class="bi {{ $modeIcon }}"></i></div>
            <div class="qh-port text-end"><small>{{ __('POD') }}</small>{{ $quotation->pod ?: '-' }}</div>
        </div>
        <div class="qh-stats">
            <div class="qh-stat"><small>{{ __('Quotation Date') }}</small><b>{{ showDate($quotation->posted_at) }}</b></div>
            <div class="qh-stat"><small>{{ __('Valid Until') }}</small><b>{{ showDate($quotation->valid_until) }}</b></div>
            <div class="qh-stat"><small>{{ __('Incoterm') }}</small><b>{{ $quotation->incoterm ?: '-' }}</b></div>
            <div class="qh-stat"><small>{{ __('Carrier') }}</small><b>{{ $quotation->carrier ?: '-' }}</b></div>
            <div class="qh-stat total"><small>{{ __('Total') }}</small><b>{{ number_format($qTotal, 2) }}</b></div>
        </div>
    </div>

    @if((int) $quotation->customer_status !== \App\Models\Quotation\Quotation::CUSTOMER_NO_ANSWER)
        @php($qAccepted = (int) $quotation->customer_status === \App\Models\Quotation\Quotation::CUSTOMER_ACCEPTED)
        <div class="alert {{ $qAccepted ? 'alert-success' : 'alert-danger' }} d-flex gap-2 align-items-start py-2">
            <i class="bi {{ $qAccepted ? 'bi-hand-thumbs-up' : 'bi-hand-thumbs-down' }} mt-1"></i>
            <div class="small">
                <div class="fw-semibold">{{ $qAccepted ? __('The customer accepted this quotation online') : __('The customer rejected this quotation online') }}
                    @if($quotation->customer_response_at) · {{ $quotation->customer_response_at->translatedFormat('d-M-Y H:i') }}@endif</div>
                @if($quotation->customer_response_note)<div>{{ $quotation->customer_response_note }}</div>@endif
            </div>
        </div>
    @endif

    {{-- customer email replies read by Auto Mail Detect: a person applies each one to the quotation or dismisses it --}}
    @if(($replies ?? collect())->isNotEmpty())
        <div class="section" id="qtnReplies">
            <h6><span class="sec-ico"><i class="bi bi-envelope-open"></i></span>{{ __('Customer email replies') }}</h6>
            @foreach($replies as $rp)
                @php($tone = ['accept' => 'success', 'revise' => 'warning', 'cancel' => 'danger', 'question' => 'info'][$rp->decision] ?? 'secondary')
                @php($applyLabel = ['accept' => __('Mark as accepted'), 'revise' => __('Plan the revision'), 'cancel' => __('Record the rejection')][$rp->decision] ?? __('Plan a call-back'))
                <div class="border rounded-3 p-2 mb-2 {{ $rp->status === 'pending' ? 'border-' . $tone : 'opacity-75' }}">
                    <div class="d-flex flex-wrap align-items-center gap-2 small">
                        <span class="badge bg-{{ $tone }}-subtle text-{{ $tone }}-emphasis"><i class="bi bi-robot me-1"></i>{{ $rp->decisionLabel() }}</span>
                        <span class="text-muted">{{ __('AI sure') }} {{ (int) round($rp->confidence * 100) }}%</span>
                        <span class="text-muted ms-auto">{{ $rp->from_name ?: $rp->from_email }}@if($rp->received_at) · {{ $rp->received_at->format('d-m-Y H:i') }}@endif</span>
                    </div>
                    @if($rp->summary)<div class="mt-1">{{ $rp->summary }}</div>@endif
                    @if($rp->requested_changes)<div class="small mt-1"><span class="text-muted">{{ __('Changes asked') }}:</span> {{ $rp->requested_changes }}</div>@endif
                    @if($rp->subject)<div class="small text-muted mt-1 text-truncate" title="{{ $rp->subject }}">{{ __('Subject') }}: {{ $rp->subject }}</div>@endif
                    @if($rp->status === 'pending')
                        <div class="d-flex gap-2 mt-2">
                            <button type="button" class="btn btn-sm btn-{{ $tone === 'secondary' ? 'primary' : $tone }} qr-apply" data-id="{{ $rp->id }}" data-quotation="{{ $quotation->id }}">{{ $applyLabel }}</button>
                            <button type="button" class="btn btn-sm btn-light border qr-dismiss" data-id="{{ $rp->id }}" data-quotation="{{ $quotation->id }}">{{ __('Dismiss') }}</button>
                        </div>
                    @else
                        <div class="small text-muted mt-1">{{ $rp->status === 'applied' ? __('Applied') : __('Dismissed') }}@if($rp->handled_at) · {{ $rp->handled_at->format('d-m-Y H:i') }}@endif</div>
                    @endif
                </div>
            @endforeach
        </div>
    @endif

    @if($revisions->isNotEmpty())
        <div class="section">
            <h6><span class="sec-ico"><i class="bi bi-arrow-clockwise"></i></span>{{ __('Revisions') }}</h6>
            <div class="px-3 py-2">
                @foreach($revisions as $rev)
                    <div class="d-flex justify-content-between align-items-start gap-2 py-1 border-bottom small">
                        <div>
                            @if($rev->id === $quotation->id)
                                <b>{{ $rev->row_no }}</b> <span class="text-muted small">· {{ __('This one') }}</span>
                            @else
                                <a href="#" class="open-revision text-primary text-decoration-none fw-semibold" data-id="{{ $rev->id }}" data-no="{{ $rev->row_no }}">{{ $rev->row_no }}</a>
                            @endif
                            @if($rev->revision_notes)<div class="text-muted">{{ $rev->revision_notes }}</div>@endif
                        </div>
                        <div class="text-end text-nowrap">
                            <div>{{ \App\Enums\QuotationEnum::tryFrom((int) $rev->status)?->label() }}</div>
                            <div class="text-muted">{{ showDate($rev->posted_at) }}</div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <div class="section">
        <h6><span class="sec-ico"><i class="bi bi-person-vcard"></i></span>{{ __('Party & Quotation Information') }}</h6>
        <div class="info-grid">
            <div><strong>{{ __('Party') }}:</strong><span>@if($quotation->customer_id)<a href="#" class="open-linked text-primary text-decoration-none" data-type="customer" data-id="{{ $quotation->customer_id }}" data-title="{{ $partyName }}">{{ $partyName }}</a>@else{{ $partyName }}@endif</span></div>
            <div><strong>{{ __('Quote No') }}:</strong><span>#{{ $quotation->row_no }}</span></div>
            <div><strong>{{ __('Email') }}:</strong><span>{{ $partyEmail }}</span></div>
            <div><strong>{{ __('Quotation Date') }}:</strong><span>{{ showDate($quotation->posted_at) }}</span></div>
            <div><strong>{{ __('Phone') }}:</strong><span>{{ $partyPhone }}</span></div>
            <div><strong>{{ __('Valid Until') }}:</strong><span>{{ showDate($quotation->valid_until) }}</span></div>
            <div><strong>{{ __('Prepared By') }}:</strong><span>{{ $quotation->prepared_by ?? '-' }}</span></div>
            <div><strong>{{ __('Salesperson') }}:</strong><span>{{ $quotation->salesperson_id ? (\Illuminate\Support\Facades\DB::table('users')->where('company_id', companyId())->where('id', $quotation->salesperson_id)->value('name') ?: '-') : '-' }}</span></div>
            <div><strong>{{ __('Currency') }}:</strong><span>{{ $quotation->currency ? strtoupper($quotation->currency) . ((float) $quotation->currency_rate && (float) $quotation->currency_rate != 1 ? ' · ' . __('rate') . ' ' . (float) $quotation->currency_rate : '') : '-' }}</span></div>
            <div><strong>{{ __('Services') }}:</strong><span>{{ $quotation->services ? (function ($v) { $l = is_array($v) ? $v : (json_decode((string) $v, true) ?: []); return $l ? services($l) : '-'; })($quotation->services) : '-' }}</span></div>
            <div><strong>{{ __('Shipment Mode') }}:</strong><span>{{ shipmentMode()[$quotation->shipment_mode] ?? '-' }}</span></div>
            <div><strong>{{ __('Department') }}:</strong><span>{{ $quotation->activity->name ?? '-' }}</span></div>
            <div><strong>{{ __('Shipment Category') }}:</strong><span>{{ $quotation->shipment_category ? ucfirst($quotation->shipment_category) : '-' }}</span></div>
            <div><strong>{{ __('Status') }}:</strong><span>{{ \App\Enums\QuotationEnum::tryFrom($quotation->status)?->label() ?? '-' }}</span></div>
        </div>
    </div>

    <div class="section">
        <h6><span class="sec-ico"><i class="bi bi-signpost-split"></i></span>{{ __('Shipment Routing') }}</h6>
        <div class="info-grid">
            <div><strong>{{ __('Place of Receipt') }}:</strong><span>{{ $quotation->place_of_receipt ?? '-' }}</span></div>
            <div><strong>{{ __('POL') }}:</strong><span>{{ $quotation->pol ?? '-' }}</span></div>
            <div><strong>{{ __('POD') }}:</strong><span>{{ $quotation->pod ?? '-' }}</span></div>
            <div><strong>{{ __('Place of Delivery') }}:</strong><span>{{ $quotation->place_of_delivery ?? '-' }}</span></div>
            <div><strong>{{ __('Final Destination') }}:</strong><span>{{ $quotation->final_destination ?? '-' }}</span></div>
            <div><strong>{{ __('Incoterm') }}:</strong><span>{{ $quotation->incoterm ?? '-' }}</span></div>
            <div><strong>{{ __('Carrier') }}:</strong><span>{{ $quotation->carrier ?? '-' }}</span></div>
            <div><strong>{{ __('Vessel / Voyage') }}:</strong><span>{{ trim(($quotation->vessel_name ?? '') . ' ' . ($quotation->voyage_no ?? '')) ?: '-' }}</span></div>
            <div><strong>{{ __('Pickup Date') }}:</strong><span>{{ $quotation->pickup_date ? showDate($quotation->pickup_date) : '-' }}</span></div>
            <div><strong>{{ __('Shipper') }}:</strong><span>{{ $quotation->shipper ?: '-' }}</span></div>
            <div class="col-span-2"><strong>{{ __('Pickup Address') }}:</strong><span>{{ $quotation->pickup_address ?: '-' }}</span></div>
        </div>
    </div>

    <div class="section">
        <h6>{{ __('Cargo') }}</h6>
        <div class="info-grid">
            <div><strong>{{ __('Commodity') }}:</strong><span>{{ $quotation->commodity ?: '-' }}</span></div>
            <div><strong>{{ __('HS Code') }}:</strong><span>{{ $quotation->hs_code ?: '-' }}</span></div>
            <div><strong>{{ __('Gross Weight') }}:</strong><span>{{ (float) $quotation->gross_weight ? rtrim(rtrim(number_format((float) $quotation->gross_weight, 3), '0'), '.') . ' ' . ($quotation->weight_unit ?: 'kg') : '-' }}</span></div>
            <div><strong>{{ __('Volume') }}:</strong><span>{{ (float) $quotation->volume ? rtrim(rtrim(number_format((float) $quotation->volume, 3), '0'), '.') . ' ' . ($quotation->volume_unit ?: 'CBM') : '-' }}</span></div>
            <div><strong>{{ __('No. of Pieces') }}:</strong><span>{{ $quotation->no_of_pcs ?: '-' }}</span></div>
            <div><strong>{{ __('Containers') }}:</strong><span>{{ $quotation->no_of_containers ? $quotation->no_of_containers . ($quotation->container_type ? ' × ' . $quotation->container_type : '') : '-' }}</span></div>
            <div class="col-span-2"><strong>{{ __('Cargo Description') }}:</strong><span>{{ $quotation->cargo_description ?: '-' }}</span></div>
            @if($quotation->consignment_remarks)<div class="col-span-2"><strong>{{ __('Consignment Remarks') }}:</strong><span>{{ $quotation->consignment_remarks }}</span></div>@endif
        </div>
    </div>

    @if($quotation->lost_note || $quotation->rejection_reason || $quotation->revision_notes)
        <div class="section">
            <h6>{{ __('Outcome') }}</h6>
            <div class="info-grid">
                @if($quotation->revision_notes)<div class="col-span-2"><strong>{{ __('Revision Notes') }}:</strong><span>{{ $quotation->revision_notes }}</span></div>@endif
                @if($quotation->rejection_reason)<div class="col-span-2"><strong>{{ __('Rejection Reason') }}:</strong><span>{{ $quotation->rejection_reason }}</span></div>@endif
                @if($quotation->lost_note)<div class="col-span-2"><strong>{{ __('Lost Reason') }}:</strong><span>{{ $quotation->lost_note }}</span></div>@endif
            </div>
        </div>
    @endif

    @if($quotation->terms || $quotation->notes)
        <div class="section">
            <h6><span class="sec-ico"><i class="bi bi-chat-left-text"></i></span>{{ __('Additional Information') }}</h6>
            @if($quotation->terms)
                <p class="mb-2"><strong>{{ __('Terms & Conditions') }}:</strong> {{ $quotation->terms }}</p>
            @endif
            @if($quotation->notes)
                <p class="mb-0"><strong>{{ __('Notes') }}:</strong> {{ $quotation->notes }}</p>
            @endif
        </div>
    @endif

</div>

<!-- Container Tab -->
<div class="tab-pane fade" id="quotationContainerTab" role="tabpanel">
    @if($quotation->containers && $quotation->containers->count())
        <div class="table-responsive q-tbl">
            <table class="table table-sm align-middle">
                <thead>
                <tr>
                    <th>#</th><th>{{ __('Size') }}</th><th>{{ __('Container No') }}</th><th>{{ __('Seal No') }}</th>
                    <th>{{ __('Gross Wt') }}</th><th>{{ __('Net Wt') }}</th><th>CBM</th><th>{{ __('Hazardous') }}</th>
                </tr>
                </thead>
                <tbody>
                @foreach($quotation->containers as $i => $c)
                    <tr>
                        <td>{{ $i + 1 }}</td>
                        <td>{{ $c->container_size }}</td>
                        <td>{{ $c->container_number ?? '-' }}</td>
                        <td>{{ $c->seal_number ?? '-' }}</td>
                        <td>{{ $c->gross_weight }}</td>
                        <td>{{ $c->net_weight }}</td>
                        <td>{{ $c->volume }}</td>
                        <td>{{ $c->hazardous }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @else
        <div class="text-center py-5 text-muted">
            <i class="bi bi-box-seam fs-2 mb-2 d-block"></i>
            {{ __('No containers added to this quotation.') }}
        </div>
    @endif
</div>

<!-- Package Tab -->
<div class="tab-pane fade" id="quotationPackageTab" role="tabpanel">
    @if($quotation->packages && $quotation->packages->count())
        <div class="table-responsive q-tbl">
            <table class="table table-sm align-middle">
                <thead>
                <tr>
                    <th>#</th><th>{{ __('Commodity') }}</th><th>{{ __('Description') }}</th><th>{{ __('HS Code') }}</th>
                    <th>L</th><th>W</th><th>H</th><th>{{ __('Weight') }}</th>
                </tr>
                </thead>
                <tbody>
                @foreach($quotation->packages as $i => $p)
                    <tr>
                        <td>{{ $i + 1 }}</td>
                        <td>{{ commodityType()[$p->commodity_type] ?? $p->commodity_type }}</td>
                        <td>{{ $p->description_goods }}</td>
                        <td>{{ $p->hs_code }}</td>
                        <td>{{ $p->length }}</td>
                        <td>{{ $p->width }}</td>
                        <td>{{ $p->height }}</td>
                        <td>{{ $p->package_weight }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @else
        <div class="text-center py-5 text-muted">
            <i class="bi bi-boxes fs-2 mb-2 d-block"></i>
            {{ __('No packages added to this quotation.') }}
        </div>
    @endif
</div>

<!-- Charges Tab -->
<div class="tab-pane fade" id="quotationChargesTab" role="tabpanel">
    @php($drawerOptions = $quotation->options()->get()->keyBy('id'))
    @if($drawerOptions->count())
        <div class="d-flex flex-wrap gap-2 mb-2">
            @foreach($drawerOptions as $opt)
                <span class="badge rounded-pill {{ $opt->is_primary ? 'bg-primary' : 'bg-light text-dark border' }} px-3 py-2">
                    {{ __('Option :n', ['n' => $opt->option_no]) }}: {{ $opt->carrier ?: '-' }}@if($opt->transit_time) · {{ $opt->transit_time }}@endif
                    @if($opt->is_primary) · {{ __('Chosen') }}@endif
                </span>
            @endforeach
        </div>
    @endif
    @if($quotation->charges && $quotation->charges->count())
        <div class="table-responsive q-tbl">
            <table class="table table-sm align-middle">
                <thead>
                <tr>
                    <th>#</th><th>{{ __('Charge Description') }}</th>@if($drawerOptions->count())<th>{{ __('Option') }}</th>@endif<th>{{ __('Unit') }}</th><th class="text-end">{{ __('Qty') }}</th>
                    <th class="text-end">{{ __('Rate') }}</th><th>{{ __('Currency') }}</th><th class="text-end">{{ __('FCY Amount') }}</th><th class="text-end">{{ __('Local Amount') }}</th>
                </tr>
                </thead>
                <tbody>
                @foreach($quotation->charges as $i => $charge)
                    <tr>
                        <td>{{ $i + 1 }}</td>
                        <td>{{ $charge->charge_description }}@if(($charge->basis ?? 'fixed') !== 'fixed') <span class="badge bg-warning-subtle text-warning-emphasis">{{ __(\App\Models\Quotation\QuotationCharge::BASES[$charge->basis] ?? $charge->basis) }}</span>@endif</td>
                        @if($drawerOptions->count())<td>{{ $charge->option_id ? __('Option :n', ['n' => $drawerOptions[$charge->option_id]->option_no ?? '?']) : __('All options') }}</td>@endif
                        <td>{{ $charge->unit ?? '-' }}</td>
                        <td class="text-end">{{ $charge->qty }}</td>
                        <td class="text-end">{{ number_format($charge->amount_per_qty ?? 0, lineDecimals()) }}</td>
                        <td>{{ $charge->currency ?? '-' }}</td>
                        <td class="text-end">{{ number_format($charge->fcy_amount ?? 0, lineDecimals()) }}</td>
                        <td class="text-end">{{ number_format($charge->local_amount ?? 0, lineDecimals()) }}</td>
                    </tr>
                @endforeach
                </tbody>
                <tfoot>
                <tr class="fw-bold">
                    <td colspan="{{ $drawerOptions->count() ? 8 : 7 }}" class="text-end">{{ $drawerOptions->count() ? __('Total (chosen option)') : __('Total') }}</td>
                    <td class="text-end">{{ number_format($quotation->chargesTotal(), 2) }}</td>
                </tr>
                </tfoot>
            </table>
        </div>
    @else
        <div class="text-center py-5 text-muted">
            <i class="bi bi-receipt fs-2 mb-2 d-block"></i>
            {{ __('No charges added to this quotation.') }}
        </div>
    @endif
</div>

<!-- Time Frame Tab -->
<div class="tab-pane fade" id="quotationTimeFrameTab" role="tabpanel">
    <div class="section">
        <h6><span class="sec-ico"><i class="bi bi-clock-history"></i></span>{{ __('Time Frame') }}</h6>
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
        document.querySelectorAll('.tab-pane[id^="quotation"] .info-grid span').forEach(function (el) {
            if (el.textContent.trim() === '-') el.classList.add('is-empty');
        });
    })();
</script>
