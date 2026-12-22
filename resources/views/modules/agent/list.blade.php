@section('js','agent')
@section('page-title', __('Agents'))
{{-- draws its own header (includes/master-page-title), like Sales > Quotation Terms --}}
@section('own-header', true)
@section('hide-topbar', true)
<x-app-layout>
    <main class="gmail-content bg-white d-flex" id="content-wrapper">
        <section class="flex-grow-1 px-4 d-flex flex-column">
            @include('includes.master-page-title')
            <div class="d-flex justify-content-between align-items-start mb-3">
                <div class="align-items-center flex-shrink-0">
                    <div class="search-box position-relative me-3">
                        <i class="bi bi-search position-absolute top-50 start-0 translate-middle-y ms-3 text-muted"></i>
                        <input type="text" id="customSearch" class="form-control rounded-pill ps-5"
                               placeholder="{{ __('Search...') }}" aria-label="{{ __('Search...') }}">
                    </div>
                </div>
                <div class="d-flex align-items-center">
                    <button class="btn btn-primary rounded-pill px-4" id="new">{{ __('New Agent') }}</button>
                </div>
            </div>
            <div class="border bdr-r-10 pt-0 pb-3">
                <div class="flex-grow-1 overflow-auto" style="min-height:320px;">
                    <table class="table align-middle dataTable" id="dataTable" data-title="{{ __('Agent') }}" data-model-size="md" data-min-height="min-height:0;">
                        <thead class="table-light sticky-top bg-white">
                        <tr>
                            <th style="width: 10px">#</th>
                            <th>{{ __('Agent') }}</th>
                            <th>{{ __('Contact person') }}</th>
                            <th>{{ __('Email') }}</th>
                            <th>{{ __('Phone') }}</th>
                            <th>{{ __('Country') }}</th>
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
