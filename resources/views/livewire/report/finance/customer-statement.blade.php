@section('extra-js', 'collection')
@section('js', 'customer_statement')
@section('page-title', __('Customer Statement'))
@section('page-subtitle', __('Manage and track account transaction history'))
@section('hide-topbar', true)

<div class="statement-wrapper min-vh-100 bg-light pb-4">
    <div class="container-fluid px-3">
        <style>
            .rpt-title { display: none; }
            body:not(.has-top-header) .rpt-title { display: block; }
        </style>
        <div class="d-flex align-items-center justify-content-between gap-2 flex-wrap pt-2 pb-2 d-print-none">
            <div class="rpt-title">
                <h4 class="fw-bold text-dark mb-0">@yield('page-title')</h4>
                @hasSection('page-subtitle')<div class="text-muted small mt-1">@yield('page-subtitle')</div>@endif
            </div>
            <div class="btn-group shadow-sm ms-auto position-relative">
                                <button class="btn btn-white border border-end-0" onclick="window.print()" title="{{ __('Print') }}">
                                    <i class="bi bi-printer me-2"></i>{{ __('Print') }}
                                </button>
                                <div class="btn-group position-relative" x-data="{ open: false, pos: '', toggle() { this.open = !this.open; if (this.open) { const r = this.$refs.btn.getBoundingClientRect(); this.pos = 'position:fixed;left:auto;bottom:auto;right:' + (window.innerWidth - r.right) + 'px;top:' + (r.bottom + 4) + 'px;'; } } }" @click.outside="open = false" @keydown.escape.window="open = false" @scroll.window="open = false" @resize.window="open = false">
                                    <button type="button" class="btn btn-white border dropdown-toggle" x-ref="btn" @click="toggle()" :aria-expanded="open">
                                        <i class="bi bi-download me-2"></i>{{ __('Export') }}
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end border-0 shadow" :class="{ show: open }" x-cloak :style="pos" @click="open = false">
                                        <li><a class="dropdown-item py-2" href="#" onclick="csExportPdf(event)"><i class="bi bi-file-pdf text-danger me-2"></i>{{ __('PDF Document') }}</a></li>
                                        <li><a class="dropdown-item py-2" href="#" wire:click.prevent="exportExcel"><i class="bi bi-file-excel text-success me-2"></i>{{ __('Excel Sheet') }}</a></li>
                                    </ul>
                                </div>
                            </div>
        </div>
        {{-- Debug info --}}
        @if(isset($debug) && $debug)
            <div class="alert alert-info d-print-none mb-3 py-1 px-2 small">
                {{ __('ID') }}: {{ $customerId }} | {{ __('Start') }}: {{ $startDate }} | {{ __('End') }}: {{ $endDate }} | {{ __('Customers') }}: {{ count($customers) }}
            </div>
        @endif


        <div class="card border-0 shadow-sm mb-4 d-print-none" id="list-filter">
            <div class="card-body p-4">
                <div class="row g-3 align-items-end">
                    <div class="col-lg-4 col-xl-2 col-xxl-3" id="cs-customer-wrap" wire:ignore>
                        <label class="form-label small fw-bold text-uppercase text-muted ls-1">{{ __('Customer') }}</label>
                        <x-common.customers wire:model="customerId" id="cs-customer" name="cs-customer"
                                            :value="$customerId ? [(int) $customerId] : null" :new="false"
                                            :customers="\App\Models\Customer\Customer::whereIn('status', [3, 4])->orderBy('name_en')->get()"
                                            placeholder="{{ __('Select a customer...') }}"></x-common.customers>
                    </div>
                    <div class="col-lg-2 col-md-4" wire:ignore>
                        <label class="form-label small fw-bold text-uppercase text-muted ls-1">{{ __('Period') }}</label>
                        <x-common.period from="cs-start-date" to="cs-end-date" />
                    </div>
                    <div class="col-6 col-md-auto cs-date-col">
                        <label class="form-label small fw-bold text-uppercase text-muted ls-1">{{ __('From Date') }}</label>
                        <div wire:ignore>
                            <input type="text" id="cs-start-date"
                                   class="form-control bg-light border-0 py-2"
                                   placeholder="dd-mm-yyyy"
                                   value="{{ $startDate }}" />
                        </div>
                    </div>
                    <div class="col-6 col-md-auto cs-date-col">
                        <label class="form-label small fw-bold text-uppercase text-muted ls-1">{{ __('To Date') }}</label>
                        <div wire:ignore>
                            <input type="text" id="cs-end-date"
                                   class="form-control bg-light border-0 py-2"
                                   placeholder="dd-mm-yyyy"
                                   value="{{ $endDate }}" />
                        </div>
                    </div>
                    <div class="col-lg-2 col-md-4" id="cs-type-wrap" wire:ignore>
                        <label class="form-label small fw-bold text-uppercase text-muted ls-1">{{ __('Transaction Type') }}</label>
                        <select id="cs-type" class="tom-select avoid-filter">
                            @foreach(['all' => __('All'), 'invoice' => __('Invoices'), 'credit_note' => __('Credit Notes'), 'payment' => __('Payments Received'), 'other' => __('Opening / Journal / Other')] as $val => $label)
                                <option value="{{ $val }}" @selected($typeFilter === $val)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-auto">
                        <button type="button" class="btn btn-primary fw-bold py-2 shadow-sm" onclick="csApplyFilter()" wire:loading.attr="disabled">
                            <i class="bi bi-filter-left me-2"></i>
                            <span wire:loading.remove>{{ __('Generate') }}</span>
                            <span wire:loading><span class="spinner-border spinner-border-sm me-1"></span>{{ __('Loading...') }}</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        {{-- Facebook-style placeholder shown only in the content area while Generate / customer change / reset runs (switched on by the script below: at once, and held for at least 100 ms) --}}
        <div class="cs-skel d-print-none" role="status" aria-live="polite" aria-label="{{ __('Loading...') }}">
            <div class="cs-card mb-4">
                <div class="d-flex gap-4 mb-4">
                    <div class="cs-sk cs-sk-sq"></div>
                    <div class="flex-grow-1 pt-2"><div class="cs-sk cs-sk-bar mb-3"></div><div class="cs-sk cs-sk-bar" style="width:78%"></div></div>
                </div>
                <div class="cs-sk cs-sk-bar mb-3"></div><div class="cs-sk cs-sk-bar mb-3"></div><div class="cs-sk cs-sk-bar"></div>
            </div>
            <div class="cs-card">
                @for($i = 0; $i < 7; $i++)<div class="cs-sk cs-sk-bar {{ $i < 6 ? 'mb-3' : '' }}"></div>@endfor
            </div>
        </div>
        <div class="cs-content">
        @if($selectedCustomer)
            <div class="d-print-none" id="statement-area">
                {{-- Customer strip: who, the period figures, credit, and what is open (replaces the left column so the ledger gets the full width) --}}
                @php
                    $ins = $selectedCustomer->insight;
                    $cur = $company->base_currency ?? 'SAR';
                    $limit = $selectedCustomer->credit_limit;
                    $usedPct = $limit > 0 ? round(max($closingBalance, 0) / $limit * 100) : 0;
                @endphp
                <div class="card border-0 shadow-sm mb-4">
                    <div class="card-body p-4">
                        <div class="row g-4 align-items-start">
                            <div class="col-xl-4">
                                <div class="d-flex gap-3 align-items-start">
                                    <div class="avatar-ui flex-shrink-0">{{ mb_substr($selectedCustomer->name, 0, 1) }}</div>
                                    <div class="min-w-0">
                                        <h5 class="fw-bold mb-0">{{ $selectedCustomer->name }}</h5>
                                        <code class="text-primary small fw-bold">{{ $selectedCustomer->code }}</code>
                                        @if($selectedCustomer->contact_person)
                                            <div class="small fw-medium mt-2">{{ $selectedCustomer->contact_person }}</div>
                                        @endif
                                        @if($selectedCustomer->email)
                                            <div class="d-flex align-items-center gap-2 small text-muted"><i class="bi bi-envelope text-primary"></i><span>{{ $selectedCustomer->email }}</span></div>
                                        @endif
                                        @if($selectedCustomer->phone)
                                            <div class="d-flex align-items-center gap-2 small text-muted"><i class="bi bi-telephone text-primary"></i><span>{{ $selectedCustomer->phone }}</span></div>
                                        @endif
                                        @if($selectedCustomer->address !== 'N/A')
                                            <div class="d-flex align-items-center gap-2 small text-muted"><i class="bi bi-geo-alt text-primary"></i><span>{{ $selectedCustomer->address }}</span></div>
                                        @endif
                                        <div class="d-flex flex-wrap gap-2 mt-2">
                                            @if($selectedCustomer->currency)<span class="badge bg-light text-secondary border fw-normal">{{ $selectedCustomer->currency }}</span>@endif
                                            @if($selectedCustomer->vat_number)<span class="badge bg-light text-secondary border fw-normal">{{ __('VAT #') }} {{ $selectedCustomer->vat_number }}</span>@endif
                                            @if($selectedCustomer->salesperson)<span class="badge bg-light text-secondary border fw-normal"><i class="bi bi-person me-1"></i>{{ $selectedCustomer->salesperson }}</span>@endif
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="col-md-6 col-xl-4">
                                <div class="row g-2 text-center">
                                    <div class="col-6"><div class="cs-stat"><span>{{ __('Opening:') }}</span><b class="tabular-nums">{{ number_format($openingBalance, 2) }}</b></div></div>
                                    <div class="col-6"><div class="cs-stat"><span>{{ __('Debits (+):') }}</span><b class="tabular-nums text-danger">{{ number_format($totalDebit, 2) }}</b></div></div>
                                    <div class="col-6"><div class="cs-stat"><span>{{ __('Credits (-):') }}</span><b class="tabular-nums text-success">{{ number_format($totalCredit, 2) }}</b></div></div>
                                    <div class="col-6"><div class="cs-stat cs-stat-main"><span>{{ __('Current Balance') }} ({{ $cur }})</span><b class="tabular-nums text-primary fs-5">{{ number_format($closingBalance, 2) }}</b></div></div>
                                </div>
                            </div>

                            <div class="col-md-6 col-xl-4">
                                <div class="small text-muted text-uppercase fw-bold mb-1">{{ __('Credit Limit') }}</div>
                                @if($limit > 0)
                                    <div class="d-flex justify-content-between"><b class="tabular-nums">{{ number_format($limit, 2) }}</b><span class="small {{ $usedPct > 100 ? 'text-danger fw-bold' : 'text-muted' }}">{{ $usedPct }}% {{ __('used') }}</span></div>
                                    <div class="cs-bar"><i class="{{ $usedPct > 100 ? 'bg-danger' : ($usedPct >= 80 ? 'bg-warning' : 'bg-primary') }}" style="width: {{ min($usedPct, 100) }}%"></i></div>
                                @else
                                    <div class="text-muted">{{ __('No limit') }}</div>
                                @endif
                                @if($selectedCustomer->credit_days)<div class="small text-muted">{{ $selectedCustomer->credit_days }} {{ __('Days') }}</div>@endif
                                <div class="d-flex justify-content-between small mt-2"><span class="text-muted">{{ __('Overdue') }}</span><b class="tabular-nums {{ $ins['overdue'] > 0 ? 'text-danger' : '' }}">{{ number_format($ins['overdue'], 2) }}</b></div>
                                <div class="d-flex justify-content-between small"><span class="text-muted">{{ __('Unused Amount') }}</span><b class="tabular-nums {{ $ins['advance'] > 0 ? 'text-success' : '' }}">{{ number_format($ins['advance'], 2) }}</b></div>
                                <div class="d-flex justify-content-between small">
                                    <span class="text-muted">{{ __('Last payment') }}</span>
                                    <b>@if($ins['last_collection']){{ $ins['last_collection']['date'] }} &middot; {{ number_format($ins['last_collection']['amount'], 2) }}@else — @endif</b>
                                </div>
                            </div>
                        </div>

                        <div class="border-top mt-4 pt-3">
                            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                                <div class="small text-muted text-uppercase fw-bold">{{ __('Open invoices by age') }} <span class="fw-normal">({{ $ins['open_count'] }} {{ __('invoices') }})</span></div>
                            </div>
                            <div class="row g-2 text-center">
                                @foreach(['current' => __('Not due'), 'd30' => '1-30 '.__('days'), 'd60' => '31-60 '.__('days'), 'd90' => '61-90 '.__('days'), 'over90' => '90+ '.__('days')] as $k => $label)
                                    <div class="col"><div class="cs-stat"><span>{{ $label }}</span><b class="tabular-nums {{ $k !== 'current' && $ins['buckets'][$k] > 0 ? 'text-danger' : '' }}">{{ number_format($ins['buckets'][$k], 2) }}</b></div></div>
                                @endforeach
                            </div>
                        </div>
                        @include('livewire.report.finance._statement-actions', ['kind' => 'customer', 'partyId' => $selectedCustomer->id,
                            'partyName' => $selectedCustomer->name, 'partyEmail' => $selectedCustomer->email, 'printArea' => 'statement-print',
                            'balance' => $closingBalance, 'periodFrom' => $startDate, 'periodTo' => $endDate])
                    </div>
                </div>

                <div class="card border-0 shadow-sm overflow-hidden">
                    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <h6 class="mb-0 fw-bold flex-grow-1"><i class="bi bi-journal-text me-2 text-primary"></i>{{ __('Transaction Ledger') }}</h6>
                        <div class="d-flex align-items-center gap-2 ms-auto flex-shrink-0">
                            <span class="badge bg-light text-dark border px-3 py-2">
                                {{ __('Period') }}: @if($startDate === '2000-01-01' && $endDate === '2099-12-31'){{ __('All transactions') }}@else{{ \Carbon\Carbon::parse($startDate)->format('d-m-Y') }} &mdash; {{ \Carbon\Carbon::parse($endDate)->format('d-m-Y') }}@endif
                            </span>
                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-3 py-2">{{ __('Currency') }}: {{ $company->base_currency ?? 'SAR' }}</span>
                            @if($typeFilter !== 'all')
                                <span class="badge bg-warning-subtle text-warning-emphasis border px-3 py-2" title="{{ __('Print, PDF, Excel and email always carry the full statement.') }}"><i class="bi bi-funnel me-1"></i>{{ ['invoice' => __('Invoices'), 'credit_note' => __('Credit Notes'), 'payment' => __('Payments Received'), 'other' => __('Opening / Journal / Other')][$typeFilter] ?? '' }}</span>
                            @endif
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead>
                            <tr class="bg-light text-muted small text-uppercase fw-bold ls-1">
                                <th class="ps-4 border-0">{{ __('Date') }}</th>
                                <th class="border-0">{{ __('Reference') }}</th>
                                <th class="border-0">{{ __('Description') }}</th>
                                <th class="border-0">{{ __('FCY Amount') }}</th>
                                <th class="text-end border-0">{{ __('Debit') }}</th>
                                <th class="text-end border-0">{{ __('Credit') }}</th>
                                <th class="text-end pe-4 border-0">{{ __('Balance') }}</th>
                            </tr>
                            </thead>
                            <tbody class="border-top-0">
                            <tr class="bg-light-blue fw-bold">
                                <td class="ps-4 py-3" colspan="3">{{ __('Balance Brought Forward') }}</td>
                                <td class="text-end"></td>
                                <td class="text-end"></td>
                                <td class="text-end"></td>
                                <td class="text-end pe-4 tabular-nums">{{ number_format($openingBalance, 2) }}</td>
                            </tr>

                            @php $running = $openingBalance; $filtered = $typeFilter !== 'all'; @endphp
                            @forelse($ledger as $txn)
                                @php $running += (float)$txn->debit - (float)$txn->credit; @endphp
                                <tr wire:key="txn-{{ $loop->index }}">
                                    <td class="text-nowrap ps-4 small text-muted">
                                        {{ $txn->display_date }}
                                        @if(($txn->days_overdue ?? 0) > 0)
                                            <span class="d-block text-danger x-small fw-bold">{{ __('Overdue') }} {{ $txn->days_overdue }} {{ __(Str::plural('day', $txn->days_overdue)) }}</span>
                                        @endif
                                    </td>
                                    <td>
                                        <span class="fw-medium d-block">{{ $txn->reference }}</span>
                                        <span class="x-small text-muted uppercase">{{ __(Str::headline($txn->type)) }}</span>
                                    </td>
                                    <td class="small">{{ __($txn->description) }}</td>
                                    <td class="small">
                                        @if($txn->fcy_amount !== null)
                                            <span class="fw-medium d-block">{{ $txn->currency }} {{ number_format($txn->fcy_amount, 2) }}</span>
                                            <span class="x-small text-muted">{{ $company->base_currency ?? 'SAR' }} {{ number_format($txn->currency_rate, 4) }}</span>
                                        @else
                                            <span class="text-muted">—</span>
                                        @endif
                                    </td>
                                    <td class="text-end tabular-nums">{{ (float)$txn->debit > 0 ? number_format((float)$txn->debit, 2) : '—' }}</td>
                                    <td class="text-end tabular-nums text-danger">{{ (float)$txn->credit > 0 ? number_format((float)$txn->credit, 2) : '—' }}</td>
                                    <td class="text-end pe-4 fw-bold tabular-nums">{{ $filtered ? '—' : number_format($running, 2) }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="text-center py-4 text-muted small italic">{{ __('No transactions found for the selected period.') }}</td>
                                </tr>
                            @endforelse
                            </tbody>
                            <tfoot class="bg-light border-top-2">
                            <tr class="fw-bold">
                                <td colspan="3" class="ps-4 py-3">{{ $filtered ? __('Totals of the listed entries') : __('Closing Totals') }}</td>
                                <td class="text-end"></td>
                                <td class="text-end tabular-nums text-dark">{{ number_format($ledgerDebit, 2) }}</td>
                                <td class="text-end tabular-nums text-danger">{{ number_format($ledgerCredit, 2) }}</td>
                                <td class="text-end pe-4 text-primary fs-5 tabular-nums">{{ $filtered ? '—' : number_format($closingBalance, 2) }}</td>
                            </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>

                <div class="mt-4 p-3 bg-white border rounded shadow-sm">
                    <div class="row text-center text-muted x-small">
                        <div class="col-md-4">{{ __('Prepared By') }}: _________________</div>
                        <div class="col-md-4">{{ __('Verified By') }}: _________________</div>
                        <div class="col-md-4">{{ __('Customer Signature') }}: _________________</div>
                    </div>
                </div>
            </div>

            {{-- Bank-statement style layout: used for Print and PDF export only --}}
            <div id="statement-print" class="d-none d-print-block"
                 data-pdf-filename="CustomerStatement-{{ $selectedCustomer->code }}-{{ $startDate }}_{{ $endDate }}.pdf">

                <div class="stmt-head">
                    <div class="stmt-title">{{ __('STATEMENT OF ACCOUNT') }}</div>
                    <div class="stmt-period">{{ __('Period') }}: @if($startDate === '2000-01-01' && $endDate === '2099-12-31'){{ __('All transactions') }}@else{{ \Carbon\Carbon::parse($startDate)->format('d-m-Y') }} {{ __('to') }} {{ \Carbon\Carbon::parse($endDate)->format('d-m-Y') }}@endif</div>
                    <div class="stmt-period">{{ __('Currency') }}: {{ $company->base_currency ?? 'SAR' }} &nbsp;|&nbsp; {{ __('Generated') }}: {{ now()->format('d-m-Y H:i') }}</div>
                </div>

                <div class="stmt-band">
                    <div class="stmt-band-left">
                        <div class="stmt-company">{{ $company->name ?? config('app.name') }}</div>
                        @if(!empty($company->address) || !empty($company->city))
                            <div class="stmt-sub">{{ trim(($company->address ?? '') . ' ' . ($company->city ?? '')) }}</div>
                        @endif
                        <div class="stmt-sub">
                            @if(!empty($company->phone)) {{ __('Phone') }}: {{ $company->phone }} @endif
                            @if(!empty($company->email)) &nbsp;|&nbsp; {{ $company->email }} @endif
                        </div>
                        @if(!empty($company->vat_number))
                            <div class="stmt-sub">{{ __('VAT No') }}: {{ $company->vat_number }}</div>
                        @endif
                    </div>
                    <div class="stmt-band-right">
                        <div class="stmt-holder-label">{{ __('Account Holder') }}</div>
                        <div class="stmt-holder-name">{{ $selectedCustomer->name }} <span>({{ $selectedCustomer->code }})</span></div>
                        @if($selectedCustomer->address !== 'N/A')
                            <div class="stmt-sub">{{ $selectedCustomer->address }}</div>
                        @endif
                        <div class="stmt-sub">
                            @if($selectedCustomer->email) {{ $selectedCustomer->email }} @endif
                            @if($selectedCustomer->phone) &nbsp;|&nbsp; {{ $selectedCustomer->phone }} @endif
                        </div>
                        @if($selectedCustomer->contact_person)<div class="stmt-sub">{{ __('Contact Person') }}: {{ $selectedCustomer->contact_person }}</div>@endif
                        <div class="stmt-sub">{{ collect([
                            $selectedCustomer->vat_number ? __('VAT #') . ': ' . $selectedCustomer->vat_number : null,
                            $selectedCustomer->currency ? __('Currency') . ': ' . $selectedCustomer->currency : null,
                            $selectedCustomer->credit_days ? __('Credit Terms') . ': ' . $selectedCustomer->credit_days . ' ' . __('Days') : null,
                        ])->filter()->implode('  |  ') }}</div>
                    </div>
                </div>

                <div class="stmt-cards">
                    <div class="stmt-card"><div class="stmt-card-label">{{ __('Opening Balance') }}</div><div class="stmt-card-value">{{ number_format($openingBalance, 2) }}</div></div>
                    <div class="stmt-card stmt-card-dr"><div class="stmt-card-label">{{ __('Total Debits') }}</div><div class="stmt-card-value">{{ number_format($totalDebit, 2) }}</div></div>
                    <div class="stmt-card stmt-card-cr"><div class="stmt-card-label">{{ __('Total Credits') }}</div><div class="stmt-card-value">{{ number_format($totalCredit, 2) }}</div></div>
                    <div class="stmt-card stmt-card-close"><div class="stmt-card-label">{{ __('Closing Balance') }}</div><div class="stmt-card-value">{{ number_format($closingBalance, 2) }}</div></div>
                </div>

                <div class="stmt-cards stmt-cards-2">
                    <div class="stmt-card stmt-card-dr"><div class="stmt-card-label">{{ __('Overdue') }}</div><div class="stmt-card-value">{{ number_format($ins['overdue'], 2) }}</div><div class="stmt-card-note">{{ __('Open invoices') }}: {{ $ins['open_count'] }}</div></div>
                    <div class="stmt-card"><div class="stmt-card-label">{{ __('Credit Limit') }}</div><div class="stmt-card-value">{{ $limit > 0 ? number_format($limit, 2) : __('No limit') }}</div><div class="stmt-card-note">{{ $limit > 0 ? $usedPct . '% ' . __('used') : '' }}</div></div>
                    <div class="stmt-card stmt-card-cr"><div class="stmt-card-label">{{ __('Unused Amount') }}</div><div class="stmt-card-value">{{ number_format($ins['advance'], 2) }}</div><div class="stmt-card-note">{{ __('paid more than invoiced') }}</div></div>
                    <div class="stmt-card"><div class="stmt-card-label">{{ __('Last payment') }}</div><div class="stmt-card-value">{{ $ins['last_collection'] ? number_format($ins['last_collection']['amount'], 2) : '—' }}</div><div class="stmt-card-note">{{ $ins['last_collection']['date'] ?? '' }}</div></div>
                </div>

                <div class="stmt-age">
                    <div class="stmt-age-title">{{ __('Open invoices by age') }}</div>
                    <div class="stmt-age-row">
                        @foreach(['current' => __('Not due'), 'd30' => '1-30 '.__('days'), 'd60' => '31-60 '.__('days'), 'd90' => '61-90 '.__('days'), 'over90' => '90+ '.__('days')] as $k => $label)
                            <div><span>{{ $label }}</span><b>{{ number_format($ins['buckets'][$k], 2) }}</b></div>
                        @endforeach
                        <div class="stmt-age-total"><span>{{ __('Total') }}</span><b>{{ number_format(array_sum($ins['buckets']), 2) }}</b></div>
                    </div>
                </div>

                <table class="stmt-table">
                    <thead>
                    <tr>
                        <th style="width: 12%;">{{ __('Date') }}</th>
                        <th style="width: 12%;">{{ __('Reference') }}</th>
                        <th>{{ __('Description') }}</th>
                        <th style="width: 13%;">{{ __('FCY Amount') }}</th>
                        <th class="text-end" style="width: 12%;">{{ __('Debit') }}</th>
                        <th class="text-end" style="width: 12%;">{{ __('Credit') }}</th>
                        <th class="text-end" style="width: 13%;">{{ __('Balance') }}</th>
                    </tr>
                    </thead>
                    <tbody>
                    <tr class="stmt-strong stmt-bf">
                        <td colspan="6">{{ __('Balance Brought Forward') }}</td>
                        <td class="text-end">{{ number_format($openingBalance, 2) }}</td>
                    </tr>
                    @php $printRunning = $openingBalance; @endphp
                    @forelse($transactions as $txn)
                        @php $printRunning += (float)$txn->debit - (float)$txn->credit; @endphp
                        <tr>
                            <td>
                                {{ $txn->display_date }}
                                @if(($txn->days_overdue ?? 0) > 0)
                                    <br><span style="color:#374151;font-size:9px;font-style:italic;">{{ __('O.Due') }} {{ $txn->days_overdue }} {{ __(Str::plural('day', $txn->days_overdue)) }}</span>
                                @endif
                            </td>
                            <td>{{ $txn->reference }}<br><span style="font-size:9px;color:#666;">{{ __(Str::headline($txn->type)) }}</span></td>
                            <td>{{ __($txn->description) }}</td>
                            <td>
                                @if($txn->fcy_amount !== null)
                                    {{ $txn->currency }} {{ number_format($txn->fcy_amount, 2) }}<br>
                                    <span style="font-size:10px;color:#666;">{{ $company->base_currency ?? 'SAR' }} {{ number_format($txn->currency_rate, 4) }}</span>
                                @endif
                            </td>
                            <td class="text-end stmt-dr">{{ (float)$txn->debit > 0 ? number_format((float)$txn->debit, 2) : '' }}</td>
                            <td class="text-end stmt-cr">{{ (float)$txn->credit > 0 ? number_format((float)$txn->credit, 2) : '' }}</td>
                            <td class="text-end stmt-bal">{{ number_format($printRunning, 2) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center">{{ __('No transactions found for the selected period.') }}</td>
                        </tr>
                    @endforelse
                    </tbody>
                    <tfoot>
                    <tr class="stmt-strong">
                        <td colspan="3">{{ __('Closing Totals') }}</td>
                        <td class="text-end"></td>
                        <td class="text-end">{{ number_format($totalDebit, 2) }}</td>
                        <td class="text-end">{{ number_format($totalCredit, 2) }}</td>
                        <td class="text-end">{{ number_format($closingBalance, 2) }}</td>
                    </tr>
                    </tfoot>
                </table>

                <div class="stmt-footnote">
                    {{ __('This is a system generated statement. Please report any discrepancy within 15 days of receipt.') }}
                </div>

                <table class="stmt-meta stmt-signatures">
                    <tr>
                        <td>{{ __('Prepared By') }}: _________________</td>
                        <td class="text-center">{{ __('Verified By') }}: _________________</td>
                        <td class="text-end">{{ __('Customer Signature') }}: _________________</td>
                    </tr>
                </table>
            </div>
        @else
            <div class="card border-0 shadow-sm text-center py-5">
                <div class="card-body">
                    <div class="bg-light rounded-circle p-4 d-inline-block mb-3">
                        <i class="bi bi-people h1 text-muted"></i>
                    </div>
                    <h5 class="fw-bold">{{ __('No Customer Selected') }}</h5>
                    <p class="text-muted mx-auto" style="max-width: 300px;">{{ __('Please use the filters above to select a customer and date range to view the statement.') }}</p>
                </div>
            </div>
        @endif
        </div>
    </div>

    @script
    <script>
        (function () {
            function initFlatpickr() {
                [['cs-start-date', 'startDate'], ['cs-end-date', 'endDate']].forEach(function (pair) {
                    var el = document.getElementById(pair[0]);
                    if (!el || el._flatpickr) return;

                    flatpickr(el, {
                        dateFormat:    'Y-m-d',
                        altInput:      true,
                        altFormat:     'd-m-Y',
                        allowInput:    true,
                        disableMobile: true,
                        defaultDate:   el.value || null,
                        onChange: function (selectedDates, dateStr) {
                            if (dateStr) {
                                $wire.set(pair[1], dateStr);
                            }
                        },
                    });
                });
            }

            initFlatpickr();

            // Customer picker: shared tom-select component. Its wrapper is wire:ignore'd so Livewire
            // commits can't wipe it; the native <select> still fires change -> wire:model.
            if (window.initPeriodFilters) window.initPeriodFilters();
            var csType = document.getElementById('cs-type');
            if (csType && !csType.tomselect) { initTomSelectForm($('#cs-type-wrap')); }
            var csCust = document.getElementById('cs-customer');
            if (csCust && !csCust.tomselect) { initTomSelectForm($('#cs-customer-wrap')); }
            // Picking (or clearing) a customer loads its statement at once: no Generate click needed.
            if (csCust && !csCust.dataset.autoLoad) {
                csCust.dataset.autoLoad = '1';
                csCust.addEventListener('change', function () { setTimeout(function () { window.csApplyFilter && window.csApplyFilter(); }, 50); });
            }

            // Loader: shown the moment a filter request starts and kept for at least 100 ms, so even a fast reload is seen.
            // Email and Excel keep the statement on screen. One hook per page load (this script runs again on each navigation).
            if (!window.__csLoaderHook) {
                window.__csLoaderHook = true;
                Livewire.hook('commit', function (ctx) {
                    var calls = (ctx.commit.calls || []).map(function (c) { return c.method; });
                    if (calls.indexOf('exportExcel') > -1 || calls.indexOf('sendStatementMail') > -1) return;
                    var started = Date.now();
                    document.body.classList.add('cs-busy');
                    var done = function () {
                        setTimeout(function () { document.body.classList.remove('cs-busy'); }, Math.max(0, 100 - (Date.now() - started)));
                    };
                    ctx.succeed(done);
                    ctx.fail(done);
                });
            }

            // Generate: push whatever is in the pickers, then run the filter in one request.
            window.csApplyFilter = function () {
                var s = document.getElementById('cs-start-date');
                var e = document.getElementById('cs-end-date');
                if (s && s.value) $wire.set('startDate', s.value, false);
                if (e && e.value) $wire.set('endDate', e.value, false);
                var t = document.getElementById('cs-type');
                if (t) $wire.set('type', t.value, false);
                $wire.call('applyFilter');
            };

            // Reset: the server chose new dates — reflect them in the pickers.
            $wire.on('statement-dates-reset', function (event) {
                var s = document.getElementById('cs-start-date');
                var e = document.getElementById('cs-end-date');
                if (s && s._flatpickr) s._flatpickr.setDate(event.startDate, false);
                if (e && e._flatpickr) e._flatpickr.setDate(event.endDate, false);
                if (csCust && csCust.tomselect) { csCust.tomselect.setValue(event.customer || '', true); }
                if (csType && csType.tomselect) { csType.tomselect.setValue('all', true); }
                var ps = document.getElementById('period-cs-start-date');
                if (ps && ps.tomselect) { ps.tomselect.setValue('custom', true); ['cs-start-date', 'cs-end-date'].forEach(function (id) { var el = document.getElementById(id); if (el) { el.disabled = false; if (el._flatpickr && el._flatpickr.altInput) el._flatpickr.altInput.disabled = false; } }); }
            });

            window.csExportPdf = function (e) {
                e.preventDefault();
                var area = document.getElementById('statement-print');
                if (!area) {
                    alert("{{ __('Please select a customer first.') }}");
                    return;
                }
                var clone = area.cloneNode(true);
                clone.classList.remove('d-none');
                clone.style.padding = '10px';
                var opt = {
                    margin: 0.4,
                    filename: area.dataset.pdfFilename || 'CustomerStatement.pdf',
                    html2canvas: { scale: 2, useCORS: true },
                    jsPDF: { unit: 'in', format: 'a4', orientation: 'portrait' },
                    pagebreak: { mode: ['avoid-all', 'css'] }
                };
                html2pdf().set(opt).from(clone).save();
            };
        })();
    </script>
    @endscript

    <style>
        :root {
            --bs-primary: #0ea5e9;
            --bs-primary-hover: #0369a1;
            --slate-900: #0f172a;
            /* same indigo as the Customer Aging report, also for Bootstrap's own primary utilities */
            --bs-primary-rgb: 14, 165, 233;
            --bs-primary-text-emphasis: #0369a1;
            --bs-primary-bg-subtle: #e0f2fe;
            --bs-primary-border-subtle: #bae6fd;
        }
        .border-primary { border-color: #0ea5e9 !important; }
        .border-primary-subtle { border-color: #bae6fd !important; }
        .text-primary-emphasis { color: #0369a1 !important; }

        .btn-primary { background-color: #0ea5e9; border-color: #0ea5e9; }
        .btn-primary:hover { background-color: #0369a1; }
        .text-primary { color: var(--bs-primary) !important; }
        .bg-primary-subtle { background-color: #e0f2fe !important; }

        .avatar-ui {
            width: 56px; height: 56px; background: #e0f2fe; color: var(--bs-primary);
            display: flex; align-items: center; justify-content: center;
            border-radius: 12px; font-weight: 800; font-size: 1.5rem;
        }

        .ls-1 { letter-spacing: 0.05em; }
        .x-small { font-size: 0.7rem; text-transform: uppercase; }
        .tabular-nums { font-variant-numeric: tabular-nums; }
        .bg-light-blue { background-color: #f8faff; }
        .space-y-3 > * + * { margin-top: 0.75rem; }
        .cs-date-col { width: 120px; }
        .cs-date-col input { font-size: .875rem; }
        .cs-skel { display: none; }
        body.cs-busy .cs-skel { display: block; }
        body.cs-busy .cs-content { display: none; }
        .cs-card { background: #fff; border-radius: .6rem; padding: 1rem; box-shadow: 0 1px 4px rgba(0,0,0,.18); }
        .cs-sk { background: linear-gradient(90deg, #ececec 25%, #dedede 50%, #ececec 75%); background-size: 300% 100%; animation: cs-shimmer 1.4s linear infinite; }
        .cs-sk-sq { width: 107px; height: 107px; flex: none; }
        .cs-sk-bar { height: 22px; }
        @keyframes cs-shimmer { 0% { background-position: 100% 50%; } 100% { background-position: 0 50%; } }
        .cs-stat { background: #f8faff; border-radius: .6rem; padding: .5rem .75rem; display: flex; flex-direction: column; }
        .cs-stat span { font-size: .72rem; color: #6c757d; text-transform: uppercase; font-weight: 600; }
        .cs-stat-main { background: #e0f2fe; }
        .cs-bar { height: 6px; border-radius: 3px; background: #e9ecef; overflow: hidden; margin: .3rem 0; }
        .cs-bar i { display: block; height: 100%; }
        #statement-area .d-grid { grid-template-columns: repeat(auto-fit, minmax(170px, max-content)); justify-content: end; }

        .card { border-radius: 1rem; }
        .form-control:focus, .form-select:focus {
            box-shadow: 0 0 0 0.25rem rgba(14, 165, 233, 0.1);
            border-color: var(--bs-primary);
        }

        /* Bank-statement layout (print + PDF export). Styles live outside
           @media print so html2pdf can render the same markup.
           Deliberately restrained: black/grey text, one dark navy accent, no coloured amounts —
           this document goes to the customer. */
        #statement-print {
            --ink: #111827; --muted: #6b7280; --line: #d1d5db; --accent: #1f2d4d;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 11px;
            line-height: 1.5;
            color: var(--ink);
            background: #fff;
            -webkit-print-color-adjust: exact; print-color-adjust: exact;
        }
        #statement-print table { width: 100%; border-collapse: collapse; }
        #statement-print .text-end { text-align: right; }
        #statement-print .text-center { text-align: center; }
        #statement-print .stmt-band { display: flex; justify-content: space-between; gap: 16px; padding: 12px 16px; background: #f1f4f9; border-bottom: 3px solid var(--accent); border-radius: 6px 6px 0 0; }
        #statement-print .stmt-band-right { text-align: right; }
        #statement-print .stmt-band-right { text-align: right; max-width: 48%; }
        #statement-print .stmt-band .stmt-holder-label { font-size: 9px; letter-spacing: .1em; text-transform: uppercase; color: var(--muted); }
        #statement-print .stmt-band .stmt-holder-name { font-size: 13px; font-weight: 700; color: var(--ink); }
        #statement-print .stmt-band .stmt-holder-name span { font-weight: 400; color: var(--muted); font-size: 11px; }
        #statement-print .stmt-band .stmt-sub { color: var(--muted); }
        #statement-print .stmt-band-left .stmt-sub { color: var(--muted); }
        #statement-print .stmt-company { font-size: 17px; font-weight: 700; color: var(--accent); }
        #statement-print .stmt-head { text-align: center; margin-bottom: 10px; }
        #statement-print .stmt-period { font-size: 11px; color: var(--muted); margin-top: 2px; }
        #statement-print .stmt-title { font-size: 15px; font-weight: 700; letter-spacing: .08em; color: var(--accent); }
        #statement-print .stmt-sub { font-size: 10px; color: var(--muted); }
        #statement-print .stmt-strong { font-weight: 700; }
        #statement-print .stmt-holder { padding: 10px 0 8px; }
        #statement-print .stmt-holder-label { font-size: 9px; letter-spacing: .1em; text-transform: uppercase; color: var(--muted); }
        #statement-print .stmt-holder-name { font-size: 13px; font-weight: 700; }
        #statement-print .stmt-holder-name span { font-weight: 400; color: var(--muted); font-size: 11px; }
        #statement-print .stmt-holder-line { font-size: 10px; color: var(--muted); }
        #statement-print .stmt-cards { display: flex; margin: 6px 0 14px; border: 1px solid var(--line); }
        #statement-print .stmt-cards-2 { margin-top: -6px; }
        #statement-print .stmt-card-note { font-size: 8.5px; color: var(--muted); font-style: italic; min-height: 11px; }
        #statement-print .stmt-age { margin: 0 0 14px; }
        #statement-print .stmt-age-title { font-size: 9px; letter-spacing: .1em; text-transform: uppercase; color: var(--muted); font-weight: 700; margin-bottom: 3px; }
        #statement-print .stmt-age-row { display: flex; border: 1px solid var(--line); }
        #statement-print .stmt-age-row > div { flex: 1; padding: 5px 8px; text-align: center; border-right: 1px solid var(--line); }
        #statement-print .stmt-age-row > div:last-child { border-right: 0; }
        #statement-print .stmt-age-row span { display: block; font-size: 8.5px; text-transform: uppercase; color: var(--muted); letter-spacing: .04em; }
        #statement-print .stmt-age-row b { font-size: 11px; }
        #statement-print .stmt-age-total { background: #f1f4f9; }
        #statement-print .stmt-card { flex: 1; padding: 7px 12px; border-right: 1px solid var(--line); border-top: 3px solid #cbd5e1; }
        #statement-print .stmt-card:last-child { border-right: 0; background: #eaeff7; border-top-color: var(--accent); }
        #statement-print .stmt-card-label { font-size: 9px; text-transform: uppercase; letter-spacing: .06em; color: var(--muted); }
        #statement-print .stmt-card-value { font-size: 13px; font-weight: 700; }
        #statement-print .stmt-table { margin-top: 4px; }
        #statement-print .stmt-table th {
            padding: 7px 8px;
            font-size: 9.5px;
            letter-spacing: .05em;
            text-transform: uppercase;
            text-align: left;
            color: #ffffff;
            background: var(--accent);
            border: 0;
        }
        #statement-print .stmt-table th.text-end { text-align: right; }
        #statement-print .stmt-table td { border: 0; border-bottom: 1px solid #e5e7eb; padding: 6px 8px; vertical-align: top; }
        #statement-print .stmt-table tbody tr:nth-child(even) td { background: #f8fafc; }
        #statement-print .stmt-table tr.stmt-bf td { font-weight: 700; background: #fafafa; border-bottom: 1px solid var(--line); }
        #statement-print .stmt-table td:first-child { white-space: nowrap; }
        #statement-print .stmt-bal { font-weight: 700; }
        #statement-print .stmt-table tfoot td { font-weight: 700; padding: 7px 8px; border-top: 2px solid var(--accent); border-bottom: 2px solid var(--accent); background: #eaeff7; }
        #statement-print .stmt-footnote { margin-top: 12px; font-size: 9px; color: var(--muted); font-style: italic; }
        #statement-print .stmt-signatures { margin-top: 34px; font-size: 10px; color: #374151; }
        #statement-print .stmt-meta td { vertical-align: top; padding: 2px 0; }

        @media print {
            @page { size: A4 portrait; margin: 12mm; }
            body { background: white !important; }
            body, html { overflow: visible !important; height: auto !important; }
            .d-print-none, .inline-page-title { display: none !important; }
            .statement-wrapper { padding: 0 !important; background: white !important; }
            .container-fluid { padding: 0 !important; }
            #statement-print .stmt-table thead { display: table-header-group; }
            #statement-print .stmt-table tr { page-break-inside: avoid; }
        }
    </style>
</div>
