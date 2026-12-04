<div class="g-3 align-items-center <!--bg-white--> border-bottom py-3 px-4 small" style="background:#eee;">
    <div class="d-flex justify-content-between align-items-center flex-wrap">
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-4">
            <div class="module-info">
                <span class="fw-semibold fs-5">{{ $supplier->row_no ?? __('New Supplier Invoice') }}</span>
            </div>
        </div>
        <div id="show-buttons"></div>
    </div>
</div>
{{--<div class="g-3 align-items-center border-bottom py-3 px-4 small" style="background:#eee;display:none">
    <div class="d-flex justify-content-between align-items-center flex-wrap">
        <div class="module-info">
            <span class="fw-semibold fs-5">{{ $supplier->row_no ?? 'New Supplier Invoice' }}</span>
            @if(!$supplier->row_no)
                <button type="button" id="btn-show-scan" class="btn btn-sm btn-primary">
                    <i class="bi bi-camera-fill me-1"></i> Scan Invoice (AI OCR)
                </button>
                <button type="button" id="btn-show-form" class="btn btn-sm btn-outline-secondary d-none">
                    <i class="bi bi-arrow-left me-1"></i> Back to Form
                </button>
            @endif
        </div>
        <div id="show-buttons"></div>
    </div>
</div>--}}
<div class="container-fluid align-items-center px-0 mb-4" id="modal-buttons" data-buttons="cancel,save"
     data-button-save="{{ __('Save Invoice') }}">
    <form id="moduleForm" novalidate action="{{ request()->url() }}">
        @csrf
        <input type="hidden" name="data-id" value="{{ $supplier->id }}">

        @if(!$supplier->id)
            @include('modules.finance.supplier-invoice._ai-scan')
        @endif

        <!-- Invoice Header -->
        <div class="mb-4 mt-3 border-0 px-4">
            <div class="card-body">
                <div class="row g-3">
                    <!-- Job Reference -->
                    @php
                        // general invoice (no job): a saved one stays general; a new one only for users with that right
                        $siGeneral = $supplier->id && !$supplier->job_id;
                        $siCanTick = !$supplier->id && !$job_id && !empty($canGeneral);
                    @endphp
                    <div class="col-md-4 position-relative" id="si-job-col">
                        <div>
                            <label class="form-label required">{{ __('Job') }} <sup class="text-danger si-job-star @if($siGeneral) d-none @endif">*</sup></label>
                            @if($siCanTick || $siGeneral)
                                <div class="form-check mb-0 position-absolute top-0 end-0 me-2" style="min-height:0">
                                    <input class="form-check-input" type="checkbox" id="si-general" name="general" value="1" @checked($siGeneral) @disabled($siGeneral)>
                                    <label class="form-check-label small" for="si-general">{{ __('General (no job)') }}</label>
                                    @if($siGeneral)<input type="hidden" name="general" value="1">@endif
                                </div>
                            @endif
                        </div>
                        <div id="si-job-box" class="@if($siGeneral) d-none @endif">
                            <x-common.jobs :jobs="$jobs" :value="[$supplier->job_id, $job_id]" :required="!$siGeneral" :disabled="(bool) $job_id" :placeholder="__('Search Job')"/>
                        </div>
                        @if($siGeneral)<div class="form-control-plaintext small text-muted py-1">{{ __('General invoice (no job)') }}</div>@endif
                    </div>
                    @if($siCanTick)
                        <script>
                            (function () {
                                // ticking General: no job on this bill
                                $('#si-general').on('change', function () {
                                    const on = this.checked, sel = $('#si-job-box select')[0];
                                    $('#si-job-box').toggleClass('d-none', on);
                                    $('.si-job-star').toggleClass('d-none', on);
                                    if (sel) { sel.required = !on; if (on) sel.tomselect ? sel.tomselect.clear() : (sel.value = ''); }
                                });
                            })();
                        </script>
                    @endif

                    <!-- Supplier -->
                    <div class="col-md-4">
                        <label class="form-label required">{{ __('Supplier') }} <sup class="text-danger">*</sup></label>
                        <x-common.suppliers :value="$supplier->supplier_id" required="required"></x-common.suppliers>
                    </div>

                    <!-- Posting Date -->
                    {{--<div class="col-md-4">
                        <label class="form-label">Posting Date *</label>
                        <input type="date" name="posting_date" class="form-control datepicker"
                               value="{{ $supplier->posted_at }}" required>
                    </div>--}}

                    <!-- Invoice Number -->
                    <div class="col-md-4">
                        <label class="form-label required">{{ __('Invoice Number') }} <sup class="text-danger">*</sup></label>
                        <input type="text" name="invoice_number" class="form-control"
                               value="{{ $supplier->invoice_number ?? '' }}" required
                               placeholder="{{ __('Received Invoice Number') }}">
                    </div>

                    <!-- Invoice Date -->
                    <div class="col-md-4">
                        <label class="form-label required">{{ __('Invoice Date') }} <sup class="text-danger">*</sup></label>
                        <input type="date" name="invoice_date" class="form-control datepicker"
                               value="{{ $supplier->invoice_date }}" required>
                    </div>

                    <!-- Due Date -->
                    <div class="col-md-4">
                        <label class="form-label required">{{ __('Due Date') }} <sup class="text-danger">*</sup></label>
                        <input type="date" name="due_date" class="form-control datepicker"
                               value="{{ $supplier->due_at }}" required>
                    </div>

                    <!-- Currency (a supplier with "Allow other currencies" gets the Multi currency switch beside it: a currency on every line) -->
                    <div class="col-md-4">
                        <div class="d-flex gap-3 align-items-start">
                            <div class="flex-grow-1" style="min-width:0">
                                <label class="form-label required">{{ __('Currency') }} <sup class="text-danger">*</sup></label>
                                <x-common.currencies-exchange :value="$supplier->currency"
                                                              :exchangeRate="$supplier->currency_rate" width="auto"/>
                            </div>
                            <div id="rowCurWrap" class="d-none text-nowrap">
                                <label class="form-label" for="rowCurToggle">{{ __('Multi currency') }}</label>
                                <div class="form-check form-switch ps-0 m-0 d-flex align-items-center" style="min-height:2.2rem" title="{{ __('A currency on every line') }}">
                                    <input type="checkbox" class="form-check-input ms-0" role="switch" id="rowCurToggle">
                                </div>
                            </div>
                        </div>
                    </div>

                </div>

                <div class="row g-3 mt-2">

                    <!-- Attachments -->
                    <div class="col-md-4">
                        @if($supplier->documents && count($supplier->documents))
                            <small class="text-primary text-decoration-underline cursor-pointer"
                                   data-bs-toggle="offcanvas" data-bs-target="#attachmentsDrawer">
                                {{ $supplier->documents->count() }}
                                {{ __('Document(s)') }}
                            </small>
                        @endif
                    </div>
                    <!-- Offcanvas Drawer -->
                    <div class="offcanvas offcanvas-end" tabindex="-1" id="attachmentsDrawer"
                         aria-labelledby="attachmentsDrawerLabel" style="width: 500px;">
                        <div class="offcanvas-header border-bottom">
                            <h5 id="attachmentsDrawerLabel" class="mb-0">{{ __('Supplier Documents') }}</h5>
                            <button type="button" class="btn-close text-reset" data-bs-dismiss="offcanvas"
                                    aria-label="{{ __('Close') }}"></button>
                        </div>
                        <div class="offcanvas-body p-0">
                            @if($supplier->documents->count())
                                <ul class="list-group list-group-flush">
                                    @foreach($supplier->documents as $doc)
                                        <li class="list-group-item d-flex justify-content-between align-items-center">
                                            <div class="d-flex align-items-center">
                                                <i class="bi bi-file-earmark-text text-primary fs-4 me-2"></i>
                                                <div>
                                                    <div class="fw-semibold">{{ $doc->file_name }}</div>
                                                    <small
                                                        class="text-muted">{{ \Carbon\Carbon::parse($doc->posted_date)->format('d-m-Y, h:i A') }}</small>
                                                </div>
                                            </div>
                                            <div class="d-flex align-items-center gap-2">
                                                <!-- View -->
                                                <a href="{{ asset('storage/' . $doc->file_path) }}" target="_blank"
                                                   class="text-success" title="{{ __('View') }}">
                                                    <i class="bi bi-eye"></i>
                                                </a>
                                                <!-- Download -->
                                                <a href="{{ asset('storage/' . $doc->file_path) }}"
                                                   download="{{ $doc->file_name }}"
                                                   class="text-primary" title="{{ __('Download') }}">
                                                    <i class="bi bi-download"></i>
                                                </a>
                                            </div>
                                        </li>
                                    @endforeach
                                </ul>
                            @else
                                <div class="text-center py-5 text-muted">
                                    <i class="bi bi-folder2-open fs-2 d-block mb-2"></i>
                                    {{ __('No documents uploaded.') }}
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>

        @php
            $baseCurrency = optional(authUserCompany())->base_currency ?? 'SAR';
        @endphp
        <!-- Invoice Items Table -->
        <div class="position-relative">
            <div id="scanning-overlay">
                <div class="scanner-line"></div>
                <div class="scanning-content">
                    <div class="spinner-border text-info mb-3" role="status"></div>
                    <h4 class="fw-bold">{{ __('Scanning Document...') }}</h4>
                    <p>{{ __('Please sit back and relax. We are extracting and importing your data.') }}</p>
                </div>
            </div>
            <div class="border-0 mb-4 ">
                <div class="card-body p-0">
                    {{--<pre id="output" class="bg-dark text-white p-3 rounded" style="height: 400px; overflow:auto;"></pre>--}}
                    <table class="table align-middle mb-0" id="supplierItemsTable">
                        <thead class="table-light">
                        <tr>
                            <th>{{ __('Description') }}</th>
                            <th>{{ __('Account') }}</th>
                            <th>{{ __('Comment') }}</th>
                            <th>{{ __('Unit') }}</th>
                            <th class="text-end">{{ __('Qty') }}</th>
                            <th class="text-end">{{ __('Unit Price') }}</th>
                            <th class="rc-col d-none">{{ __('Currency') }}</th>
                            <th class="text-end">{{ __('Tax (%)') }}</th>
                            <th class="text-end d-none">{{ __('Amount') }}</th>
                            <th></th>
                        </tr>
                        </thead>
                        <tbody id="SUPPLIER_INVOICE-tbody">
                        @foreach($supplier->supplierInvoiceSubs as $subItem)
                            <tr>
                                <!-- Description -->
                                <td class="col-md-2">
                                    <x-common.description :value="$subItem->description_id" required="required"
                                                          width="200"
                                                          dropdownWidth="250"/>
                                </td>

                                <!-- Account -->
                                <td class="col-md-2">
                                    {{--<x-common.accounts :accounts="$accounts" :value="$subItem->account_id"/>--}}
                                    <x-common.account-groups :lineAccounts="true" :parentAccount="$parents"
                                                             :subAccounts="$subAccounts"
                                                             :value="$subItem->account_id"></x-common.account-groups>
                                </td>

                                <!-- Comment -->
                                <td class="col-md-3">
                                    <textarea name="comment[]" class="form-control">{{ $subItem->comment }}</textarea>
                                </td>

                                <td class="col-md-1">
                                    <x-common.unit :value="$subItem->unit_id"/>
                                </td>

                                <!-- Quantity -->
                                <td class="col-md-1">
                                    <input type="text" name="quantity[]" class="form-control text-end quantity float" data-decimal="4"
                                           value="{{ rtrim(rtrim(number_format((float) $subItem->quantity, 4, '.', ''), '0'), '.') }}" min="1" required>
                                </td>

                                <!-- Unit Price -->
                                <td class="col-md-1">
                                    <input type="text" name="unit_price[]"
                                           class="form-control text-end float unit_price" data-decimal="4"
                                           value="{{ rtrim(rtrim(number_format((float) ($subItem->currency && $subItem->fcy_unit_price !== null ? $subItem->fcy_unit_price : $subItem->unit_price), 4, '.', ''), '0'), '.') }}" min="0" required>
                                </td>

                                <!-- Line currency (suppliers with "Allow other currencies"): pick the currency, the rate to {{ $baseCurrency ?? 'SAR' }} fills in by itself ("Edit rate" to change it) -->
                                <td class="rc-col d-none" style="min-width:150px">
                                    <select name="row_currency[]" class="tom-select row-cur" data-live-search="true" data-max-width="130">
                                        @foreach(currencies() as $code => $name)
                                            <option value="{{ $code }}" data-subtext="{{ $name }}" @selected($code == ($subItem->currency ?: ($baseCurrency ?? 'SAR')))>{{ $code }}</option>
                                        @endforeach
                                    </select>
                                    <div class="row-rate-box d-none mt-1">
                                        <input type="text" name="row_rate[]" class="form-control form-control-sm text-end decimal row-rate"
                                               data-decimals="{{ rateDecimals() }}" title="{{ __('Exchange rate') }}"
                                               value="{{ rateFormat(((float) ($subItem->currency_rate ?? 0)) > 0 ? $subItem->currency_rate : 1) }}">
                                    </div>
                                    <small class="row-fcy text-muted d-block"></small>
                                    <a href="#" class="row-rate-edit small d-none">{{ __('Edit rate') }}</a>
                                </td>

                                <!-- Tax -->
                                <td class="col-md-2">
                                    <x-common.tax :value="$subItem->tax_code" width="220" dropdownWidth="250"/>
                                </td>

                                <!-- Amount -->
                                <td class="col-md-1 d-none">
                                    <input type="text" class="form-control text-end row-total"
                                           value="{{ $subItem->unit_price * $subItem->quantity }}"
                                           readonly>
                                </td>

                                <td class="col-md-1 align-content-center">
                                    <div class="d-flex justify-content-between gap-3 action-icons">
                                        <div class="add-row">
                                            <i class="bi bi-plus-circle text-muted"></i>
                                        </div>
                                        <div class="remove-row">
                                            <i class="bi bi-trash text-danger"></i>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                        </tbody>

                        <tfoot class="fw-semibold">
                        <tr>
                            {{--<td>
                                <button type="button" id="addProformaRow" class="btn btn-outline-primary btn-sm">
                                    <i class="bi bi-plus-circle"></i> Add Item
                                </button>
                            </td>--}}
                            <td colspan="6" class="text-end">{{ __('Subtotal') }}</td>
                            <td class="text-end"
                                id="subTotal">{{ number_format($supplier->sub_total, decimals()) }}</td>
                            <td></td>
                        </tr>
                        <tr>
                            <td colspan="6" class="text-end">{{ __('Total Tax') }}</td>
                            <td class="text-end"
                                id="totalTax">{{ number_format($supplier->tax_total, decimals()) }}</td>
                            <td></td>
                        </tr>
                        <tr>
                            @php
                                $baseCurrency = optional(authUserCompany())->base_currency ?? 'SAR';
                                $isForeignCurrency = ($supplier->currency ?? null) && $supplier->currency !== $baseCurrency;
                            @endphp
                            <td colspan="6" class="text-end">
                                {{ __('Grand Total') }}
                                <div class="grand-total-fx {{ $isForeignCurrency ? '' : 'd-none' }}">
                                    <small class="text-muted d-block mt-1">
                                        &asymp; <span id="sarRate">{{ rateFormat($supplier->currency_rate ?? 1) }}</span>
                                        {{ $baseCurrency }}/<span id="fxCurrencyCode">{{ $supplier->currency ?? '' }}</span>
                                    </small>
                                </div>
                            </td>
                            <td class="text-end">
                                <div class="d-flex flex-column align-items-end">
                                    <div class="fw-bold" id="grandNet">{{ number_format($supplier->grand_total, decimals()) }}</div>
                                    <small class="text-muted grand-total-fx {{ $isForeignCurrency ? '' : 'd-none' }}">
                                        <span id="sarEquivalent">{{ number_format(($supplier->grand_total ?? 0) * ($supplier->currency_rate ?? 1), decimals()) }}</span>
                                        {{ $baseCurrency }}
                                    </small>
                                </div>
                            </td>
                            <td></td>
                        </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
            <div class="mt-3 px-4">
                <label class="form-label fw-semibold">{{ __('Terms & Conditions') }}</label>
                <textarea name="terms" class="form-control h-100" rows="4"
                          placeholder="{{ __('Any additional notes...') }}">{{ $supplier->terms }}</textarea>
            </div>
        </div>
        <!-- Remarks -->

    </form>
</div>
<div id="ocr-view" class="container-fluid py-5 d-none text-center" style="background: #f8f9fa;">
    <div class="mx-auto" style="max-width: 500px;">
        <i class="bi bi-cloud-arrow-up fs-1 text-primary"></i>
        <h4 class="mt-3">{{ __('Upload Invoice for OCR') }}</h4>
        <p class="text-muted">{{ __('Upload an image or PDF to automatically fill the form.') }}</p>
        <form id="ocrForm" enctype="multipart/form-data">
            @csrf
            <div class="mb-3">
                <input type="file" name="file" class="form-control" required accept="image/*,.pdf">
            </div>
        </form>
        <div class="d-flex gap-2 justify-content-center">
            <button type="button" id="start-ocr-scan" class="btn btn-primary">{{ __('Start Scanning') }}</button>
            <button type="button" id="btn-cancel-scan" class="btn btn-light">{{ __('Cancel') }}</button>
        </div>
        <div id="ocr-loader" class="mt-3 d-none">
            <div class="spinner-border spinner-border-sm text-primary"></div>
            {{ __('Processing with AI...') }}
        </div>
    </div>
</div>
<script type="text/javascript">
    $(function () {
        //manualFn();
        const $formView = $('#modal-buttons');
        const $ocrView = $('#ocr-view');
        const $btnShowScan = $('#btn-show-scan');
        const $btnShowForm = $('#btn-show-form');

        $btnShowScan.on('click', function () {
            $formView.addClass('d-none');
            $ocrView.removeClass('d-none');
            $(this).addClass('d-none');
            $btnShowForm.removeClass('d-none');
        });

        // 2. Switch View: Scan -> Form
        $btnShowForm.on('click', function () {
            $ocrView.addClass('d-none');
            $formView.removeClass('d-none');
            $(this).addClass('d-none');
            $btnShowScan.removeClass('d-none');
        });
    })

    $('#start-ocr-scan').on('click', function (e) {
        e.preventDefault();

        $('#ocr-view').addClass('d-none');
        $('#modal-buttons').removeClass('d-none');

        const $overlay = $('#scanning-overlay');
        const $content = $('#main-content-area');

        // 1. Show overlay and dim content
        $overlay.css('display', 'flex');
        $content.css('opacity', '0.3');

        let ocrForm = $('#ocrForm')[0];
        let formData = new FormData(ocrForm);
        //$('#output').text('Processing...');
        $.ajax({
            url: '{{ route('ocr.scan') }}',
            type: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            success: function (res) {
                /*jsonData = JSON.stringify(res, null, 4);
                $('#output').text(jsonData);*/

                const data = res.structured_data;

                $('input[name="invoice_number"]').val(data.invoice_details.invoice_no);
                let supplierSelect = $('select[name="supplier"]')[0]; // Get raw DOM element
                supplierSelect.tomselect.setValue(data.supplier.supplier_id);

                let currencySelect = $('select[name="currency"]')[0]; // Get raw DOM element
                currencySelect.tomselect.setValue(data.invoice_details.currency);

                $('textarea[name="terms"]').val(data.notes);

                // Convert DD-MM-YYYY to YYYY-MM-DD for the date input
                function formatToDMY(dateString) {
                    if (!dateString) return '';

                    // Create a date object (handles "21-JAN-26", "2026-01-21", etc.)
                    const dateObj = new Date(dateString);

                    // If the date is invalid, return the original string so you don't lose data
                    if (isNaN(dateObj.getTime())) {
                        console.warn("Could not parse date:", dateString);
                        return dateString;
                    }

                    const day = ("0" + dateObj.getDate()).slice(-2);
                    const month = ("0" + (dateObj.getMonth() + 1)).slice(-2);
                    const year = dateObj.getFullYear();

                    return `${day}-${month}-${year}`;
                }

                function updateFlatpickr(selector, dateStr) {
                    const formatted = formatToDMY(dateStr);
                    const el = $(selector)[0];
                    if (el && el._flatpickr) {
                        el._flatpickr.setDate(formatted, true, "d-m-Y");
                    } else {
                        $(selector).val(formatted);
                    }
                }

// Inside your AJAX Success:
                updateFlatpickr('input[name="invoice_date"]', data.invoice_details.invoice_date);
                updateFlatpickr('input[name="due_date"]', data.invoice_details.due_date);

                const items = data.items;
                const $tbody = $('#SUPPLIER_INVOICE-tbody');

// Optional: Clear existing rows if you want a fresh start
                // $tbody.empty();
                let $newRow
                items.forEach((item, index) => {
                    if (index === 0) {
                        $newRow = $tbody.find('tr:first');
                    } else {
                        $newRow = $tbody.find('tr:first').clone();
                        $newRow.find('input, select, textarea').val('');
                        $newRow.find('select').removeClass('tomselected').removeClass('ts-hidden-accessible');
                        $newRow.find('div.ts-wrapper').remove();
                    }
                    // Clear values in cloned row


                    $newRow.find('select[name="description_id[]"]').val(item.description_id);
                    $newRow.find('textarea[name="comment[]"]').val(item.description);
                    $newRow.find('input[name="quantity[]"]').val(item.quantity);
                    $newRow.find('select[name="unit_id[]"]').val(item.unit);
                    $newRow.find('input[name="unit_price[]"]').val(item.total_excl_vat);

                    // const taxPercent = item.vat_percentage; // e.g., 15 or 18
                    const ocrVat = item.vat_category.toUpperCase(); // e.g., "STANDARD"
                    $newRow.find('select[name="tax[]"]').val(ocrVat);

                    if (index === 0) {
                        let descriptionSelect = $newRow.find('select[name="description_id[]"]')[0];
                        descriptionSelect.tomselect.setValue(item.description_id);

                        let unitSelect = $newRow.find('select[name="unit_id[]"]')[0];
                        unitSelect.tomselect.setValue(item.unit);

                        let taxSelect = $newRow.find('select[name="tax[]"]')[0];
                        taxSelect.tomselect.setValue(item.vat_category);
                    } else {
                        initTomSelectForm($newRow);
                        $tbody.append($newRow);
                    }
                });
                setTimeout(function () {
                    CALCULATION.finalTotals();
                    $('#moduleForm').valid();
                }, 1000);
            },
            error: function (err) {
                toastr.error(err.responseText);
                //$('#output').text('Error: ' + err.responseText);
            },
            complete: function () {
                $overlay.hide();
                $content.css('opacity', '1');
            }
        });
    });

</script>
