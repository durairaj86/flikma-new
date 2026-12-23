<div class="container px-4 py-3 align-items-center" id="modal-buttons" data-buttons="cancel,save"
     data-button-save="{{ __('Save Agent') }}">
    <div class="row g-3 align-items-center bg-white border-bottom py-2 mb-3 small">
        <div class="d-flex justify-content-between align-items-center flex-wrap">
            <div class="module-info">
                <span class="fw-semibold fs-5">{{ $agent->name ?: __('New Agent') }}</span>
            </div>
            <div id="show-buttons"></div>
        </div>
    </div>
    <div class="row">
        <form id="moduleForm" novalidate action="{{ request()->url() }}">
            @csrf
            <input type="hidden" name="data-id" value="{{ $agent->id ?? '' }}">
            <div class="model-form-tab-div">
                @if($agent->needs_review)
                    {{-- created from an agent's rate email: saving the checked details confirms it --}}
                    <div class="alert alert-warning py-2 small d-flex align-items-start gap-2">
                        <i class="bi bi-envelope-exclamation mt-1"></i>
                        <div>{{ __('This agent was created automatically from a rate email. Check the details; saving confirms the agent, and it is then offered in the enquiry email.') }}</div>
                    </div>
                @endif
                <div class="row g-3">
                    <div class="col-6 form-group">
                        <label class="form-label required">{{ __('Agent name') }} <sup class="text-danger">*</sup></label>
                        <input type="text" name="name" class="form-control" required maxlength="150" value="{{ $agent->name ?? '' }}">
                    </div>
                    <div class="col-6 form-group">
                        <label class="form-label required">{{ __('Email') }} <sup class="text-danger">*</sup></label>
                        <input type="email" name="email" class="form-control" required maxlength="191" value="{{ $agent->email ?? '' }}">
                    </div>
                    <div class="col-6 form-group">
                        <label class="form-label">{{ __('Contact person') }}</label>
                        <input type="text" name="contact_person" class="form-control" maxlength="120" value="{{ $agent->contact_person ?? '' }}">
                    </div>
                    <div class="col-6 form-group">
                        <label class="form-label">{{ __('Phone') }}</label>
                        <input type="text" name="phone" class="form-control" maxlength="40" value="{{ $agent->phone ?? '' }}">
                    </div>
                    <div class="col-4 form-group">
                        <label class="form-label">{{ __('Country') }}</label>
                        @php($agentCountry = $agent->country ?? '')
                        <select name="country" class="tom-select" data-live-search="true">
                            <option value="">{{ __('Select Country') }}</option>
                            @foreach(countries() as $countryName)
                                <option value="{{ $countryName }}" @selected($countryName === $agentCountry)>{{ $countryName }}</option>
                            @endforeach
                            @if($agentCountry !== '' && !in_array($agentCountry, countries(), true))
                                <option value="{{ $agentCountry }}" selected>{{ $agentCountry }}</option>
                            @endif
                        </select>
                    </div>
                    <div class="col-4 form-group">
                        <label class="form-label">{{ __('City') }}</label>
                        <input type="text" name="city" class="form-control" maxlength="80" value="{{ $agent->city ?? '' }}">
                    </div>
                    <div class="col-4 form-group">
                        <label class="form-label">{{ __('Status') }}</label>
                        <select name="is_active" class="tom-select" required>
                            <option value="1" @selected($agent->is_active ?? true)>{{ __('Active') }}</option>
                            <option value="0" @selected(!($agent->is_active ?? true))>{{ __('Inactive') }}</option>
                        </select>
                    </div>
                    <div class="col-6 form-group">
                        <label class="form-label">{{ __('Trust') }}</label>
                        <select name="trust_rating" class="tom-select">
                            <option value="">{{ __('Not rated') }}</option>
                            @foreach([5 => '★★★★★', 4 => '★★★★', 3 => '★★★', 2 => '★★', 1 => '★'] as $v => $label)
                                <option value="{{ $v }}" @selected(($agent->trust_rating ?? null) == $v)>{{ $label }} ({{ $v }}/5)</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-6 form-group">
                        <label class="form-label">{{ __('Service') }}</label>
                        <select name="service_rating" class="tom-select">
                            <option value="">{{ __('Not rated') }}</option>
                            @foreach([5 => '★★★★★', 4 => '★★★★', 3 => '★★★', 2 => '★★', 1 => '★'] as $v => $label)
                                <option value="{{ $v }}" @selected(($agent->service_rating ?? null) == $v)>{{ $label }} ({{ $v }}/5)</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12 form-group">
                        <label class="form-label">{{ __('Notes') }}</label>
                        <input type="text" name="notes" class="form-control" maxlength="500" value="{{ $agent->notes ?? '' }}"
                               placeholder="{{ __('For example the routes or services this agent covers') }}">
                    </div>
                </div>
            </div>
        </form>
    </div>
</div>
