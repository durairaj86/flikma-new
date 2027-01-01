@php
    $segments = request()->segments();
    $segment1 = $segments[0] ?? '';
    $page1 = $segments[1] ?? '';
    $page2 = $segments[2] ?? '';
    $page3 = $segments[3] ?? '';
@endphp

    <!-- LEFT SIDEBAR -->
<aside class="sub-nav-aside border-end d-flex flex-column justify-content-between flex-shrink-0"
       style="width: 240px; background-color: #f8f9fa; height: 100vh; position: sticky; top: 0;"
       x-data="{ navOpen: false }" :class="{ 'open': navOpen }">
    {{-- Phones/tablets: the list folds behind this button (css/mobile.css) --}}
    <button type="button" class="sub-nav-toggle btn btn-light border w-100 d-lg-none d-flex align-items-center justify-content-between"
            @click="navOpen = !navOpen" :aria-expanded="navOpen">
        <span><i class="bi bi-list me-2"></i>{{ __('Settings') }}</span>
        <i class="bi" :class="navOpen ? 'bi-chevron-up' : 'bi-chevron-down'"></i>
    </button>
    <div class="sub-nav-body pt-3 px-3">
        <a href="{{ url('/dashboard') }}" id="back-to-dashboard"
           class="d-flex align-items-center text-decoration-none text-secondary fw-medium py-2 mb-3">
            <i class="bi bi-arrow-left me-2"></i> {{ __('Back to Dashboard') }}
        </a>

        <h5 class="fw-semibold mb-3 text-secondary">{{ __('Settings') }}</h5>

        <ul class="nav flex-column fw-medium" id="settings-navigation">
            <!-- Account -->
            <li class="nav-item" data-url="/settings/account">
                <a href="{{ url('/settings/account') }}"
                   class="nav-link d-flex align-items-center py-2 {{ request()->is('settings/account*') ? 'active' : 'text-dark' }}">
                    <i class="bi bi-person-circle text-secondary me-2"></i> {{ __('Account') }}
                </a>
            </li>

            <!-- Manage Business -->
            <li class="nav-item" data-url="/settings/company">
                <a href="{{ url('/settings/company') }}"
                   class="nav-link d-flex align-items-center py-2 {{ request()->is('settings/company*') ? 'active' : 'text-dark' }}">
                    <i class="bi bi-building text-secondary me-2"></i> {{ __('Manage Business') }}
                </a>
            </li>

            <!-- Invoice Settings -->
            <li class="nav-item" data-url="/settings/invoice">
                <a href="{{ url('/settings/invoice') }}"
                   class="nav-link d-flex align-items-center py-2 {{ request()->is('settings/invoice*') ? 'active' : 'text-dark' }}">
                    <i class="bi bi-receipt text-secondary me-2"></i> {{ __('Invoice Settings') }}
                </a>
            </li>

            <!-- CRM Settings -->
            <li class="nav-item" data-url="/settings/crm">
                <a href="{{ url('/settings/crm') }}"
                   class="nav-link d-flex align-items-center py-2 {{ request()->is('settings/crm*') ? 'active' : 'text-dark' }}">
                    <i class="bi bi-people text-secondary me-2"></i> {{ __('CRM Settings') }}
                </a>
            </li>

            <!-- Finance Settings -->
            <li class="nav-item" data-url="/settings/finance">
                <a href="{{ url('/settings/finance') }}"
                   class="nav-link d-flex align-items-center py-2 {{ request()->is('settings/finance*') ? 'active' : 'text-dark' }}">
                    <i class="bi bi-wallet2 text-secondary me-2"></i> {{ __('Finance Settings') }}
                </a>
            </li>

            <!-- Quotation Settings -->
            <li class="nav-item" data-url="/settings/quotation">
                <a href="{{ url('/settings/quotation') }}"
                   class="nav-link d-flex align-items-center py-2 {{ request()->is('settings/quotation*') ? 'active' : 'text-dark' }}">
                    <i class="bi bi-file-earmark-text text-secondary me-2"></i> {{ __('Quotation Settings') }}
                </a>
            </li>

            <!-- Auto Mail Detect -->
            <li class="nav-item" data-url="/settings/mail">
                <a href="{{ url('/settings/mail') }}"
                   class="nav-link d-flex align-items-center py-2 {{ request()->is('settings/mail*') ? 'active' : 'text-dark' }}">
                    <i class="bi bi-envelope-at text-secondary me-2"></i> {{ __('Auto Mail Detect') }}
                </a>
            </li>

            <!-- Email Sending -->
            <li class="nav-item" data-url="/settings/email">
                <a href="{{ url('/settings/email') }}"
                   class="nav-link d-flex align-items-center py-2 {{ request()->is('settings/email*') ? 'active' : 'text-dark' }}">
                    <i class="bi bi-send text-secondary me-2"></i> {{ __('Email Sending') }}
                </a>
            </li>

            {{--<li class="nav-item" data-url="/settings/tax">
                <a href="{{ url('/settings/tax') }}"
                   class="nav-link d-flex align-items-center py-2 {{ request()->is('settings/tax*') ? 'active' : 'text-dark' }}">
                    <i class="bi bi-percent text-secondary me-2"></i> Tax Settings
                </a>
            </li>--}}

            <!-- Zatca Integration -->
            <li class="nav-item" data-url="/settings/zatca/register">
                <a href="{{ url('/settings/zatca/register') }}"
                   class="nav-link d-flex align-items-center py-2 {{ request()->is('settings/zatca*') ? 'active' : 'text-dark' }}">
                    <i class="bi bi-upc-scan text-secondary me-2"></i> {{ __('Zatca Integration') }}
                </a>
            </li>
        </ul>
    </div>
</aside>
<style>
    /* Back to dashboard */
    #back-to-dashboard {
        border-bottom: 1px solid #dee2e6;
        padding-bottom: .75rem;
        margin-bottom: 1rem !important;
    }
    #back-to-dashboard:hover { color: #0d6efd !important; }

    /* Sidebar link base */
    #settings-navigation li {
        list-style: none;
        padding: 0.1rem 0;
    }

    #settings-navigation ul li {
        padding: 0.3rem 0;
    }

    #settings-navigation .nav-link {
        color: #333;
        border-radius: 6px;
        transition: all 0.25s ease;
    }

    /* Hover effect */
    #settings-navigation .nav-link:hover {
        background-color: #eef3f8;
        color: #0d6efd;
    }

    /* Active state */
    #settings-navigation .nav-link.active {
        background-color: #e7f1ff !important;
        color: #0d6efd !important;
        font-weight: 600;
    }

    /* Active icon */
    #settings-navigation .nav-link.active i {
        color: #0d6efd !important;
    }

    /* Submenu active indicator */
    #settings-navigation .collapse .nav-link.active {
        border-left: 3px solid #0d6efd;
        padding-left: 0.75rem;
    }

    /* Parent button hover */
    #settings-navigation button.nav-link:hover {
        background-color: #eef3f8;
    }
</style>
