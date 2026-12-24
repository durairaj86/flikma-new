{{-- Quotation print, letter layout (Settings › Quotation › Print layout = Letter): the way a forwarder emails a quote. Greeting and opening
     text, the cargo summary line, each carrier option (OPTION 1, OPTION 2 ...) with its rates as sentences and its transit facts, the lines
     for every option, approximate charges, notes, the term sections, closing text and who prepared it. No qty / VAT / totals table. --}}
@extends('modules.common.print-doc.layout', [
    'pageTitle' => __('Quotation') . ' — ' . $quotation->row_no,
    'docTitle' => ['QUOTATION', 'عرض سعر'],
    'refLabelAr' => 'رقم العرض',
    'refNo' => $quotation->row_no,
    'pill' => $validUntil ? 'Valid Until ' . $validUntil->format('d-m-Y') : null,
    'toLabel' => ['Quotation To', 'عرض سعر إلى'],
    'detailsLabel' => ['Quotation Details', 'تفاصيل العرض'],
    'details' => array_values(array_filter([
        ['Date', 'التاريخ', $issued?->format('d.m.Y')],
        ['Valid Until', 'صالح حتى', $validUntil?->format('d.m.Y')],
        filled($quotation->customer_ref) ? ['Customer Ref / PO', 'مرجع العميل', $quotation->customer_ref] : null,
        $route ? ['Route', 'المسار', implode(' → ', $route)] : null,
        filled($quotation->incoterm) ? ['Incoterm', 'شرط التسليم', $quotation->incoterm] : null,
    ])),
    'footerLine' => ['WE APPRECIATE THE OPPORTUNITY TO QUOTE FOR YOUR BUSINESS!', 'نقدّر لكم فرصة تقديم هذا العرض!'],
])

@section('body')
    <style>
        .letter p { font-size: 9.5pt; margin: 0 0 8px; white-space: pre-line; }
        .subject { font-size: 10pt; margin-top: 14px; }
        .cargo-line { text-align: center; font-weight: bold; font-size: 10pt; color: #111827; margin: 14px 0 10px; }
        .opt-head { font-size: 10.5pt; font-weight: bold; color: var(--accent); margin: 14px 0 6px; text-decoration: underline; }
        .opt-head .chosen { font-size: 7.5pt; color: #047857; border: 1px solid #047857; border-radius: 8px; padding: 0 6px; margin-left: 6px; text-decoration: none; display: inline-block; }
        ul.rates { margin: 0 0 6px 18px; padding: 0; }
        ul.rates li { font-size: 9.5pt; margin: 0 0 4px; list-style: disc; }
        ul.rates li b { color: #111827; }
        ul.rates li .rm { color: #6b7280; font-size: 8.5pt; }
        table.facts { width: auto; margin: 2px 0 4px 34px; }
        table.facts td { font-size: 9pt; padding: 1px 0; }
        table.facts td.k { color: #374151; padding-right: 10px; min-width: 120px; }
        table.facts td.k:before { content: "o "; color: #6b7280; }
        table.kv { width: auto; margin: 6px 0 8px 18px; }
        table.kv td { font-size: 9.5pt; padding: 3px 0; }
        table.kv td.k { font-weight: bold; color: #111827; padding-right: 20px; width: 280px; }
        .opt-remarks { font-size: 9pt; margin: 2px 0 6px 34px; color: #374151; }
        .sec-head { font-size: 9.5pt; font-weight: bold; color: #111827; margin: 16px 0 6px; text-decoration: underline; }
        ul.bullets { margin: 0 0 0 18px; padding: 0; }
        ul.bullets li { font-size: 8.5pt; color: #374151; margin: 0 0 3px; list-style: square; }
        .sign-off { margin-top: 14px; font-size: 9.5pt; }
    </style>

    <div class="letter" style="margin-top: 14px;">
        @if(filled($quotation->subject))
            <div class="subject"><b>Subject:</b> {{ $quotation->subject }}</div>
        @endif

        <div style="margin-top: 12px;">
            @if(filled($greeting))<p>{{ $greeting }}</p>@endif
            @if(filled($opening))<p>{{ $opening }}</p>@endif
            @if(filled($openingAr))<p class="ar" style="text-align: right;">{{ $openingAr }}</p>@endif
        </div>

        @if($cargoLine !== '')
            <div class="cargo-line">{{ $cargoLine }}</div>
        @endif

        {{-- one carrier: its rates and facts without an OPTION heading; several: OPTION 1, OPTION 2 ... --}}
        @php($several = count($optionBlocks) > 1)
        @foreach($optionBlocks as $block)
            @if($several)
                <div class="opt-head">OPTION {{ $block['no'] }}@if($block['primary'] && $quotation->customer_status == \App\Models\Quotation\Quotation::CUSTOMER_ACCEPTED)<span class="chosen">CHOSEN</span>@endif</div>
            @endif
            @if($mode === 'land')
                <table class="kv">
                    @foreach($block['lines'] as $l)
                        <tr><td class="k">{{ strtoupper($l['label']) }}</td><td>{{ $l['value'] }}@if($l['remarks']) <span class="muted">— {{ $l['remarks'] }}</span>@endif</td></tr>
                    @endforeach
                    @foreach($block['facts'] as [$k, $v])
                        <tr><td class="k">{{ strtoupper($k) }}</td><td>{{ $v }}</td></tr>
                    @endforeach
                </table>
            @else
                @if($block['lines'])
                    <ul class="rates">
                        @foreach($block['lines'] as $l)
                            <li>{{ $l['label'] }}: <b>{{ $l['value'] }}</b>@if($l['remarks']) <span class="rm">— {{ $l['remarks'] }}</span>@endif</li>
                        @endforeach
                    </ul>
                @endif
                @if($block['facts'])
                    <table class="facts">
                        @foreach($block['facts'] as [$k, $v])
                            <tr><td class="k">{{ $k }}</td><td>: {{ $v }}</td></tr>
                        @endforeach
                    </table>
                @endif
            @endif
            @if(filled($block['remarks']))
                <div class="opt-remarks">o {{ $block['remarks'] }}</div>
            @endif
        @endforeach

        {{-- lines for every option (clearance, transport, border charges ...) --}}
        @if($commonLines)
            @if($several)<div class="opt-head" style="text-decoration: none; color: #111827;">Applicable to all options</div>@endif
            @if($mode === 'land')
                <table class="kv">
                    @foreach($commonLines as $l)
                        <tr><td class="k">{{ $l['label'] }}</td><td>{{ $l['value'] }}@if($l['remarks']) <span class="muted">— {{ $l['remarks'] }}</span>@endif</td></tr>
                    @endforeach
                </table>
            @else
                <ul class="rates" style="margin-top: 8px;">
                    @foreach($commonLines as $l)
                        <li>{{ $l['label'] }}: <b>{{ $l['value'] }}</b>@if($l['remarks']) <span class="rm">— {{ $l['remarks'] }}</span>@endif</li>
                    @endforeach
                </ul>
            @endif
        @endif

        @if($headerFacts)
            <table class="facts" style="margin-left: 18px;">
                @foreach($headerFacts as [$k, $v])
                    <tr><td class="k">{{ $k }}</td><td>: {{ $v }}</td></tr>
                @endforeach
            </table>
        @endif

        @if($approxLines)
            <div class="sec-head">Approximate Charges (billed as actuals)</div>
            <table class="kv">
                @foreach($approxLines as $l)
                    <tr><td class="k" style="font-weight: normal;">{{ $l['label'] }}</td><td><b>{{ $l['value'] }}</b>@if($l['remarks']) <span class="muted">— {{ $l['remarks'] }}</span>@endif</td></tr>
                @endforeach
            </table>
        @endif

        @if(!$optionBlocks && !$commonLines && !$approxLines)
            <p class="muted" style="margin-top: 10px;">No rates on this quotation yet.</p>
        @endif

        @if($notes !== '')
            <p style="margin-top: 12px;">{{ $notes }}</p>
        @endif

        @foreach($termSections as $sec)
            <div style="page-break-inside: auto;">
                @if(filled($sec['title']))<div class="sec-head">{{ $sec['title'] }}</div>@endif
                <ul class="bullets" @if(!filled($sec['title'])) style="margin-top: 14px;" @endif>
                    @foreach($sec['items'] as $item)
                        <li>{{ $item }}</li>
                    @endforeach
                </ul>
            </div>
        @endforeach

        <div style="margin-top: 16px; page-break-inside: avoid;">
            @if(filled($closing))<p>{{ $closing }}</p>@endif
            @if(filled($closingAr))<p class="ar" style="text-align: right;">{{ $closingAr }}</p>@endif
            @if(filled($signOff))<div class="sign-off">{{ $signOff }}</div>@endif
            @if($preparer)
                <div style="margin-top: 6px; font-size: 9pt;">
                    <b>{{ $preparer->name }}</b>
                    @if($preparer->phone)<br><span dir="ltr">{{ $preparer->phone }}</span>@endif
                    @if($preparer->email)<br>{{ $preparer->email }}@endif
                </div>
            @endif
            <div style="font-size: 9pt; color: #111827; margin-top: 4px;">{{ $company->name }}</div>
        </div>
    </div>
@endsection
