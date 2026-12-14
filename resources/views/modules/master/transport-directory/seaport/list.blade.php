@section('js','seaport')
@section('page-title', __('Seaports'))
<x-app-layout>
    <main class="gmail-content bg-white d-flex">
        @include('includes.master-navigation')
        <section class="flex-grow-1 px-4 d-flex flex-column">
            @include('includes.master-page-title')
            @include('modules.master.transport-directory.tabs')
            <div class="d-flex justify-content-between py-3">
                <div class="align-items-center gap-2">
                    <div class="search-box position-relative me-2">
                        <!-- Search icon -->
                        <i class="bi bi-search position-absolute top-50 start-0 translate-middle-y ms-3 text-muted"></i>

                        <input type="text" id="customSearch" class="form-control rounded-pill ps-5"
                               placeholder="{{ __('Search customers...') }}" aria-label="{{ __('Search customers...') }}">
                    </div>
                </div>
                <button class="btn btn-primary rounded-pill px-4" id="new">{{ __('New Seaport') }}</button>
            </div>
            <div class="border bdr-r-10 pt-0 pb-3">
                <!-- Table with scroll -->
                <div class="flex-grow-1 overflow-auto" style="min-height:320px;">
                    <table class="table align-middle dataTable" id="dataTable" data-model-size="compact">
                        <thead class="table-light sticky-top bg-white">
                        <tr>
                            <th style="width: 10px">#</th>
                            <th>{{ __('Port Name') }}</th>
                            <th>{{ __('Port Code') }}</th>
                            <th>{{ __('Country Name') }}</th>
                            <th></th>
                        </tr>
                        </thead>
                        <tbody>
                        </tbody>
                    </table>
                </div>
                <!--end::Row-->
            </div>
        </section>
    </main>
</x-app-layout>
