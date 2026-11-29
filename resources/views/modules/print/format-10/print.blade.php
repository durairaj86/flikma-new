<!DOCTYPE html>
{{--
    "Standard" invoice print (theme key: standard). One layout built from the best parts of the others:
    FastFatoora header with the accent number box, Bilingual summary strip and Billed From / Billed To blocks,
    AI Fatoora boxed bank and terms panels, Classic totals with amount in words, and (from the old Stylish layout)
    the totals in the company currency for a foreign-currency invoice.
    Same data and the same Invoice Settings toggles (data-toggle) as the other layouts; also prints a credit note ($printDoc).
--}}
@php
    $pl = printDocLabels($customerInvoice, $printDoc ?? null);
    $cust = $customerInvoice->customer;
    $cur = strtoupper((string) $customerInvoice->currency);
    $base = strtoupper((string) (authUserCompany()->currency ?? $cur));
    $foreign = $base !== '' && $cur !== $base;
    $rate = (float) ($customerInvoice->currency_rate ?: 1);
    $tz = $company->timezone ?: config('app.timezone');
    $vatPct = (float) $customerInvoice->sub_total > 0 ? $customerInvoice->tax_total / $customerInvoice->sub_total * 100 : 0;
    $pct = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
@endphp
<html lang="en" dir="ltr">
<head>
    <meta charset="UTF-8">
    <title>{{ ucwords(strtolower($pl['title'])) }} — {{ invoiceNumberLabel($customerInvoice) }}</title>
    <style>
        .repeat-wrap { border-collapse: collapse; table-layout: auto; height: calc(100vh - 32px); }
        .repeat-wrap > thead { display: table-header-group; }
        .repeat-wrap > tfoot { display: table-footer-group; }
        .repeat-wrap > tbody > tr > td { height: 100%; }
        .keep-together, .keep-together > tbody > tr { page-break-inside: avoid; break-inside: avoid; }
        @media print {
            .repeat-wrap > tfoot > tr > td.foot-spacer { height: 46px; }
            .page-foot { position: fixed; bottom: 0; left: 50%; transform: translateX(-50%); width: 750px; margin-top: 0 !important; }
        }

        @font-face { font-family: 'Body'; src: url('file://{{ public_path('fonts/LiberationSans-Regular.ttf') }}'); font-weight: normal; }
        @font-face { font-family: 'Body'; src: url('file://{{ public_path('fonts/LiberationSans-Bold.ttf') }}'); font-weight: bold; }
        @font-face { font-family: 'NotoArabic'; src: url('file://{{ public_path('fonts/NotoSansArabic-Regular.ttf') }}'); font-weight: normal; }
        @font-face { font-family: 'NotoArabic'; src: url('file://{{ public_path('fonts/NotoSansArabic-Bold.ttf') }}'); font-weight: bold; }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Body', 'NotoArabic', sans-serif; color: #111827; font-size: 9pt; line-height: 1.4; background: #fff; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        @page { margin: 16px; }
        .page { width: 750px; margin: 0 auto; background: #fff; position: relative; min-height: 98vh; }
        .ar { font-family: 'NotoArabic', 'Body', sans-serif; direction: rtl; unicode-bidi: isolate; }
        .muted { color: #6b7280; }
        .dark { color: #111827; }
        table { border-collapse: collapse; width: 100%; table-layout: fixed; word-wrap: break-word; }
        .watermark { position: absolute; top: 45%; left: 50%; transform: translate(-50%, -50%) rotate(-30deg); font-size: 90pt; font-weight: 900; color: rgba(150, 150, 150, .08); z-index: 999; white-space: nowrap; pointer-events: none; }

        /* small bilingual caption: English | Arabic */
        .cap { font-size: 7pt; font-weight: bold; text-transform: uppercase; letter-spacing: .5px; color: #6b7280; }
        .cap .ar { font-weight: normal; letter-spacing: 0; text-transform: none; }

        /* summary strip */
        .strip td { padding: 8px 10px; border: 1px solid #e5e7eb; vertical-align: top; }
        .strip .v { font-size: 10pt; font-weight: bold; margin-top: 3px; color: #111827; }
        .strip .big { font-size: 13pt; color: var(--accent); }

        /* party cards */
        .card { border: 1px solid #e5e7eb; border-radius: 6px; overflow: hidden; }
        .card .head { background: var(--accent); color: #fff; font-size: 8pt; font-weight: bold; padding: 5px 10px; letter-spacing: .3px; }
        .card .head .ar { font-weight: normal; }
        .card .body { padding: 8px 10px; font-size: 8.5pt; line-height: 1.55; }
        .card .name { font-size: 10pt; font-weight: bold; color: #111827; }
        .card .kv td { padding: 1px 0; font-size: 8pt; }
        .card .kv td:first-child { color: #6b7280; width: 38%; }

        /* line items */
        table.items th { background: var(--accent); color: #fff; font-size: 7.5pt; font-weight: bold; padding: 6px 4px; text-transform: uppercase; letter-spacing: .3px; white-space: nowrap; line-height: 1.35; }
        table.items th .ar { display: block; font-weight: normal; font-size: 7pt; text-transform: none; letter-spacing: 0; }
        table.items th[align="left"] .ar { text-align: left; }
        table.items th[align="right"] .ar { text-align: right; }
        table.items td { font-size: 8.5pt; padding: 7px 4px; border-bottom: 1px solid #eef0f3; vertical-align: top; }
        table.items td[align="right"] { white-space: nowrap; }
        table.items tbody tr:nth-child(even) td { background: #fafafa; }

        /* totals */
        .totals td { padding: 5px 10px; font-size: 8.5pt; border-bottom: 1px solid #f1f2f4; }
        .totals td:last-child { text-align: right; font-weight: bold; color: #111827; white-space: nowrap; }
        .totals .muted-row td { color: #6b7280; font-size: 7.5pt; }
        .totals .muted-row td:last-child { color: #6b7280; font-weight: normal; }
        .totals .grand td { background: var(--accent); color: #fff; font-size: 10.5pt; font-weight: bold; border: 0; padding: 8px 10px; }
        .totals .grand td:last-child { color: #fff; }
        /* the Arabic of a totals label goes on its own small line, so the label never wraps mid-word */
        .totals td .ar { display: block; font-size: 7pt; color: #6b7280; margin-top: 1px; text-align: left; }
        .totals .grand td .ar { color: rgba(255, 255, 255, .85); }
        .qr img, .qr svg { width: 118px !important; height: auto !important; display: block; }

        /* boxed panels */
        .panel { border: 1px solid #e5e7eb; border-radius: 6px; padding: 8px 12px; }
        .panel .title { font-size: 8pt; font-weight: bold; color: var(--accent); text-transform: uppercase; letter-spacing: .5px; border-bottom: 1px solid #e5e7eb; padding-bottom: 5px; margin-bottom: 6px; }
        .panel .title .ar { font-weight: normal; text-transform: none; letter-spacing: 0; }
        .panel table td { font-size: 7.5pt; padding: 1.5px 0; }
    </style>
    @php $__colorCssTpl = ':root { --accent: __COLOR__; }'; @endphp
    <style id="dynamic-color-style">{!! str_replace('__COLOR__', $accentColor, $__colorCssTpl) !!}</style>
    <script id="color-css-template" type="application/json">{!! json_encode($__colorCssTpl) !!}</script>
</head>
<body>
<div class="page">
    <table class="repeat-wrap" cellpadding="0" cellspacing="0" border="0" width="100%">
        <thead><tr><td style="padding-bottom: 10px;">
            {{-- header: logo + company | title | number box --}}
            <table cellpadding="0" cellspacing="0" border="0" width="100%">
                <tr>
                    <td width="42%" valign="top">
                        @if($company->logo)
                            <img src="{{ companyLogo() }}" style="max-width: 190px; max-height: 56px;">
                        @else
                            <div style="width: 42px; height: 42px; background: var(--accent); border-radius: 6px; color: #fff; font-size: 20pt; font-weight: bold; text-align: center; line-height: 42px;">{{ strtoupper(substr($company->name ?? 'F', 0, 1)) }}</div>
                        @endif
                        <div class="dark" style="font-size: 11pt; font-weight: bold; margin-top: 6px;">{{ $company->name }}</div>
                        <div class="muted" style="font-size: 8pt; line-height: 1.5; margin-top: 2px;">
                            @if($company->address){{ $company->address }}, @endif{{ $company->city }}@if($company->postal_code) {{ $company->postal_code }}@endif
                            @if($company->vat_number)<br>VAT No: <strong class="dark">{{ $company->vat_number }}</strong>@if($company->cr_number) &nbsp;·&nbsp; CR No: <strong class="dark">{{ $company->cr_number }}</strong>@endif @endif
                        </div>
                    </td>
                    <td width="30%" valign="top" align="center" style="text-align: center; padding-top: 4px;">
                        <div style="font-size: 17pt; font-weight: 900; letter-spacing: 1px; color: var(--accent); line-height: 1.1;">{{ $pl['title'] }}</div>
                        <div class="ar dark" style="font-size: 12pt; font-weight: bold; margin-top: 4px; text-align: center;">{{ $pl['title_ar'] }}</div>
                    </td>
                    <td width="28%" valign="top" align="right" style="text-align: right;">
                        <div style="display: inline-block; background: var(--accent); color: #fff; border-radius: 6px; padding: 7px 14px; text-align: center; min-width: 160px;">
                            <div style="font-size: 6.5pt; letter-spacing: .4px;">{{ strtoupper($pl['no'][0]) }} | <span class="ar">{{ $pl['no'][1] }}</span></div>
                            <div style="font-size: 12pt; font-weight: bold; margin-top: 2px;">{{ invoiceNumberLabel($customerInvoice) }}</div>
                        </div>
                    </td>
                </tr>
            </table>
            <div style="height: 3px; background: var(--accent); margin-top: 10px; border-radius: 2px;"></div>
        </td></tr></thead>

        <tbody><tr><td valign="top">
            @if($customerInvoice->status == 1)
                <div class="watermark">DRAFT</div>
            @elseif($customerInvoice->status == 4)
                <div class="watermark" style="color: rgba(220,38,38,.08);">CANCELLED</div>
            @endif

            {{-- summary strip --}}
            <table class="strip" cellpadding="0" cellspacing="0" border="0" width="100%">
                <tr>
                    <td width="28%">
                        <div class="cap">Total Amount | <span class="ar">إجمالي المبلغ</span></div>
                        <div class="v big">{!! printMoney($customerInvoice->grand_total, $cur) !!}</div>
                    </td>
                    <td width="26%">
                        <div class="cap">{{ $pl['date'][0] }} | <span class="ar">{{ $pl['date'][1] }}</span></div>
                        <div class="v">{{ $customerInvoice->invoice_date ? \Carbon\Carbon::parse($customerInvoice->invoice_date)->format('d M Y') : '-' }}<span data-toggle="show_time" style="font-weight: normal; {{ ($settings->show_time ?? false) ? '' : 'display:none' }}"> {{ \Carbon\Carbon::parse($customerInvoice->created_at)->setTimezone($tz)->format('H:i') }}</span></div>
                    </td>
                    <td width="26%">
                        @if($pl['ref'])
                            <div class="cap">{{ $pl['ref'][0] }} | <span class="ar">{{ $pl['ref'][1] }}</span></div>
                            <div class="v">{{ $pl['ref'][2] }}</div>
                        @else
                            <div class="cap">Due Date | <span class="ar">تاريخ الاستحقاق</span></div>
                            <div class="v">{{ $customerInvoice->due_date ? \Carbon\Carbon::parse($customerInvoice->due_date)->format('d M Y') : '-' }}</div>
                        @endif
                    </td>
                    <td width="20%">
                        <div class="cap">Currency | <span class="ar">العملة</span></div>
                        <div class="v">{{ $cur }}@if($foreign) <span class="muted" style="font-weight: normal; font-size: 8pt;">· {{ rateFormat($rate) }}</span>@endif</div>
                    </td>
                </tr>
            </table>

            {{-- billed from / billed to --}}
            <table cellpadding="0" cellspacing="0" border="0" width="100%" style="margin-top: 12px;">
                <tr>
                    <td width="49%" valign="top">
                        <div class="card">
                            <div class="head">BILLED FROM | <span class="ar">من</span></div>
                            <div class="body">
                                <div class="name">{{ $company->name }}</div>
                                <div class="muted">@if($company->address){{ $company->address }}, @endif{{ $company->city }}@if($company->postal_code), {{ $company->postal_code }}@endif</div>
                                <table class="kv" style="margin-top: 4px;">
                                    @if($company->vat_number)<tr><td>VAT Number</td><td>: {{ $company->vat_number }}</td></tr>@endif
                                    @if($company->cr_number)<tr><td>CR Number</td><td>: {{ $company->cr_number }}</td></tr>@endif
                                    @if($company->phone)<tr><td>Phone</td><td>: <span dir="ltr">{{ $company->phone }}</span></td></tr>@endif
                                </table>
                            </div>
                        </div>
                    </td>
                    <td width="2%"></td>
                    <td width="49%" valign="top">
                        <div class="card">
                            <div class="head">BILLED TO | <span class="ar">إلى</span></div>
                            <div class="body">
                                <div class="name">{{ $cust?->name_en }}</div>
                                @if($cust?->name_ar && $cust->name_ar !== $cust->name_en)<div class="ar dark" style="text-align: left; unicode-bidi: plaintext;">{{ $cust->name_ar }}</div>@endif
                                <div class="muted">{{ $cust?->address1_en }}@if($cust?->city_en), {{ $cust->city_en }}@endif</div>
                                <table class="kv" style="margin-top: 4px;">
                                    @if($cust?->vat_number)<tr><td>VAT Number</td><td>: {{ $cust->vat_number }}</td></tr>@endif
                                    @if($cust?->cr_number)<tr><td>CR Number</td><td>: {{ $cust->cr_number }}</td></tr>@endif
                                    @if($cust?->phone)<tr data-toggle="show_phone" style="{{ ($settings->show_phone ?? true) ? '' : 'display:none' }}"><td>Phone</td><td>: <span dir="ltr">{{ $cust->phone }}</span></td></tr>@endif
                                </table>
                                <div style="margin-top: 3px;">@include('modules.print.partials.address-fields')</div>
                            </div>
                        </div>
                    </td>
                </tr>
            </table>

            @include('modules.print.partials.extra-details', ['splitAddress' => true])

            {{-- line items --}}
            <table width="100%" cellpadding="0" cellspacing="0" border="0" class="items" style="margin-top: 14px;">
                <thead>
                <tr>
                    <th align="left" style="width: 4%;">#<span class="ar">م</span></th>
                    <th align="left" style="width: 24%;">Description<span class="ar">الوصف</span></th>
                    <th align="left" style="width: 8%;{{ ($settings->hsn_sac ?? false) ? '' : 'display:none' }}" data-toggle="hsn_sac">HSN/SAC<span class="ar">الرمز</span></th>
                    <th align="left" style="width: 8%;{{ ($settings->unit ?? true) ? '' : 'display:none' }}" data-toggle="unit">Unit<span class="ar">الوحدة</span></th>
                    <th align="right" style="width: 7%;">Qty<span class="ar">الكمية</span></th>
                    <th align="right" style="width: 11%;{{ ($settings->rate ?? true) ? '' : 'display:none' }}" data-toggle="rate">Unit Price<span class="ar">سعر الوحدة</span></th>
                    <th align="right" style="width: 6%;{{ ($settings->currency ?? false) ? '' : 'display:none' }}" data-toggle="currency">Cur.<span class="ar">العملة</span></th>
                    <th align="right" style="width: 8%;{{ (($settings->discount ?? false) || (float) $customerInvoice->discount_total > 0) ? '' : 'display:none' }}" data-toggle="discount">Disc.<span class="ar">الخصم</span></th>
                    <th align="right" style="width: 12%;">Before VAT<span class="ar">قبل الضريبة</span></th>
                    <th align="right" style="width: 7%;">VAT<span class="ar">النسبة</span></th>
                    <th align="right" style="width: 10%;">VAT Amt<span class="ar">قيمة الضريبة</span></th>
                    <th align="right" style="width: 12%;">Total<span class="ar">الإجمالي</span></th>
                </tr>
                </thead>
                <tbody>
                @foreach($customerInvoice->customerInvoiceSubs as $index => $item)
                    <tr>
                        <td class="muted">{{ $index + 1 }}</td>
                        <td>
                            <div class="dark">{{ $descriptions[$item->description_id] ?? $item->description }}</div>
                            @if($item->comment)<div class="muted" data-toggle="item_description" style="{{ ($settings->item_description ?? true) ? 'font-size: 7.5pt; margin-top: 3px; line-height: 1.3;' : 'display:none' }}">{{ $item->comment }}</div>@endif
                        </td>
                        <td data-toggle="hsn_sac" style="{{ ($settings->hsn_sac ?? false) ? '' : 'display:none' }}">-</td>
                        <td data-toggle="unit" style="{{ ($settings->unit ?? true) ? '' : 'display:none' }}">{{ $item->unit ?: '-' }}</td>
                        <td align="right">{{ $pct($item->quantity) }}</td>
                        <td align="right" data-toggle="rate" style="{{ ($settings->rate ?? true) ? '' : 'display:none' }}">{{ lineAmount($item->unit_price) }}</td>
                        <td align="right" data-toggle="currency" style="{{ ($settings->currency ?? false) ? '' : 'display:none' }}">{{ $cur }}</td>
                        <td align="right" data-toggle="discount" style="{{ (($settings->discount ?? false) || (float) $customerInvoice->discount_total > 0) ? '' : 'display:none' }}">{{ lineAmount($item->discount ?? 0) }}</td>
                        <td align="right">{{ lineAmount($item->total) }}</td>
                        <td align="right">{{ $pct($item->tax_percent) }}%</td>
                        <td align="right">{{ lineAmount($item->tax_amount) }}</td>
                        <td align="right" class="dark" style="font-weight: bold;">{{ lineAmount($item->total_with_tax ?? ((float) $item->total + (float) $item->tax_amount)) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>

            {{-- QR + amount in words | totals --}}
            <table class="keep-together" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin-top: 14px;">
                <tr>
                    <td width="56%" valign="top" style="padding-right: 16px;">
                        <table cellpadding="0" cellspacing="0" border="0" width="100%">
                            <tr>
                                <td width="126" valign="top" class="qr">@include('modules.print.partials.zatca-qr')</td>
                                <td valign="top" style="padding-left: 12px;">
                                    <div class="cap">Amount in Words | <span class="ar">المبلغ كتابة</span></div>
                                    <div class="dark" style="font-size: 8.5pt; margin-top: 4px; line-height: 1.45;">{{ amountInWords(round((float) $customerInvoice->grand_total, 2)) }}</div>
                                    <div class="ar dark" style="font-size: 8.5pt; margin-top: 4px; line-height: 1.6; text-align: right;">{{ convert(round((float) $customerInvoice->grand_total, 2), $customerInvoice->currency) }}</div>
                                </td>
                            </tr>
                        </table>
                    </td>
                    <td width="44%" valign="top">
                        <table class="totals" cellpadding="0" cellspacing="0" border="0" width="100%" style="border: 1px solid #e5e7eb; border-radius: 6px; overflow: hidden;">
                            @if((float) ($customerInvoice->discount_total ?? 0) > 0)
                                {{-- the discount is taken off before tax: VAT is on the total after it --}}
                                <tr><td>Subtotal Before Discount<span class="ar">الإجمالي قبل الخصم</span></td><td>{!! printMoney((float) $customerInvoice->sub_total + (float) $customerInvoice->discount_total, $cur) !!}</td></tr>
                                <tr><td>Discount (before tax)<span class="ar">الخصم (قبل الضريبة)</span></td><td>−{!! printMoney($customerInvoice->discount_total, $cur) !!}</td></tr>
                            @endif
                            <tr><td>Total Before VAT<span class="ar">قبل الضريبة</span></td><td>{!! printMoney($customerInvoice->sub_total, $cur) !!}</td></tr>
                            <tr><td>VAT ({{ $pct($vatPct) }}%)<span class="ar">الضريبة</span></td><td>{!! printMoney($customerInvoice->tax_total, $cur) !!}</td></tr>
                            <tr data-toggle="party_balance" style="{{ ($settings->party_balance ?? false) ? '' : 'display:none' }}">
                                <td>Outstanding<span class="ar">الرصيد المستحق</span></td><td>{!! printMoney($customerBalance, $company->currency ?? 'SAR') !!}</td>
                            </tr>
                            <tr class="grand"><td>{{ $pl['ref'] ? 'Total' : 'Net Amount' }}<span class="ar">{{ $pl['ref'] ? 'الإجمالي' : 'المبلغ الإجمالي' }}</span></td><td>{!! printMoney($customerInvoice->grand_total, $cur) !!}</td></tr>
                            @if($foreign)
                                {{-- a foreign-currency document: the same totals in the company currency (VAT is declared in it) --}}
                                <tr class="muted-row"><td>Before VAT in {{ $base }}</td><td>{!! printMoney($customerInvoice->base_sub_total ?: (float) $customerInvoice->sub_total * $rate, $base) !!}</td></tr>
                                <tr class="muted-row"><td>VAT in {{ $base }}</td><td>{!! printMoney($customerInvoice->base_tax_total ?: (float) $customerInvoice->tax_total * $rate, $base) !!}</td></tr>
                                <tr class="muted-row"><td>Total in {{ $base }}</td><td>{!! printMoney($customerInvoice->base_grand_total ?: (float) $customerInvoice->grand_total * $rate, $base) !!}</td></tr>
                            @endif
                        </table>
                    </td>
                </tr>
            </table>

            @include('modules.print.partials.container-details')

            {{-- bank | terms --}}
            <table class="keep-together" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin-top: 14px;">
                <tr>
                    <td width="49%" valign="top">
                        <div class="panel">
                            <div class="title">Bank Details | <span class="ar">بيانات التحويل</span></div>
                            @if($bank)
                                <table>
                                    <tr><td class="muted" style="width: 34%;">Bank Name</td><td class="dark" style="font-weight: bold;">: {{ $bank->name }}</td></tr>
                                    <tr><td class="muted">Account Name</td><td class="dark">: {{ $bank->account_name ?: $company->name }}</td></tr>
                                    <tr><td class="muted">Account No.</td><td class="dark">: {{ $bank->account_no }}</td></tr>
                                    <tr><td class="muted">IBAN</td><td class="dark" style="font-weight: bold;">: {{ $bank->iban }}</td></tr>
                                    @if($bank->swift)<tr><td class="muted">SWIFT Code</td><td class="dark">: {{ $bank->swift }}</td></tr>@endif
                                </table>
                            @else
                                <div class="muted" style="font-size: 7.5pt;">No bank account on file.</div>
                            @endif
                        </div>
                    </td>
                    <td width="2%"></td>
                    <td width="49%" valign="top">
                        <div class="panel">
                            <div class="title">Notes &amp; Terms | <span class="ar">الملاحظات والشروط</span></div>
                            <div class="muted" style="font-size: 7.5pt; line-height: 1.6;">
                                @if($customerInvoice->notes || $customerInvoice->terms)
                                    @if($customerInvoice->notes){!! nl2br(e($customerInvoice->notes)) !!}@endif
                                    @if($customerInvoice->terms)<div style="{{ $customerInvoice->notes ? 'margin-top: 5px;' : '' }}">{!! nl2br(e($customerInvoice->terms)) !!}</div>@endif
                                @elseif($pl['ref'])
                                    &bull; This {{ $pl['doc'] }} reduces the amount due on invoice {{ $pl['ref'][2] }}.<br>
                                    &bull; Please retain this document for tax and accounting records.<br>
                                    &bull; This is an electronically generated document.
                                @else
                                    &bull; Payment is due by the due date shown above.<br>
                                    &bull; Please retain this document for tax and accounting records.<br>
                                    &bull; This is an electronically generated document.
                                @endif
                            </div>
                        </div>
                    </td>
                </tr>
            </table>
        </td></tr></tbody>

        <tfoot><tr><td class="foot-spacer">
            <table class="page-foot" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin-top: 12px; border-top: 2px solid var(--accent); padding-top: 6px; background: #fff;">
                <tr>
                    <td width="50%" valign="bottom" class="muted" style="font-size: 7pt;">THANK YOU FOR YOUR BUSINESS! | <span class="ar">شكراً لتعاملكم معنا!</span></td>
                    <td width="50%" valign="bottom" align="right" class="muted" style="text-align: right; font-size: 7pt;">
                        @if($company->email){{ $company->email }}@endif@if($company->email && $company->phone) &nbsp;|&nbsp; @endif@if($company->phone)<span dir="ltr">{{ $company->phone }}</span>@endif
                    </td>
                </tr>
            </table>
        </td></tr></tfoot>
    </table>
</div>
</body>
</html>
