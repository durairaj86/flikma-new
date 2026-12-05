@section('extra-js', 'payment')
@section('js', 'supplier_statement')
@section('page-title', __('Supplier Statement'))
@section('page-subtitle', __('Manage and track supplier account transaction history'))
@section('hide-topbar', true)

<div class="statement-wrapper min-vh-100 bg-light pb-4">
    <div class="container-fluid px-3">
        <style>
        .cs-date-col { width: 120px; }
        .cs-date-col input { font-size: .875rem; }
        .cs-stat { background: #fff8f1; border-radius: .6rem; padding: .5rem .75rem; display: flex; flex-direction: column; }
        .cs-stat span { font-size: .72rem; color: #6c757d; text-transform: uppercase; font-weight: 600; }
        .cs-stat-main { background: #ffedd5; }
        .cs-bar { height: 6px; border-radius: 3px; background: #e9ecef; overflow: hidden; margin: .3rem 0; }
        .cs-bar i { display: block; height: 100%; }
        #statement-area .d-grid { grid-template-columns: repeat(auto-fit, minmax(170px, max-content)); justify-content: end; }
            .rpt-title { display: none; }
            body:not(.has-top-header) .rpt-title { display: block; }
        </style>
        <div class="d-flex align-items-center justify-content-between gap-2 flex-wrap pt-2 pb-2 d-print-none">
            <div class="rpt-title">
                <h4 class="fw-bold text-dark mb-0">@yield('page-title')</h4>
                @hasSection('page-subtitle')<div class="text-muted small mt-1">@yield('page-subtitle')</div>@endif
            </div>
            <div class="btn-group shadow-sm ms-auto position-relative">
                                <button class="btn btn-white border border-end-0" onclick="window.print()">
                                    <i class="bi bi-printer me-2"></i>{{ __('Print') }}
                                </button>
                                <div class="btn-group position-relative" x-data="{ open: false, pos: '', toggle() { this.open = !this.open; if (this.open) { const r = this.$refs.btn.getBoundingClientRect(); this.pos = 'position:fixed;left:auto;bottom:auto;right:' + (window.innerWidth - r.right) + 'px;top:' + (r.bottom + 4) + 'px;'; } } }" @click.outside="open = false" @keydown.escape.window="open = false" @scroll.window="open = false" @resize.window="open = false">
                                    <button type="button" class="btn btn-white border dropdown-toggle" x-ref="btn" @click="toggle()" :aria-expanded="open">
                                        <i class="bi bi-download me-2"></i>{{ __('Export') }}
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end border-0 shadow" :class="{ show: open }" x-cloak :style="pos" @click="open = false">
                                        <li><a class="dropdown-item py-2" href="#" onclick="ssExportPdf(event)"><i class="bi bi-file-pdf text-danger me-2"></i>{{ __('PDF Document') }}</a></li>
                                        <li><a class="dropdown-item py-2" href="#" wire:click.prevent="exportExcel"><i class="bi bi-file-excel text-success me-2"></i>{{ __('Excel Sheet') }}</a></li>
                                    </ul>
                                </div>
                            </div>
        </div>

                <div class="card border-0 shadow-sm mb-4 d-print-none">
            <div class="card-body p-4">
                <div class="row g-3 align-items-end">
                    <div class="col-lg-4 col-xl-2 col-xxl-3" id="ss-supplier-wrap" wire:ignore>
                        <label class="form-label small fw-bold text-uppercase text-muted ls-1">{{ __('Supplier') }}</label>
                        <x-common.suppliers wire:model.live="supplierId" id="ss-supplier" name="ss-supplier"
                                            :value="$supplierId ? [(int) $supplierId] : null"
                                            :suppliers="\App\Models\Supplier\Supplier::orderBy('name_en')->get()"
                                            placeholder="{{ __('Select a supplier...') }}"></x-common.suppliers>
                    </div>
                    <div class="col-lg-2 col-md-4" wire:ignore>
                        <label class="form-label small fw-bold text-uppercase text-muted ls-1">{{ __('Period') }}</label>
                        <x-common.period from="ss-start-date" to="ss-end-date" />
                    </div>
                    <div class="col-6 col-md-auto cs-date-col">
                        <label class="form-label small fw-bold text-uppercase text-muted ls-1">{{ __('From Date') }}</label>
                        <div wire:ignore>
                            <input type="text" id="ss-start-date" class="form-control bg-light border-0 py-2" placeholder="dd-mm-yyyy" value="{{ $startDate }}" />
                        </div>
                    </div>
                    <div class="col-6 col-md-auto cs-date-col">
                        <label class="form-label small fw-bold text-uppercase text-muted ls-1">{{ __('To Date') }}</label>
                        <div wire:ignore>
                            <input type="text" id="ss-end-date" class="form-control bg-light border-0 py-2" placeholder="dd-mm-yyyy" value="{{ $endDate }}" />
                        </div>
                    </div>
                    <div class="col-lg-2 col-md-4" id="ss-type-wrap" wire:ignore>
                        <label class="form-label small fw-bold text-uppercase text-muted ls-1">{{ __('Transaction Type') }}</label>
                        <select id="ss-type" class="tom-select avoid-filter">
                            @foreach(['all' => __('All'), 'invoice' => __('Invoices'), 'debit_note' => __('Debit Notes'), 'payment' => __('Payments Made'), 'other' => __('Opening / Journal / Other')] as $val => $label)
                                <option value="{{ $val }}" @selected($typeFilter === $val)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-auto">
                        <button type="button" class="btn btn-supplier fw-bold py-2 shadow-sm" onclick="ssApplyFilter()" wire:loading.attr="disabled">
                            <i class="bi bi-filter-left me-2"></i>
                            <span wire:loading.remove>{{ __('Generate') }}</span>
                            <span wire:loading><span class="spinner-border spinner-border-sm me-1"></span>{{ __('Loading...') }}</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <x-common.loading-skeleton />
        <div class="cs-content">
        @if($supplier)
            <div class="d-print-none" id="statement-area">
                @php
                    $ins = $supplier->insight;
                    $cur = $company->base_currency ?? 'SAR';
                    $limit = (float) $supplier->credit_limit;
                    $usedPct = $limit > 0 ? round(max($closingBalance, 0) / $limit * 100) : 0;
                    $address = implode(', ', array_filter([$supplier->address1_en, $supplier->city_en]));
                @endphp
                <div class="card border-0 shadow-sm mb-4">
                    <div class="card-body p-4">
                        <div class="row g-4 align-items-start">
                            <div class="col-xl-4">
                                <div class="d-flex gap-3 align-items-start">
                                    <div class="avatar-ui flex-shrink-0">{{ mb_substr($supplier->name_en, 0, 1) }}</div>
                                    <div class="min-w-0">
                                        <h5 class="fw-bold mb-0">{{ $supplier->name_en }}</h5>
                                        <code class="text-supplier small fw-bold">{{ $supplier->row_no }}</code>
                                        @if($supplier->contact_person)<div class="small fw-medium mt-2">{{ $supplier->contact_person }}</div>@endif
                                        @if($supplier->email)<div class="d-flex align-items-center gap-2 small text-muted"><i class="bi bi-envelope text-supplier"></i><span>{{ $supplier->email }}</span></div>@endif
                                        @if($supplier->phone)<div class="d-flex align-items-center gap-2 small text-muted"><i class="bi bi-telephone text-supplier"></i><span>{{ $supplier->phone }}</span></div>@endif
                                        @if($address)<div class="d-flex align-items-center gap-2 small text-muted"><i class="bi bi-geo-alt text-supplier"></i><span>{{ $address }}</span></div>@endif
                                        <div class="d-flex flex-wrap gap-2 mt-2">
                                            @if($supplier->currency)<span class="badge bg-light text-secondary border fw-normal">{{ $supplier->currency }}</span>@endif
                                            @if($supplier->vat_number)<span class="badge bg-light text-secondary border fw-normal">{{ __('VAT #') }} {{ $supplier->vat_number }}</span>@endif
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="col-md-6 col-xl-4">
                                <div class="row g-2 text-center">
                                    <div class="col-6"><div class="cs-stat"><span>{{ __('Opening:') }}</span><b class="tabular-nums">{{ number_format($openingBalance, 2) }}</b></div></div>
                                    <div class="col-6"><div class="cs-stat"><span>{{ __('Invoiced (+):') }}</span><b class="tabular-nums text-supplier">{{ number_format($invoicedAmount, 2) }}</b></div></div>
                                    <div class="col-6"><div class="cs-stat"><span>{{ __('Paid (-):') }}</span><b class="tabular-nums text-success">{{ number_format($paidAmount, 2) }}</b></div></div>
                                    <div class="col-6"><div class="cs-stat cs-stat-main"><span>{{ __('Current Balance') }} ({{ $cur }})</span><b class="tabular-nums text-supplier fs-5">{{ number_format($closingBalance, 2) }}</b></div></div>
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
                                @if($supplier->credit_days)<div class="small text-muted">{{ $supplier->credit_days }} {{ __('Days') }}</div>@endif
                                <div class="d-flex justify-content-between small mt-2"><span class="text-muted">{{ __('Overdue') }}</span><b class="tabular-nums {{ $ins['overdue'] > 0 ? 'text-danger' : '' }}">{{ number_format($ins['overdue'], 2) }}</b></div>
                                <div class="d-flex justify-content-between small"><span class="text-muted">{{ __('Advance') }}</span><b class="tabular-nums {{ $ins['advance'] > 0 ? 'text-success' : '' }}">{{ number_format($ins['advance'], 2) }}</b></div>
                                <div class="d-flex justify-content-between small">
                                    <span class="text-muted">{{ __('Last payment') }}</span>
                                    <b>@if($ins['last_payment']){{ $ins['last_payment']['date'] }} &middot; {{ number_format($ins['last_payment']['amount'], 2) }}@else — @endif</b>
                                </div>
                            </div>
                        </div>

                        <div class="border-top mt-4 pt-3">
                            <div class="small text-muted text-uppercase fw-bold mb-2">{{ __('Open bills by age') }} <span class="fw-normal">({{ __('Open invoices') }}: {{ $ins['open_count'] }})</span></div>
                            <div class="row g-2 text-center">
                                @foreach(['current' => __('Not due'), 'd30' => '1-30 '.__('days'), 'd60' => '31-60 '.__('days'), 'd90' => '61-90 '.__('days'), 'over90' => '90+ '.__('days')] as $k => $label)
                                    <div class="col"><div class="cs-stat"><span>{{ $label }}</span><b class="tabular-nums {{ $k !== 'current' && $ins['buckets'][$k] > 0 ? 'text-danger' : '' }}">{{ number_format($ins['buckets'][$k], 2) }}</b></div></div>
                                @endforeach
                            </div>
                        </div>
                        @include('livewire.report.finance._statement-actions', ['kind' => 'supplier', 'partyId' => $supplier->id,
                            'partyName' => $supplier->name_en, 'partyEmail' => $supplier->email, 'printArea' => 'supplier-statement-print',
                            'balance' => $closingBalance, 'periodFrom' => $startDate, 'periodTo' => $endDate])
                    </div>
                </div>

                <div class="card border-0 shadow-sm overflow-hidden">
                    <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <h6 class="mb-0 fw-bold flex-grow-1"><i class="bi bi-journal-text me-2 text-supplier"></i>{{ __('Transaction Ledger') }}</h6>
                        <div class="d-flex align-items-center gap-2 ms-auto flex-shrink-0">
                            <span class="badge bg-light text-dark border px-3 py-2">
                                {{ __('Period:') }} @if($startDate === '2000-01-01' && $endDate === '2099-12-31'){{ __('All transactions') }}@else{{ \Carbon\Carbon::parse($startDate)->translatedFormat('d M Y') }} &mdash; {{ \Carbon\Carbon::parse($endDate)->translatedFormat('d M Y') }}@endif
                            </span>
                            <span class="badge bg-supplier-subtle text-supplier border border-supplier-subtle px-3 py-2">{{ __('Currency:') }} {{ $company->base_currency ?? 'SAR' }}</span>
                            @if($typeFilter !== 'all')
                                <span class="badge bg-warning-subtle text-warning-emphasis border px-3 py-2" title="{{ __('Print, PDF, Excel and email always carry the full statement.') }}"><i class="bi bi-funnel me-1"></i>{{ ['invoice' => __('Invoices'), 'debit_note' => __('Debit Notes'), 'payment' => __('Payments Made'), 'other' => __('Opening / Journal / Other')][$typeFilter] ?? '' }}</span>
                            @endif
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead>
                            <tr class="bg-light text-muted small text-uppercase fw-bold ls-1">
                                <th class="ps-4 border-0">{{ __('Date') }}</th>
                                <th class="border-0">{{ __('Voucher No') }}</th>
                                <th class="border-0">{{ __('Description') }}</th>
                                <th class="border-0">{{ __('FCY Amount') }}</th>
                                <th class="text-end border-0">{{ __('Credit (owed)') }}</th>
                                <th class="text-end border-0">{{ __('Debit (paid / adjusted)') }}</th>
                                <th class="text-end pe-4 border-0">{{ __('Balance') }}</th>
                            </tr>
                            </thead>
                            <tbody class="border-top-0">
                            @php $filtered = $typeFilter !== 'all'; @endphp
                            <tr class="bg-light-orange fw-bold">
                                <td class="ps-4 py-3" colspan="3">{{ __('Balance Brought Forward') }}</td>
                                <td class="text-end"></td>
                                <td class="text-end"></td>
                                <td class="text-end"></td>
                                <td class="text-end pe-4 tabular-nums">{{ number_format($openingBalance, 2) }}</td>
                            </tr>

                            @forelse($ledger as $txn)
                                <tr wire:key="txn-{{ $loop->index }}">
                                    <td class="ps-4 small text-muted text-nowrap">{{ \Carbon\Carbon::parse($txn->reference_date)->translatedFormat('d M Y') }}</td>
                                    <td>
                                        <span class="fw-medium d-block">{{ $txn->voucher_no }}</span>
                                        <span class="x-small text-muted uppercase">{{ __($this->voucherTypeLabel($txn->voucher_type)) }}</span>
                                    </td>
                                    <td class="small">{{ $txn->description }}</td>
                                    <td class="small">
                                        @if($txn->fcy_amount !== null)
                                            <span class="fw-medium d-block">{{ $txn->currency }} {{ number_format($txn->fcy_amount, 2) }}</span>
                                            <span class="x-small text-muted">{{ $company->base_currency ?? 'SAR' }} {{ number_format($txn->exchange_rate, 4) }}</span>
                                        @else
                                            <span class="text-muted">—</span>
                                        @endif
                                    </td>
                                    <td class="text-end tabular-nums text-supplier">{{ (float)$txn->base_credit > 0 ? number_format((float)$txn->base_credit, 2) : '—' }}</td>
                                    <td class="text-end tabular-nums text-success">{{ (float)$txn->base_debit > 0 ? number_format((float)$txn->base_debit, 2) : '—' }}</td>
                                    <td class="text-end pe-4 fw-bold tabular-nums">{{ $filtered ? '—' : number_format((float)$txn->balance, 2) }}</td>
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
                                <td class="text-end tabular-nums text-supplier">{{ number_format($ledgerCredit, 2) }}</td>
                                <td class="text-end tabular-nums text-success">{{ number_format($ledgerDebit, 2) }}</td>
                                <td class="text-end pe-4 text-supplier fs-5 tabular-nums">{{ $filtered ? '—' : number_format($closingBalance, 2) }}</td>
                            </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>

                <div class="mt-4 p-3 bg-white border rounded shadow-sm">
                    <div class="row text-center text-muted x-small">
                        <div class="col-md-4">{{ __('Prepared By:') }} _________________</div>
                        <div class="col-md-4">{{ __('Verified By:') }} _________________</div>
                        <div class="col-md-4">{{ __('Supplier Signature:') }} _________________</div>
                    </div>
                </div>
            </div>

            {{-- Bank-statement style layout: used for Print and PDF export only --}}
            <div id="supplier-statement-print" class="stmt-print d-none d-print-block"
                 data-pdf-filename="SupplierStatement-{{ $supplier->row_no }}-{{ $startDate }}_{{ $endDate }}.pdf">

                <div class="stmt-head">
                    <div class="stmt-title">{{ __('SUPPLIER STATEMENT OF ACCOUNT') }}</div>
                    <div class="stmt-period">{{ __('Period:') }} @if($startDate === '2000-01-01' && $endDate === '2099-12-31'){{ __('All transactions') }}@else{{ \Carbon\Carbon::parse($startDate)->format('d-m-Y') }} {{ __('to') }} {{ \Carbon\Carbon::parse($endDate)->format('d-m-Y') }}@endif</div>
                    <div class="stmt-period">{{ __('Currency:') }} {{ $company->base_currency ?? 'SAR' }} &nbsp;|&nbsp; {{ __('Generated:') }} {{ now()->format('d-m-Y H:i') }}</div>
                </div>

                <div class="stmt-band">
                    <div class="stmt-band-left">
                        <div class="stmt-company">{{ $company->name ?? config('app.name') }}</div>
                        <div class="stmt-sub">
                            @if(!empty($company->phone)) {{ __('Phone:') }} {{ $company->phone }} @endif
                            @if(!empty($company->email)) &nbsp;|&nbsp; {{ $company->email }} @endif
                        </div>
                        @if(!empty($company->vat_number))
                            <div class="stmt-sub">{{ __('VAT No:') }} {{ $company->vat_number }}</div>
                        @endif
                    </div>
                    <div class="stmt-band-right">
                        <div class="stmt-holder-label">{{ __('Supplier') }}</div>
                        <div class="stmt-holder-name">{{ $supplier->name_en }} <span>({{ $supplier->row_no }})</span></div>
                        <div class="stmt-sub">
                            @if($supplier->email) {{ $supplier->email }} @endif
                            @if($supplier->phone) &nbsp;|&nbsp; {{ $supplier->phone }} @endif
                        </div>
                    </div>
                </div>

                <div class="stmt-cards">
                    <div class="stmt-card"><div class="stmt-card-label">{{ __('Opening Balance') }}</div><div class="stmt-card-value">{{ number_format($openingBalance, 2) }}</div></div>
                    <div class="stmt-card"><div class="stmt-card-label">{{ __('Invoiced (+)') }}</div><div class="stmt-card-value">{{ number_format($invoicedAmount, 2) }}</div></div>
                    <div class="stmt-card"><div class="stmt-card-label">{{ __('Paid (-)') }}</div><div class="stmt-card-value">{{ number_format($paidAmount, 2) }}</div></div>
                    <div class="stmt-card"><div class="stmt-card-label">{{ __('Closing Balance') }}</div><div class="stmt-card-value">{{ number_format($closingBalance, 2) }}</div></div>
                </div>

                <table class="stmt-table">
                    <thead>
                    <tr>
                        <th style="width: 12%;">{{ __('Date') }}</th>
                        <th style="width: 12%;">{{ __('Voucher No') }}</th>
                        <th style="width: 12%;">{{ __('Type') }}</th>
                        <th>{{ __('Description') }}</th>
                        <th style="width: 13%;">{{ __('FCY Amount') }}</th>
                        <th class="text-end" style="width: 12%;">{{ __('Credit (owed)') }}</th>
                        <th class="text-end" style="width: 12%;">{{ __('Debit (paid / adjusted)') }}</th>
                        <th class="text-end" style="width: 13%;">{{ __('Balance') }}</th>
                    </tr>
                    </thead>
                    <tbody>
                    <tr class="stmt-strong stmt-bf">
                        <td colspan="7">{{ __('Balance Brought Forward') }}</td>
                        <td class="text-end">{{ number_format($openingBalance, 2) }}</td>
                    </tr>
                    @forelse($transactions as $txn)
                        <tr>
                            <td>{{ \Carbon\Carbon::parse($txn->reference_date)->translatedFormat('d M Y') }}</td>
                            <td>{{ $txn->voucher_no }}</td>
                            <td>{{ $this->voucherTypeLabel($txn->voucher_type) }}</td>
                            <td>{{ $txn->description }}</td>
                            <td>
                                @if($txn->fcy_amount !== null)
                                    {{ $txn->currency }} {{ number_format($txn->fcy_amount, 2) }}<br>
                                    <span style="font-size:10px;color:#666;">{{ $company->base_currency ?? 'SAR' }} {{ number_format($txn->exchange_rate, 4) }}</span>
                                @endif
                            </td>
                            <td class="text-end">{{ (float)$txn->base_credit > 0 ? number_format((float)$txn->base_credit, 2) : '' }}</td>
                            <td class="text-end">{{ (float)$txn->base_debit > 0 ? number_format((float)$txn->base_debit, 2) : '' }}</td>
                            <td class="text-end stmt-bal">{{ number_format((float)$txn->balance, 2) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center">{{ __('No transactions found for the selected period.') }}</td>
                        </tr>
                    @endforelse
                    </tbody>
                    <tfoot>
                    <tr class="stmt-strong">
                        <td colspan="4">{{ __('Closing Totals') }}</td>
                        <td class="text-end"></td>
                        <td class="text-end">{{ number_format($invoicedAmount, 2) }}</td>
                        <td class="text-end">{{ number_format($paidAmount, 2) }}</td>
                        <td class="text-end">{{ number_format($closingBalance, 2) }}</td>
                    </tr>
                    </tfoot>
                </table>

                <div class="stmt-footnote">
                    {{ __('This is a system generated statement. Please report any discrepancy within 15 days of receipt.') }}
                </div>

                <table class="stmt-meta stmt-signatures">
                    <tr>
                        <td>{{ __('Prepared By:') }} _________________</td>
                        <td class="text-center">{{ __('Verified By:') }} _________________</td>
                        <td class="text-end">{{ __('Supplier Signature:') }} _________________</td>
                    </tr>
                </table>
            </div>
        @else
            <div class="card border-0 shadow-sm text-center py-5">
                <div class="card-body">
                    <div class="bg-light rounded-circle p-4 d-inline-block mb-3">
                        <i class="bi bi-building h1 text-muted"></i>
                    </div>
                    <h5 class="fw-bold">{{ __('No Supplier Selected') }}</h5>
                    <p class="text-muted mx-auto" style="max-width: 300px;">{{ __('Please use the filters above to select a supplier and date range to view the statement.') }}</p>
                </div>
            </div>
        @endif
        </div>
    </div>

    @script
    <script>
        (function () {
            function initFlatpickr() {
                [['ss-start-date', 'startDate'], ['ss-end-date', 'endDate']].forEach(function (pair) {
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

            // Generate: push whatever is in the pickers, then run the filter in one request.
            window.ssApplyFilter = function () {
                var s = document.getElementById('ss-start-date');
                var e = document.getElementById('ss-end-date');
                if (s && s.value) $wire.set('startDate', s.value, false);
                if (e && e.value) $wire.set('endDate', e.value, false);
                var t = document.getElementById('ss-type');
                if (t) $wire.set('type', t.value, false);
                $wire.call('applyFilter');
            };

            // Supplier picker: shared tom-select component, wire:ignore'd so Livewire commits can't wipe it.
            if (window.initPeriodFilters) window.initPeriodFilters();
            var ssType = document.getElementById('ss-type');
            if (ssType && !ssType.tomselect) { initTomSelectForm($('#ss-type-wrap')); }
            var ssSup = document.getElementById('ss-supplier');
            if (ssSup && !ssSup.tomselect) { initTomSelectForm($('#ss-supplier-wrap')); }

            // Reset: the server chose new dates/supplier — reflect them in the pickers.
            $wire.on('statement-dates-reset', function (event) {
                var s = document.getElementById('ss-start-date');
                var e = document.getElementById('ss-end-date');
                if (s && s._flatpickr) s._flatpickr.setDate(event.startDate, false);
                if (e && e._flatpickr) e._flatpickr.setDate(event.endDate, false);
                if (ssSup && ssSup.tomselect) { ssSup.tomselect.setValue(event.supplier || '', true); }
            });

            window.ssExportPdf = function (e) {
                e.preventDefault();
                var area = document.getElementById('supplier-statement-print');
                if (!area) {
                    alert("{{ __('Please select a supplier first.') }}");
                    return;
                }
                var clone = area.cloneNode(true);
                clone.classList.remove('d-none');
                clone.style.padding = '10px';
                var opt = {
                    margin: 0.4,
                    filename: area.dataset.pdfFilename || 'SupplierStatement.pdf',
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
            --supplier-primary: #d97706;
            --supplier-dark: #92400e;
            --supplier-light: #fffbeb;
            --slate-900: #0f172a;
        }

        .btn-supplier { background-color: var(--supplier-primary); border-color: var(--supplier-primary); color: #fff; }
        .btn-supplier:hover { background-color: #b45309; border-color: #b45309; color: #fff; }
        .text-supplier { color: var(--supplier-primary) !important; }
        .bg-supplier-subtle { background-color: #fef3c7 !important; }
        .border-supplier-subtle { border-color: #fde68a !important; }

        .avatar-ui {
            width: 56px; height: 56px; background: #fef3c7; color: var(--supplier-primary);
            display: flex; align-items: center; justify-content: center;
            border-radius: 12px; font-weight: 800; font-size: 1.5rem;
        }

        .ls-1 { letter-spacing: 0.05em; }
        .x-small { font-size: 0.7rem; text-transform: uppercase; }
        .tabular-nums { font-variant-numeric: tabular-nums; }
        .bg-light-orange { background-color: #fffbeb; }
        .space-y-3 > * + * { margin-top: 0.75rem; }

        .card { border-radius: 1rem; }
        .form-control:focus, .form-select:focus {
            box-shadow: 0 0 0 0.25rem rgba(217, 119, 6, 0.1);
            border-color: var(--supplier-primary);
        }

        /* Bank-statement layout (print + PDF export). Styles live outside
           @media print so html2pdf can render the same markup.
           Deliberately restrained: black/grey text, one dark navy accent, no coloured amounts —
           this document goes to the customer. */
        #supplier-statement-print {
            --ink: #111827; --muted: #6b7280; --line: #d1d5db; --accent: #1f2d4d;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 11px;
            line-height: 1.5;
            color: var(--ink);
            background: #fff;
            -webkit-print-color-adjust: exact; print-color-adjust: exact;
        }
        #supplier-statement-print table { width: 100%; border-collapse: collapse; }
        #supplier-statement-print .text-end { text-align: right; }
        #supplier-statement-print .text-center { text-align: center; }
        #supplier-statement-print .stmt-band { display: flex; justify-content: space-between; gap: 16px; padding: 12px 16px; background: #f1f4f9; border-bottom: 3px solid var(--accent); border-radius: 6px 6px 0 0; }
        #supplier-statement-print .stmt-band-right { text-align: right; }
        #supplier-statement-print .stmt-band-right { text-align: right; max-width: 48%; }
        #supplier-statement-print .stmt-band .stmt-holder-label { font-size: 9px; letter-spacing: .1em; text-transform: uppercase; color: var(--muted); }
        #supplier-statement-print .stmt-band .stmt-holder-name { font-size: 13px; font-weight: 700; color: var(--ink); }
        #supplier-statement-print .stmt-band .stmt-holder-name span { font-weight: 400; color: var(--muted); font-size: 11px; }
        #supplier-statement-print .stmt-band .stmt-sub { color: var(--muted); }
        #supplier-statement-print .stmt-band-left .stmt-sub { color: var(--muted); }
        #supplier-statement-print .stmt-company { font-size: 17px; font-weight: 700; color: var(--accent); }
        #supplier-statement-print .stmt-head { text-align: center; margin-bottom: 10px; }
        #supplier-statement-print .stmt-period { font-size: 11px; color: var(--muted); margin-top: 2px; }
        #supplier-statement-print .stmt-title { font-size: 15px; font-weight: 700; letter-spacing: .08em; color: var(--accent); }
        #supplier-statement-print .stmt-sub { font-size: 10px; color: var(--muted); }
        #supplier-statement-print .stmt-strong { font-weight: 700; }
        #supplier-statement-print .stmt-holder { padding: 10px 0 8px; }
        #supplier-statement-print .stmt-holder-label { font-size: 9px; letter-spacing: .1em; text-transform: uppercase; color: var(--muted); }
        #supplier-statement-print .stmt-holder-name { font-size: 13px; font-weight: 700; }
        #supplier-statement-print .stmt-holder-name span { font-weight: 400; color: var(--muted); font-size: 11px; }
        #supplier-statement-print .stmt-holder-line { font-size: 10px; color: var(--muted); }
        #supplier-statement-print .stmt-cards { display: flex; margin: 6px 0 14px; border: 1px solid var(--line); }
        #supplier-statement-print .stmt-card { flex: 1; padding: 7px 12px; border-right: 1px solid var(--line); border-top: 3px solid #cbd5e1; }
        #supplier-statement-print .stmt-card:last-child { border-right: 0; background: #eaeff7; border-top-color: var(--accent); }
        #supplier-statement-print .stmt-card-label { font-size: 9px; text-transform: uppercase; letter-spacing: .06em; color: var(--muted); }
        #supplier-statement-print .stmt-card-value { font-size: 13px; font-weight: 700; }
        #supplier-statement-print .stmt-table { margin-top: 4px; }
        #supplier-statement-print .stmt-table th {
            padding: 7px 8px;
            font-size: 9.5px;
            letter-spacing: .05em;
            text-transform: uppercase;
            text-align: left;
            color: #ffffff;
            background: var(--accent);
            border: 0;
        }
        #supplier-statement-print .stmt-table th.text-end { text-align: right; }
        #supplier-statement-print .stmt-table td { border: 0; border-bottom: 1px solid #e5e7eb; padding: 6px 8px; vertical-align: top; }
        #supplier-statement-print .stmt-table tbody tr:nth-child(even) td { background: #f8fafc; }
        #supplier-statement-print .stmt-table tr.stmt-bf td { font-weight: 700; background: #fafafa; border-bottom: 1px solid var(--line); }
        #supplier-statement-print .stmt-table td:first-child { white-space: nowrap; }
        #supplier-statement-print .stmt-bal { font-weight: 700; }
        #supplier-statement-print .stmt-table tfoot td { font-weight: 700; padding: 7px 8px; border-top: 2px solid var(--accent); border-bottom: 2px solid var(--accent); background: #eaeff7; }
        #supplier-statement-print .stmt-footnote { margin-top: 12px; font-size: 9px; color: var(--muted); font-style: italic; }
        #supplier-statement-print .stmt-signatures { margin-top: 34px; font-size: 10px; color: #374151; }
        #supplier-statement-print .stmt-meta td { vertical-align: top; padding: 2px 0; }

        @media print {
            body { background: white !important; }
            .inline-page-title { display: none !important; }
            .d-print-none { display: none !important; }
            .statement-wrapper { padding: 0 !important; background: white !important; }
            .container-fluid { padding: 0 !important; }
        }
    </style>

    @include('includes.report-print-css', ['orientation' => 'portrait'])
</div>
