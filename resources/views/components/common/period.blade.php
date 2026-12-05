{{--
    Period dropdown for report filters: picks a ready-made date range and writes it into the page's From / To date inputs.
    Use it in front of the two date inputs:
        <x-common.period from="cs-start-date" to="cs-end-date" />
    Props: from / to = ids of the two date inputs (flatpickr or plain), id = select id (default period-{from}), value = selected key,
           keys = which options to offer (default all). Choosing "All transactions" disables both date inputs (2000-01-01 .. 2099-12-31);
           editing a date by hand switches the dropdown back to Custom. The script is public/js/period-filter.js; it also fires a
           "period:changed" event on the select ({key, from, to, all}).
    Wrap the select in wire:ignore on Livewire pages (the markup carries data-period-wrap for the tom-select setup).
--}}
@props(['from', 'to', 'id' => null, 'value' => 'custom', 'keys' => null])
@php
    $all = [
        'this_month' => __('This month'), 'last_month' => __('Last month'),
        'this_quarter' => __('This quarter'), 'last_quarter' => __('Last quarter'),
        'q1' => __('Q1 (Jan - Mar)'), 'q2' => __('Q2 (Apr - Jun)'), 'q3' => __('Q3 (Jul - Sep)'), 'q4' => __('Q4 (Oct - Dec)'),
        'this_year' => __('This year'), 'last_year' => __('Last year'),
        'custom' => __('Custom'), 'all' => __('All transactions'),
    ];
    $options = $keys ? array_intersect_key($all, array_flip($keys)) : $all;
    $selectId = $id ?: 'period-' . $from;
@endphp
<div data-period-wrap>
    <select id="{{ $selectId }}" class="tom-select avoid-filter" data-period data-period-from="{{ $from }}" data-period-to="{{ $to }}">
        @foreach($options as $key => $label)
            <option value="{{ $key }}" @selected($value === $key)>{{ $label }}</option>
        @endforeach
    </select>
</div>
