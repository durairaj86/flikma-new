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
                <div class="d-flex align-items-center flex-wrap gap-2 flex-shrink-0">
                    {{-- All agents / the ones created from an agent's email that nobody confirmed yet --}}
                    <ul class="nav align-items-center me-2" id="listTabs" role="tablist">
                        <li class="nav-item me-2">
                            <button class="nav-link px-3 py-2 status-btn {{ request('tab') === 'review' ? '' : 'active' }}" type="button" id="all" data-bs-toggle="tab">
                                <i class="bi bi-collection me-1"></i> {{ __('All') }}
                            </button>
                        </li>
                        <li class="nav-item">
                            <button class="nav-link px-3 py-2 status-btn {{ request('tab') === 'review' ? 'active' : '' }}" type="button" id="review" data-bs-toggle="tab"
                                    title="{{ __('Agents created automatically from a rate email, waiting for you to confirm them') }}">
                                <i class="bi bi-person-exclamation me-1"></i> {{ __('To review') }} - <span class="status-count ms-1" id="tabReviewCount">0</span>
                            </button>
                        </li>
                    </ul>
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
                            <th>{{ __('Country') }}</th>
                            <th class="text-end" title="{{ __('Enquiries we emailed to this agent for a rate') }}">{{ __('Enquiries sent') }}</th>
                            <th class="text-end" title="{{ __('Rates this agent sent back, and on how many of our enquiries') }}">{{ __('Rates received') }}</th>
                            <th class="text-end" title="{{ __('Rates of this agent that were confirmed') }}">{{ __('Confirmed') }}</th>
                            <th class="text-end" title="{{ __('Rates of this agent chosen for a quotation') }}">{{ __('Chosen') }}</th>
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
