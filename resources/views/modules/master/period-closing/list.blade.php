@section('js','period_closing')
@section('page-title', __('Period Closing'))
<x-app-layout>
    <main class="gmail-content bg-white d-flex">
        @include('includes.master-navigation')
        <section class="flex-grow-1 px-4 d-flex flex-column">
            @include('includes.master-page-title')
            <div class="d-flex justify-content-between align-items-start mb-3">
                <div class="align-items-center flex-shrink-0">
                    <p class="text-muted small mb-0">
                        {{ __('Closing a period locks every transaction dated on or before its closing date across the app.') }}
                    </p>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <button class="btn btn-outline-secondary rounded-pill px-3" id="period-history">
                        <i class="bi bi-clock-history me-1"></i>{{ __('History') }}
                    </button>
                    <button class="btn btn-primary rounded-pill px-4" id="new">{{ __('New Period') }}</button>
                </div>
            </div>
            @php
                $auto = \App\Services\Finance\PeriodAutoClose::settings();
                $autoCan = userCan('masters.period-closing', 'approve');
            @endphp
            {{-- Automatic closing: set once, the scheduler closes the period by itself (App\Services\Finance\PeriodAutoClose) --}}
            <div class="border bdr-r-10 p-3 mb-3" id="auto-close-card"
                 data-confirm-title="{{ __('Turn on automatic closing?') }}"
                 data-confirm-text="{{ __('Everything on or before the date shown below gets locked now, and again at every step. Draft documents dated in a locked period can no longer be changed or approved. You can reopen a period at any time.') }}"
                 data-confirm-yes="{{ __('Turn on') }}" data-confirm-no="{{ __('Cancel') }}">
                <div class="d-flex flex-wrap align-items-center gap-3">
                    <div class="form-check form-switch mb-0">
                        <input type="checkbox" class="form-check-input" role="switch" id="auto-on" @checked($auto['enabled']) @disabled(!$autoCan)>
                        <label class="form-check-label fw-semibold" for="auto-on">{{ __('Close periods automatically') }}</label>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-2 small" id="auto-fields">
                        <span>{{ __('Keep the last') }}</span>
                        <input type="text" id="auto-after" class="form-control form-control-sm integer text-end" style="width:70px" value="{{ $auto['after'] }}" @disabled(!$autoCan) autocomplete="off">
                        <span>{{ __('months open, lock in steps of') }}</span>
                        <select id="auto-unit" class="tom-select" data-max-width="130" @disabled(!$autoCan)>
                            @foreach(\App\Services\Finance\PeriodAutoClose::UNITS as $key => $label)
                                <option value="{{ $key }}" @selected($auto['unit'] === $key)>{{ __($label) }}</option>
                            @endforeach
                        </select>
                    </div>
                    @if($autoCan)
                        <button type="button" class="btn btn-primary btn-sm rounded-pill px-3 ms-auto" id="auto-save">{{ __('Save') }}</button>
                    @endif
                </div>
                <div class="small text-muted mt-2" id="auto-preview"></div>
            </div>

            <div class="border bdr-r-10 pt-0 pb-3">
                <!-- Table with scroll -->
                <div class="flex-grow-1 overflow-auto" style="min-height:320px;">
                    <table class="table align-middle dataTable" id="dataTable" data-model-size="compact">
                        <thead class="table-light sticky-top bg-white">
                        <tr>
                            <th>#</th>
                            <th>{{ __('Year') }}</th>
                            <th>{{ __('Closing Date') }}</th>
                            <th>{{ __('Notes') }}</th>
                            <th>{{ __('Status') }}</th>
                            <th></th>
                        </tr>
                        </thead>
                        <tbody>

                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    </main>
</x-app-layout>
