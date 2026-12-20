<div class="container-fluid align-items-center px-0 mb-4" id="modal-buttons" data-buttons="cancel,save"
     data-button-save="{{ __('Post Depreciation') }}">
    <form id="moduleForm" novalidate action="{{ request()->url() }}">
        @csrf
        <div class="mb-4 mt-3 border-0 px-4">
            <p class="small text-muted mb-3">
                {{ __('Posts one depreciation voucher per month, dated the last day of the month, for every asset. Months already posted are skipped; missing months are caught up.') }}
                @if($last) <br>{{ __('Last month posted: :p', ['p' => $last]) }} @endif
            </p>
            <label class="form-label required" for="run-period">{{ __('Post depreciation up to') }}</label>
            <select name="period" id="run-period" class="form-select">
                @foreach($months as $value => $label)
                    <option value="{{ $value }}" @selected($value === $suggest)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
    </form>
</div>
