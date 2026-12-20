@section('js','carrier_line')
@section('page-title', $mode === 'Sea' ? __('Shipping Lines') : __('Airlines'))
<x-app-layout>
    <main class="gmail-content bg-white d-flex">
        @include('includes.master-navigation')
        <section class="flex-grow-1 px-4 d-flex flex-column">
            @include('includes.master-page-title')
            @include('modules.master.transport-directory.tabs')
            <div class="d-flex justify-content-between py-3">
                <div class="align-items-center gap-2">
                    <div class="search-box position-relative me-2">
                        <i class="bi bi-search position-absolute top-50 start-0 translate-middle-y ms-3 text-muted"></i>
                        <input type="text" id="customSearch" class="form-control rounded-pill ps-5"
                               placeholder="{{ __('Search...') }}" aria-label="{{ __('Search...') }}">
                    </div>
                </div>
                <button class="btn btn-primary rounded-pill px-4" id="new">{{ $mode === 'Sea' ? __('New Shipping Line') : __('New Airline') }}</button>
            </div>
            <div class="border bdr-r-10 pt-0 pb-3">
                <div class="flex-grow-1 overflow-auto" style="min-height:320px;">
                    <table class="table align-middle dataTable" id="dataTable" data-model-size="compact"
                           data-base-url="{{ $baseUrl }}"
                           data-title="{{ $mode === 'Sea' ? __('Shipping Line') : __('Airline') }}"
                           data-add-title="{{ $mode === 'Sea' ? __('Add Shipping Line') : __('Add Airline') }}">
                        <thead class="table-light sticky-top bg-white">
                        <tr>
                            <th style="width: 10px">#</th>
                            <th>{{ __('Name') }}</th>
                            <th>{{ __('Code') }}</th>
                            <th>{{ __('Type') }}</th>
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
