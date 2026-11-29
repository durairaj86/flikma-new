{{-- narrower than the invoice drawers (60%); wide enough for the detention table --}}
<div class="offcanvas offcanvas-end customer-drawer doc-ui" tabindex="-1" id="moduleDrawer" style="width: 50%; min-width: min(600px, 100vw);">
    <div class="offcanvas-header border-bottom px-4 py-3 d-flex justify-content-between align-items-center">
        <div class="d-flex align-items-center gap-3">
            <span class="dh-ico"><i class="bi bi-megaphone"></i></span>
            <div>
                <h5 id="moduleDrawerLabel" class="mb-0 fw-bold text-nowrap">{{ __('Arrival Notice') }}</h5>
                <small class="dh-sub" id="drawerSubtitle"></small>
            </div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ __('Close') }}"></button>
    </div>

    <div class="offcanvas-body px-4 py-3" id="moduleOverview">
        <div class="text-center py-5 text-muted">
            <div class="spinner-border spinner-border-sm me-2" role="status"></div>
            {{ __('Loading...') }}
        </div>
    </div>
</div>

<style>
    .customer-drawer .offcanvas-header { border-bottom: 1px solid #e3e6f0; }
</style>

@include('modules.common.doc-ui')
