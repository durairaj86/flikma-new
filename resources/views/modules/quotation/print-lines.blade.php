{{-- Charge lines table of the quotation print (table layout): $rows from QuotationController::printData(), optional $title [en, ar], $accent (heading bar),
     $subtotal ['sub', 'vat', 'total'] + $subtotalLabel printed under the lines. An approx. / "as per actual" line shows its wording across the amount columns. --}}
@php
    $money = fn($v) => number_format((float) $v, 2);
    $line = fn($v) => lineAmount($v);
    $pct = fn($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.') . '%';
@endphp
<table class="items" style="margin-top: {{ $marginTop ?? 14 }}px; page-break-inside: auto;">
    <thead>
    <tr>
        <th align="left" style="width: 4%;">#</th>
        <th align="left" style="width: 33%;">Description <span class="ar">الوصف</span></th>
        <th align="left" style="width: 12%;">Unit <span class="ar">الوحدة</span></th>
        <th align="right" style="width: 7%;">Qty <span class="ar">الكمية</span></th>
        <th align="right" style="width: 12%;">Unit Price <span class="ar">سعر الوحدة</span></th>
        <th align="right" style="width: 12%;">Before VAT <span class="ar">قبل الضريبة</span></th>
        <th align="right" style="width: 8%;">VAT <span class="ar">النسبة</span></th>
        <th align="right" style="width: 12%;">VAT Amt <span class="ar">قيمة الضريبة</span></th>
    </tr>
    </thead>
    <tbody>
    @forelse($rows as $i => $l)
        <tr>
            <td class="muted">{{ $i + 1 }}</td>
            <td>{{ $l['description'] }}@if(!empty($l['remarks']))<div class="muted" style="font-size: 8pt; margin-top: 2px;">{{ $l['remarks'] }}</div>@endif</td>
            <td>{{ $l['unit'] ?: '-' }}</td>
            <td class="num">{{ $money($l['qty']) }}</td>
            @if($l['basis_text'])
                <td colspan="4" style="text-align: right; font-style: italic; color: #92400e;">{{ $l['basis_text'] }}</td>
            @else
                <td class="num">{{ $line($l['unit_price']) }}</td>
                <td class="num">{{ $line($l['before_vat']) }}</td>
                <td class="num">{{ $pct($l['vat_pct']) }}</td>
                <td class="num">{{ $line($l['vat']) }}</td>
            @endif
        </tr>
    @empty
        <tr><td colspan="8" class="muted" style="text-align: center; padding: 18px;">{{ $emptyText ?? 'No charges.' }}</td></tr>
    @endforelse
    @if(!empty($subtotal))
        <tr>
            <td colspan="5" style="text-align: right; font-weight: bold; color: #111827; border-bottom: 2px solid #111827;">{{ $subtotalLabel ?? 'Subtotal' }}</td>
            <td class="num" style="font-weight: bold; border-bottom: 2px solid #111827;">{{ $money($subtotal['sub']) }}</td>
            <td style="border-bottom: 2px solid #111827;"></td>
            <td class="num" style="font-weight: bold; border-bottom: 2px solid #111827;">{{ $money($subtotal['vat']) }}</td>
        </tr>
    @endif
    </tbody>
</table>
