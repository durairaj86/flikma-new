<div class="g-3 align-items-center border-bottom py-3 px-4 small" style="background:#eee;">
    <span class="fw-semibold fs-5">{{ $asset->row_no }} - {{ $asset->name_en }}</span>
    <div class="text-muted">{{ __('Cost') }} {{ number_format($asset->cost, 2) }} · {{ __('Accumulated') }} {{ number_format($asset->accumulated(), 2) }} · {{ __('Book Value') }} {{ number_format($asset->bookValue(), 2) }}</div>
</div>
<div class="container-fluid align-items-center px-0 mb-4" id="modal-buttons" data-buttons="cancel,save"
     data-button-save="{{ __('Dispose Asset') }}">
    <form id="moduleForm" novalidate action="{{ request()->url() }}">
        @csrf
        <div class="mb-4 mt-3 border-0 px-4">
            <p class="small text-muted">{{ __('Removes the cost and the accumulated depreciation, books the money received, and posts the gain or loss. Enter 0 for scrapping.') }}</p>
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label required">{{ __('Disposal date') }} <sup class="text-danger">*</sup></label>
                    <input type="text" name="disposed_at" class="form-control datepicker" required value="{{ now()->format('d-m-Y') }}">
                </div>
                <div class="col-md-4">
                    <label class="form-label">{{ __('Amount received') }}</label>
                    <input name="disposal_amount" class="form-control decimal text-end" maxlength="15" value="0.00">
                </div>
                <div class="col-md-4">
                    <label class="form-label">{{ __('Received in') }}</label>
                    <select name="disposal_account_id" class="tom-select">
                        <option value="">{{ __('Select account') }}</option>
                        @foreach($accounts as $a)
                            <option value="{{ $a->id }}">{{ $a->code }} - {{ $a->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>
    </form>
</div>
