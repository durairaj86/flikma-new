{{--
    App-style layout of the mobile site (phones and tablets, see App\Services\DeviceDetector and App\Support\MobileAwareViewFinder).
    A page gets it by having a *.mobile.blade.php sibling that extends 'layouts.app-mobile'; every other page keeps layouts/app.

    Look and structure follow the FastFatoora mobile app (css/app-mobile.css + css/dark/app-mobile-dark.css): an app bar and
    a slide-in menu drawer opened by the three-line button at the left of every header (the user wants no bottom tab bar),
    plus a quick create sheet. The desktop JS (includes/js: jQuery,
    startup.js, webModal, the module scripts in public/js/page-all-js) is loaded as well, so the existing create / edit forms,
    overview drawers, confirms and toasts work unchanged inside this shell; css/mobile.css makes them fit the phone.
    Links a user's department may not open are hidden by public/js/user-rights.js (the menus here are in its MENUS list).
--}}
@php
    $isArabicUi = app()->getLocale() === 'ar';
    $user = auth()->user();
    $firstName = \Illuminate\Support\Str::of($user->name ?? '')->trim()->before(' ')->toString();
    $initials = mb_strtoupper(collect(preg_split('/\s+/u', trim($user->name ?? '')))->filter()->take(2)->map(fn ($p) => mb_substr($p, 0, 1))->implode('')) ?: '?';
    $is = fn (...$paths) => request()->is(...$paths);
    $mobileLinks = [
        'parties' => [
            ['/customers', 'bi-people', __('Customers')],
            ['/suppliers', 'bi-truck', __('Suppliers')],
        ],
        'sales' => [
            ['/sales/enquiries', 'bi-envelope-paper', __('Enquiries')],
            ['/sales/quotations', 'bi-chat-left-quote', __('Quotations')],
            ['/operation/jobs', 'bi-briefcase', __('Jobs')],
        ],
        'bills' => [
            ['/invoice/customer', 'bi-receipt', __('Customer Invoice')],
            ['/invoice/supplier', 'bi-receipt-cutoff', __('Supplier Invoice')],
            ['/finance/expense', 'bi-cash-coin', __('Expenses')],
            ['/transaction/collections', 'bi-cash-stack', __('Collections')],
            ['/transaction/payments', 'bi-credit-card-2-front', __('Payments')],
        ],
    ];
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $isArabicUi ? 'rtl' : 'ltr' }}" data-ff-mobile>
<head>
    <meta charset="utf-8">
    {{-- maximum-scale: a tap in a field must not zoom the page (that is what let it slide left / right); resizes-content: the on-screen
         keyboard shrinks the page instead of covering the bottom of it (chat box, Save buttons) --}}
    <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, viewport-fit=cover, interactive-widget=resizes-content">
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="module" content="@yield('js')">
    <meta name="app-js" content="{{ env('APP_JS') }}">
    <meta name="app-version" content="{{ appVersion() }}">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="Flikma">
    <meta name="theme-color" content="#00b873">
    <link rel="icon" type="image/svg+xml" href="{{ asset('img/logos/Flikma_logo.svg') }}">
    <title>{{ trim(strip_tags($__env->yieldContent('title', __('Home')))) }} | Flikma</title>

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=figtree:400,500,600,700,800&display=swap" rel="stylesheet"/>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/{{ $isArabicUi ? 'bootstrap.rtl.min.css' : 'bootstrap.min.css' }}" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css" crossorigin="anonymous"/>
    <link href="{{ asset('fontawesome/css/all.css') }}" rel="stylesheet"/>
    {{-- the desktop stylesheets the reused forms / drawers are drawn with --}}
    <link rel="stylesheet" href="{{ asset(($isArabicUi ? 'css/adminlte.rtl.css' : 'css/adminlte.css').'?v='.appVersion()) }}"/>
    <link rel="stylesheet" href="{{ asset('css/jquery-confirm.css') }}"/>
    <link rel="stylesheet" href="{{ asset('css/dataTables/dataTables.bootstrap5.min.css')}}">
    <link rel="stylesheet" href="{{ asset('css/manual.css?v='.appVersion()) }}"/>
    <link href="{{ asset('css/toastr/toastr.min.css')}}" rel="stylesheet"/>
    <link href="{{ asset('css/sweetalert/sweetalert2.min.css')}}" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/bootstrap-select.css')}}">
    <link href="{{ asset('css/tom-select/tom-select.bootstrap5.min.css') }}" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/flatpickr/flatpickr.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/quill/quill.snow.css') }}">
    <script src="{{ asset('js/sweetalert2/sweetalert2.js')}}"></script>
    @livewireStyles

    <script src="{{ asset('js/theme.js') }}?v={{ filemtime(public_path('js/theme.js')) }}"></script>
    @include('includes.js')
    {{-- the app look, then the phone fixes of the reused desktop forms / drawers --}}
    <link href="{{ asset('css/app-mobile.css') }}?v={{ filemtime(public_path('css/app-mobile.css')) }}" rel="stylesheet">
    <link href="{{ asset('css/mobile.css') }}?v={{ filemtime(public_path('css/mobile.css')) }}" rel="stylesheet">
    <link href="{{ asset('css/dark/dark.css') }}?v={{ filemtime(public_path('css/dark/dark.css')) }}" rel="stylesheet">
    <link href="{{ asset('css/dark/dark-auto.css') }}?v={{ file_exists(public_path('css/dark/dark-auto.css')) ? filemtime(public_path('css/dark/dark-auto.css')) : 0 }}" rel="stylesheet">
    @foreach(\App\Support\DarkTheme::sheets() as $darkSheet)
        <link href="{{ asset('css/dark/'.$darkSheet) }}" rel="stylesheet">
    @endforeach
    <link href="{{ asset('css/dark/app-mobile-dark.css') }}?v={{ filemtime(public_path('css/dark/app-mobile-dark.css')) }}" rel="stylesheet">
    <link href="{{ asset('css/app-mobile-flikma.css') }}?v={{ filemtime(public_path('css/app-mobile-flikma.css')) }}" rel="stylesheet">
    @stack('styles')
</head>
<body data-module="@yield('js')" class="ff-mobile @yield('body-class')"
      x-data="{ drawerOpen: false, quickOpen: false }"
      @keydown.escape.window="drawerOpen = false; quickOpen = false">
@include('includes.impersonation-bar')
<input type="hidden" value="@yield('extra-js')" id="extra-js">

{{-- Top app bar: pages with their own full-bleed header (home, the lists) hide it with @section('hide-appbar', '1') --}}
@unless($__env->hasSection('hide-appbar'))
    <header class="ff-mob-appbar">
        <button type="button" class="ff-mob-icon-btn" @click="drawerOpen = true" aria-label="{{ __('Menu') }}"><i class="bi bi-list"></i></button>
        <div class="appbar-brand">
            <div class="appbar-title">{{ companyName() }}</div>
            <div class="appbar-subtitle">@yield('title', __('Home'))</div>
        </div>
        @include('mobile.header-actions', ['noProfile' => true])
    </header>
@endunless

<main class="ff-mob-content">
    @yield('content', $slot ?? '')
</main>

{{-- Drawer: the whole mobile menu --}}
<div x-show="drawerOpen" x-cloak @click="drawerOpen = false" class="ff-mob-overlay" style="z-index: 1075;"></div>
<aside x-show="drawerOpen" x-cloak class="ff-mob-drawer fk-mob-menu" style="z-index: 1080;">
    <div class="drawer-header">
        <span class="sidebar-logo-chip"><img src="{{ asset('img/logos/Flikma_logo.svg') }}" alt="Flikma" style="height: 30px; width: auto; max-width: 110px; object-fit: contain;"></span>
        <button type="button" class="btn btn-sm btn-light rounded-circle ms-auto me-1" style="width:34px;height:34px;"
                @click="drawerOpen = false; quickOpen = true" aria-label="{{ __('Quick Create') }}"><i class="bi bi-plus-lg"></i></button>
        <button type="button" class="btn-close" @click="drawerOpen = false" aria-label="{{ __('Close') }}"></button>
    </div>
    <nav class="drawer-list">
        <a href="{{ url('/dashboard') }}" class="drawer-link {{ $is('dashboard') ? 'active' : '' }}"><i class="bi bi-grid-1x2-fill"></i> {{ __('Home') }}</a>
        @foreach(['parties' => __('Parties'), 'sales' => __('Sales'), 'bills' => __('Bills & Payments')] as $group => $groupLabel)
            <div class="drawer-group-title">{{ $groupLabel }}</div>
            @foreach($mobileLinks[$group] as [$href, $icon, $label])
                <a href="{{ url($href) }}" class="drawer-link {{ $is(ltrim($href, '/'), ltrim($href, '/') . '/*') ? 'active' : '' }}"><i class="bi {{ $icon }}"></i> {{ $label }}</a>
            @endforeach
        @endforeach
        <div class="drawer-group-title">{{ __('Account') }}</div>
        @if(app(\Durai\TeamChat\Contracts\ChatHost::class)->canChat($user))
            <a href="#" class="drawer-link" data-team-chat-open @click.prevent="drawerOpen = false"><i class="bi bi-chat-dots"></i> {{ __('Team chat') }} <span class="fk-badge fk-badge-inline d-none ms-auto" data-team-chat-badge></span></a>
        @endif
        <a href="{{ url('/settings/account') }}" class="drawer-link {{ $is('settings/account*') ? 'active' : '' }}"><i class="bi bi-person-circle"></i> {{ __('Profile') }}</a>
        <a href="{{ url('/dashboard?device=desktop') }}" class="drawer-link"><i class="bi bi-display"></i> {{ __('Full website') }}</a>
    </nav>
    <div class="drawer-footer">
        <div class="ff-theme-seg" x-data="{ t: window.FKTheme ? FKTheme.pref() : 'light' }" role="group" aria-label="{{ __('Appearance') }}">
            @foreach([['light', 'bi-sun', __('Light')], ['dark', 'bi-moon-stars', __('Dark')], ['system', 'bi-circle-half', __('System')]] as [$mode, $icon, $label])
                <button type="button" :class="t === '{{ $mode }}' ? 'on' : ''" @click="FKTheme.set('{{ $mode }}'); t = '{{ $mode }}'"><i class="bi {{ $icon }}"></i> {{ $label }}</button>
            @endforeach
        </div>
        <a href="{{ route('locale.switch', $isArabicUi ? 'en' : 'ar') }}" class="btn"><i class="bi bi-translate"></i> {{ $isArabicUi ? 'English' : 'العربية' }}</a>
        <form method="POST" action="{{ route('logout') }}" class="m-0">
            @csrf
            <button type="submit" class="btn text-danger"><i class="bi bi-box-arrow-right"></i> {{ __('Logout') }}</button>
        </form>
    </div>
</aside>

{{-- Quick create sheet: opens each module's own create form (its list page with ?new=1, see app-mobile.js) --}}
<div x-show="quickOpen" x-cloak @click="quickOpen = false" class="ff-mob-overlay" style="z-index: 1070;"></div>
<div x-show="quickOpen" x-cloak class="ff-mob-quick fk-mob-menu" style="z-index: 1080;">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="fw-bold mb-0">{{ __('Quick Create') }}</h6>
        <button type="button" class="btn-close" @click="quickOpen = false" aria-label="{{ __('Close') }}"></button>
    </div>
    <div class="quick-grid">
        <a href="{{ url('/customers?new=1') }}" data-create-url="/customers" class="quick-item"><i class="bi bi-person-plus text-indigo"></i> {{ __('Customer') }}</a>
        <a href="{{ url('/sales/enquiries?new=1') }}" data-create-url="/sales/enquiries" class="quick-item"><i class="bi bi-envelope-plus text-primary"></i> {{ __('Enquiry') }}</a>
        <a href="{{ url('/sales/quotations?new=1') }}" data-create-url="/sales/quotations" class="quick-item"><i class="bi bi-chat-left-quote text-info"></i> {{ __('Quotation') }}</a>
        <a href="{{ url('/operation/jobs?new=1') }}" data-create-url="/operation/jobs" class="quick-item"><i class="bi bi-briefcase text-warning"></i> {{ __('Job') }}</a>
        <a href="{{ url('/invoice/customer?new=1') }}" data-create-url="/invoice/customer" class="quick-item"><i class="bi bi-receipt text-success"></i> {{ __('Customer Invoice') }}</a>
        <a href="{{ url('/invoice/supplier?scan=1') }}" data-create-url="/invoice/supplier" class="quick-item"><i class="bi bi-camera text-danger"></i> {{ __('Scan Bill') }}</a>
        <a href="{{ url('/finance/expense?scan=1') }}" data-create-url="/finance/expense" class="quick-item"><i class="bi bi-receipt text-warning"></i> {{ __('Scan Receipt') }}</a>
        <a href="{{ url('/transaction/collections?new=1') }}" data-create-url="/transaction/collections" class="quick-item"><i class="bi bi-cash-stack text-success"></i> {{ __('Collection') }}</a>
        <a href="{{ url('/transaction/payments?new=1') }}" data-create-url="/transaction/payments" class="quick-item"><i class="bi bi-credit-card-2-front text-danger"></i> {{ __('Payment') }}</a>
    </div>
</div>

{{-- The desktop modals the reused forms open in (webModal); css/app-mobile-flikma.css shows them full screen --}}
<div class="modal fade" id="globalModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-xl" id="globalModalDialog">
        <div class="modal-content border-0 shadow-lg">
            <div id="globalModalBody"></div>
            <div class="modal-footer" id="globalModalFooter"></div>
        </div>
    </div>
</div>
<div class="modal fade" id="quickModal" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div id="quickModalBody"></div>
            <div class="modal-footer" id="quickModalFooter">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                <button type="submit" class="btn btn-primary" form="quickModuleForm">{{ __('Save') }}</button>
            </div>
        </div>
    </div>
</div>

<div id="dynamic-scripts"></div>
<ul id="dropdown-suggestions"></ul>
<iframe id="print-frame" style="display:none;"></iframe>
@include('partials.support-ticket')
{{-- Team chat (packages/team-chat): full screen on a phone; opened by the chat icon of the headers and the menu --}}
@include('team-chat::panel', ['subtitle' => companyName()])
@livewireScripts
<script src="{{ asset('js/app-mobile.js') }}?v={{ filemtime(public_path('js/app-mobile.js')) }}"></script>
@stack('scripts')
@auth
    @include('includes.master-field-hints')
@endauth
</body>
</html>
