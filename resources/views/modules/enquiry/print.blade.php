{{-- Enquiry print: the quotation print layout (shared print-doc layout) without prices: the party, the enquiry details, the shipment and
     cargo the customer asked about, and notes. Carrier rates and estimates are internal and never printed. --}}
@php
    $company = authUserCompany();
    $party = $enquiry->customer_id ? $enquiry->customer : $enquiry->prospect;
    $partyName = $enquiry->customer_id ? ($party->name_en ?? '') : ($party->name ?? '');
    $expiry = $enquiry->expiry_date ? \Carbon\Carbon::parse($enquiry->expiry_date) : null;
    $status = \App\Enums\EnquiryEnum::tryFrom((int) $enquiry->status)?->label();
    $names = \Illuminate\Support\Facades\DB::table('users')->where('company_id', companyId())->whereIn('id', array_filter([$enquiry->salesperson_id, $enquiry->handled_by]))->pluck('name', 'id');
    $servicesText = $enquiry->services ? (function ($v) { $l = is_array($v) ? $v : (json_decode((string) $v, true) ?: []); return $l ? services($l) : null; })($enquiry->services) : null;
    $num = fn ($v) => rtrim(rtrim(number_format((float) $v, 3), '0'), '.');
    $has = fn ($v) => $v !== null && $v !== '' && (float) $v != 0;
    $facts = collect([
        ['Department', 'القسم', $enquiry->activity->name ?? null],
        ['Mode', 'الشحن', shipmentMode()[$enquiry->shipment_mode] ?? ($enquiry->shipment_mode ? ucfirst($enquiry->shipment_mode) : null)],
        ['Category', 'الفئة', $enquiry->shipment_category ? ucfirst($enquiry->shipment_category) : null],
        ['Service Type', 'نوع الخدمة', $enquiry->service_type ? ucwords(str_replace('_', ' ', $enquiry->service_type)) : null],
        ['Services', 'الخدمات', is_string($servicesText) ? $servicesText : null],
        ['Incoterm', 'شرط التسليم', $enquiry->incoterm],
        ['Commodity', 'البضاعة', $enquiry->commodity],
        ['Shipper', 'الشاحن', $enquiry->shipper],
        ['Weight', 'الوزن', $has($enquiry->weight) ? $num($enquiry->weight) . ' KG' : null],
        ['Volume', 'الحجم', $has($enquiry->volume) ? $num($enquiry->volume) . ' CBM' : null],
        ['Pickup Date', 'تاريخ الاستلام', $enquiry->pickup_date ? \Carbon\Carbon::parse($enquiry->pickup_date)->format('d-m-Y') : null],
        ['Customer Ref.', 'مرجع العميل', $enquiry->reference_no],
    ])->filter(fn ($r) => filled($r[2]))->values();
    $route = collect([
        ['Place of Receipt', 'مكان الاستلام', $enquiry->place_of_receipt],
        ['Origin City', 'مدينة المنشأ', $enquiry->origin_city],
        ['POL', 'ميناء التحميل', $enquiry->pol],
        ['POD', 'ميناء التفريغ', $enquiry->pod],
        ['Destination City', 'مدينة الوجهة', $enquiry->destination_city],
    ])->filter(fn ($r) => filled($r[2]))->values();
    $isContainer = $enquiry->shipment_category == 'container';
    $subs = $enquiry->enquirySubs ?? collect();
@endphp
@extends('modules.common.print-doc.layout', [
    'pageTitle' => __('Enquiry') . ' — ' . $enquiry->row_no,
    'docTitle' => ['ENQUIRY', 'استفسار'],
    'refLabelAr' => 'رقم الاستفسار',
    'refNo' => $enquiry->row_no,
    'pill' => $expiry ? 'Valid Until ' . $expiry->format('d-m-Y') : null,
    'toLabel' => ['Enquiry From', 'استفسار من'],
    'detailsLabel' => ['Enquiry Details', 'تفاصيل الاستفسار'],
    'details' => [
        ['Enquiry Date', 'تاريخ الاستفسار', showDate($enquiry->created_at)],
        ['Expiry Date', 'تاريخ الانتهاء', $expiry?->format('d-m-Y')],
        ['Status', 'الحالة', $status],
        ['Salesperson', 'مندوب المبيعات', $names[$enquiry->salesperson_id] ?? null],
        ['Handled By', 'المسؤول', $names[$enquiry->handled_by] ?? null],
    ],
    'footerLine' => ['THANK YOU FOR YOUR ENQUIRY. WE WILL REVERT WITH OUR BEST RATES!', 'نشكركم على استفساركم، وسنوافيكم بأفضل الأسعار!'],
    'watermark' => (int) $enquiry->status === \App\Enums\EnquiryEnum::CANCELLED->value ? 'CANCELLED' : null,
    'accentColor' => '#4338ca',
    'company' => $company,
    'partyName' => $partyName,
    'partyCompany' => (fn ($c) => $c !== $partyName ? $c : null)($enquiry->customer_id ? ($party->name_ar ?? null) : ($party->company_name ?? null)),
    'partyAddress' => $enquiry->customer_id
        ? collect([$party->address1_en ?? null, $party->city_en ?? null])->filter()->implode(', ')
        : collect([$party->address ?? null, $party->city ?? null])->filter()->implode(', '),
    'partyPhone' => $party->phone ?? null,
    'partyVat' => $enquiry->customer_id ? ($party->vat_number ?? null) : null,
])

@section('body')
    @if($route->isNotEmpty() || $facts->isNotEmpty())
        <div style="margin-top: 22px; page-break-inside: avoid;">
            <div class="label" style="color: #111827; font-size: 9pt;">Shipment Request | <span class="ar">تفاصيل الشحنة المطلوبة</span></div>
            @if($route->isNotEmpty())
                {{-- the route as a strip: from -> to, with the places and cities --}}
                <table style="margin-top: 8px;"><tr>
                    @foreach($route as [$en, $ar, $value])
                        <td valign="top" style="padding-right: 18px;">
                            <div class="label">{{ $en }} | <span class="ar">{{ $ar }}</span></div>
                            <div style="font-size: 10pt; font-weight: bold; color: #111827; margin-top: 2px;">{{ $value }}</div>
                        </td>
                    @endforeach
                </tr></table>
            @endif
            @if($facts->isNotEmpty())
                <table class="pairs" style="margin-top: 10px;">
                    @foreach($facts->chunk(2) as $pair)
                        <tr>
                            @foreach($pair as [$en, $ar, $value])
                                <td class="k">{{ $en }} | <span class="ar">{{ $ar }}</span></td>
                                <td class="v">{{ $value }}</td>
                            @endforeach
                            @if($pair->count() === 1)<td class="k"></td><td class="v"></td>@endif
                        </tr>
                    @endforeach
                </table>
            @endif
        </div>
    @endif

    @if($subs->isNotEmpty())
        <div style="margin-top: 22px; page-break-inside: avoid;">
            <div class="label" style="color: #111827; font-size: 9pt;">{{ $isContainer ? 'Containers' : 'Packages' }} | <span class="ar">{{ $isContainer ? 'الحاويات' : 'الطرود' }}</span></div>
            @if($isContainer)
                @php($sizes = containerSize())
                @php($types = containerTypesData())
                <table class="items" style="margin-top: 8px;">
                    <thead><tr>
                        <th align="left" style="width: 4%;">#</th>
                        <th align="left">Size <span class="ar">الحجم</span></th>
                        <th align="left">Type <span class="ar">النوع</span></th>
                        <th align="right">Qty <span class="ar">العدد</span></th>
                        <th align="left">Hazardous <span class="ar">خطرة</span></th>
                    </tr></thead>
                    <tbody>
                    @foreach($subs as $i => $s)
                        <tr>
                            <td class="muted">{{ $i + 1 }}</td>
                            <td>{{ $sizes[$s->container_size] ?? '-' }}</td>
                            <td>{{ $types[$s->container_type] ?? '-' }}</td>
                            <td class="num">{{ $s->container_quantity ?: 1 }}</td>
                            <td>{{ $s->container_hazardous == 1 ? 'Yes' : 'No' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @else
                @php($pkgTypes = packageType())
                <table class="items" style="margin-top: 8px;">
                    <thead><tr>
                        <th align="left" style="width: 4%;">#</th>
                        <th align="left">Package <span class="ar">العبوة</span></th>
                        <th align="right">L x W x H (cm) <span class="ar">الأبعاد</span></th>
                        <th align="right">Weight <span class="ar">الوزن</span></th>
                    </tr></thead>
                    <tbody>
                    @foreach($subs as $i => $s)
                        <tr>
                            <td class="muted">{{ $i + 1 }}</td>
                            <td>{{ $pkgTypes[$s->package_type] ?? '-' }}</td>
                            <td class="num">{{ ($has($s->length) || $has($s->width) || $has($s->height)) ? $num($s->length) . ' x ' . $num($s->width) . ' x ' . $num($s->height) : '-' }}</td>
                            <td class="num">{{ $has($s->weight) ? $num($s->weight) . ' KG' : '-' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    @endif

    {{-- an enquiry made from an email keeps the whole email as its remark: that is for the team, not for the print --}}
    @if(!\Illuminate\Support\Str::startsWith(trim((string) $enquiry->remark), ['Auto generated enquiry', __('Auto generated enquiry from email')]))
    <div style="margin-top: 22px; page-break-inside: avoid;">
        <div class="label" style="color: #111827; font-size: 9pt;">Notes | <span class="ar">ملاحظات</span></div>
        <div style="margin-top: 6px; font-size: 9pt; color: #374151; white-space: pre-line;">{{ trim((string) $enquiry->remark) !== '' ? trim((string) $enquiry->remark) : 'No specific notes for this enquiry.' }}</div>
    </div>
    @endif

    @include('modules.common.print-doc.signatures', ['left' => 'Prepared By', 'right' => 'Customer Acknowledgement'])
@endsection
