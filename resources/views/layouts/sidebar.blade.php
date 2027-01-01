<aside class="app-sidebar sidebar-themed">
    <!-- Sidebar Brand -->
    <div class="sidebar-brand d-flex align-items-center justify-content-between">
        <a class="navbar-brand d-flex align-items-center me-2 mx-3" href="{{ route('dashboard') }}">
            <span class="sidebar-logo-chip d-inline-flex align-items-center justify-content-center flex-shrink-0">
                <img src="{{ asset('img/logos/Flikma_logo.svg') }}" alt="Flikma" class="sidebar-logo-img">
            </span>
        </a>
        <div class="sidebar-brand-actions d-flex align-items-center flex-shrink-0">
            <button type="button" id="sidebarThemeBtn" class="sidebar-theme-btn btn btn-sm border-0 p-1"
                    title="{{ __('Sidebar theme') }}" aria-label="{{ __('Change sidebar theme') }}">
                <i class="bi bi-palette"></i>
            </button>
            <button type="button" id="sidebarToggleBtn" class="sidebar-toggle-btn btn btn-sm border-0 p-1"
                    title="{{ __('Collapse menu') }}" aria-label="{{ __('Toggle sidebar menu') }}">
                <i class="bi bi-chevron-double-left"></i>
            </button>
        </div>
    </div>

    <!-- Sidebar Wrapper -->
    <div class="sidebar-wrapper">
        <nav class="mt-2">
            <ul class="nav sidebar-menu flex-column" data-lte-toggle="treeview" role="navigation"
                aria-label="{{ __('Main navigation') }}" data-accordion="false">

                <!-- Menu search: filters the menu below as you type (public/js/sidebar-search.js); Ctrl+K opens the full page search -->
                <li class="nav-item sidebar-search-item" role="search">
                    <div class="sidebar-search">
                        <i class="bi bi-search" aria-hidden="true"></i>
                        <input type="search" id="sidebarMenuSearch" autocomplete="off" spellcheck="false"
                               placeholder="{{ __('Search menu') }}" aria-label="{{ __('Search the menu') }}"
                               title="{{ __('Search the menu (Ctrl+K searches every page)') }}">
                        <kbd class="sidebar-search-kbd">Ctrl K</kbd>
                        <button type="button" class="sidebar-search-clear d-none" id="sidebarMenuSearchClear" tabindex="-1"
                                title="{{ __('Clear') }}" aria-label="{{ __('Clear') }}"><i class="bi bi-x-lg"></i></button>
                    </div>
                    <div class="sidebar-search-none d-none" id="sidebarMenuSearchNone">{{ __('No menu matches') }}</div>
                </li>

                <!-- Dashboard -->
                <li class="nav-item {{ $menu == 'dashboard' ? 'active' : '' }}">
                    <a href="/dashboard" class="nav-link">
                        <i class="nav-icon bi bi-speedometer"></i>
                        <p>{{ __('Dashboard') }}</p>
                    </a>
                </li>

                <!-- Customers -->
                @php
                    $customerReportSlugs = ['customer-statement', 'customer-activity-report', 'customer-balance-summary', 'customer-aging', 'customer-aging-all'];
                    $customersOpen = in_array($menu, ['customers', 'customer', 'prospects'])
                        || ($menu == 'reports' && in_array($submenu, $customerReportSlugs));
                @endphp
                <li class="nav-item {{ $customersOpen ? 'menu-open' : '' }}">
                    <a href="#" class="nav-link">
                        <i class="nav-icon bi bi-people-fill"></i>
                        <p>
                            {{ __('Customers') }}
                            <i class="nav-arrow bi bi-chevron-right"></i>
                        </p>
                    </a>
                    <ul class="nav nav-treeview">
                        <li class="nav-item">
                            <a href="/customers" class="nav-link {{ $menu == 'customers' ? 'active' : '' }}"
                               id="menu-customer-list">
                                <p>{{ __('Customer List') }}</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="/reports/customer-statement"
                               class="nav-link {{ $submenu == 'customer-statement' ? 'active' : '' }}"
                               id="menu-customer-statement-list">
                                <p>{{ __('Customer Statement') }}</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="/reports/customer-balance-summary"
                               class="nav-link {{ $submenu == 'customer-balance-summary' ? 'active' : '' }}">
                                <p>{{ __('Customer Balance Summary') }}</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="/reports/customer-activity-report"
                               class="nav-link {{ $submenu == 'customer-activity-report' ? 'active' : '' }}">
                                <p>{{ __('Customer Activity Report') }}</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="/reports/customer-aging"
                               class="nav-link {{ $submenu == 'customer-aging' ? 'active' : '' }}"
                               id="menu-customer-aging-list">
                                <p>{{ __('Customer Aging') }}</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="/reports/customer-aging-all"
                               class="nav-link {{ $submenu == 'customer-aging-all' ? 'active' : '' }}"
                               id="menu-customer-aging-all-list">
                                <p>{{ __('Customer Aging (All)') }}</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="/prospects" class="nav-link {{ $menu == 'prospects' ? 'active' : '' }}"
                               id="menu-prospect-list">
                                <p>{{ __('Prospect') }}</p>
                            </a>
                        </li>
                    </ul>
                </li>
                <!-- Suppliers / Agents -->
                @php
                    $supplierReportSlugs = ['supplier-statement', 'supplier-balance-summary', 'supplier-aging', 'supplier-aging-all'];
                    $suppliersOpen = $menu == 'suppliers'
                        || ($menu == 'reports' && in_array($submenu, $supplierReportSlugs));
                @endphp
                <li class="nav-item {{ $suppliersOpen ? 'menu-open' : '' }}">
                    <a href="#" class="nav-link">
                        <i class="nav-icon bi bi-truck"></i>
                        <p>
                            {{ __('Suppliers / Agents') }}
                            <i class="nav-arrow bi bi-chevron-right"></i>
                        </p>
                    </a>
                    <ul class="nav nav-treeview">
                        <li class="nav-item">
                            <a href="/suppliers" class="nav-link {{ $menu == 'suppliers' ? 'active' : '' }}"
                               id="menu-supplier-list">
                                <p>{{ __('Supplier List') }}</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="/reports/supplier-statement"
                               class="nav-link {{ $submenu == 'supplier-statement' ? 'active' : '' }}">
                                <p>{{ __('Supplier Statement') }}</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="/reports/supplier-balance-summary"
                               class="nav-link {{ $submenu == 'supplier-balance-summary' ? 'active' : '' }}">
                                <p>{{ __('Supplier Balance Summary') }}</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="/reports/supplier-aging"
                               class="nav-link {{ $submenu == 'supplier-aging' ? 'active' : '' }}"
                               id="menu-supplier-aging-list">
                                <p>{{ __('Supplier Aging') }}</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="/reports/supplier-aging-all"
                               class="nav-link {{ $submenu == 'supplier-aging-all' ? 'active' : '' }}"
                               id="menu-supplier-aging-all-list">
                                <p>{{ __('Supplier Aging (All)') }}</p>
                            </a>
                        </li>
                    </ul>
                </li>

                <!-- Sales -->
                @php
                    $salesOpen = $menu == 'sales';
                @endphp
                <li class="nav-item {{ $salesOpen ? 'menu-open' : '' }}">
                    <a href="#" class="nav-link">
                        <i class="nav-icon bi bi-cart"></i>
                        <p>
                            {{ __('Sales') }}
                            <i class="nav-arrow bi bi-chevron-right"></i>
                        </p>
                    </a>
                    <ul class="nav nav-treeview">
                        <li class="nav-item">
                            <a href="/sales/crm-dashboard" class="nav-link {{ $submenu == 'crm-dashboard' ? 'active' : '' }}">
                                <p>{{ __('CRM Dashboard') }}</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="/sales/pipeline" class="nav-link {{ $submenu == 'pipeline' ? 'active' : '' }}">
                                <p>{{ __('Pipeline') }}</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="/sales/follow-ups" class="nav-link {{ $submenu == 'follow-ups' ? 'active' : '' }}">
                                <p>{{ __('Follow-ups') }}</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="/sales/tracker" class="nav-link {{ $submenu == 'tracker' ? 'active' : '' }}">
                                <p>{{ __('Customer Tracker') }}</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="/sales/enquiries" class="nav-link {{ $submenu == 'enquiries' ? 'active' : '' }}">
                                <p>{{ __('Enquiries') }}</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="/sales/quotations" class="nav-link {{ $submenu == 'quotations' ? 'active' : '' }}">
                                <p>{{ __('Quotations') }}</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="/sales/rate-sheets" class="nav-link {{ $submenu == 'rate-sheets' ? 'active' : '' }}">
                                <p>{{ __('Rate Sheets') }}</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="/sales/agents" class="nav-link {{ $submenu == 'agents' ? 'active' : '' }}">
                                <p>{{ __('Agents') }}</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="/sales/received-rates" class="nav-link {{ $submenu == 'received-rates' ? 'active' : '' }}">
                                <p>{{ __('Agent Rates') }}</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="/sales/quotation-terms" class="nav-link {{ $submenu == 'quotation-terms' ? 'active' : '' }}">
                                <p>{{ __('Quotation Terms') }}</p>
                            </a>
                        </li>
                    </ul>
                </li>

                <!-- Operations: the daily shipment work; the import / export papers are grouped under "Shipment documents" -->
                <li class="nav-item {{ $menu == 'operation' && !in_array($submenu, ['trips', 'documents', 'document', 'job-overview']) ? 'menu-open' : '' }}">
                    <a href="#" class="nav-link">
                        <i class="nav-icon bi bi-gear"></i>
                        <p>
                            {{ __('Operations') }}
                            <i class="nav-arrow bi bi-chevron-right"></i>
                        </p>
                    </a>
                    <ul class="nav nav-treeview">
                        <li class="nav-item">
                            <a href="/operation/jobs" class="nav-link {{ $submenu == 'jobs' ? 'active' : '' }}">
                                <p>{{ __('Jobs') }}</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="/operation/tracking" class="nav-link {{ $submenu == 'tracking' ? 'active' : '' }}">
                                <p>{{ __('Shipment Tracking') }}</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="/operation/customs" class="nav-link {{ $submenu == 'customs' ? 'active' : '' }}">
                                <p>{{ __('Customs Clearance') }}</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="/operation/demurrage" class="nav-link {{ $submenu == 'demurrage' ? 'active' : '' }}">
                                <p>{{ __('Demurrage') }}</p>
                            </a>
                        </li>
                        <li class="nav-header sidebar-subheader">{{ __('Shipment documents') }}</li>
                        <li class="nav-item">
                            <a href="/operation/bookings" class="nav-link {{ $submenu == 'bookings' ? 'active' : '' }}">
                                <p>{{ __('Bookings') }}</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="/operation/arrival-notices" class="nav-link {{ $submenu == 'arrival-notices' ? 'active' : '' }}">
                                <p>{{ __('Arrival Notices') }}</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="/operation/delivery-orders" class="nav-link {{ $submenu == 'delivery-orders' ? 'active' : '' }}">
                                <p>{{ __('Delivery Orders') }}</p>
                            </a>
                        </li>
                    </ul>
                </li>

                <!-- Invoices -->
                <li class="nav-item {{ in_array($menu,['invoice','adjustment']) ? 'menu-open' : '' }}">
                    <a href="#" class="nav-link">
                        <i class="nav-icon bi bi-receipt"></i>
                        <p>
                            {{ __('Invoices') }}
                            <i class="nav-arrow bi bi-chevron-right"></i>
                        </p>
                    </a>
                    <ul class="nav nav-treeview">
                        <li class="nav-item">
                            <a href="/invoice/proforma"
                               class="nav-link {{ $submenu == 'proforma' ? 'active' : '' }}">
                                <p>{{ __('Proforma Invoice') }}</p>
                            </a>
                        </li>
                        {{-- documents to / from customers, then suppliers; a heading hides itself when the user may open nothing under it (user-rights.js) --}}
                        <li class="nav-header sidebar-subheader">{{ __('Customer') }}</li>
                        <li class="nav-item">
                            <a href="/invoice/customer"
                               class="nav-link {{ $submenu == 'customer' ? 'active' : '' }}">
                                <p>{{ __('Customer Invoice') }}</p>
                            </a>
                        </li>
                        @if(\App\Models\Job\CostSheet::enabled())
                            {{-- Settings › Finance › Cost sheet on: the customer invoice is made from the job's cost sheet --}}
                            <li class="nav-item">
                                <a href="/invoice/cost-sheets"
                                   class="nav-link {{ $submenu == 'cost-sheets' ? 'active' : '' }}">
                                    <p>{{ __('Cost Sheet') }}</p>
                                </a>
                            </li>
                        @endif
                        <li class="nav-item">
                            <a href="/adjustment/credit-note"
                               class="nav-link {{ $submenu == 'credit-note' ? 'active' : '' }}">
                                <p>{{ __('Credit Note') }}</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="/adjustment/customer-debit-note"
                               class="nav-link {{ $submenu == 'customer-debit-note' ? 'active' : '' }}">
                                <p>{{ __('Debit Note') }}</p>
                            </a>
                        </li>
                        <li class="nav-header sidebar-subheader">{{ __('Supplier') }}</li>
                        <li class="nav-item">
                            <a href="/invoice/supplier"
                               class="nav-link {{ $submenu == 'supplier' ? 'active' : '' }}">
                                <p>{{ __('Supplier Invoice') }}</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="/invoice/provisional-cost"
                               class="nav-link {{ $submenu == 'provisional-cost' ? 'active' : '' }}">
                                <p>{{ __('Provisional Cost') }}</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="/adjustment/debit-note"
                               class="nav-link {{ $submenu == 'debit-note' ? 'active' : '' }}">
                                <p>{{ __('Debit Note') }}</p>
                            </a>
                        </li>
                    </ul>
                </li>

                <!-- Finance -->


                <li class="nav-item {{ in_array($menu,['finance']) ? 'menu-open' : '' }}">
                    <a href="#" class="nav-link">
                        <i class="nav-icon bi bi-wallet2"></i>
                        <p>
                            {{ __('Finances') }}
                            <i class="nav-arrow bi bi-chevron-right"></i>
                        </p>
                    </a>
                    <ul class="nav nav-treeview">
                        <li class="nav-item">
                            <a href="/finance/expense"
                               class="nav-link {{ $submenu == 'expense' ? 'active' : '' }}">
                                <p>{{ __('Expenses') }}</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="/finance/journal-vouchers"
                               class="nav-link {{ $submenu == 'journal-vouchers' ? 'active' : '' }}">
                                <p>{{ __('Journal Voucher') }}</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="/finance/transfer-vouchers"
                               class="nav-link {{ $submenu == 'transfer-vouchers' ? 'active' : '' }}">
                                <p>{{ __('Transfer Voucher') }}</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="/finance/credit-approvals"
                               class="nav-link {{ $submenu == 'credit-approvals' ? 'active' : '' }}">
                                <p>{{ __('Credit Approval') }}</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="/finance/asset"
                               class="nav-link {{ $submenu == 'asset' ? 'active' : '' }}">
                                <p>{{ __('Assets') }}</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="/finance/reconciliation"
                               class="nav-link {{ $submenu == 'reconciliation' ? 'active' : '' }}">
                                <p>{{ __('Bank Reconciliation') }}</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="/finance/accounts"
                               class="nav-link {{ $submenu == 'accounts' ? 'active' : '' }}">
                                <p>{{ __('Chart of Accounts') }}</p>
                            </a>
                        </li>
                    </ul>
                </li>

                <li class="nav-item {{ $menu == 'transaction' ? 'menu-open' : '' }}">
                    <a href="#" class="nav-link">
                        <i class="nav-icon bi bi-cart"></i>
                        <p>
                            {{ __('Transactions') }}
                            <i class="nav-arrow bi bi-chevron-right"></i>
                        </p>
                    </a>
                    <ul class="nav nav-treeview">
                        <li class="nav-item">
                            <a href="/transaction/payments"
                               class="nav-link {{ $submenu == 'payments' ? 'active' : '' }}">
                                <p>{{ __('Payments') }}</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="/transaction/collections"
                               class="nav-link {{ $submenu == 'collections' ? 'active' : '' }}">
                                <p>{{ __('Collections') }}</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="/transaction/overview"
                               class="nav-link {{ $submenu == 'overview' ? 'active' : '' }}">
                                <p>{{ __('Transactions Overview') }}</p>
                            </a>
                        </li>
                    </ul>
                </li>

                <li class="nav-item {{ $menu == 'bl' ? 'menu-open' : '' }}">
                    <a href="#" class="nav-link">
                        <i class="nav-icon bi bi-cart"></i>
                        <p>
                            {{ __('Bill of Lading') }}
                            <i class="nav-arrow bi bi-chevron-right"></i>
                        </p>
                    </a>
                    <ul class="nav nav-treeview">
                        <li class="nav-item">
                            <a href="/bl/master-bl" class="nav-link {{ $submenu == 'master-bl' ? 'active' : '' }}">
                                <p>{{ __('Master B/L') }}</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="/bl/airway-bill" class="nav-link {{ $submenu == 'airway-bill' ? 'active' : '' }}">
                                <p>{{ __('Airway Bill') }}</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="/bl/seaway" class="nav-link {{ $submenu == 'seaway' ? 'active' : '' }}">
                                <p>{{ __('Seaway Bill') }}</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="/bl/waybill" class="nav-link {{ $submenu == 'waybill' ? 'active' : '' }}">
                                <p>{{ __('Waybill') }}</p>
                            </a>
                        </li>
                    </ul>
                </li>
                <li class="nav-item {{ in_array($menu, ['payroll', 'employee-loans']) ? 'menu-open' : '' }}">
                    <a href="#" class="nav-link">
                        <i class="nav-icon bi bi-cart"></i>
                        <p>
                            {{ __('Payroll') }}
                            <i class="nav-arrow bi bi-chevron-right"></i>
                        </p>
                    </a>
                    <ul class="nav nav-treeview">
                        <li class="nav-item">
                            <a href="/payroll" class="nav-link {{ $segment1 == 'payroll' && $segment2 == '' ? 'active' : '' }}">
                                <p>{{ __('Dashboard') }}</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="/payroll/attendance" class="nav-link {{ $segment2 == 'attendance' ? 'active' : '' }}">
                                <p>{{ __('Attendance') }}</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="/payroll/punch-log" class="nav-link {{ $segment2 == 'punch-log' ? 'active' : '' }}">
                                <p>{{ __('Punch Log') }}</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="/payroll/runs" class="nav-link {{ $segment2 == 'runs' ? 'active' : '' }}">
                                <p>{{ __('Payroll Runs') }}</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="/employee-loans" class="nav-link {{ $segment1 == 'employee-loans' ? 'active' : '' }}">
                                <p>{{ __('Loans') }}</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="/payroll/eosb" class="nav-link {{ $segment2 == 'eosb' ? 'active' : '' }}">
                                <p>{{ __('End of Service') }}</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="/payroll/shifts" class="nav-link {{ $segment2 == 'shifts' ? 'active' : '' }}">
                                <p>{{ __('Shifts') }}</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="/payroll/salary-structures" class="nav-link {{ $segment2 == 'salary-structures' ? 'active' : '' }}">
                                <p>{{ __('Salary Structures') }}</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="/payroll/employees" class="nav-link {{ $segment1 == 'payroll' && $segment2 == 'employees' ? 'active' : '' }}">
                                <p>{{ __('Employee Profiles') }}</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="/payroll/devices" class="nav-link {{ $segment2 == 'devices' ? 'active' : '' }}">
                                <p>{{ __('Punch Devices') }}</p>
                            </a>
                        </li>
                    </ul>
                </li>

                <!-- Fleet: truck trips with the vehicles and drivers they use -->
                <li class="nav-item {{ ($menu == 'operation' && $submenu == 'trips') || $menu == 'fleet' ? 'menu-open' : '' }}">
                    <a href="#" class="nav-link">
                        <i class="nav-icon bi bi-truck"></i>
                        <p>
                            {{ __('Fleet') }}
                            <i class="nav-arrow bi bi-chevron-right"></i>
                        </p>
                    </a>
                    <ul class="nav nav-treeview">
                        <li class="nav-item">
                            <a href="/operation/trips" class="nav-link {{ $submenu == 'trips' ? 'active' : '' }}">
                                <p>{{ __('Trips') }}</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="/fleet/vehicles" class="nav-link {{ $menu == 'fleet' && $submenu == 'vehicles' ? 'active' : '' }}">
                                <p>{{ __('Vehicles') }}</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="/fleet/drivers" class="nav-link {{ $menu == 'fleet' && $submenu == 'drivers' ? 'active' : '' }}">
                                <p>{{ __('Drivers') }}</p>
                            </a>
                        </li>
                    </ul>
                </li>

                <!-- Documents: every document attached anywhere (jobs, customers, employees, vehicles ...) with expiry tracking -->
                <li class="nav-item">
                    <a href="/operation/documents" class="nav-link {{ $menu == 'operation' && in_array($submenu, ['documents', 'document']) ? 'active' : '' }}">
                        <i class="nav-icon bi bi-folder2-open"></i>
                        <p>{{ __('Documents') }}</p>
                    </a>
                </li>

                <!-- Reports: one page lists every report (customer / supplier reports keep their own menu highlight) -->
                <li class="nav-item">
                    <a href="/reports"
                       class="nav-link {{ ($menu == 'reports' && !in_array($submenu, array_merge($customerReportSlugs, $supplierReportSlugs))) || ($menu == 'operation' && $submenu == 'job-overview') ? 'active' : '' }}">
                        <i class="nav-icon bi bi-bar-chart-line"></i>
                        <p>{{ __('Reports') }}</p>
                    </a>
                </li>


                <!-- Masters: opens the first master page this user may view (muted by user-rights.js when there is none) -->
                @php
                    $mastersHome = collect(['/masters/users', '/masters/departments', '/masters/lost-reasons', '/masters/crm-actions', '/masters/hs-tariffs', '/masters/period-closing',
                        '/masters/transport/directories/seaports', '/masters/transport/directories/airports', '/masters/services', '/masters/package/codes',
                        '/masters/container/types', '/masters/incoterms', '/masters/currencies', '/masters/banks', '/masters/descriptions', '/masters/salesperson',
                        '/masters/units', '/masters/finance/opening-balance'])
                        ->first(fn ($path) => userCanOpen($path));   // null: no master page this user may open
                @endphp
                {{-- Masters: everyone who may open at least one master page (Super-User-only pages show locked inside) --}}
                @if($mastersHome)
                <li class="nav-item">
                    <a href="{{ $mastersHome }}" class="nav-link {{ $segment1 == 'masters' ? 'active' : '' }}">
                        <i class="nav-icon bi bi-database"></i>
                        <p>{{ __('Masters') }}</p>
                    </a>
                </li>
                @endif


                <!-- Billing (account owner only) -->
                @if(isSuperUser())
                <li class="nav-item {{ $menu == 'billing' ? 'menu-open' : '' }}">
                    <a href="#" class="nav-link">
                        <i class="nav-icon bi bi-credit-card"></i>
                        <p>
                            {{ __('Billing') }}
                            <i class="nav-arrow bi bi-chevron-right"></i>
                        </p>
                    </a>
                    <ul class="nav nav-treeview">
                        <li class="nav-item">
                            <a href="/billing" class="nav-link {{ $menu == 'billing' && ! $submenu ? 'active' : '' }}">
                                <p>{{ __('Billing & Subscription') }}</p>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a href="/billing/ai-usage" class="nav-link {{ $submenu == 'ai-usage' ? 'active' : '' }}">
                                <p>{{ __('AI Usage') }}</p>
                            </a>
                        </li>
                    </ul>
                </li>
                @endif

                <!-- Settings (account owner only; everyone reaches their own account from the profile menu) -->
                @if(isSuperUser())
                <li class="nav-item">
                    <a href="/settings/company" class="nav-link {{ $menu == 'settings' ? 'active' : '' }}">
                        <i class="nav-icon bi bi-gear"></i>
                        <p>{{ __('Settings') }}</p>
                    </a>
                </li>
                @endif
            </ul>
        </nav>
    </div>
</aside>

<style>
    /* a small label that groups items inside a menu (Operations › Shipment documents); themed with the sidebar's label color */
    .sidebar-menu .nav-treeview .sidebar-subheader {
        /* the divider starts a few px after the vertical menu line (which sits at 25-27px), not on it; the label text still lines up with the links (44px) */
        margin: .25rem 10px 0 36px; padding: .55rem 14px .2rem 8px; font-size: .68rem; font-weight: 600; letter-spacing: .04em;
        text-transform: uppercase; color: var(--sb-label); border-top: 1px solid var(--sb-divider);
    }
    html[dir="rtl"] .sidebar-menu .nav-treeview .sidebar-subheader { margin: .25rem 36px 0 10px; padding: .55rem 8px .2rem 14px; letter-spacing: 0; text-transform: none; }
    /* the menu search filters items only: hide the label while searching, and in the collapsed (icon) sidebar */
    .sidebar-menu:has(.menu-search-hidden) .sidebar-subheader,
    .sidebar-collapse .sidebar-subheader { display: none; }

    /* ---- Sidebar theme system --------------------------------------------
       Every theme pairs a background with text/icon colors guaranteed to stay
       readable (light-on-dark or dark-on-light, never mixed), so switching
       themes can never make sidebar text or icons vanish. The active theme is
       stored as data-sidebar-theme on <html> and painted before first render
       (see components/layouts/app.blade.php) so it never flashes light first. */
    /* Default theme: the dark gray the sidebar used before this theme system
       existed — Bootstrap's dark secondary background (#343a40) with the same
       muted gray links (#c2c7d0) AdminLTE was drawing. Declared on :root so a
       first-time visitor with no saved preference still gets it. */
    :root,
    html[data-sidebar-theme="gray"] {
        --sb-accent: #7CC4F0;
        --sb-accent-2: #4FA3E3;
        --sb-accent-bg: #3F4A54;
        --sb-accent-soft: #45525E;
        --sb-bg: #343a40;
        --sb-bg-alt: #2b3035;
        --sb-text: #c2c7d0;
        --sb-text-muted: #9aa2ad;
        --sb-label: #8b939e;
        --sb-border: #495057;
        --sb-divider: #495057;
        --sb-hover: #3d444c;
        --sb-danger: #f87171;
        --sb-danger-bg: #4a2b2b;
    }

    /* The reference's light theme, which used to be the default here. */
    html[data-sidebar-theme="light"] {
        --sb-accent: #5B4FE5;
        --sb-accent-2: #8B5CF6;
        --sb-accent-bg: #F4F2FE;
        --sb-bg: #ffffff;
        --sb-bg-alt: #FAFAFB;
        --sb-text: #374151;
        --sb-text-muted: #6B7280;
        --sb-label: #9CA3AF;
        --sb-border: #EEF0F3;
        --sb-divider: #E5E7EB;
        --sb-hover: #F6F5FD;
        --sb-danger: #DC3545;
        --sb-danger-bg: #FEF2F2;
    }

    html[data-sidebar-theme="dark"] {
        --sb-accent: #8B7CF6;
        --sb-accent-2: #5B4FE5;
        --sb-accent-bg: #24213f;
        --sb-accent-soft: #2c2850;
        --sb-bg: #12141c;
        --sb-bg-alt: #171a24;
        --sb-text: #E5E7EB;
        --sb-text-muted: #9CA3AF;
        --sb-label: #6B7280;
        --sb-border: #262a36;
        --sb-divider: #262a36;
        --sb-hover: #1c2030;
        --sb-danger: #f87171;
        --sb-danger-bg: #3a1e22;
    }

    html[data-sidebar-theme="indigo"] {
        --sb-accent: #FBBF24;
        --sb-accent-2: #F59E0B;
        --sb-accent-bg: #322c6e;
        --sb-accent-soft: #3a3480;
        --sb-bg: #1e1b4b;
        --sb-bg-alt: #221f57;
        --sb-text: #E0E7FF;
        --sb-text-muted: #A5B4FC;
        --sb-label: #818CF8;
        --sb-border: #33306e;
        --sb-divider: #33306e;
        --sb-hover: #292468;
        --sb-danger: #FCA5A5;
        --sb-danger-bg: #3a2030;
    }

    html[data-sidebar-theme="ocean"] {
        --sb-accent: #22D3EE;
        --sb-accent-2: #0EA5E9;
        --sb-accent-bg: #0e5871;
        --sb-accent-soft: #12657f;
        --sb-bg: #0b3d54;
        --sb-bg-alt: #093344;
        --sb-text: #E0F2FE;
        --sb-text-muted: #93C5DD;
        --sb-label: #6FA3BC;
        --sb-border: #145169;
        --sb-divider: #145169;
        --sb-hover: #0e4a63;
        --sb-danger: #FCA5A5;
        --sb-danger-bg: #3a2030;
    }

    html[data-sidebar-theme="forest"] {
        --sb-accent: #FBBF24;
        --sb-accent-2: #F59E0B;
        --sb-accent-bg: #1f3a28;
        --sb-accent-soft: #234430;
        --sb-bg: #10291d;
        --sb-bg-alt: #0c2117;
        --sb-text: #DCFCE7;
        --sb-text-muted: #86C9A0;
        --sb-label: #5C9C7B;
        --sb-border: #1c3b2a;
        --sb-divider: #1c3b2a;
        --sb-hover: #163325;
        --sb-danger: #FCA5A5;
        --sb-danger-bg: #3a2020;
    }

    /* The sidebar surface itself. Scoped to #sidebar-container so these win over
       AdminLTE's own .app-sidebar dark background without !important.
       min-height fills the column: AdminLTE sizes .app-sidebar to its content
       only, which left the area below a short menu showing the container's
       background instead of the themed one. */
    #sidebar-container .app-sidebar.sidebar-themed {
        background: var(--sb-bg);
        color: var(--sb-text);
        min-height: 100%;
        border-right-color: var(--sb-border) !important;
        font-family: 'Figtree', -apple-system, 'Inter', sans-serif;
    }

    #sidebar-container .sidebar-brand {
        border-bottom-color: var(--sb-border) !important;
    }

    #sidebar-container .sidebar-wrapper {
        overflow-x: hidden;
        scrollbar-width: thin;
        scrollbar-color: var(--sb-divider) transparent;
    }

    #sidebar-container .sidebar-wrapper::-webkit-scrollbar {
        width: 4px;
    }

    #sidebar-container .sidebar-wrapper::-webkit-scrollbar-thumb {
        background: var(--sb-divider);
        border-radius: 10px;
    }

    /* Top-level rows: pill shape with a left accent bar that lights up when the
       section you're currently in is active. */
    #sidebar-container .sidebar-menu > .nav-item > .nav-link,
    #sidebar-container .sidebar-menu > .nav-item > .nav-link:hover {
        position: relative;
        background: transparent;
        color: var(--sb-text);
        font-size: .85rem;
        font-weight: 500;
        padding: 9px 5px;
        margin: 1px 0px;
        border-radius: 8px;
        border-left: 3px solid transparent;
        transition: background-color .15s ease, color .15s ease;
    }

    #sidebar-container .sidebar-menu .nav-icon {
        color: var(--sb-text-muted);
        font-size: .95rem;
        width: auto;
        margin-right: .5rem;
    }

    #sidebar-container .sidebar-menu > .nav-item > .nav-link:hover,
    #sidebar-container .sidebar-menu > .nav-item > .nav-link:hover .nav-icon {
        background: var(--sb-hover);
        color: var(--sb-accent);
    }

    /* Flikma marks a selected page in one of two places, so both are covered
       here: top-level leaves (Dashboard, Settings) carry `active` on the <li>,
       while submenu rows carry it on the <a> itself. */
    #sidebar-container .sidebar-menu > .nav-item > .nav-link.active,
    #sidebar-container .sidebar-menu > .nav-item.active > .nav-link,
    #sidebar-container .sidebar-menu > .nav-item > .nav-link.active .nav-icon,
    #sidebar-container .sidebar-menu > .nav-item.active > .nav-link .nav-icon {
        background: var(--sb-accent-bg);
        color: var(--sb-accent);
        font-weight: 600;
        border-left-color: var(--sb-accent);
    }

    /* Group headers carry no `active` class of their own — Flikma instead
       auto-opens the group that owns the current page, so the open group is
       what marks "you are in this section". This is the equivalent of the
       reference testing a whole route family on its group button. */
    #sidebar-container .sidebar-menu > .nav-item.menu-open > .nav-link,
    #sidebar-container .sidebar-menu > .nav-item.menu-open > .nav-link .nav-icon {
        background: var(--sb-accent-bg);
        color: var(--sb-accent);
        font-weight: 600;
    }

    /* Submenu rows sit on a continuous rail so the active row's own border
       segment paints over it, giving one connected line with only the
       selected portion highlighted. */
    #sidebar-container .nav-treeview {
        position: relative;
        background: transparent;
        padding: 2px 0;
    }

    #sidebar-container .nav-treeview::before {
        content: '';
        position: absolute;
        top: 2px;
        bottom: 2px;
        left: 25px;
        width: 2px;
        background: var(--sb-divider);
    }

    #sidebar-container .nav-treeview .nav-link,
    #sidebar-container .nav-treeview .nav-link:hover {
        position: relative;
        display: block;
        background: transparent;
        color: var(--sb-text-muted);
        font-size: .82rem;
        font-weight: 500;
        line-height: 1.4;
        padding: 11px 14px 11px 18px;
        margin: 0 10px 0 26px;
        border-radius: 0 8px 8px 0;
        border-left: 2px solid transparent;
        transition: background-color .15s ease, color .15s ease;
    }

    #sidebar-container .nav-treeview .nav-link:hover {
        background: var(--sb-hover);
        color: var(--sb-accent);
    }

    #sidebar-container .nav-treeview .nav-link.active {
        background: var(--sb-accent-bg);
        color: var(--sb-accent);
        font-weight: 600;
        border-left-color: var(--sb-accent);
    }

    #sidebar-container .nav-arrow {
        color: var(--sb-text-muted);
        font-size: .7rem;
        transition: transform .3s ease-in-out;
    }

    /* AdminLTE centres this absolutely-positioned arrow with
       translateY(-50%) on top of `top: 50%`. Rotating it without keeping that
       translate drops the chevron ~9px, which pinned it against the bottom
       edge of the row whenever the group was open. */
    #sidebar-container .nav-item.menu-open > .nav-link .nav-arrow {
        transform: translateY(-50%) rotate(90deg);
    }

    /* Sign out keeps the danger colour in every theme rather than inheriting
       the accent, so it never reads as a normal section. */
    #sidebar-container .sidebar-menu .nav-link.text-danger,
    #sidebar-container .sidebar-menu .nav-link.text-danger:hover {
        color: var(--sb-danger);
    }

    #sidebar-container .sidebar-menu .nav-link.text-danger:hover {
        background: var(--sb-danger-bg);
    }

    /* RTL mirrors — the accent bar and rail line sit on the physical left in
       LTR; flip them to the opposite edge in RTL. */
    [dir="rtl"] #sidebar-container .sidebar-menu > .nav-item > .nav-link {
        border-left: none;
        border-right: 3px solid transparent;
        border-radius: 8px;
    }

    [dir="rtl"] #sidebar-container .sidebar-menu > .nav-item > .nav-link.active {
        border-right-color: var(--sb-accent);
    }

    [dir="rtl"] #sidebar-container .nav-treeview::before {
        left: auto;
        right: 25px;
    }

    [dir="rtl"] #sidebar-container .nav-treeview .nav-link {
        padding: 8px 18px 8px 14px;
        margin: 0 26px 0 10px;
        border-left: none;
        border-right: 2px solid transparent;
        border-radius: 8px 0 0 8px;
    }

    [dir="rtl"] #sidebar-container .nav-treeview .nav-link.active {
        border-right-color: var(--sb-accent);
    }

    [dir="rtl"] #sidebar-container .sidebar-menu .nav-icon {
        margin-right: 0;
        margin-left: .5rem;
    }

    #sidebar-container {
        position: relative;
        transition: width 0.25s ease;
    }

    /* Collapsed rail: shrink the container AND the inner aside (which otherwise
       keeps AdminLTE's fixed 250px min/max-width and just gets clipped). */
    /* menu search box (above Dashboard): the sidebar theme's own colours (--sb-*), so it matches every theme */
    #sidebar-container .sidebar-search-item { padding: 2px 8px 8px; }
    #sidebar-container .sidebar-search { position: relative; display: flex; align-items: center; }
    #sidebar-container .sidebar-search > .bi-search { position: absolute; left: 10px; font-size: .85rem; opacity: .7; pointer-events: none; }
    #sidebar-container .sidebar-search input {
        width: 100%; height: 34px; padding: 4px 54px 4px 30px; font-size: .86rem; color: inherit;
        background: var(--sb-hover); border: 1px solid var(--sb-border); border-radius: 8px; outline: none;
        transition: border-color .15s ease, background-color .15s ease;
    }
    #sidebar-container .sidebar-search input::placeholder { color: inherit; opacity: .6; }
    #sidebar-container .sidebar-search input:focus { border-color: var(--sb-accent); background: var(--sb-bg); }
    /* the browser's own clear button keeps the browser's colour (blue on dark themes): ours follows the theme */
    #sidebar-container .sidebar-search input::-webkit-search-cancel-button { -webkit-appearance: none; display: none; }
    #sidebar-container .sidebar-search-clear {
        position: absolute; right: 6px; border: 0; background: transparent; color: var(--sb-text-muted);
        padding: 2px 5px; line-height: 1; font-size: .72rem; border-radius: 4px; cursor: pointer;
    }
    #sidebar-container .sidebar-search-clear:hover { color: var(--sb-accent); background: var(--sb-hover); }
    #sidebar-container.sidebar-collapsed:not(:hover) .sidebar-search-clear { display: none; }
    #sidebar-container .sidebar-search-kbd {
        position: absolute; right: 8px; font-size: .62rem; padding: 1px 5px; border-radius: 4px; color: inherit; opacity: .6;
        background: var(--sb-bg); border: 1px solid var(--sb-border); pointer-events: none;
    }
    #sidebar-container .sidebar-search input:focus ~ .sidebar-search-kbd,
    #sidebar-container .sidebar-search input:not(:placeholder-shown) ~ .sidebar-search-kbd { display: none; }
    #sidebar-container .sidebar-search-none { font-size: .8rem; opacity: .7; padding: 8px 6px 0; }
    #sidebar-container .menu-search-hidden { display: none !important; }
    /* collapsed sidebar: just the icon, the box comes back when the sidebar opens on hover */
    #sidebar-container.sidebar-collapsed:not(:hover) .sidebar-search input { width: 34px; padding: 0; color: transparent; }
    #sidebar-container.sidebar-collapsed:not(:hover) .sidebar-search input::placeholder { color: transparent; }
    #sidebar-container.sidebar-collapsed:not(:hover) .sidebar-search > .bi-search { left: 10px; }
    #sidebar-container.sidebar-collapsed:not(:hover) .sidebar-search-kbd { display: none; }

    #sidebar-container.sidebar-collapsed {
        width: 70px;
        overflow: visible; /* let the hover flyout below spill past the 70px rail */
    }

    #sidebar-container.sidebar-collapsed .app-sidebar {
        width: 70px;
        min-width: 70px !important;
        max-width: 70px !important;
        overflow: hidden;
        transition: width 0.2s ease, min-width 0.2s ease, max-width 0.2s ease;
    }

    /* Brand logo — the mark is drawn on a white chip so its own blue/teal
       colors stay legible on the dark themes. The light theme is already light
       behind the logo, so it needs no chip at all. */
    .sidebar-logo-chip {
        background: transparent;
        border-radius: 9px;
        padding: 0;
        line-height: 0;
        margin-right: .5rem;
    }

    html[data-sidebar-theme="gray"] .sidebar-logo-chip,
    html[data-sidebar-theme="dark"] .sidebar-logo-chip,
    html[data-sidebar-theme="indigo"] .sidebar-logo-chip,
    html[data-sidebar-theme="ocean"] .sidebar-logo-chip,
    html[data-sidebar-theme="forest"] .sidebar-logo-chip {
        background: #fff;
        padding: 4px 7px;
        box-shadow: 0 2px 8px rgba(0, 0, 0, .22);
    }
    .sidebar-logo-img {
        width: 92px;
        height: auto;
        display: block;
    }

    #sidebar-container.sidebar-collapsed .sidebar-brand {
        justify-content: center;
    }

    /* Collapsed: shrink the chip to just the mark so it fits the 68px rail */
    #sidebar-container.sidebar-collapsed .sidebar-logo-chip {
        margin-right: 0;
    }

    html[data-sidebar-theme="gray"] #sidebar-container.sidebar-collapsed .sidebar-logo-chip,
    html[data-sidebar-theme="dark"] #sidebar-container.sidebar-collapsed .sidebar-logo-chip,
    html[data-sidebar-theme="indigo"] #sidebar-container.sidebar-collapsed .sidebar-logo-chip,
    html[data-sidebar-theme="ocean"] #sidebar-container.sidebar-collapsed .sidebar-logo-chip,
    html[data-sidebar-theme="forest"] #sidebar-container.sidebar-collapsed .sidebar-logo-chip {
        padding: 4px 5px;
    }
    #sidebar-container.sidebar-collapsed .sidebar-logo-img {
        width: 30px;
    }

    /* Hover-to-preview restores the full wordmark */
    #sidebar-container.sidebar-collapsed:hover .sidebar-logo-chip {
        margin-right: .5rem;
        padding: 4px 7px;
    }
    #sidebar-container.sidebar-collapsed:hover .sidebar-logo-img {
        width: 92px;
    }

    #sidebar-container.sidebar-collapsed .sidebar-brand-text,
    #sidebar-container.sidebar-collapsed .sidebar-menu .nav-link p,
    #sidebar-container.sidebar-collapsed .nav-arrow {
        display: none;
    }

    #sidebar-container.sidebar-collapsed .navbar-brand {
        margin-right: 0 !important;
    }

    #sidebar-container.sidebar-collapsed .nav-treeview {
        display: none !important;
    }

    #sidebar-container.sidebar-collapsed .sidebar-menu .nav-link {
        justify-content: center;
        padding-left: 0;
        padding-right: 0;
    }

    /* Hover-to-preview: mousing over the collapsed rail flies the full menu
       out on top of the page content, without pushing/reflowing it. */
    #sidebar-container.sidebar-collapsed:hover .app-sidebar {
        position: absolute;
        top: 0;
        left: 0;
        width: 250px;
        min-width: 250px !important;
        max-width: 250px !important;
        height: 100%;
        overflow-y: auto;
        z-index: 1051;
        box-shadow: 4px 0 16px rgba(0, 0, 0, 0.25);
    }

    #sidebar-container.sidebar-collapsed:hover .sidebar-brand {
        justify-content: space-between;
    }

    #sidebar-container.sidebar-collapsed:hover .sidebar-brand-text,
    #sidebar-container.sidebar-collapsed:hover .sidebar-menu .nav-link p,
    #sidebar-container.sidebar-collapsed:hover .nav-arrow {
        display: inline-block;
    }

    #sidebar-container.sidebar-collapsed:hover .navbar-brand {
        margin-right: 0.5rem !important;
    }

    #sidebar-container.sidebar-collapsed:hover .sidebar-menu .nav-link {
        justify-content: flex-start;
        padding-left: 0.75rem;
        padding-right: 0.75rem;
    }

    /* The rule above is meant for the top-level rows. It also matched the submenu rows and replaced their padding, so on
       Masters / Settings (where the menu is the hover-preview) the submenu items looked spaced differently from every other
       page. Put the submenu rows back to their normal spacing. */
    #sidebar-container.sidebar-collapsed:hover .sidebar-menu .nav-treeview .nav-link {
        justify-content: flex-start;
        padding: 11px 14px 11px 18px;
        margin: 0 10px 0 26px;
    }

    [dir="rtl"] #sidebar-container.sidebar-collapsed:hover .sidebar-menu .nav-treeview .nav-link {
        padding: 8px 18px 8px 14px;
        margin: 0 26px 0 10px;
    }

    /* In the hover preview the label <p> became inline-block, which adds a few pixels of baseline gap under the text
       and made every submenu row ~5px taller than on other pages. Keep it a normal block, as elsewhere. */
    #sidebar-container.sidebar-collapsed:hover .sidebar-menu .nav-treeview .nav-link p {
        display: block;
    }

    #sidebar-container.sidebar-collapsed:hover .sidebar-menu .menu-open > .nav-treeview {
        display: block !important;
    }

    /* Collapse + theme buttons get the same muted-to-accent treatment as the
       menu rows so they stay legible in every theme — the previous hardcoded
       #fff was invisible on the light theme. */
    #sidebar-container .sidebar-toggle-btn,
    #sidebar-container .sidebar-theme-btn {
        width: 30px;
        height: 30px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
        color: var(--sb-text-muted);
        background: transparent;
        border: 0;
        border-radius: 6px;
        opacity: .85;
        transition: transform .25s ease, opacity .15s ease, background-color .15s ease, color .15s ease;
    }

    #sidebar-container .sidebar-toggle-btn:hover,
    #sidebar-container .sidebar-theme-btn:hover {
        opacity: 1;
        color: var(--sb-accent);
        background-color: var(--sb-hover);
    }

    #sidebar-container.sidebar-collapsed .sidebar-toggle-btn {
        transform: rotate(180deg);
    }

    /* The 70px collapsed rail only has room for the mark and the collapse
       arrow, so the palette button joins them again on hover-preview. */
    #sidebar-container.sidebar-collapsed .sidebar-theme-btn {
        display: none;
    }

    #sidebar-container.sidebar-collapsed:hover .sidebar-theme-btn {
        display: inline-flex;
    }
</style>

@php
    /* Masters and Settings each render their own secondary sidebar, so the main
       menu collapses to its 70px rail by default on those pages and hands the
       width back to the content. A manual toggle is remembered per section so
       the choice sticks instead of resetting on every page load. */
    $sidebarAutoCollapseSection = in_array($segment1 ?? '', ['masters', 'settings'], true) ? $segment1 : null;
@endphp
<script>
    (function () {
        var sidebarContainer = document.getElementById('sidebar-container');
        var toggleBtn = document.getElementById('sidebarToggleBtn');
        var themeBtn = document.getElementById('sidebarThemeBtn');
        if (!sidebarContainer) {
            return;
        }

        /* ---- Collapse ---------------------------------------------------- */
        if (toggleBtn) {
            var STORAGE_KEY = 'flikma-sidebar-collapsed';
            var SECTION_KEY = 'flikma-sidebar-collapsed-sections';
            var AUTO_SECTION = {!! json_encode($sidebarAutoCollapseSection) !!};

            function readSectionState(section) {
                if (!section) {
                    return null;
                }
                try {
                    var all = JSON.parse(localStorage.getItem(SECTION_KEY) || '{}');
                    return (all && typeof all === 'object' && typeof all[section] === 'boolean') ? all[section] : null;
                } catch (e) {
                    return null;
                }
            }

            function writeSectionState(section, collapsed) {
                if (!section) {
                    return;
                }
                try {
                    var all = JSON.parse(localStorage.getItem(SECTION_KEY) || '{}');
                    if (!all || typeof all !== 'object') {
                        all = {};
                    }
                    all[section] = collapsed;
                    localStorage.setItem(SECTION_KEY, JSON.stringify(all));
                } catch (e) {
                    /* Private mode or quota exceeded: keep the default. */
                }
            }

            function applyState(collapsed) {
                sidebarContainer.classList.toggle('sidebar-collapsed', collapsed);
                toggleBtn.setAttribute('title', collapsed ? @json(__('Expand menu')) : @json(__('Collapse menu')));
            }

            var sectionState = readSectionState(AUTO_SECTION);
            if (sectionState === null) {
                sectionState = AUTO_SECTION ? true : localStorage.getItem(STORAGE_KEY) === '1';
            }
            /* Phones and tablets: the menu is a slide-in drawer (public/css/mobile.css), always full width,
               so the 70px rail never applies there and the toggle button closes the drawer instead. */
            var phone = window.matchMedia('(max-width: 991.98px)');
            applyState(phone.matches ? false : sectionState);
            phone.addEventListener('change', function (e) {
                applyState(e.matches ? false : sectionState);
            });

            toggleBtn.addEventListener('click', function () {
                if (phone.matches) {
                    window.dispatchEvent(new CustomEvent('close-sidebar'));
                    return;
                }
                var collapsed = !sidebarContainer.classList.contains('sidebar-collapsed');
                applyState(collapsed);
                sectionState = collapsed;
                localStorage.setItem(STORAGE_KEY, collapsed ? '1' : '0');
                writeSectionState(AUTO_SECTION, collapsed);
            });
        }

        /* ---- Sidebar theme ------------------------------------------------
           Cycles the reference's presets plus the dark gray the sidebar used
           before themes existed, which is the default. The attribute on <html>
           is what the CSS keys off; the head script sets it before first
           paint, and this only handles the click + persistence. */
        if (themeBtn) {
            var THEMES = ['gray', 'light', 'dark', 'indigo', 'ocean', 'forest'];
            var THEME_LABELS = {
                gray: @json(__('Dark Gray')),
                light: @json(__('Light')),
                dark: @json(__('Dark')),
                indigo: @json(__('Indigo')),
                ocean: @json(__('Ocean')),
                forest: @json(__('Forest'))
            };
            var THEME_KEY = 'flikma-sidebar-theme';
            var current = document.documentElement.getAttribute('data-sidebar-theme') || 'gray';
            if (THEMES.indexOf(current) === -1) {
                current = 'gray';
            }

            function describeTheme(theme) {
                var label = @json(__('Sidebar theme')) + ': ' + THEME_LABELS[theme];
                themeBtn.setAttribute('title', label);
                themeBtn.setAttribute('aria-label', label);
            }

            describeTheme(current);

            themeBtn.addEventListener('click', function () {
                current = THEMES[(THEMES.indexOf(current) + 1) % THEMES.length];
                document.documentElement.setAttribute('data-sidebar-theme', current);
                localStorage.setItem(THEME_KEY, current);
                window.FKTheme && FKTheme.refreshSidebar();
                describeTheme(current);
            });
        }
    })();
</script>
