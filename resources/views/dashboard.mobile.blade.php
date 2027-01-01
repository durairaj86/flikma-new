{{-- Phones / tablets: the home screen of the app-style site (data: DashboardController::dashboardData, same as dashboard.blade.php). --}}
@extends('layouts.app-mobile')
@section('title', __('Home'))
@section('hide-appbar', '1')
@section('content')
    @php
        $user = auth()->user();
        $firstName = \Illuminate\Support\Str::of($user->name)->trim()->before(' ')->toString();
        $money = fn ($v) => number_format((float) $v, 0);
        $tiles = [
            ['/customers', 'bi-people', __('Customers'), 'fk-tone-indigo'],
            ['/suppliers', 'bi-truck', __('Suppliers'), 'fk-tone-teal'],
            ['/sales/enquiries', 'bi-envelope-paper', __('Enquiries'), 'fk-tone-blue'],
            ['/sales/quotations', 'bi-chat-left-quote', __('Quotations'), 'fk-tone-indigo'],
            ['/operation/jobs', 'bi-briefcase', __('Jobs'), 'fk-tone-amber'],
            ['/invoice/customer', 'bi-receipt', __('Sales Invoice'), 'fk-tone-green'],
            ['/invoice/supplier', 'bi-receipt-cutoff', __('Purchase Bill'), 'fk-tone-red'],
            ['/invoice/supplier?scan=1', 'bi-camera', __('Scan Bill'), 'fk-tone-red'],
            ['/finance/expense', 'bi-cash-coin', __('Expenses'), 'fk-tone-amber'],
            ['/transaction/collections', 'bi-arrow-down-left', __('Collections'), 'fk-tone-green'],
            ['/transaction/payments', 'bi-arrow-up-right', __('Payments'), 'fk-tone-red'],
            ['/settings/account', 'bi-person-circle', __('Profile'), 'fk-tone-blue'],
        ];
    @endphp

    <div class="ff-dash-header">
        <span class="ff-dash-shine" aria-hidden="true"></span>
        <div class="top-row">
            <div class="d-flex align-items-start gap-2 min-w-0">
            <button type="button" class="fk-menu-btn" @click="drawerOpen = true" aria-label="{{ __('Menu') }}"><i class="bi bi-list"></i></button>
            <div class="min-w-0">
                <div class="shop-name d-flex align-items-center gap-2">
                    <span class="ff-light-plate d-inline-flex"><img src="{{ asset('img/logos/Flikma_logo.svg') }}" alt="Flikma" class="ff-dash-logo ff-no-dim" style="width:auto;height:22px"></span>
                    <span class="text-truncate">{{ companyName() }}</span>
                </div>
                <div class="ff-dash-greet" id="fkDashGreet" data-name="{{ $firstName }}"
                     data-morning="{{ __('Good morning') }}" data-afternoon="{{ __('Good afternoon') }}" data-evening="{{ __('Good evening') }}">
                    {{ __('Hello') }}, {{ $firstName }}
                </div>
            </div>
            </div>
            @include('mobile.header-actions')
        </div>
        <div class="ff-mob-hero ff-dash-hero">
            <div class="d-flex justify-content-between align-items-start position-relative" style="z-index: 1;">
                <div>
                    <div class="hero-label">{{ __('This Month Sales') }}</div>
                    <div class="hero-amount mt-1">{{ number_format((float) $currentMonthSales, 2) }}</div>
                    <div class="small mt-1 opacity-75">
                        <i class="bi {{ $salesGrowth >= 0 ? 'bi-arrow-up-right' : 'bi-arrow-down-right' }} me-1"></i>{{ $salesGrowth }}% {{ __('vs last month') }}
                    </div>
                </div>
                <div class="text-end">
                    <div class="hero-label">{{ __('To Collect') }}</div>
                    <div class="fw-bold fs-4 mt-1 tabular-nums">{{ $money($toCollect) }}</div>
                    <div class="small mt-1 opacity-75">
                        <span class="text-warning"><i class="bi bi-exclamation-triangle me-1"></i>{{ __('Overdue') }}</span>
                        <span class="tabular-nums">{{ $dueInvoices }}</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="ff-mob-stats ff-dash-stats mb-3">
        <a href="{{ url('/invoice/supplier') }}" class="ff-mob-stat text-decoration-none">
            <div class="k">{{ __('To Pay') }}</div>
            <div class="v red tabular-nums">{{ $money($toPay) }}</div>
            <div class="small text-muted" style="font-size: .72rem">{{ __('Approved bills, unpaid') }}</div>
        </a>
        <a href="{{ url('/operation/jobs') }}" class="ff-mob-stat text-decoration-none">
            <div class="k">{{ __('Active Jobs') }}</div>
            <div class="v amber tabular-nums">{{ $activeJobs }}</div>
            <div class="small text-muted" style="font-size: .72rem">{{ $completedJobsThisMonth }} {{ __('completed this month') }}</div>
        </a>
        <a href="{{ url('/invoice/customer') }}" class="ff-mob-stat text-decoration-none">
            <div class="k">{{ __('Awaiting Approval') }}</div>
            <div class="v tabular-nums">{{ $awaitingApproval->count() }}</div>
            <div class="small text-muted" style="font-size: .72rem">{{ __('Draft invoices') }} · {{ $money($awaitingApprovalTotal) }}</div>
        </a>
        <a href="{{ url('/customers') }}" class="ff-mob-stat text-decoration-none">
            <div class="k">{{ __('Customers') }}</div>
            <div class="v green tabular-nums">{{ $totalCustomers }}</div>
            <div class="small text-muted" style="font-size: .72rem">{{ $newCustomers }} {{ __('new this month') }}</div>
        </a>
    </div>

    <div class="fk-mob-tiles fk-mob-menu">
        @foreach($tiles as [$href, $icon, $label, $tone])
            <a href="{{ url($href) }}" class="fk-mob-tile"><i class="bi {{ $icon }} {{ $tone }}"></i>{{ $label }}</a>
        @endforeach
    </div>

    <div class="ff-mob-card mb-3 overflow-hidden mx-3">
        <div class="d-flex justify-content-between align-items-center px-3 pt-3">
            <h6 class="fw-bold mb-0"><i class="bi bi-bar-chart-fill me-2" style="color:#5B4FE5;"></i>{{ __('Sales & Purchases') }}</h6>
            <span class="ff-mob-badge" style="background:#eef2ff;color:#5B4FE5;">{{ __('in thousands') }}</span>
        </div>
        <div class="p-2 pt-3"><div style="height: 200px; width: 100%;"><canvas id="fkTrendChart"></canvas></div></div>
    </div>

    <div class="ff-mob-section-title">{{ __('Recent Invoices') }}</div>
    <div class="ff-mob-card ff-mob-list mb-3 mx-3">
        @forelse($recentTransactions->take(6) as $inv)
            @php($inStatus = \App\Enums\CustomerInvoiceEnum::tryFrom((int) $inv->status))
            <a href="{{ url('/invoice/customer') }}" class="ff-mob-row">
                <span class="ff-mob-avatar fk-tone-green"><i class="bi bi-receipt"></i></span>
                <div class="ff-mob-row-main">
                    <div class="ff-mob-row-title">{{ $inv->customer?->name_en ?? '—' }}</div>
                    <div class="ff-mob-row-sub">{{ $inv->row_no }} · {{ $inv->invoice_date ? \Carbon\Carbon::parse($inv->invoice_date)->translatedFormat('d M') : '' }}</div>
                </div>
                <div class="ff-mob-amount">
                    <div class="amnt tabular-nums">{{ number_format((float) $inv->grand_total, 2) }}</div>
                    <div class="lbl">{{ $inStatus?->label() }}</div>
                </div>
            </a>
        @empty
            <div class="ff-mob-empty"><i class="bi bi-receipt"></i>{{ __('No invoices yet.') }}</div>
        @endforelse
    </div>
    <div style="height: 12px;"></div>
@endsection

@push('scripts')
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <script>
        (function () {
            var el = document.getElementById('fkDashGreet');
            if (el) {
                var h = new Date().getHours();
                el.textContent = el.dataset[h < 12 ? 'morning' : (h < 18 ? 'afternoon' : 'evening')] + ', ' + el.dataset.name;
            }
            var cv = document.getElementById('fkTrendChart');
            if (!cv || !window.Chart) return;
            var dark = document.documentElement.getAttribute('data-theme') === 'dark';
            new Chart(cv, {
                type: 'bar',
                data: {
                    labels: @json(array_slice($monthlyLabels, -6)),
                    datasets: [
                        {label: @json(__('Sales')), data: @json(array_slice($monthlyRevenue, -6)), backgroundColor: '#00b873', borderRadius: 4, barThickness: 12},
                        {label: @json(__('Purchases')), data: @json(array_slice($monthlyExpenses, -6)), backgroundColor: '#f59e0b', borderRadius: 4, barThickness: 12}
                    ]
                },
                options: {
                    maintainAspectRatio: false,
                    plugins: {legend: {position: 'top', labels: {boxWidth: 10, color: dark ? '#c9d1d9' : '#374151'}}},
                    scales: {
                        x: {grid: {display: false}, ticks: {color: dark ? '#9aa7b6' : '#6b7280'}},
                        y: {grid: {color: dark ? 'rgba(255,255,255,.06)' : 'rgba(0,0,0,.05)'}, ticks: {color: dark ? '#9aa7b6' : '#6b7280'}}
                    }
                }
            });
        })();
    </script>
@endpush
