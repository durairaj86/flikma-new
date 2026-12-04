@section('js', 'supplier_aging')
@section('page-title', __('Supplier Aging Report'))
@section('page-subtitle', __('Track outstanding payables by aging period'))
@section('hide-topbar', true)

<div class="aging-wrapper min-vh-100 bg-light pb-4" wire:key="supplier-aging">   {{-- one fixed key: a key that followed the supplier rebuilt the page, and the supplier box with it, on every choice --}}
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
                                <button class="btn btn-white border border-end-0" onclick="window.print()">
                                <i class="bi bi-printer me-2"></i>{{ __('Print') }}
                                </button>
                                <div class="btn-group position-relative" x-data="{ open: false, pos: '', toggle() { this.open = !this.open; if (this.open) { const r = this.$refs.btn.getBoundingClientRect(); this.pos = 'position:fixed;left:auto;bottom:auto;right:' + (window.innerWidth - r.right) + 'px;top:' + (r.bottom + 4) + 'px;'; } } }" @click.outside="open = false" @keydown.escape.window="open = false" @scroll.window="open = false" @resize.window="open = false">
                                <button type="button" class="btn btn-white border dropdown-toggle" x-ref="btn" @click="toggle()" :aria-expanded="open">
                                <i class="bi bi-download me-2"></i>{{ __('Export') }}
                                </button>
                                <ul class="dropdown-menu dropdown-menu-end border-0 shadow" :class="{ show: open }" x-cloak :style="pos" @click="open = false">
                                <li><a class="dropdown-item py-2" href="#" onclick="caExportPdf(event)"><i class="bi bi-file-pdf text-danger me-2"></i>{{ __('PDF Document') }}</a></li>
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
                    <div class="col-lg-3 col-xxl-2" id="sa-supplier-wrap" wire:ignore>
                        <label class="form-label small fw-bold text-uppercase text-muted ls-1">{{ __('Supplier') }}</label>
                        <x-common.suppliers wire:model.live="supplierId" id="sa-supplier" name="sa-supplier"
                                            :value="$supplierId ? [(int) $supplierId] : null"
                                            :suppliers="\App\Models\Supplier\Supplier::orderBy('name_en')->get()"
                                            placeholder="{{ __('Select a supplier...') }}"></x-common.suppliers>
                    </div>
                    <div class="col-lg-2 col-md-4 col-xxl-2">
                        <label class="form-label small fw-bold text-uppercase text-muted ls-1">{{ __('As of Date') }}</label>
                        <div wire:ignore>
                            <input type="text" id="sa-as-of-date"
                                   class="form-control bg-light border-0 py-2"
                                   placeholder="dd-mm-yyyy" value="{{ $asOfDate }}" />
                        </div>
                    </div>
                    <div class="col-lg-2 col-md-4 col-xxl-2">
                        <label class="form-label small fw-bold text-uppercase text-muted ls-1">{{ __('Interval (Days)') }}</label>
                        <select class="form-select bg-light border-0 py-2 no-ts" wire:model.live="agingInterval">
                            @foreach(\App\Livewire\Report\Finance\SupplierAging::AGING_INTERVALS as $days)
                                <option value="{{ $days }}">{{ $days }} {{ __('Days') }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-lg-2 col-md-4 col-xxl-2">
                        <label class="form-label small fw-bold text-uppercase text-muted ls-1">{{ __('Columns') }}</label>
                        <select class="form-select bg-light border-0 py-2 no-ts" wire:model.live="agingColumns">
                            @foreach(\App\Livewire\Report\Finance\SupplierAging::AGING_COLUMN_CHOICES as $n)
                                <option value="{{ $n }}">{{ $n }} {{ __(Str::plural('Column', $n)) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-lg-3 col-md-4 col-xxl-2">
                        <label class="form-label small fw-bold text-uppercase text-muted ls-1">{{ __('Based on') }}</label>
                        <select class="form-select bg-light border-0 py-2 no-ts" wire:model.live="agingBasis">
                            @foreach(\App\Livewire\Report\Finance\SupplierAging::agingBasisLabels() as $basis => $label)
                                <option value="{{ $basis }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-lg-3 col-xxl-2">
                        <label class="form-label small fw-bold text-uppercase text-muted ls-1">{{ __('Search Invoice') }}</label>
                        <div class="input-group">
                            <span class="input-group-text bg-light border-0 text-muted"><i class="bi bi-search"></i></span>
                            <input type="text" class="form-control bg-light border-0 ps-0 py-2"
                                   placeholder="{{ __('Invoice no...') }}" wire:model.live.debounce.300ms="search" />
                        </div>
                    </div>
                </div>
            </div>
        </div>

@if($supplier)
            {{-- Summary Cards --}}
            <div class="row g-3 mb-4 d-print-none">
                @foreach($bucketDefs as $i => $def)
                    <div class="col-md col-6" wire:key="sum-card-{{ $def['key'] }}">
                        <div class="card border-0 shadow-sm h-100">
                            <div class="card-body text-center py-3">
                                <div class="small text-muted fw-bold text-uppercase mb-1">{{ $def['label'] }}</div>
                                <div class="fw-bold tabular-nums" style="color: {{ $bucketColor($i) }};">{{ number_format($summary[$def['key']], 2) }}</div>
                            </div>
                        </div>
                    </div>
                @endforeach
                <div class="col-md col-6">
                    <div class="card border-0 shadow-sm h-100 border-start border-3 border-supplier">
                        <div class="card-body text-center py-3">
                            <div class="small text-muted fw-bold text-uppercase mb-1">{{ __('Total Due') }}</div>
                            <div class="fw-bold tabular-nums text-supplier fs-5">{{ number_format($summary['grand_total'], 2) }}</div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="row g-4 d-print-none">
                {{-- Supplier Info Panel --}}
                <div class="col-xl-3">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-body p-4">
                            <div class="text-center mb-4">
                                <div class="avatar-ui mx-auto mb-3">{{ substr($supplier->name_en, 0, 1) }}</div>
                                <h5 class="fw-bold mb-0">{{ $supplier->name_en }}</h5>
                                <code class="text-supplier small fw-bold">{{ $supplier->row_no }}</code>
                            </div>

                            @if($supplier->email || $supplier->phone)
                                <div class="mb-3 pb-3 border-bottom border-light">
                                    @if($supplier->email)
                                        <div class="d-flex align-items-center gap-2 small text-muted mb-1">
                                            <i class="bi bi-envelope text-supplier"></i>
                                            <span>{{ $supplier->email }}</span>
                                        </div>
                                    @endif
                                    @if($supplier->phone)
                                        <div class="d-flex align-items-center gap-2 small text-muted">
                                            <i class="bi bi-telephone text-supplier"></i>
                                            <span>{{ $supplier->phone }}</span>
                                        </div>
                                    @endif
                                </div>
                            @endif

                            <div class="mt-3 text-center">
                                <label class="small text-uppercase text-muted d-block mb-1 fw-bold">{{ __('As of') }} {{ \Carbon\Carbon::parse($asOfDate)->translatedFormat('d M Y') }}</label>
                                <h3 class="fw-bold text-supplier mb-0 tabular-nums">
                                    <small class="h6">SAR</small> {{ number_format($summary['grand_total'], 2) }}
                                </h3>
                                <span class="small text-muted">{{ __('Total Outstanding') }}</span>
                            </div>

                            {{-- Aging Bar --}}
                            @if($summary['grand_total'] > 0)
                                <div class="mt-4">
                                    <div class="progress" style="height: 8px; border-radius: 4px;">
                                        @php
                                            $gt = $summary['grand_total'];
                                            $pct = fn($v) => $gt > 0 ? round(($v / $gt) * 100, 1) : 0;
                                        @endphp
                                        @foreach($bucketDefs as $i => $def)
                                            @if($summary[$def['key']] > 0)
                                                <div class="progress-bar" style="width: {{ $pct($summary[$def['key']]) }}%; background: {{ $bucketColor($i) }};" wire:key="bar-{{ $def['key'] }}"></div>
                                            @endif
                                        @endforeach
                                    </div>
                                    <div class="d-flex justify-content-between mt-2 x-small text-muted">
                                        <span>{{ $bucketDefs[0]['label'] }}</span><span>{{ end($bucketDefs)['label'] }}</span>
                                    </div>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>

                {{-- Aging Table --}}
                <div class="col-xl-9">
                    <div class="card border-0 shadow-sm overflow-hidden">
                        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                            <h6 class="mb-0 fw-bold flex-grow-1"><i class="bi bi-table me-2 text-supplier"></i>{{ __('Aging Detail') }}</h6>
                            <div class="d-flex align-items-center gap-2 ms-auto flex-shrink-0">
                                <span class="badge bg-light text-dark border px-3 py-2">{{ $agingInterval }}-{{ __('day buckets') }} · {{ __('Based on') }}: {{ $this->agingBasisLabel() }}</span>
                                <span class="badge bg-supplier-subtle text-supplier border border-supplier-subtle px-3 py-2">
                                    {{ count($invoices) }} {{ __('invoice(s) outstanding') }}
                                </span>
                            </div>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead>
                                <tr class="bg-light text-muted small text-uppercase fw-bold ls-1">
                                    <th class="ps-4 border-0">{{ __('Invoice #') }}</th>
                                    <th class="border-0">{{ __('Date') }}</th>
                                    <th class="border-0">{{ __('Due Date') }}</th>
                                    @foreach($bucketDefs as $def)
                                        <th class="text-end border-0" wire:key="th-{{ $def['key'] }}">{{ $def['short'] }}</th>
                                    @endforeach
                                    <th class="text-end pe-4 border-0">{{ __('Total') }}</th>
                                </tr>
                                </thead>
                                <tbody>
                                @forelse($invoices as $inv)
                                    <tr wire:key="inv-{{ $loop->index }}">
                                        <td class="ps-4">
                                            <span class="fw-medium">{{ $inv['invoice_no'] }}</span>
                                        </td>
                                        <td class="small text-muted">{{ $inv['invoice_date'] }}</td>
                                        <td>
                                            <span class="small {{ $inv['days_overdue'] > 0 ? 'text-danger fw-medium' : 'text-muted' }}">
                                                {{ $inv['due_date'] }}
                                            </span>
                                            @if($inv['days_overdue'] > 0)
                                                <br><span class="x-small text-danger">{{ $inv['days_overdue'] }}{{ __('d overdue') }}</span>
                                            @endif
                                        </td>
                                        @foreach($bucketDefs as $i => $def)
                                            <td class="text-end tabular-nums" style="color: {{ $bucketColor($i) }};" wire:key="cell-{{ $loop->parent->index }}-{{ $def['key'] }}">
                                                {{ $inv['buckets'][$def['key']] > 0 ? number_format($inv['buckets'][$def['key']], 2) : '—' }}
                                            </td>
                                        @endforeach
                                        <td class="text-end pe-4 fw-bold tabular-nums text-supplier">
                                            {{ number_format($inv['total'], 2) }}
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="{{ 4 + count($bucketDefs) }}" class="text-center py-5 text-muted small">
                                            <i class="bi bi-inbox h3 d-block mb-2"></i>
                                            {{ __('No outstanding invoices found.') }}
                                        </td>
                                    </tr>
                                @endforelse
                                </tbody>
                                <tfoot class="bg-light border-top">
                                <tr class="fw-bold">
                                    <td colspan="3" class="ps-4 py-3">{{ __('Total') }}</td>
                                    @foreach($bucketDefs as $i => $def)
                                        <td class="text-end tabular-nums" style="color: {{ $bucketColor($i) }};" wire:key="tf-{{ $def['key'] }}">{{ number_format($summary[$def['key']], 2) }}</td>
                                    @endforeach
                                    <td class="text-end pe-4 text-supplier fs-6 tabular-nums">{{ number_format($summary['grand_total'], 2) }}</td>
                                </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Bank-statement style layout: used for Print and PDF export only --}}
            <div id="aging-print" class="stmt-print d-none d-print-block"
                 data-pdf-filename="SupplierAging-{{ $supplier->row_no }}-{{ $asOfDate }}.pdf">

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
                            <div class="stmt-title">{{ __('SUPPLIER AGING REPORT') }}</div>
                            <div class="stmt-sub">{{ __('As of') }}: {{ \Carbon\Carbon::parse($asOfDate)->translatedFormat('d M Y') }}</div>
                            <div class="stmt-sub">{{ __('Aging') }}: {{ $agingInterval }}-{{ __('day buckets') }} &times; {{ $agingColumns }} · {{ __('Based on') }}: {{ $this->agingBasisLabel() }}</div>
                            <div class="stmt-sub">{{ __('Generated') }}: {{ now()->translatedFormat('d M Y H:i') }} &nbsp;|&nbsp; {{ __('Currency') }}: SAR</div>
                        </td>
                    </tr>
                </table>

                <table class="stmt-meta stmt-box">
                    <tr>
                        <td>
                            <div class="stmt-sub" style="text-transform: uppercase;">{{ __('Supplier') }}</div>
                            <div class="stmt-strong">{{ $supplier->name_en }} ({{ $supplier->row_no }})</div>
                            <div class="stmt-sub">
                                @if($supplier->email) {{ $supplier->email }} @endif
                                @if($supplier->phone) &nbsp;|&nbsp; {{ $supplier->phone }} @endif
                            </div>
                        </td>
                        <td class="text-end">
                            <table class="stmt-summary">
                                <tr class="stmt-strong"><td>{{ __('Total Outstanding') }}</td><td class="text-end">{{ number_format($summary['grand_total'], 2) }}</td></tr>
                            </table>
                        </td>
                    </tr>
                </table>

                <table class="stmt-table">
                    <thead>
                    <tr>
                        <th>{{ __('Invoice #') }}</th>
                        <th>{{ __('Date') }}</th>
                        <th>{{ __('Due Date') }}</th>
                        <th class="text-end">{{ __('Days') }}</th>
                        @foreach($bucketDefs as $def)
                            <th class="text-end">{{ $def['label'] }}</th>
                        @endforeach
                        <th class="text-end">{{ __('Total') }}</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse($invoices as $inv)
                        <tr>
                            <td>{{ $inv['invoice_no'] }}</td>
                            <td>{{ $inv['invoice_date'] }}</td>
                            <td>{{ $inv['due_date'] }}</td>
                            <td class="text-end">{{ $inv['days_overdue'] > 0 ? $inv['days_overdue'] : '' }}</td>
                            @foreach($bucketDefs as $def)
                                <td class="text-end">{{ $inv['buckets'][$def['key']] > 0 ? number_format($inv['buckets'][$def['key']], 2) : '' }}</td>
                            @endforeach
                            <td class="text-end stmt-strong">{{ number_format($inv['total'], 2) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ 5 + count($bucketDefs) }}" class="text-center">{{ __('No outstanding invoices found.') }}</td>
                        </tr>
                    @endforelse
                    </tbody>
                    <tfoot>
                    <tr class="stmt-strong">
                        <td colspan="4">{{ __('Total') }}</td>
                        @foreach($bucketDefs as $def)
                            <td class="text-end">{{ number_format($summary[$def['key']], 2) }}</td>
                        @endforeach
                        <td class="text-end">{{ number_format($summary['grand_total'], 2) }}</td>
                    </tr>
                    </tfoot>
                </table>

                <div class="stmt-footnote">
                    {{ __('This is a system generated report. Aging buckets:') }} {{ $agingInterval }} {{ __('days') }} &times; {{ $agingColumns }} {{ __('columns.') }}
                </div>
            </div>
        @else
            <div class="card border-0 shadow-sm text-center py-5">
                <div class="card-body">
                    <div class="bg-light rounded-circle p-4 d-inline-block mb-3">
                        <i class="bi bi-building h1 text-muted"></i>
                    </div>
                    <h5 class="fw-bold">{{ __('No Supplier Selected') }}</h5>
                    <p class="text-muted mx-auto" style="max-width: 300px;">{{ __('Select a supplier and date above to view their outstanding aging report.') }}</p>
                </div>
            </div>
        @endif

    </div>

    @script
    <script>
        (function () {
            function initFlatpickr() {
                var el = document.getElementById('sa-as-of-date');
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

            window.caExportPdf = function (e) {
                e.preventDefault();
                var area = document.getElementById('aging-print');
                if (!area) {
                    alert("{{ __('Please select a supplier first.') }}");
                    return;
                }
                var clone = area.cloneNode(true);
                clone.classList.remove('d-none');
                clone.style.padding = '10px';
                var opt = {
                    margin: 0.4,
                    filename: area.dataset.pdfFilename || 'SupplierAging.pdf',
                    html2canvas: { scale: 2, useCORS: true },
                    jsPDF: { unit: 'in', format: 'a4', orientation: 'portrait' },
                    pagebreak: { mode: ['avoid-all', 'css'] }
                };
                html2pdf().set(opt).from(clone).save();
            };
        })();
    </script>
    @endscript

    @include('includes.report-print-css', ['orientation' => 'portrait'])

    <style>
        :root {
            --supplier-primary: #d97706;
            --supplier-dark: #92400e;
            --supplier-light: #fffbeb;
        }
        .text-supplier { color: var(--supplier-primary) !important; }
        .border-supplier { border-color: var(--supplier-primary) !important; }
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
            var el = document.getElementById('sa-supplier');
            if (el && !el.tomselect) { initTomSelectForm($('#sa-supplier-wrap')); }
        })();
    </script>
    @endscript
</div>
