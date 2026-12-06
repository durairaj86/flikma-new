{{-- One charge line of the carrier rate form. Needs: $l, ($tpl = the hidden blank row the Add charge button copies), $descriptions, $currencies, $base. --}}
    <tr class="cr-line">
        <td><select class="form-select form-select-sm cr-desc {{ empty($tpl) ? 'tom-select' : '' }}" data-live-search="true"><option value="">{{ __('— Select —') }}</option>@foreach($descriptions as $d)<option value="{{ $d->description }}" @selected(($l['description'] ?? '') === $d->description)>{{ $d->description }}</option>@endforeach</select>
            @php($orig = trim((string) ($l['description'] ?? '')))
            {{-- a charge name read from an agent's email that is not in the Charge Descriptions master: kept as typed, shown under the dropdown --}}
            @if($orig !== '' && !collect($descriptions)->contains('description', $orig))
                <input type="hidden" class="cr-orig" value="{{ $orig }}">
                <small class="d-block text-muted cr-orig-note mt-1" title="{{ __('Not in your Charge Descriptions. Pick one above, or add it in Master > Charge Descriptions.') }}"><i class="bi bi-envelope me-1"></i>{{ $orig }}</small>
            @endif
        </td>
        <td><select class="form-select form-select-sm cr-cur {{ empty($tpl) ? 'tom-select' : '' }}" data-live-search="true">@foreach($currencies as $code => $name)<option value="{{ $code }}" @selected(strtoupper($l['currency'] ?? $base) === $code)>{{ $code }}</option>@endforeach</select></td>
        <td><input type="text" class="form-control form-control-sm decimal cr-ex" data-decimals="6" value="{{ $l['ex_rate'] ?? 1 }}"></td>
        <td><input type="text" class="form-control form-control-sm decimal cr-rate text-end" data-decimals="4" value="{{ $l['rate'] ?? '' }}"></td>
        <td><input type="text" class="form-control form-control-sm decimal cr-qty text-end" data-decimals="3" value="{{ $l['qty'] ?? 1 }}"></td>
        <td class="text-end cr-amt">0.00</td>
        <td class="text-center"><i class="bi bi-trash text-danger cr-rm" role="button" tabindex="0" title="{{ __('Delete') }}" aria-label="{{ __('Delete') }}"></i></td>
    </tr>
