{{--
    Slim topbar shown when the company has the full top header turned off.

    The rail takes over the action icons in that mode, but the page still needs
    its own heading — breadcrumb, title, subtitle and the page-title action
    slot — so it is rendered here at a reduced height instead of the full
    includes/header.blade.php. Mirrors the reference app's topbar.blade.php.

    Only the heading lives here on purpose: company switcher, search, profile
    and theme controls stay in the rail so the two modes don't duplicate them.
--}}
{{--
    Header off, every page: no bar. The page title (and subtitle / "How it works" action) is printed at the top of the
    page instead. Pages that print their own title inside their content (@section('hide-topbar'), every Masters page)
    get nothing here. On phones/tablets the sidebar opens from the Menu button of the bottom bar (layouts/profile-menu).
--}}
@auth
    @unless(View::hasSection('hide-topbar') || request()->is('masters', 'masters/*') || trim(strip_tags($__env->yieldContent('page-title'))) === '')
        <div class="page-title-strip bg-white px-3 px-lg-4 pt-3 pb-2 d-flex align-items-start gap-3 d-print-none">
            <div class="min-w-0">
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <h4 class="fw-bold text-dark mb-0">@yield('page-title')</h4>
                    @stack('page-title-action')
                </div>
                @hasSection('page-subtitle')
                    <div class="text-muted small mt-1">@yield('page-subtitle')</div>
                @endif
            </div>
        </div>
    @endunless
@endauth
