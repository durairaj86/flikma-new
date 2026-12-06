{{-- Provisional cost form (modal body). Needs: $pc, $jobs, $suppliers, $currencies, $base. --}}
<form id="pcForm" data-url="{{ url('/invoice/provisional-cost/save' . ($pc->exists ? '/' . $pc->id : '')) }}" data-base="{{ $base }}" novalidate>
    @csrf
    <div class="modal-header">
        <h5 class="modal-title">{{ $pc->exists ? __('Edit Provisional Cost') . ' ' . $pc->row_no : __('New Provisional Cost') }}</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
    </div>
    <div class="modal-body">
        <div class="row g-3">
            <div class="col-md-6"><label class="form-label">{{ __('Job') }} <span class="text-danger">*</span></label>
                <select name="job_id" class="tom-select" data-live-search="true" data-placeholder="{{ __('Select Job') }}">
                    <option value=""></option>
                    @foreach($jobs as $j)<option value="{{ $j->id }}" @selected((int) $pc->job_id === (int) $j->id)>{{ $j->row_no }}{{ $j->customer ? ' · ' . $j->customer->name_en : '' }}</option>@endforeach
                </select></div>
            <div class="col-md-6"><label class="form-label">{{ __('Supplier') }} <span class="text-danger">*</span></label>
                <select name="supplier_id" class="tom-select" data-live-search="true" data-placeholder="{{ __('Select Supplier') }}">
                    <option value=""></option>
                    @foreach($suppliers as $s)<option value="{{ $s->id }}" @selected((int) $pc->supplier_id === (int) $s->id)>{{ $s->name_en }}</option>@endforeach
                </select></div>
            <div class="col-12"><label class="form-label">{{ __('Description') }}</label>
                <input type="text" name="description" class="form-control" maxlength="191" value="{{ $pc->description }}" autocomplete="off"></div>
            <div class="col-md-4"><label class="form-label">{{ __('Expected amount') }} <span class="text-danger">*</span></label>
                <input type="text" name="amount" class="form-control decimal text-end" data-decimals="2" value="{{ $pc->amount ?: '' }}" autocomplete="off">
                <div class="form-text">{{ __('Without VAT, in the invoice currency') }}</div></div>
            <div class="col-md-4"><label class="form-label">{{ __('Currency') }}</label>
                <select name="currency" id="pcCurrency" class="tom-select" data-live-search="true">
                    @foreach($currencies as $c)<option value="{{ $c }}" @selected(strtoupper($pc->currency ?: $base) === $c)>{{ $c }}</option>@endforeach
                </select></div>
            <div class="col-md-4 {{ strtoupper($pc->currency ?: $base) === $base ? 'd-none' : '' }}" id="pcRateWrap"><label class="form-label">{{ __('Ex.Rate') }}</label>
                <input type="text" name="currency_rate" class="form-control decimal" data-decimals="6" value="{{ $pc->currency_rate ?: 1 }}" autocomplete="off"></div>
            <div class="col-md-6"><label class="form-label">{{ __('Date') }}</label>
                <input type="text" name="posted_at" id="pcDate" class="form-control" value="{{ ($pc->posted_at ?: today())->format('d-m-Y') }}" autocomplete="off"></div>
            <div class="col-md-6"><label class="form-label">{{ __('Note') }}</label>
                <input type="text" name="note" class="form-control" maxlength="255" value="{{ $pc->note }}" autocomplete="off"></div>
        </div>
        <div class="text-danger small mt-2" id="pcError"></div>
    </div>
    <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
        <button type="submit" class="btn btn-primary" id="pcSave"><i class="bi bi-save me-1"></i>{{ __('Save') }}</button>
    </div>
</form>
