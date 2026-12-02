@section('page-title', __('Auto Mail Detect'))
<x-app-layout>
    <main class="gmail-content bg-white d-flex">
        @include('includes.settings-navigation')
        <section class="flex-grow-1 px-4 d-flex flex-column">
            <div class="card border-0 shadow-sm rounded-3 p-4 mt-4" style="max-width: 1180px;">
                <h5 class="fw-semibold mb-1">{{ __('Auto Mail Detect') }}</h5>
                <p class="small text-muted mb-4">{{ __('Read an Outlook / Microsoft 365, Gmail, Zoho Mail or other IMAP mailbox and turn new emails into enquiries or draft supplier invoices. Nothing is approved automatically.') }}</p>

                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
                    <h6 class="fw-semibold mb-0">{{ __('Choose a mail provider') }}</h6>
                    <span class="small text-muted">{{ __('Integrated providers already have saved credentials. Select one to review or change its settings.') }}</span>
                </div>

                <style>
                    .mail-provider-card { transition: transform .15s ease, box-shadow .15s ease, border-color .15s ease; }
                    .mail-provider-card:hover { transform: translateY(-2px); box-shadow: 0 .5rem 1.25rem rgba(13, 110, 253, .12); border-color: #0d6efd !important; }
                </style>

                <div class="row g-3">
                    @foreach($providers as $item)
                        <div class="col-md-6 col-xl-3">
                            <a href="{{ $item['url'] }}" class="text-decoration-none d-block h-100">
                                <div class="border rounded-4 p-3 h-100 mail-provider-card position-relative {{ $item['active'] ? 'border-primary' : '' }}">
                                    @if($item['active'])
                                        <span class="position-absolute top-0 end-0 m-2 badge bg-primary">{{ __('Active') }}</span>
                                    @endif
                                    <div class="d-flex align-items-center gap-3 mb-3">
                                        <img src="{{ $item['image'] }}" alt="{{ $item['label'] }}" width="58" height="58" class="rounded-3 flex-shrink-0">
                                        <div style="min-width: 0;">
                                            <div class="fw-semibold text-dark">{{ $item['label'] }}</div>
                                            @if($item['configured'])
                                                <span class="badge bg-success-subtle text-success-emphasis small mt-1"><i class="bi bi-check-circle me-1"></i>{{ __('Integrated') }}</span>
                                            @else
                                                <span class="badge bg-secondary-subtle text-secondary-emphasis small mt-1">{{ __('Not connected') }}</span>
                                            @endif
                                        </div>
                                    </div>
                                    <p class="small text-muted mb-3">{{ $item['hint'] }}</p>
                                    <div class="small fw-semibold text-primary">{{ __('Open setup') }} <i class="bi bi-arrow-right ms-1"></i></div>
                                </div>
                            </a>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>
    </main>
</x-app-layout>
