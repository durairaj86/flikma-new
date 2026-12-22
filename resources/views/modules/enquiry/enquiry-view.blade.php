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
            <li class="nav-item">
                <button class="nav-link fw-semibold" id="enquiry-emails-tab"
                        data-bs-toggle="tab" data-bs-target="#enquiryEmailsTab" type="button" role="tab">
                    <i class="bi bi-envelope me-1"></i> {{ __('Emails') }}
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
    /* header buttons: one main action (the app's primary violet), the rest quiet; flat, square corners, sharp text */
    #drawerActions .enq-da { display: inline-flex; align-items: center; justify-content: center; gap: 6px; height: 34px; padding: 0 14px; border: 1px solid transparent; border-radius: 8px; font-size: 13px; font-weight: 500; letter-spacing: 0; line-height: 1; box-shadow: none; white-space: nowrap; cursor: pointer; transition: background .15s; }
    #drawerActions .enq-da i { font-size: 15px; }
    #drawerActions .enq-da-main { background: #6366f1; border-color: #6366f1; color: #fff; }
    #drawerActions .enq-da-main:hover { background: #4f46e5; border-color: #4f46e5; }
    #drawerActions .enq-da-quiet { background: #fff; border-color: #d1d5db; color: #111827; }
    #drawerActions .enq-da-quiet i { color: #dc2626; }
    #drawerActions .enq-da-quiet:hover { background: #f3f4f6; }
    #drawerActions .enq-da-icon { width: 34px; padding: 0; background: #fff; border-color: #d1d5db; color: #111827; }
    #drawerActions .enq-da-icon:hover { background: #f3f4f6; }
    .customer-drawer .nav-tabs .nav-link { border: none; color: #495057; padding: .5rem 1rem; font-size: .875rem; border-radius: 0; }
    .customer-drawer .nav-tabs .nav-link.active { color: #0b6aa0; border-bottom: 2px solid #0b6aa0; font-weight: 600; background: transparent; }
    .customer-drawer .nav-tabs .nav-link:hover:not(.active) { color: #0b6aa0; background: rgba(11, 106, 160, .05); }
</style>
