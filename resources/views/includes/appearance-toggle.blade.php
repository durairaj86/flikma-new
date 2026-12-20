{{-- Appearance: Light / Dark / System (follows the device). Kept per browser by public/js/theme.js.
     $rail = true: the button of the right-hand rail (header turned off) instead of the top header. --}}
@php $rail = $rail ?? false; @endphp
<div class="dropdown {{ $rail ? 'dropstart position-relative' : '' }}" data-fk-appearance>
    <button class="{{ $rail ? 'profile-menu-btn profile-menu-btn-bell' : 'btn btn-light border-0 rounded-circle header-icon-btn' }}" type="button"
            data-bs-toggle="dropdown" title="{{ __('Appearance') }}" aria-label="{{ __('Appearance') }}">
        <i class="bi bi-circle-half {{ $rail ? '' : 'fs-5 text-secondary' }}" data-fk-appearance-icon></i>
    </button>
    <div class="dropdown-menu {{ $rail ? '' : 'dropdown-menu-end' }} shadow border-0 mt-2 p-2" style="min-width: 11rem;">
        <div class="theme-picker-heading px-2">{{ __('Appearance') }}</div>
        @foreach([['light', 'bi-sun', __('Light')], ['dark', 'bi-moon-stars', __('Dark')], ['system', 'bi-circle-half', __('System')]] as [$mode, $icon, $label])
            <button type="button" class="dropdown-item d-flex align-items-center gap-2 rounded" data-fk-theme="{{ $mode }}">
                <i class="bi {{ $icon }}"></i><span>{{ $label }}</span><i class="bi bi-check-lg ms-auto invisible" data-fk-check></i>
            </button>
        @endforeach
    </div>
</div>
<script>
(function () {
    if (window.__fkAppearance || !window.FKTheme) return;
    window.__fkAppearance = true;
    function paint() {
        var pref = FKTheme.pref(), dark = FKTheme.effective() === 'dark';
        document.querySelectorAll('[data-fk-appearance-icon]').forEach(function (i) {
            i.className = 'bi ' + (pref === 'system' ? 'bi-circle-half' : (dark ? 'bi-moon-stars-fill' : 'bi-sun-fill')) + (i.closest('.profile-menu-btn') ? '' : ' fs-5 text-secondary');
        });
        document.querySelectorAll('[data-fk-theme]').forEach(function (b) {
            b.querySelector('[data-fk-check]').classList.toggle('invisible', b.getAttribute('data-fk-theme') !== pref);
        });
    }
    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-fk-theme]');
        if (b) { FKTheme.set(b.getAttribute('data-fk-theme')); }
    });
    document.addEventListener('fk:themechange', paint);
    paint();
})();
</script>
