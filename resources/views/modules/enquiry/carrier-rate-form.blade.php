{{-- Add / edit a carrier rate (modal body). Needs: $enquiry, $rate. Saved by the script of the Carrier rates tab (enquiry.js). --}}
@php
    $base = strtoupper(optional(authUserCompany())->base_currency ?: 'SAR');
    $lines = $rate->lines ?: [['description' => '', 'currency' => $base, 'ex_rate' => 1, 'rate' => '', 'qty' => 1]];
    // the charge names of the Charge Descriptions master, so the quotation made from this rate can show them
    $descriptions = \App\Models\Master\Description::pickable([], collect($lines)->pluck('description')->all());
    $currencies = currencies();
@endphp
<style>
    /* the form sits between the modal and its header / body / footer: keep the body scrolling and the Save button in view */
    #crModal .modal-content { max-height: calc(100vh - 2rem); }
    #crForm { display: flex; flex-direction: column; min-height: 0; max-height: calc(100vh - 2rem); }
    #crForm .modal-body { overflow-y: auto; min-height: 0; flex: 1 1 auto; }
</style>
<form id="crForm" data-url="{{ url('sales/enquiry/' . $enquiry->id . '/carrier-rates' . ($rate->exists ? '/' . $rate->id : '')) }}" data-base="{{ $base }}" novalidate>
    <div class="modal-header">
        <h5 class="modal-title">{{ $rate->exists ? __('Edit carrier rate') : __('Add carrier rate') }} <small class="text-muted">{{ $enquiry->row_no }}</small></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
    </div>
    <div class="modal-body">
        <div class="row g-3">
            <div class="col-12"><label class="form-label">{{ __('Agent') }}</label>
                <select name="agent_id" id="crAgent" class="form-select tom-select" data-live-search="true">
                    <option value="">{{ __('Not from an agent in the list') }}</option>
                    @foreach(\App\Models\Sales\Agent::options($rate->agent_id ? (int) $rate->agent_id : null) as $a)<option value="{{ $a->id }}" data-name="{{ $a->name }}" @selected((int) $rate->agent_id === (int) $a->id)>{{ $a->name }}@if($a->country) · {{ $a->country }}@endif @if($a->needs_review)({{ __('To review') }})@endif</option>@endforeach
                </select>
                <div class="form-text">{{ __('Its Trust and Service stars and your past business with it count in the Best rate comparison.') }}</div></div>
            <div class="col-md-4"><label class="form-label">{{ __('Carrier') }} <span class="text-danger">*</span></label>
                <input type="text" name="carrier" class="form-control" maxlength="100" value="{{ $rate->carrier }}" autocomplete="off"></div>
            <div class="col-md-4"><label class="form-label">{{ __('Contact') }}</label>
                <input type="text" name="contact" class="form-control" maxlength="100" value="{{ $rate->contact }}" autocomplete="off"></div>
            <div class="col-md-4"><label class="form-label">{{ __('Mode') }}</label>
                <select name="mode" class="form-select tom-select">
                    <option value="">—</option>
                    @foreach(['sea' => __('Sea'), 'air' => __('Air'), 'land' => __('Land')] as $k => $l)<option value="{{ $k }}" @selected($rate->mode === $k)>{{ $l }}</option>@endforeach
                </select></div>
            <div class="col-md-4"><label class="form-label">{{ __('Origin') }}</label>
                <input type="text" name="origin" class="form-control" maxlength="150" value="{{ $rate->origin }}" autocomplete="off"></div>
            <div class="col-md-4"><label class="form-label">{{ __('Destination') }}</label>
                <input type="text" name="destination" class="form-control" maxlength="150" value="{{ $rate->destination }}" autocomplete="off"></div>
            <div class="col-md-4"><label class="form-label">{{ __('Equipment / cargo') }}</label>
                <input type="text" name="equipment" class="form-control" maxlength="100" value="{{ $rate->equipment }}" placeholder="FCL · 40' HC" autocomplete="off"></div>
            <div class="col-md-3"><label class="form-label">{{ __('Transit (days)') }}</label>
                <input type="text" name="transit_days" class="form-control integer" maxlength="3" value="{{ $rate->transit_days }}" autocomplete="off"></div>
            <div class="col-md-3"><label class="form-label">{{ __('Frequency') }}</label>
                <input type="text" name="frequency" class="form-control" maxlength="50" value="{{ $rate->frequency }}" placeholder="{{ __('Weekly') }}" autocomplete="off"></div>
            <div class="col-md-3"><label class="form-label">{{ __('Valid until') }}</label>
                <input type="text" name="valid_until" id="crValid" class="form-control" value="{{ $rate->valid_until?->format('d-m-Y') }}" placeholder="dd-mm-yyyy" autocomplete="off"></div>
            <div class="col-md-3"><label class="form-label">{{ __('Source') }}</label>
                <select name="source" class="form-select tom-select">
                    <option value="">—</option>
                    @foreach(['Email', 'Phone', 'Portal', 'Rate sheet', 'Other'] as $s)<option value="{{ $s }}" @selected($rate->source === $s)>{{ __($s) }}</option>@endforeach
                </select></div>
        </div>

        <div class="mt-3 pb-5">
            <table class="table table-sm table-bordered align-middle mb-1" id="crLines">
                <thead class="table-light"><tr>
                    <th style="min-width:180px">{{ __('Charge') }}</th><th style="width:140px">{{ __('Currency') }}</th><th style="width:90px">{{ __('Ex.Rate') }}</th>
                    <th style="width:110px" class="text-end">{{ __('Rate') }}</th><th style="width:70px" class="text-end">{{ __('Qty') }}</th><th style="width:120px" class="text-end">{{ __('Amount') }}</th><th style="width:40px"></th>
                </tr></thead>
                <tbody>
                @foreach($lines as $l)
                    @include('modules.enquiry.carrier-rate-line', ['l' => $l])
                @endforeach
                </tbody>
                <tfoot><tr class="fw-semibold"><td colspan="5" class="text-end">{{ __('Total cost') }}</td><td class="text-end" id="crTotal">0.00</td><td></td></tr></tfoot>
            </table>
            <table class="d-none"><tbody id="crLineTpl">@include('modules.enquiry.carrier-rate-line', ['l' => ['description' => '', 'currency' => $base, 'ex_rate' => 1, 'rate' => '', 'qty' => 1], 'tpl' => true])</tbody></table>
            <div class="small text-danger mb-2" id="crFxHint" style="display:none">{{ __('A line is in a foreign currency with exchange rate 1. Enter the exchange rate so the total is correct.') }}</div>
            <button type="button" class="btn btn-sm btn-outline-primary rounded-pill" id="crAddLine"><i class="bi bi-plus-lg me-1"></i>{{ __('Add charge') }}</button>
        </div>

        <div class="mt-3"><label class="form-label">{{ __('Note') }}</label>
            <textarea name="note" class="form-control" rows="5" maxlength="40000" style="min-height:110px;">{{ $rate->note }}</textarea></div>
        <div class="text-danger small mt-2" id="crError"></div>
    </div>
    <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
        <button type="submit" class="btn btn-primary" id="crSave"><i class="bi bi-save me-1"></i>{{ __('Save') }}</button>
    </div>
</form>
