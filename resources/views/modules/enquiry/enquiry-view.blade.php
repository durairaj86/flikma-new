<div class="offcanvas offcanvas-end customer-drawer" tabindex="-1" id="moduleDrawer" style="width: 45%;">
    <div class="offcanvas-header border-bottom bg-light px-4 py-3 d-flex justify-content-between align-items-center">
        <div class="flex-grow-1">
            <h5 id="moduleDrawerLabel" class="mb-0 fw-bold">{{ __('Enquiry Details') }}</h5>
            <small class="text-muted" id="drawerSubtitle"></small>
        </div>
        <div class="d-flex align-items-center gap-3 ms-auto flex-shrink-0">
            <div class="d-flex align-items-center gap-2" id="drawerActions"></div>
            <button type="button" class="btn-close m-0" data-bs-dismiss="offcanvas" aria-label="{{ __('Close') }}"></button>
        </div>
    </div>

    <div class="offcanvas-body p-0">
        <ul class="nav nav-tabs px-4 pt-3 border-bottom bg-white" id="enquiryDrawerTabs" role="tablist">
            <li class="nav-item">
                <button class="nav-link active fw-semibold" id="enquiry-general-tab"
                        data-bs-toggle="tab" data-bs-target="#enquiryGeneralTab" type="button" role="tab">
                    <i class="bi bi-info-circle me-1"></i> {{ __('General') }}
                </button>
            </li>
            <li class="nav-item">
                <button class="nav-link fw-semibold" id="enquiry-rates-tab"
                        data-bs-toggle="tab" data-bs-target="#enquiryRatesTab" type="button" role="tab">
                    <i class="bi bi-truck me-1"></i> {{ __('Carrier rates') }}
                </button>
            </li>
            {{-- Time frame: icon-only tab at the right end of the tab bar --}}
            <li class="nav-item ms-auto">
                <button class="nav-link fw-semibold" id="enquiry-timeframe-tab"
                        data-bs-toggle="tab" data-bs-target="#enquiryTimeFrameTab" type="button" role="tab"
                        title="{{ __('Time Frame') }}" aria-label="{{ __('Time Frame') }}">
                    <i class="bi bi-clock-history fs-5"></i>
                </button>
            </li>
        </ul>
        <div class="tab-content px-4 py-3" id="moduleOverview">
            <div class="text-center py-5 text-muted">
                <div class="spinner-border spinner-border-sm me-2" role="status"></div>
                {{ __('Loading...') }}
            </div>
        </div>
    </div>
</div>

<style>
    .customer-drawer .offcanvas-header {
        border-bottom: 1px solid #e3e6f0;
    }
    /* header buttons: flat, solid colours, sharp text (no inner highlight, no letter-spacing) */
    #drawerActions .enq-da { display: inline-flex; align-items: center; gap: 6px; border: 1.5px solid transparent; border-radius: 999px; padding: 6px 16px; font-size: .82rem; font-weight: 700; letter-spacing: 0; line-height: 1.3; box-shadow: none; white-space: nowrap; transition: background .15s; }
    #drawerActions .enq-da i { font-size: .95rem; }
    #drawerActions .enq-da-ok { background: #16a34a; border-color: #16a34a; color: #fff; }
    #drawerActions .enq-da-ok:hover { background: #15803d; border-color: #15803d; }
    #drawerActions .enq-da-next { background: #2563eb; border-color: #2563eb; color: #fff; }
    #drawerActions .enq-da-next:hover { background: #1d4ed8; border-color: #1d4ed8; }
    #drawerActions .enq-da-stop { background: #fff; border-color: #dc2626; color: #dc2626; }
    #drawerActions .enq-da-stop:hover { background: #fef2f2; }
    #drawerActions .enq-da-print { background: #fff; border-color: #9ca3af; color: #111827; }
    #drawerActions .enq-da-print:hover { background: #f3f4f6; }
    .customer-drawer .nav-tabs .nav-link { border: none; color: #495057; padding: .5rem 1rem; font-size: .875rem; border-radius: 0; }
    .customer-drawer .nav-tabs .nav-link.active { color: #0b6aa0; border-bottom: 2px solid #0b6aa0; font-weight: 600; background: transparent; }
    .customer-drawer .nav-tabs .nav-link:hover:not(.active) { color: #0b6aa0; background: rgba(11, 106, 160, .05); }
</style>
