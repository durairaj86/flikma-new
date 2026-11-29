<div class="g-3 align-items-center <!--bg-white--> border-bottom py-3 px-4 small" style="background:#eee;">
    <div class="d-flex justify-content-between align-items-center flex-wrap">
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-4">
            <div class="module-info">
                <span class="fw-semibold fs-5">{{ $creditNote->row_no ?? __('New Credit Note') }}</span>
            </div>
        </div>
        <div id="show-buttons"></div>
    </div>
</div>

<div class="container-fluid align-items-center px-0 mb-4" id="modal-buttons" data-buttons="cancel,save"
     data-button-save="{{ __('Save Credit Note') }}">
    <form id="moduleForm" novalidate action="{{ request()->url() }}">
        @csrf
        <input type="hidden" name="data-id" value="{{ $creditNote->id }}">

        <!-- HEADER -->
        <div class="mb-4 mt-3 border-0 px-4">
            <div class="card-body">
                <div class="row g-3">

                    <!-- REFERENCE INVOICE (Only If Linked) -->
                    <div class="col-md-4" id="invoice-select-box">
                        <label class="form-label fw-semibold">{{ __('Invoice') }} *</label>
                        <select name="invoice_id" class="tom-select" required data-live-search="true"{!! !empty($prefill) ? ' data-prefill="1"' : '' !!}>
                            <option value="">{{ __('Select Invoice') }}</option>
                            @foreach($customerInvoices as $inv)
                                <option value="{{ $inv->id }}" @selected($creditNote->invoice_id == $inv->id)
                                        data-subtext="{{ $inv->customer->name_en ?? '' }} {{ $inv->job_no }}"
                                        data-customer="{{ $inv->customer->name_en ?? '' }}"
                                        data-job="{{ $inv->job_no }}"
                                        data-amount="{{ number_format((float) $inv->grand_total, 2) }}"
                                        data-short="{{ $inv->customer->name_en ?? '' }}{{ $inv->job_no ? '  ·  ' . $inv->job_no : '' }}">{{ $inv->row_no }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-md-8"><div class="row g-3">

                    <!-- CREDIT NOTE TYPE: "Against Invoice" is the only type, so it is not asked for — choosing an invoice is the choice.
                         The field stays in the form (hidden) so the type is still saved. -->
                    <div class="col-md-4 d-none" id="cn-type-col">
                        <label class="form-label fw-semibold">{{ __('Credit Note Type') }} *</label>
                        <select class="tom-select" required name="credit_note_type" id="creditType">
                            <option value="invoice" @selected($creditNote->credit_note_type == 'invoice')>{{ __('Against Invoice') }}</option>
                            {{--<option value="standalone" @selected($creditNote->credit_note_type == 'standalone')>Standalone</option>--}}
                            {{--<option value="price_adjustment" @selected($creditNote->credit_note_type == 'price_adjustment')>Price Adjustment</option>
                            <option value="cancellation" @selected($creditNote->credit_note_type == 'cancellation')>Cancellation</option>
                            <option value="tax_correction" @selected($creditNote->credit_note_type == 'tax_correction')>Tax Correction</option>--}}
                        </select>
                    </div>

                    <!-- CUSTOMER (filled in from the chosen invoice; hidden for credit notes against an invoice) -->
                    <div class="col-md-4 {{ ($creditNote->credit_note_type ?: 'invoice') === 'invoice' ? 'd-none' : '' }}" id="cn-customer-col">
                        <label class="form-label fw-semibold">{{ __('Customer') }} *</label>
                        <x-common.customers :value="$creditNote->customer_id" :new="false" :required="true"></x-common.customers>
                    </div>

                    <!-- CREDIT NOTE DATE -->
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">{{ __('Credit Note Date') }} *</label>
                        <input type="text" class="form-control datepicker" name="credit_note_date" required
                               value="{{ $creditNote->posted_at }}"{!! $creditNote->posted_at ? '' : ' data-default-date="1"' !!}>
                    </div>

                    <!-- JOB (filled in from the chosen invoice; hidden for credit notes against an invoice) -->
                    <div class="col-md-4 {{ ($creditNote->credit_note_type ?: 'invoice') === 'invoice' ? 'd-none' : '' }}" id="cn-job-col">
                        <label class="form-label fw-semibold">{{ __('Job / File No') }} *</label>
                        <x-common.jobs :jobs="$jobs" :value="$creditNote->job_id" :required="true"/>
                    </div>

                    <!-- LOGISTICS REFERENCES -->
                    {{--<div class="col-md-4">
                        <label class="form-label fw-semibold">BL / AWB No</label>
                        <input type="text" class="form-control" name="ref_no"
                               value="{{ $creditNote->ref_no }}">
                    </div>--}}

                    <!-- REASON CATEGORY -->
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">{{ __('Reason') }} *</label>
                        <select name="reason" class="tom-select" required>
                            <option value="">{{ __('Select Reason') }}</option>
                            <option value="rate_correction" @selected($creditNote->reason == 'rate_correction')>{{ __('Rate Correction') }}</option>
                            <option value="service_cancellation" @selected($creditNote->reason == 'service_cancellation')>{{ __('Service Cancellation') }}</option>
                            <option value="double_entry" @selected($creditNote->reason == 'double_entry')>{{ __('Duplicate Billing') }}</option>
                            <option value="job_change" @selected($creditNote->reason == 'job_change')>{{ __('Job Change Adjustment') }}</option>
                            <option value="manual_adjustment" @selected($creditNote->reason == 'manual_adjustment')>{{ __('Manual Adjustment') }}</option>
                        </select>
                    </div>

                    <!-- CURRENCY -->
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">{{ __('Currency') }} *</label>
                        <x-common.currencies-exchange
                            :value="$creditNote->currency" width="auto"
                            :exchangeRate="$creditNote->currency_rate"/>
                    </div>

                    <!-- ATTACHMENTS -->
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">{{ __('Attachments') }}</label>
                        <input type="file" class="form-control" multiple name="attachments[]">

                        @if($creditNote->documents->count())
                            <small class="text-primary text-decoration-underline cursor-pointer"
                                   data-bs-toggle="offcanvas" data-bs-target="#attachmentsDrawer">
                                {{ $creditNote->documents->count() }} {{ __('Document(s)') }}
                            </small>
                        @endif
                    </div>
                    </div></div>
                </div>

            </div>
        </div>

        <!-- ITEM TABLE -->
        <div class="border-0 mb-4">
            <div class="card-body p-0">
                <table class="table align-middle mb-0" id="creditItemsTable">
                    <thead class="table-light">
                    <tr>
                        <th>{{ __('Description') }}</th>
                        <th>{{ __('Account') }}</th>
                        <th>{{ __('Comment') }}</th>
                        <th>{{ __('Unit') }}</th>
                        <th class="text-end">{{ __('Qty') }}</th>
                        <th class="text-end">{{ __('Price') }}</th>
                        <th class="text-end">{{ __('Tax (%)') }}</th>
                        <th class="text-end d-none">{{ __('Amount') }}</th>
                        <th></th>
                    </tr>
                    </thead>

                    <tbody id="CREDIT_NOTE-tbody" class="error-tooltip-off">
                    @foreach($creditNote->creditNoteSubs as $subItem)
                        <tr class="align-middle main-row">

                            <td class="col-md-3"><x-common.description :value="$subItem->description_id" required="required"/></td>
                            <td class="col-md-2"><x-common.account-groups :lineAccounts="true" :parentAccount="$parents"
                                                                          :subAccounts="$subAccounts"
                                                                          :value="$subItem->account_id"></x-common.account-groups></td>
                            <td class="col-md-2"><textarea name="comment[]" class="form-control">{{ $subItem->comment }}</textarea></td>
                            <td class="col-md-1"><x-common.unit :value="$subItem->unit_id"/></td>

                            <td class="col-md-1">
                                <input type="text" name="quantity[]" class="form-control text-end float quantity"
                                       value="{{ $subItem->quantity }}">
                            </td>

                            <td class="col-md-2">
                                <input type="text" name="unit_price[]" class="form-control text-end float unit_price" data-decimal="4"
                                       value="{{ $subItem->unit_price !== null && $subItem->unit_price !== '' ? rtrim(rtrim(number_format((float) $subItem->unit_price, 4, '.', ''), '0'), '.') : '' }}">
                                {{-- the discount of the invoice line it credits (before VAT), per unit so it follows the quantity --}}
                                <input type="hidden" name="discount[]" class="line-discount" value="{{ (float) ($subItem->discount ?? 0) }}"
                                       data-per-unit="{{ (float) $subItem->quantity > 0 ? round((float) ($subItem->discount ?? 0) / (float) $subItem->quantity, 8) : 0 }}">
                                <div class="small text-muted mt-1 line-discount-note {{ (float) ($subItem->discount ?? 0) > 0 ? '' : 'd-none' }}">{{ __('Discount') }} <b>{{ number_format((float) ($subItem->discount ?? 0), 2) }}</b></div>
                            </td>

                            <td class="col-md-1"><x-common.tax :value="$subItem->tax_code" width="200" dropdown-width="275"/></td>

                            <td class="d-none">
                                <input type="text" class="form-control text-end row-total" readonly
                                       value="{{ number_format($subItem->unit_price * $subItem->quantity - (float) ($subItem->discount ?? 0), lineDecimals()) }}">
                            </td>

                            <td class="align-content-center">
                                <div class="d-flex justify-content-between gap-3 action-icons">
                                    <div class="add-row"><i class="bi bi-plus-circle text-muted"></i></div>
                                    <div class="remove-row"><i class="bi bi-trash text-danger"></i></div>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>

                    <tfoot class="fw-semibold">
                    <tr>
                        <td colspan="6" class="text-end">{{ __('Subtotal') }}</td>
                        <td class="text-end" id="subTotal">
                            {{ number_format((float) $creditNote->sub_total, decimals()) }}
                        </td>
                        <td></td>
                    </tr>
                    <tr>
                        <td colspan="6" class="text-end">{{ __('Total Tax') }}</td>
                        <td class="text-end" id="totalTax">
                            {{ number_format((float) $creditNote->tax_total, decimals()) }}
                        </td>
                        <td></td>
                    </tr>
                    <tr>
                        <td colspan="6" class="text-end">{{ __('Grand Total') }}</td>
                        <td class="text-end fw-bold" id="grandNet">
                            {{ number_format((float) $creditNote->grand_total, decimals()) }}
                        </td>
                        <td></td>
                    </tr>
                    </tfoot>

                </table>

            </div>
        </div>

        <!-- REMARKS -->
        <div class="mt-3 px-4">
            <label class="form-label fw-semibold">{{ __('Terms & Conditions') }}</label>
            <textarea name="terms" class="form-control h-100" rows="4">{{ $creditNote->terms }}</textarea>
        </div>

    </form>
</div>
