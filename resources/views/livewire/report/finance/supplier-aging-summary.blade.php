@section('page-title', __('Supplier Aging Summary'))
@section('page-subtitle', __('Outstanding payables across all suppliers, by aging period'))
@section('hide-topbar', true)

<div class="aging-wrapper min-vh-100 bg-light pb-4">
    <div class="container-fluid px-3">
        <style>
        .ag-stat { background: #f8faff; border-radius: .6rem; padding: .5rem .75rem; display: flex; flex-direction: column; height: 100%; }
        .ag-stat span { font-size: .7rem; color: #6c757d; text-transform: uppercase; font-weight: 600; }
        .ag-stat small { font-size: .72rem; color: #6c757d; }
        .ag-stat-main { background: #e0f2fe; }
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
                                <li><a class="dropdown-item py-2" href="#" onclick="sasExportPdf(event)"><i class="bi bi-file-pdf text-danger me-2"></i>{{ __('PDF Document') }}</a></li>
                                <li><a class="dropdown-item py-2" href="#" wire:click.prevent="exportExcel"><i class="bi bi-file-excel text-success me-2"></i>{{ __('Excel Sheet') }}</a></li>
                                </ul>
                                </div>
                                </div>
        </div>

        @php
            $bucketColor = function (int $i) use ($bucketDefs) {
                if ($i === 0) return '#16a34a'; // current
                $ramp = ['#b45309', '#f97316', '#dc2626', '#991b1b', '#7f1d1d'];
                return $ramp[min($i - 1, count($ramp) - 1)];
            };
        @endphp

        {{-- Header --}}
                {{-- Filter Bar --}}
        <div class="card border-0 shadow-sm mb-4 d-print-none">
            <div class="card-body p-4">
                <div class="row g-3 align-items-end">
                    <div class="col-lg-4 col-xl-3" id="saa-supplier-wrap" wire:ignore>
                        <label class="form-label small fw-bold text-uppercase text-muted ls-1">{{ __('Supplier') }}</label>
                        <x-common.suppliers wire:model.live="supplierId" id="saa-supplier" name="saa-supplier"
                                            :value="$supplierId ? [(int) $supplierId] : null"
                                            :suppliers="\App\Models\Supplier\Supplier::orderBy('name_en')->get()"
                                            all-label="{{ __('All Suppliers') }}"
                                            placeholder="{{ __('All Suppliers') }}"></x-common.suppliers>
                    </div>
                    <div class="col-lg-2 col-md-4">
                        <label class="form-label small fw-bold text-uppercase text-muted ls-1">{{ __('As of Date') }}</label>
                        <div wire:ignore>
                            <input type="text" id="sas-as-of-date"
                                   class="form-control bg-light border-0 py-2"
                                   placeholder="dd-mm-yyyy" value="{{ $asOfDate }}" />
                        </div>
                    </div>
                    <div class="col-lg-2 col-md-4">
                        <label class="form-label small fw-bold text-uppercase text-muted ls-1">{{ __('Interval (Days)') }}</label>
                        <select class="form-select bg-light border-0 py-2 no-ts" wire:model.live="agingInterval">
                            @foreach(\App\Livewire\Report\Finance\SupplierAgingAll::AGING_INTERVALS as $days)
                                <option value="{{ $days }}">{{ $days }} {{ __('Days') }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-lg-2 col-md-4">
                        <label class="form-label small fw-bold text-uppercase text-muted ls-1">{{ __('Columns') }}</label>
                        <select class="form-select bg-light border-0 py-2 no-ts" wire:model.live="agingColumns">
                            @foreach(\App\Livewire\Report\Finance\SupplierAgingAll::AGING_COLUMN_CHOICES as $n)
                                <option value="{{ $n }}">{{ $n }} {{ __(Str::plural('Column', $n)) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-lg-2 col-md-4">
                        <label class="form-label small fw-bold text-uppercase text-muted ls-1">{{ __('Based on') }}</label>
                        <select class="form-select bg-light border-0 py-2 no-ts" wire:model.live="agingBasis">
                            @foreach(\App\Livewire\Report\Finance\SupplierAgingAll::agingBasisLabels() as $basis => $label)
                                <option value="{{ $basis }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </div>
        </div>

        <x-common.loading-skeleton />
        <div class="cs-content">
        {{-- Summary: key figures, aging buckets and bar in one card --}}
        <div class="card border-0 shadow-sm mb-4 d-print-none">
            <div class="card-body p-4">
                <div class="small text-uppercase text-muted fw-bold mb-2">{{ __('As of') }} {{ \Carbon\Carbon::parse($asOfDate)->translatedFormat('d M Y') }} · {{ $currency }}</div>
                <div class="row g-2">
                    <div class="col-6 col-md-3"><div class="ag-stat"><span>{{ __('Suppliers') }}</span><b class="tabular-nums">{{ $totals['suppliers'] }}</b><small>{{ __('with a balance') }}</small></div></div>
                    <div class="col-6 col-md-3"><div class="ag-stat ag-stat-main"><span>{{ __('Total Outstanding') }}</span><b class="tabular-nums text-supplier fs-5">{{ number_format($totals['grand_total'], 2) }}</b><small>&nbsp;</small></div></div>
                    <div class="col-6 col-md-3"><div class="ag-stat"><span>{{ __('Overdue') }}</span><b class="tabular-nums {{ $totals['overdue'] > 0 ? 'text-danger' : '' }}">{{ number_format($totals['overdue'], 2) }}</b><small>{{ $totals['grand_total'] > 0 ? round($totals['overdue'] / $totals['grand_total'] * 100) : 0 }}% {{ __('of outstanding') }}</small></div></div>
                    <div class="col-6 col-md-3"><div class="ag-stat"><span>{{ __('Suppliers overdue') }}</span><b class="tabular-nums {{ $totals['overdue_suppliers'] > 0 ? 'text-danger' : '' }}">{{ $totals['overdue_suppliers'] }}</b><small>{{ __('of') }} {{ $totals['suppliers'] }}</small></div></div>
                </div>
                <div class="row g-2 mt-1">
                    @foreach($bucketDefs as $i => $def)
                        <div class="col" wire:key="sum-card-{{ $def['key'] }}"><div class="ag-stat"><span>{{ $def['label'] }}</span><b class="tabular-nums" style="color: {{ $bucketColor($i) }};">{{ number_format($totals[$def['key']], 2) }}</b></div></div>
                    @endforeach
                </div>
                @if($totals['grand_total'] > 0)
                    @php $gt = $totals['grand_total']; @endphp
                    <div class="progress mt-3" style="height: 8px; border-radius: 4px;">
                        @foreach($bucketDefs as $i => $def)
                            @if($totals[$def['key']] > 0)
                                <div class="progress-bar" style="width: {{ round($totals[$def['key']] / $gt * 100, 1) }}%; background: {{ $bucketColor($i) }};" wire:key="bar-{{ $def['key'] }}"></div>
                            @endif
                        @endforeach
                    </div>
                @endif
            </div>
        </div>

        {{-- Aging Table --}}
        <div class="card border-0 shadow-sm overflow-hidden">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2 d-print-none">
                <h6 class="mb-0 fw-bold flex-grow-1"><i class="bi bi-table me-2 text-supplier"></i>{{ __('Supplier Aging Summary') }}</h6>
                <div class="d-flex align-items-center gap-2 ms-auto flex-shrink-0">
                    <span class="badge bg-light text-dark border px-3 py-2">{{ $agingInterval }}-{{ __('day buckets') }} · {{ __('Based on') }}: {{ $this->agingBasisLabel() }}</span>
                    <span class="badge bg-supplier-subtle text-supplier border border-supplier-subtle px-3 py-2">
                        {{ count($suppliers) }} {{ __(Str::plural('supplier', count($suppliers))) }}
                    </span>
                </div>
            </div>
            <div class="table-responsive d-print-none">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                    <tr class="bg-light text-muted small text-uppercase fw-bold ls-1">
                        <th class="ps-4 border-0">{{ __('Supplier') }}</th>
                        @foreach($bucketDefs as $def)
                            <th class="text-end border-0" wire:key="th-{{ $def['key'] }}">{{ $def['short'] }}</th>
                        @endforeach
                        <th class="text-end border-0">{{ __('Total') }}</th>
                        <th class="text-end border-0">{{ __('Overdue') }}</th>
                        <th class="pe-4 border-0">{{ __('Credit Limit') }}</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse($suppliers as $cust)
                        <tr wire:key="cust-row-{{ $cust['supplier_id'] }}">
                            <td class="ps-4"><a href="{{ url('reports/supplier-aging') }}?supplier={{ $cust['supplier_id'] }}" class="fw-medium text-dark text-decoration-none" title="{{ __('Open aging detail') }}">{{ $cust['supplier_name'] }}</a><div class="small text-muted">{{ $cust['supplier_code'] }} · {{ __('Open invoices') }}: {{ $cust['open_count'] }}</div></td>
                            @foreach($bucketDefs as $i => $def)
                                <td class="text-end tabular-nums" style="color: {{ $bucketColor($i) }};" wire:key="cell-{{ $cust['supplier_id'] }}-{{ $def['key'] }}">
                                    {{ abs($cust[$def['key']]) >= 0.005 ? number_format($cust[$def['key']], 2) : '—' }}
                                </td>
                            @endforeach
                            <td class="text-end fw-bold tabular-nums text-supplier">
                                {{ number_format($cust['total'], 2) }}
                            </td>
                            <td class="text-end tabular-nums {{ $cust['overdue'] > 0 ? 'text-danger fw-medium' : 'text-muted' }}">
                                {{ $cust['overdue'] > 0 ? number_format($cust['overdue'], 2) : '—' }}
                                @if($cust['oldest_days'] > 0)<div class="x-small text-danger">{{ $cust['oldest_days'] }}{{ __('d overdue') }}</div>@endif
                            </td>
                            <td class="small pe-4">
                                @if($cust['credit_limit'] > 0)
                                    <span class="tabular-nums">{{ number_format($cust['credit_limit'], 2) }}</span>
                                    <div class="{{ $cust['used_pct'] > 100 ? 'text-danger fw-bold' : 'text-muted' }}">{{ $cust['used_pct'] }}% {{ __('used') }}</div>
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ 4 + count($bucketDefs) }}" class="text-center py-5 text-muted small">
                                <i class="bi bi-inbox h3 d-block mb-2"></i>
                                {{ __('No suppliers with outstanding invoices found.') }}
                            </td>
                        </tr>
                    @endforelse
                    </tbody>
                    <tfoot class="bg-light border-top">
                    <tr class="fw-bold">
                        <td class="ps-4 py-3">{{ __('Total') }}</td>
                        @foreach($bucketDefs as $i => $def)
                            <td class="text-end tabular-nums" style="color: {{ $bucketColor($i) }};" wire:key="tf-{{ $def['key'] }}">{{ number_format($totals[$def['key']], 2) }}</td>
                        @endforeach
                        <td class="text-end text-supplier fs-6 tabular-nums">{{ number_format($totals['grand_total'], 2) }}</td>
                        <td class="text-end tabular-nums text-danger">{{ number_format($totals['overdue'], 2) }}</td>
                        <td class="pe-4"></td>
                    </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        </div>

        {{-- Bank-statement style layout: used for Print and PDF export only --}}
        <div id="aging-summary-print" class="stmt-print d-none d-print-block"
             data-pdf-filename="SupplierAgingSummary-{{ $asOfDate }}.pdf">

            <table class="stmt-meta">
                <tr>
                    <td>
                        <div class="stmt-company">{{ $company->name ?? config('app.name') }}</div>
                        <div class="stmt-sub">
                            @if(!empty($company->phone)) {{ __('Phone') }}: {{ $company->phone }} @endif
                            @if(!empty($company->email)) &nbsp;|&nbsp; {{ $company->email }} @endif
                        </div>
                        @if(!empty($company->vat_number))
                            <div class="stmt-sub">{{ __('VAT No') }}: {{ $company->vat_number }}</div>
                        @endif
                    </td>
                    <td class="text-end">
                        <div class="stmt-title">{{ __('CUSTOMER AGING SUMMARY') }}</div>
                        <div class="stmt-sub">{{ __('As of') }}: {{ \Carbon\Carbon::parse($asOfDate)->translatedFormat('d M Y') }}</div>
                        <div class="stmt-sub">{{ __('Aging') }}: {{ $agingInterval }}-{{ __('day buckets') }} &times; {{ $agingColumns }} · {{ __('Based on') }}: {{ $this->agingBasisLabel() }}</div>
                        <div class="stmt-sub">{{ __('Generated') }}: {{ now()->translatedFormat('d M Y H:i') }} &nbsp;|&nbsp; {{ __('Currency') }}: {{ $currency }}</div>
                    </td>
                </tr>
            </table>

            <table class="stmt-table">
                <thead>
                <tr>
                    <th>{{ __('Supplier') }}</th>
                    @foreach($bucketDefs as $def)
                        <th class="text-end">{{ $def['label'] }}</th>
                    @endforeach
                    <th class="text-end">{{ __('Total') }}</th>
                </tr>
                </thead>
                <tbody>
                @forelse($suppliers as $cust)
                    <tr>
                        <td>{{ $cust['supplier_name'] }}<br><span style="font-size:10px;color:#6b7280;">{{ $cust['supplier_code'] }}</span></td>
                        @foreach($bucketDefs as $def)
                            <td class="text-end">{{ abs($cust[$def['key']]) >= 0.005 ? number_format($cust[$def['key']], 2) : '' }}</td>
                        @endforeach
                        <td class="text-end stmt-strong">{{ number_format($cust['total'], 2) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ 2 + count($bucketDefs) }}" class="text-center">{{ __('No suppliers with outstanding invoices found') }}</td>
                    </tr>
                @endforelse
                </tbody>
                <tfoot>
                <tr class="stmt-strong">
                    <td>{{ __('Total') }}</td>
                    @foreach($bucketDefs as $def)
                        <td class="text-end">{{ number_format($totals[$def['key']], 2) }}</td>
                    @endforeach
                    <td class="text-end">{{ number_format($totals['grand_total'], 2) }}</td>
                </tr>
                </tfoot>
            </table>

            <div class="stmt-footnote">
                {{ __('This is a system generated report. Aging buckets:') }} {{ $agingInterval }} {{ __('days') }} &times; {{ $agingColumns }} {{ __('columns.') }}
            </div>
        </div>

    </div>

    @script
    <script>
        (function () {
            function initFlatpickr() {
                var el = document.getElementById('sas-as-of-date');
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
                            $wire.set('asOfDate', dateStr);
                        }
                    },
                });
            }

            initFlatpickr();

            window.sasExportPdf = function (e) {
                e.preventDefault();
                var area = document.getElementById('aging-summary-print');
                if (!area) return;
                var clone = area.cloneNode(true);
                clone.classList.remove('d-none');
                clone.style.padding = '10px';
                var opt = {
                    margin: 0.4,
                    filename: area.dataset.pdfFilename || 'SupplierAgingSummary.pdf',
                    html2canvas: { scale: 2, useCORS: true },
                    jsPDF: { unit: 'in', format: 'a4', orientation: 'portrait' },
                    pagebreak: { mode: ['avoid-all', 'css'] }
                };
                html2pdf().set(opt).from(clone).save();
            };

            Livewire.hook('commit', function (ref) {
                ref.succeed(function () {
                    queueMicrotask(initFlatpickr);
                });
            });
        })();
    </script>
    @endscript

    @include('includes.report-print-css', ['orientation' => 'portrait'])

    <style>
        .ag-stat { background: #fff8f1; border-radius: .6rem; padding: .5rem .75rem; display: flex; flex-direction: column; height: 100%; }
        .ag-stat span { font-size: .7rem; color: #6c757d; text-transform: uppercase; font-weight: 600; }
        .ag-stat small { font-size: .72rem; color: #6c757d; }
        .ag-stat-main { background: #ffedd5; }
        :root {
            --supplier-primary: #d97706;
            --supplier-dark: #92400e;
            --supplier-light: #fffbeb;
        }
        .text-supplier { color: var(--supplier-primary) !important; }
        .border-supplier { border-color: var(--supplier-primary) !important; }
        .bg-supplier-subtle { background-color: #fef3c7 !important; }
        .border-supplier-subtle { border-color: #fde68a !important; }
        .ls-1 { letter-spacing: 0.05em; }
        .x-small { font-size: 0.7rem; text-transform: uppercase; }
        .tabular-nums { font-variant-numeric: tabular-nums; }
        .card { border-radius: 1rem; }
        .form-control:focus, .form-select:focus {
            box-shadow: 0 0 0 0.25rem rgba(217, 119, 6, 0.1);
            border-color: var(--supplier-primary);
        }
        @media print {
            .d-print-none { display: none !important; }
            .aging-wrapper { padding: 0 !important; background: white !important; }
            .container-fluid { padding: 0 !important; }
        }
    </style>

    @script
    <script>
        // Supplier picker: shared tom-select component, wire:ignore'd so Livewire commits can't wipe it.
        (function () {
            var el = document.getElementById('saa-supplier');
            if (el && !el.tomselect) { initTomSelectForm($('#saa-supplier-wrap')); }
        })();
    </script>
    @endscript
</div>
