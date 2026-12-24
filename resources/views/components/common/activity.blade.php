<select class="tom-select" id="activity-id" name="activity_id" data-placeholder="{{ __('Select Activity') }}" data-live-search="true" required>
    <option value="" @selected(!$value)>{{ __('--Select--') }}</option>
    @php($activityList = \App\Models\Master\LogisticActivity::activities())
    @foreach($activityList as $activity)
        <option data-shipment-type="{{ $activity->mode }}"
                value="{{ $activity->id }}" @selected($activity->id == ($value ?? null))>{{ $activity->name }}</option>
    @endforeach
</select>
{{-- the mode of the chosen department (sea / air / land ...): the port, airport and carrier searches follow it --}}
<input type="hidden" id="activity-id-hidden" class="form-control" value="{{ ($shipmentMode ?? null) ?: (optional($activityList->firstWhere('id', $value ?? null))->mode ?: 'sea') }}">
