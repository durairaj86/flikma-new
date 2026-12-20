<div class="container px-4 py-3 align-items-center" id="modal-buttons" data-buttons="cancel,save"
     data-button-save="{{ $mode === 'Sea' ? __('Save Shipping Line') : __('Save Airline') }}">
    <div class="row g-3 align-items-center bg-white border-bottom py-2 mb-3 small">
        <div class="d-flex justify-content-between align-items-center flex-wrap">
            <div class="module-info">
                <span class="fw-semibold fs-5">{{ $carrier->name ?: ($mode === 'Sea' ? __('New Shipping Line') : __('New Airline')) }}</span>
            </div>
            <div id="show-buttons"></div>
        </div>
    </div>
    <div class="row">
        <form id="moduleForm" novalidate action="{{ request()->url() }}">
            @csrf
            <input type="hidden" name="data-id" value="{{ $carrier->id ?? '' }}">
            <div class="model-form-tab-div">
                <div class="row g-3">
                    <div class="col-12 form-group">
                        <label class="form-label required">{{ __('Name') }} <sup class="text-danger">*</sup></label>
                        <input type="text" name="name" class="form-control" required maxlength="255"
                               value="{{ $carrier->name ?? '' }}">
                    </div>
                    <div class="col-6 form-group">
                        <label class="form-label">{{ $mode === 'Sea' ? __('SCAC Code') : __('IATA Code') }}</label>
                        <input type="text" name="code" class="form-control text-uppercase" maxlength="10"
                               value="{{ $carrier->code ?? '' }}">
                    </div>
                    <div class="col-6 form-group">
                        <label class="form-label">{{ __('Status') }}</label>
                        <select name="is_active" class="tom-select" required>
                            <option value="1" @selected($carrier->is_active ?? true)>{{ __('Active') }}</option>
                            <option value="0" @selected(!($carrier->is_active ?? true))>{{ __('Inactive') }}</option>
                        </select>
                    </div>
                </div>
            </div>
        </form>
    </div>
</div>
