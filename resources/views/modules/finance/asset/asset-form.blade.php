@php
    $fmt = fn ($v) => number_format((float) $v, 2, '.', '');
    $acqDate = $asset->acquisition_date ?: \Carbon\Carbon::today()->format('d-m-Y');
    $startDate = $asset->depreciation_start_date ?: \Carbon\Carbon::today()->startOfMonth()->format('d-m-Y');
    $lock = $locked ? 'disabled' : '';
@endphp
<div class="g-3 align-items-center border-bottom py-3 px-4 small" style="background:#eee;">
    <div class="d-flex justify-content-between align-items-center flex-wrap">
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-4">
            <div class="module-info">
                <span class="fw-semibold fs-5">{{ $asset->row_no ?? __('New Asset') }}</span>
            </div>
        </div>
        <div id="show-buttons"></div>
    </div>
</div>
<div class="container-fluid align-items-center px-0 mb-4" id="modal-buttons" data-buttons="cancel,save"
     data-button-save="{{ __('Save Asset') }}">
    <form id="moduleForm" novalidate action="{{ request()->url() }}">
        @csrf
        <input type="hidden" name="data-id" id="data-id" value="{{ $asset->id }}">

        <div class="mb-4 mt-3 border-0 px-4">
            <div class="card-body">
                @if($locked)
                    <div class="alert alert-warning py-2 small">{{ __('Depreciation is posted for this asset, so its figures and accounts are fixed. Use Undo Depreciation to change them.') }}</div>
                @endif
                <div class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label">{{ __('Asset No') }}</label>
                        <input name="row_no" class="form-control" maxlength="30" value="{{ $asset->row_no }}" {{ $lock }}>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label required">{{ __('Asset Name (EN)') }} <sup class="text-danger">*</sup></label>
                        <input name="name_en" class="form-control" required maxlength="255" value="{{ $asset->name_en }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">{{ __('Asset Name (AR)') }}</label>
                        <input name="name_ar" class="form-control" maxlength="255" value="{{ $asset->name_ar }}">
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">{{ __('Category') }}</label>
                        <select name="category_id" class="tom-select" data-live-search="true">
                            <option value="">{{ __('Select Category') }}</option>
                            @foreach($categories as $cat)
                                <option value="{{ $cat->id }}" @selected($asset->category_id == $cat->id)>{{ $cat->name_en }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">{{ __('Serial No') }}</label>
                        <input name="serial_no" class="form-control" maxlength="100" value="{{ $asset->serial_no }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">{{ __('Location') }}</label>
                        <input name="location" class="form-control" maxlength="150" value="{{ $asset->location }}">
                    </div>

                    <div class="col-md-4">
                        <label class="form-label required">{{ __('Acquisition Date') }} <sup class="text-danger">*</sup></label>
                        <input type="text" name="acquisition_date" class="form-control datepicker" required value="{{ $acqDate }}" {{ $lock }}>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">{{ __('Depreciation Start Date') }}</label>
                        <input type="text" name="depreciation_start_date" class="form-control datepicker" value="{{ $startDate }}" {{ $lock }}>
                        <div class="form-text">{{ __('Depreciation is charged from this month.') }}</div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label required">{{ __('Useful Life (Months)') }} <sup class="text-danger">*</sup></label>
                        <input type="text" inputmode="numeric" name="useful_life_months" class="integer form-control" maxlength="4" required value="{{ $asset->useful_life_months }}" {{ $lock }}>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label required">{{ __('Cost') }} <sup class="text-danger">*</sup></label>
                        <input name="cost" class="form-control decimal text-end" required maxlength="15" value="{{ $asset->exists ? $fmt($asset->cost) : '' }}" {{ $lock }}>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">{{ __('Residual Value') }}</label>
                        <input name="residual_value" class="form-control decimal text-end" maxlength="15" value="{{ $fmt($asset->residual_value) }}" {{ $lock }}>
                    </div>
                    <div class="col-md-4" id="acc-wrap">
                        <label class="form-label">{{ __('Depreciation already charged') }}</label>
                        <input name="initial_accumulated" class="form-control decimal text-end" maxlength="15" value="{{ $fmt($asset->initial_accumulated) }}" {{ $lock }}>
                        <div class="form-text">{{ __('Before it was entered here.') }}</div>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label required">{{ __('How is the cost recorded?') }}</label>
                        <select name="funding" id="funding" class="form-select" {{ $lock }}>
                            <option value="none" @selected(($asset->funding ?? 'none') === 'none')>{{ __('Already in the books (supplier invoice / expense)') }}</option>
                            <option value="account" @selected($asset->funding === 'account')>{{ __('Post the purchase now (paid from cash / bank)') }}</option>
                            <option value="opening" @selected($asset->funding === 'opening')>{{ __('Brought forward from before (opening)') }}</option>
                        </select>
                    </div>
                    <div class="col-md-6" id="funding-wrap">
                        <label class="form-label">{{ __('Paid from') }} <sup class="text-danger">*</sup></label>
                        <select name="funding_account_id" class="tom-select" {{ $lock }}>
                            <option value="">{{ __('Select account') }}</option>
                            @foreach($fundingAccounts as $a)
                                <option value="{{ $a->id }}" @selected($asset->funding_account_id == $a->id)>{{ $a->code }} - {{ $a->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">{{ __('Asset account') }}</label>
                        <select name="running_asset_account_id" class="tom-select" {{ $lock }}>
                            <option value="">{{ __('Default') }}</option>
                            @foreach($assetAccounts as $a)
                                <option value="{{ $a->id }}" @selected($asset->running_asset_account_id == $a->id)>{{ $a->code }} - {{ $a->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">{{ __('Accumulated depreciation account') }}</label>
                        <select name="accumulated_account_id" class="tom-select" {{ $lock }}>
                            <option value="">{{ __('Default') }}</option>
                            @foreach($accumulatedAccounts as $a)
                                <option value="{{ $a->id }}" @selected($asset->accumulated_account_id == $a->id)>{{ $a->code }} - {{ $a->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">{{ __('Depreciation expense account') }}</label>
                        <select name="depreciation_expense_account_id" class="tom-select" {{ $lock }}>
                            <option value="">{{ __('Default') }}</option>
                            @foreach($expenseAccounts as $a)
                                <option value="{{ $a->id }}" @selected($asset->depreciation_expense_account_id == $a->id)>{{ $a->code }} - {{ $a->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-12">
                        <label class="form-label">{{ __('Notes') }}</label>
                        <textarea name="notes" class="form-control" rows="2" maxlength="2000">{{ $asset->notes }}</textarea>
                    </div>
                </div>
            </div>
        </div>
    </form>
    <script>
        (function () {
            // "Paid from" only for a purchase posted now; "already charged" not for a new purchase
            const sync = () => {
                const v = document.getElementById('funding').value;
                document.getElementById('funding-wrap').style.display = v === 'account' ? '' : 'none';
                document.getElementById('acc-wrap').style.display = v === 'account' ? 'none' : '';
            };
            document.getElementById('funding').addEventListener('change', sync);
            sync();
        })();
    </script>
</div>
