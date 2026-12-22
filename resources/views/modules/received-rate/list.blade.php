@section('js','received_rate')
@section('page-title', __('Agent Rates'))
{{-- Sales › Agent Rates: every rate received on every enquiry, kept for reference. Read only: rates are handled on the enquiry. --}}
@section('own-header', true)
@section('hide-topbar', true)
<x-app-layout>
    <style>
        #rrTabs .btn{border-radius:999px;font-size:13px}
        #dataTable td{font-size:13px;vertical-align:top}
        #dataTable .rr-sub{display:block;font-size:11.5px;color:#6c757d;line-height:1.35}
        #dataTable .rr-mode{font-size:10px;font-weight:700;letter-spacing:.04em;border-radius:4px;padding:1px 5px;background:#e7f1ff;color:#0d6efd;margin-right:4px}
        #dataTable .rr-amt{font-weight:700;color:#1d4ed8;font-variant-numeric:tabular-nums;white-space:nowrap}
    </style>
    <main class="gmail-content bg-white d-flex" id="content-wrapper">
        <section class="flex-grow-1 px-4 d-flex flex-column">
            @include('includes.master-page-title')
            <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
                <div class="d-flex align-items-center flex-wrap gap-2">
                    <div class="search-box position-relative">
                        <i class="bi bi-search position-absolute top-50 start-0 translate-middle-y ms-3 text-muted"></i>
                        <input type="text" id="customSearch" class="form-control rounded-pill ps-5" style="min-width:260px"
                               placeholder="{{ __('Search agent, route, enquiry...') }}" aria-label="{{ __('Search agent, route, enquiry...') }}">
                    </div>
                    <input type="text" id="rrFrom" class="form-control datepicker rounded-pill" style="width:140px" placeholder="{{ __('Received from') }}" aria-label="{{ __('Received from') }}" autocomplete="off">
                    <input type="text" id="rrTo" class="form-control datepicker rounded-pill" style="width:140px" placeholder="{{ __('Received to') }}" aria-label="{{ __('Received to') }}" autocomplete="off">
                </div>
                <div class="btn-group flex-wrap gap-1" role="group" id="rrTabs" aria-label="{{ __('Filter') }}">
                    <button type="button" class="btn btn-sm btn-outline-primary active" data-tab="all">{{ __('All') }}</button>
                    <button type="button" class="btn btn-sm btn-outline-primary" data-tab="confirmed">{{ __('Confirmed') }}</button>
                    <button type="button" class="btn btn-sm btn-outline-primary" data-tab="pending">{{ __('Not confirmed') }}</button>
                    <button type="button" class="btn btn-sm btn-outline-primary" data-tab="selected">{{ __('Chosen') }}</button>
                    <button type="button" class="btn btn-sm btn-outline-primary" data-tab="expired">{{ __('Expired') }}</button>
                    <button type="button" class="btn btn-sm btn-outline-primary" data-tab="deleted">{{ __('Deleted') }}</button>
                </div>
            </div>
            <div class="border bdr-r-10 pt-0 pb-3">
                <div class="flex-grow-1 overflow-auto" style="min-height:320px;">
                    <table class="table align-middle dataTable" id="dataTable" data-title="{{ __('Agent Rates') }}">
                        <thead class="table-light sticky-top bg-white">
                        <tr>
                            <th style="width: 10px">#</th>
                            <th>{{ __('Received') }}</th>
                            <th>{{ __('Agent / Carrier') }}</th>
                            <th>{{ __('Enquiry') }}</th>
                            <th>{{ __('Route') }}</th>
                            <th class="text-end">{{ __('Quoted') }}</th>
                            <th>{{ __('Transit') }}</th>
                            <th>{{ __('Valid until') }}</th>
                            <th>{{ __('Status') }}</th>
                            <th></th>
                        </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </section>
    </main>
</x-app-layout>
