<select name="description_id[]" class="tom-select" placeholder="{{ __('--Select Description--') }}" data-live-search="true" {{ $required ?? '' }} data-max-width="{{ $width ?? 'auto' }}"
        data-dropdown-width="{{ $dropdownWidth ?? 'auto' }}" data-dropdown-parent="{{ $dropdownParent ?? '' }}">
    <option value="">{{ __('Select Description') }}</option>
    @foreach(\App\Models\Master\Description::pickable([$value ?? null]) as $desc)
        <option value="{{ $desc->id }}" data-purchase-account="{{ $desc->purchase_account_id ?? '' }}" @selected($desc->id == ($value ?? null))>
            {{ $desc->description }}
        </option>
    @endforeach
</select>
