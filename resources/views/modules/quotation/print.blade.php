{{-- Quotation print (FastFatoora quotation layout, shared with the supplier invoice and job prints): Quotation To + Details, subject and cargo,
     the charge lines with VAT (one table per carrier option with its transit details, the lines for every option, an option comparison),
     notes + totals of the chosen option, terms (bank details only when Settings › Quotation shows them), signatures. --}}
@extends('modules.common.print-doc.layout', [
    'pageTitle' => __('Quotation') . ' — ' . $quotation->row_no,
    'docTitle' => ['QUOTATION', 'عرض سعر'],
    'refLabelAr' => 'رقم العرض',
    'refNo' => $quotation->row_no,
    'pill' => $validUntil ? 'Valid Until ' . $validUntil->format('d-m-Y') : null,
    'toLabel' => ['Quotation To', 'عرض سعر إلى'],
    'detailsLabel' => ['Quotation Details', 'تفاصيل العرض'],
    'details' => array_values(array_filter([
        ['Issue Date', 'تاريخ الإصدار', $issued?->format('d-m-Y')],
        ['Valid Until', 'صالح حتى', $validUntil?->format('d-m-Y')],
        ['Currency', 'العملة', $currency],
        filled($quotation->customer_ref) ? ['Customer Ref / PO', 'مرجع العميل', $quotation->customer_ref] : null,
    ])),
    'footerLine' => ['WE APPRECIATE THE OPPORTUNITY TO QUOTE FOR YOUR BUSINESS!', 'نقدّر لكم فرصة تقديم هذا العرض!'],
])

@section('body')
    @if(filled($quotation->subject))
        <div style="margin-top: 16px; font-size: 10pt; color: #111827;"><b>Subject | <span class="ar">الموضوع</span>:</b> {{ $quotation->subject }}</div>
    @endif
    @if($cargoLine !== '')
        <div style="margin-top: 8px; font-size: 9pt; font-weight: bold; color: #374151;">{{ $cargoLine }}</div>
    @endif

    @include('modules.quotation.print-cargo', ['hideCarrier' => $optionTables->count() > 1])

    @php($several = $optionTables->count() > 1)
    @if($optionTables->isNotEmpty())
        {{-- one block per carrier option: heading bar, its transit details, its own lines and their subtotal --}}
        @foreach($optionTables as $opt)
            <div style="margin-top: 22px; page-break-inside: avoid;">
                <table style="background: var(--accent); color: #fff;">
                    <tr>
                        <td style="padding: 6px 10px; font-weight: bold; font-size: 10pt; letter-spacing: .5px;">
                            @if($several)OPTION {{ $opt['no'] }} | <span class="ar">الخيار</span>@else CARRIER | <span class="ar">الناقل</span>@endif
                            @if($opt['carrier']) &nbsp;—&nbsp; {{ $opt['carrier'] }}@endif
                        </td>
                        <td style="padding: 6px 10px; text-align: right; font-size: 8.5pt;">
                            @if($several && $opt['chosen'])<span style="background: #fff; color: var(--accent); border-radius: 8px; padding: 1px 8px; font-weight: bold;">{{ (int) $quotation->customer_status === \App\Models\Quotation\Quotation::CUSTOMER_ACCEPTED ? 'CHOSEN BY CUSTOMER' : 'RECOMMENDED' }}</span>@endif
                        </td>
                    </tr>
                </table>
                @if($opt['facts'])
                    <table style="border: 1px solid #e5e7eb; border-top: 0;">
                        <tr>
                            @foreach($opt['facts'] as [$k, $v])
                                <td valign="top" style="padding: 6px 10px; border-right: 1px solid #f1f5f9;">
                                    <div class="label" style="font-size: 7pt;">{{ $k }}</div>
                                    <div style="font-size: 9pt; color: #111827; font-weight: bold; margin-top: 2px;">{{ $v }}</div>
                                </td>
                            @endforeach
                        </tr>
                    </table>
                @endif
                @if(filled($opt['remarks']))
                    <div style="font-size: 8.5pt; color: #374151; padding: 5px 10px; border: 1px solid #e5e7eb; border-top: 0; background: #f9fafb;">{{ $opt['remarks'] }}</div>
                @endif
            </div>
            @include('modules.quotation.print-lines', ['rows' => $opt['lines'], 'marginTop' => 14, 'emptyText' => 'No charges for this option; see the charges for all options below.',
                'subtotal' => $opt['lines']->isNotEmpty() ? $opt['own'] : null, 'subtotalLabel' => ($several ? 'Option ' . $opt['no'] : 'Carrier') . ' charges'])
        @endforeach

        @if($commonRows->isNotEmpty())
            <div class="section-head" style="margin-top: 24px;">{{ $several ? 'Charges for all options' : 'Other charges' }} | <span class="ar">{{ $several ? 'رسوم لكل الخيارات' : 'رسوم أخرى' }}</span></div>
            @include('modules.quotation.print-lines', ['rows' => $commonRows, 'marginTop' => 6])
        @endif

        {{-- the options side by side: each one's total with the charges for all options --}}
        @if($several)
            <div class="section-head" style="margin-top: 24px; page-break-before: auto;">Option comparison | <span class="ar">مقارنة الخيارات</span></div>
            <table class="items" style="margin-top: 6px; page-break-inside: avoid;">
                <thead>
                <tr>
                    <th align="left">Option <span class="ar">الخيار</span></th>
                    <th align="left">Carrier <span class="ar">الناقل</span></th>
                    <th align="left">Transit <span class="ar">مدة العبور</span></th>
                    <th align="left">Routing <span class="ar">المسار</span></th>
                    <th align="right">Before VAT <span class="ar">قبل الضريبة</span></th>
                    <th align="right">VAT <span class="ar">الضريبة</span></th>
                    <th align="right">Total <span class="ar">الإجمالي</span></th>
                </tr>
                </thead>
                <tbody>
                @foreach($optionTables as $opt)
                    @php($facts = collect($opt['facts'])->mapWithKeys(fn($f) => [$f[0] => $f[1]]))
                    <tr @if($opt['chosen']) style="background: #eef2ff;" @endif>
                        <td><b>Option {{ $opt['no'] }}</b>@if($opt['chosen'])<div class="accent" style="font-size: 7.5pt; font-weight: bold;">{{ (int) $quotation->customer_status === \App\Models\Quotation\Quotation::CUSTOMER_ACCEPTED ? 'Chosen' : 'Recommended' }}</div>@endif</td>
                        <td>{{ $opt['carrier'] ?: '-' }}</td>
                        <td>{{ $facts['Transit Time'] ?? '-' }}</td>
                        <td>{{ $facts['Routing'] ?? '-' }}</td>
                        <td class="num">{{ number_format($opt['total']['sub'], 2) }}</td>
                        <td class="num">{{ number_format($opt['total']['vat'], 2) }}</td>
                        <td class="num"><b>{!! printMoney($opt['total']['total'], $currency) !!}</b></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <div class="muted" style="font-size: 7.5pt; margin-top: 4px;">Each total includes the charges for all options. Approx. and "as per actual" charges are not included.</div>
        @endif
    @else
        @include('modules.quotation.print-lines', ['rows' => $commonRows, 'marginTop' => 26, 'emptyText' => 'No charges on this quotation yet.'])
    @endif

    @if($several && $chosenOption)
        <div style="margin-top: 18px; text-align: right; font-size: 8.5pt; font-weight: bold; color: #111827;">Totals for Option {{ $chosenOption['no'] }}@if($chosenOption['carrier']) — {{ $chosenOption['carrier'] }}@endif | <span class="ar">إجمالي الخيار المختار</span></div>
    @endif
    @include('modules.common.print-doc.totals', [
        'notesText' => $notes !== '' ? $notes : 'No specific notes for this quotation.',
        'subTotal' => $subTotal, 'vatTotal' => $vatTotal, 'grandTotal' => $grandTotal, 'currency' => $currency,
    ])

    {{-- terms full width; bank details beside them only when Settings › Quotation says Show (payment details normally go on the proforma / invoice) --}}
    <div class="rule" style="margin-top: 16px;"></div>
    <table style="margin-top: 8px;">
        <tr>
            @if($bank)
                <td width="40%" valign="top" style="padding-right: 22px; border-right: 1px solid #e5e7eb; page-break-inside: avoid;">
                    <div class="label" style="color: #111827; font-size: 9pt;">Bank Details | <span class="ar">بيانات البنك</span></div>
                    <table class="bank" style="margin-top: 8px;">
                        <tr><td width="38%">Bank Name</td><td><b>: {{ $bank->name ?? '' }}</b></td></tr>
                        <tr><td>Account Name</td><td>: {{ ($bank->account_name ?? null) ?: $company->name }}</td></tr>
                        <tr><td>Account No.</td><td>: {{ $bank->account_no ?? '' }}</td></tr>
                        <tr><td>IBAN No.</td><td>: {{ $bank->iban ?? '' }}</td></tr>
                        <tr><td>SWIFT Code</td><td>: {{ $bank->swift ?? '' }}</td></tr>
                    </table>
                </td>
            @endif
            <td valign="top" @if($bank) style="padding-left: 22px;" @endif>
                <div class="label" style="color: #111827; font-size: 9pt;">Terms &amp; Conditions | <span class="ar">الشروط والأحكام</span></div>
                <ul class="terms" style="margin-top: 8px;">
                    @forelse($terms as $t)
                        @if(in_array($t, $termTitles ?? [], true))
                            <li style="font-weight: bold; color: #111827; margin-top: 6px;">{{ $t }}</li>
                        @else
                            <li>• {{ $t }}</li>
                        @endif
                    @empty
                        <li>• Prices are subject to VAT as per KSA regulations.</li>
                        @if($validUntil)<li>• This quotation is valid until {{ $validUntil->format('d-m-Y') }}.</li>@endif
                        <li>• Delivery timelines are subject to timely approval of requirements.</li>
                    @endforelse
                </ul>
            </td>
        </tr>
    </table>

    @include('modules.common.print-doc.signatures', ['left' => 'Authorized Signature', 'right' => 'Customer Acceptance'])
@endsection
