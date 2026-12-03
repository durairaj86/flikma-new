<div class="modal-header justify-content-between border-bottom py-3" data-close-title="customer"
     data-modal-title="Customer">
    <div class="row align-items-center bg-white  small">
        <div class="d-flex justify-content-between align-items-center flex-wrap">
            <div class="module-info">
                <span class="fw-semibold fs-5">{{ $customer->name ?? __('New Customer') }}</span> <small
                    class="text-secondary">{{ $customer->row_no ? ' - ' . $customer->row_no : '' }}</small>
            </div>

            <!-- Save & Next Button -->

            {{--<div class="d-flex justify-content-end gap-2">
                <button type="button" class="btn btn-secondary" id="btn-cancel">
                    <i class="bi bi-x-circle me-1"></i> Cancel
                </button>
                <button type="submit" class="btn btn-primary" form="moduleForm" id="modalSaveBtn">
                    <i class="bi bi-save me-1"></i> Save Enquiry
                </button>
            </div>--}}
        </div>
    </div>
    <div id="show-buttons"></div>
</div>
<div class="modal-body p-0">
    <div class="container px-4 py-3 align-items-center" id="modal-buttons" data-buttons="cancel,save"
         data-button-save="Save Customer">
        <!-- Main Card -->
        <div class="row">
            <div class="d-flex justify-content-center">
                <div class="d-inline-block p-1">
                    <ul class="nav status-tabs align-items-center border-bottom mb-0 mt-0 justify-content-center"
                        id="modalTabs" role="tablist">
                        <li class="nav-item me-2">
                            <button
                                class="nav-link px-3 py-2 d-flex align-items-center justify-content-between status-btn active"
                                data-bs-toggle="tab" data-bs-target="#tab-basic"
                                type="button">
                                <i class="bi bi-person-lines-fill me-1"></i> {{ __('Basic Info') }}
                            </button>
                        </li>
                        <li class="nav-item me-2">
                            <button
                                class="nav-link px-3 py-2 d-flex align-items-center justify-content-between status-btn"
                                data-bs-toggle="tab" data-bs-target="#tab-address"
                                type="button">
                                <i class="bi bi-geo-alt-fill me-1"></i> {{ __('Address') }}
                            </button>
                        </li>
                        {{--<li class="nav-item me-2">
                            <button class="nav-link px-3 py-2" data-bs-toggle="tab" data-bs-target="#tab-contact"
                                    type="button">
                                <i class="bi bi-telephone-fill"></i> Contact
                            </button>
                        </li>--}}
                        {{--<li class="nav-item">
                            <button class="nav-link px-3 py-2" data-bs-toggle="tab" data-bs-target="#tab-logistics"
                                    type="button">
                                <i class="bi bi-truck"></i> Logistics
                            </button>
                        </li>--}}
                        <li class="nav-item me-2">
                            <button
                                class="nav-link px-3 py-2 d-flex align-items-center justify-content-between status-btn"
                                data-bs-toggle="tab" data-bs-target="#tab-salesman"
                                type="button">
                                <i class="bi bi-person-badge me-1"></i> {{ __('Salesman') }}
                            </button>
                        </li>
                        <li class="nav-item">
                            <button
                                class="nav-link px-3 py-2 d-flex align-items-center justify-content-between status-btn"
                                data-bs-toggle="tab" data-bs-target="#tab-documents"
                                type="button">
                                <i class="bi bi-file-earmark-text me-1"></i> {{ __('Documents') }}
                            </button>
                        </li>
                    </ul>
                </div>
            </div>

            <form id="moduleForm" novalidate action="{{ request()->url() }}">
                @csrf
                <input type="hidden" name="data-id" value="{{ $customer->id }}">

                <div class="tab-content error-border-off">
                    <!-- Tab 1: Basic Info -->
                    <div class="tab-pane show active" id="tab-basic">
                        <div class="model-form-tab-div">
                            <div class="model-form-sub-title">
                                <h5>{{ __('General') }}</h5>
                            </div>
                            <div class="row">
                                <div class="col-md-4 form-group">
                                    <label class="form-label required">{{ __('Customer Name (English)') }} <sup class="text-danger">*</sup></label>
                                    <input type="text" name="name_en" class="form-control" required
                                           value="{{ $customer->name_en }}">
                                </div>
                                <div class="col-md-4 form-group">
                                    <label class="form-label required">{{ __('Customer Name (Arabic)') }} <sup class="text-danger">*</sup></label>
                                    <input type="text" name="name_ar" class="form-control" dir="rtl" required
                                           value="{{ $customer->name_ar }}">
                                </div>
                                <div class="col-md-4 form-group">
                                    <label class="form-label">{{ __('Default Currency') }}</label>
                                    {{-- a customer with finance documents keeps its currency: invoices and collections are already in it --}}
                                    <x-common.currencies :value="$customer->currency" :locked="$customer->id && $customer->hasFinanceTransactions()"
                                                         :lockedText="__('Locked: this customer already has finance entries, so the currency cannot be changed.')"></x-common.currencies>
                                </div>
                                <div class="col-md-4 form-group">
                                    <label class="form-label d-block">{{ __('Other Currencies') }}</label>
                                    <div class="form-check form-switch">
                                        <input type="checkbox" class="form-check-input" role="switch" id="allow_multi_currency" name="allow_multi_currency" value="1" @checked($customer->allow_multi_currency)>
                                        <label class="form-check-label" for="allow_multi_currency">{{ __('Allow other currencies') }}</label>
                                    </div>
                                    <div class="form-text">{{ __('Off: every document is in the default currency. On: the default is only the starting currency and a document can be in another currency.') }}</div>
                                </div>
                                <div class="col-md-4 form-group">
                                    <label class="form-label" for="contact_person">{{ __('Contact Person') }}</label>
                                    <input type="text" name="contact_person" id="contact_person" class="form-control"
                                           value="{{ $customer->contact_person }}">
                                </div>
                                <div class="col-md-4 form-group">
                                    <label class="form-label required">{{ __('Email') }} <sup class="text-danger">*</sup></label>
                                    <input type="email" name="email" class="form-control" required
                                           value="{{ $customer->email }}">
                                </div>
                                <div class="col-md-4 form-group">
                                    <label class="form-label required">{{ __('Phone') }} <sup class="text-danger">*</sup></label>
                                    <input type="text" name="phone" class="form-control" required inputmode="tel" autocomplete="off"
                                           pattern="^\+?[0-9]{10,15}$" maxlength="16"
                                           data-msg-pattern="{{ __('Enter 10 to 15 digits, with an optional + at the start (spaces and dashes are removed for you).') }}"
                                           value="{{ $customer->phone }}"
                                           oninput="var v=this.value.replace(/[\s\-().]/g,''); if(v!==this.value){this.value=v;}"
                                           placeholder="{{ __('+966501234567') }}">
                                </div>
                                <div class="col-md-4 form-group">
                                    <label class="form-label">{{ __('Alternate Phone') }}</label>
                                    <input type="text" name="alt_phone" class="form-control"
                                           value="{{ $customer->alt_phone }}">
                                </div>
                            </div>
                            <div class="model-form-sub-title">
                                <h5>{{ __('Business Settings') }}</h5>
                            </div>
                            <div class="row">
                                <div class="col-md-4 form-group">
                                    <label class="form-label d-block mb-2">{{ __('Business Type') }}</label>

                                    <div class="form-check form-check-inline">
                                        <input class="form-check-input" type="radio" name="business_type"
                                               id="registered"
                                               value="registered"
                                               required {{ $customer->business_type == 'registered' ? 'checked' : '' }}>
                                        <label class="form-check-label" for="registered">{{ __('Registered') }}</label>
                                    </div>

                                    <div class="form-check form-check-inline">
                                        <input class="form-check-input" type="radio" name="business_type"
                                               id="unregistered"
                                               value="unregistered"
                                            {{ ($customer->business_type != 'registered' || !$customer->business_type == 'unregistered') ? 'checked' : '' }}>
                                        <label class="form-check-label" for="unregistered">{{ __('Unregistered') }}</label>
                                    </div>
                                </div>


                                <div class="col-md-4 form-group">
                                    <label class="form-label">{{ __('CR Number') }}</label>
                                    <input type="text" name="cr_number" id="cr_number" class="form-control"
                                           @if($customer->business_type != 'registered') disabled @endif
                                           value="{{ $customer->cr_number }}">
                                </div>
                                <div class="col-md-4 form-group">
                                    <label class="form-label">{{ __('VAT Number') }}</label>
                                    <input type="text" name="vat_number" id="vat_number" class="form-control"
                                           @if($customer->business_type != 'registered') disabled @endif
                                           value="{{ $customer->vat_number }}">
                                </div>
                            </div>
                            <div class="model-form-sub-title">
                                <h5>{{ __('Credit Settings') }}</h5>
                            </div>
                            <div class="row">
                                <div class="col-md-4 form-group">
                                    <label class="form-label">{{ __('Credit Limit') }}</label>
                                    <input type="text" name="credit_limit" class="decimal form-control" min="0"
                                           value="{{ $customer->credit_limit }}">
                                </div>
                                <div class="col-md-4 form-group">
                                    <label class="form-label">{{ __('Credit Days') }}</label>
                                    <input type="text" name="credit_days" class="integer form-control" min="0"
                                           value="{{ $customer->credit_days }}">
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Tab 2: Address -->
                    <div class="tab-pane" id="tab-address">
                        <div class="model-form-tab-div">
                            <div class="model-form-sub-title">
                                <h5>{{ __('Address') }}</h5>
                            </div>
                            <div class="row">
                                <div class="col-md-4 form-group mb-5">
                                    <label class="form-label">{{ __('Address (English)') }}</label>
                                    <textarea name="address1_en" id="address1_en"
                                              class="form-control h-100">{{ $customer->address1_en }}</textarea>
                                </div>
                                <div class="col-md-4 form-group mb-5">
                                    <label class="form-label">{{ __('Address (Arabic)') }}</label>
                                    <textarea name="address1_ar" id="address1_ar" class="form-control h-100"
                                              dir="rtl">{{ $customer->address1_ar }}</textarea>
                                </div>
                                {{--<div class="col-md-4 form-group">
                                    <label class="form-label">Address Line 2 (English)</label>
                                    <input type="text" name="address2_en" class="form-control"
                                           value="{{ $customer->address2_en }}">
                                </div>
                                <div class="col-md-4 form-group">
                                    <label class="form-label">Address Line 2 (Arabic)</label>
                                    <input type="text" name="address2_ar" class="form-control" dir="rtl"
                                           value="{{ $customer->address2_ar }}">
                                </div>--}}
                                <div class="col-md-4 form-group">
                                    <label class="form-label">{{ __('City (English)') }}</label>
                                    <input type="text" name="city_en" id="city_en" class="form-control"
                                           value="{{ $customer->city_en }}">
                                </div>
                                <div class="col-md-4 form-group">
                                    <label class="form-label">{{ __('City (Arabic)') }}</label>
                                    <input type="text" name="city_ar" id="city_ar" class="form-control" dir="rtl"
                                           value="{{ $customer->city_ar }}">
                                </div>
                                <div class="col-md-4 form-group">
                                    <label class="form-label">{{ __('Building Number') }}</label>
                                    <input type="text" name="building_number" id="building_number" class="form-control"
                                           value="{{ $customer->building_number }}">
                                </div>
                                <div class="col-md-4 form-group">
                                    <label class="form-label">{{ __('Plot No') }}</label>
                                    <input type="text" name="plot_no" id="plot_no" class="form-control"
                                           value="{{ $customer->plot_no }}">
                                </div>
                                <div class="col-md-4 form-group">
                                    <label class="form-label">{{ __('Postal Code') }}</label>
                                    <input type="text" name="postal_code" id="postal_code" class="form-control"
                                           value="{{ $customer->postal_code }}">
                                </div>
                                <div class="col-md-4 form-group">
                                    <label class="form-label">{{ __('Country') }}</label>
                                    <x-common.country :value="$customer->country"></x-common.country>
                                </div>
                            </div>
                        </div>
                    </div>


                    <!-- Tab 4: Logistics -->
                    <div class="tab-pane" id="tab-logistics">
                        <div class="model-form-tab-div">
                            <div class="model-form-sub-title">
                                <h5>{{ __('Logistics') }}</h5>
                            </div>
                            <div class="row">
                                <div class="col-md-4 form-group">
                                    <label class="form-label">{{ __('Preferred Shipping Method') }}</label>
                                    <select name="preferred_shipping" class="tom-select">
                                        <option value="">{{ __('Select') }}</option>
                                        @foreach(shipmentMode() as $mode => $name)
                                            <option
                                                value="{{ $mode }}" @selected($customer->preferred_shipping == $mode)>{{$name}}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-4 form-group">
                                    <label class="form-label">{{ __('Default Port') }}</label>
                                    <input type="text" name="default_port" class="form-control"
                                           value="{{ $customer->default_port }}">
                                </div>
                                <div class="col-md-12 form-group">
                                    <label class="form-label">{{ __('Payment Terms') }}</label>
                                    <textarea name="payment_terms" rows="2"
                                              class="form-control">{{ $customer->payment_terms }}</textarea>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Tab 5: Salesman -->
                    <div class="tab-pane" id="tab-salesman">
                        <div class="model-form-tab-div">
                            <div class="model-form-sub-title">
                                <h5>{{ __('Salesman') }}</h5>
                            </div>
                            <div class="row">
                                <div class="col-md-4 form-group">
                                    <label class="form-label">{{ __('Salesman Name') }}</label>
                                    <x-common.salesperson
                                        :value="$customer->salesperson_id"></x-common.salesperson>
                                </div>
                                <div class="col-md-4 form-group">
                                    <label class="form-label">{{ __('Rank') }}</label>
                                    <select name="rank" class="tom-select" data-placeholder="{{ __('--Select--') }}">
                                        <option value="">{{ __('--Select--') }}</option>
                                        @foreach(\App\Services\Crm\CrmSettings::RANKS as $r => $meaning)
                                            <option value="{{ $r }}" @selected($customer->rank === $r)>{{ $r }} — {{ __($meaning) }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                {{--<div class="col-md-4 form-group">
                                    <label class="form-label">Assigned Since</label>
                                    <input type="text" class="form-control"
                                           value="{{ $customer->salesman_assigned_since ?? \Carbon\Carbon::today()->format('d-m-Y') }}"
                                           disabled>
                                </div>
                                <div class="col-md-4 form-group">
                                    <label class="form-label">Primary</label>
                                    <input type="text" class="form-control" value="Yes" disabled>
                                </div>--}}
                            </div>
                        </div>
                    </div>

                    <!-- Tab 6: Documents -->
                    <div class="tab-pane" id="tab-documents">
                        <div class="model-form-tab-div">
                            <div class="model-form-sub-title">
                                <h5>{{ __('Documents') }}</h5>
                            </div>

                            @if($customer->id && $customer->documents->count())
                                <ul class="list-group mb-3" id="existingDocumentList">
                                    @foreach($customer->documents as $doc)
                                        <li class="list-group-item d-flex justify-content-between align-items-center"
                                            data-document-id="{{ $doc->id }}">
                                            <div class="d-flex align-items-center">
                                                <i class="bi bi-file-earmark-text text-primary fs-5 me-2"></i>
                                                <div>
                                                    <div class="fw-semibold">{{ $doc->title }}</div>
                                                    <small class="text-muted">{{ $doc->file_name }}</small>
                                                </div>
                                            </div>
                                            <div class="d-flex align-items-center gap-3">
                                                <a href="{{ asset('storage/' . $doc->file_path) }}" target="_blank"
                                                   class="text-success" title="{{ __('View') }}">
                                                    <i class="bi bi-eye"></i>
                                                </a>
                                                <a href="{{ asset('storage/' . $doc->file_path) }}"
                                                   download="{{ $doc->file_name }}"
                                                   class="text-primary" title="{{ __('Download') }}">
                                                    <i class="bi bi-download"></i>
                                                </a>
                                                <span class="text-danger cursor-pointer remove-existing-document"
                                                      data-id="{{ $doc->id }}" title="{{ __('Delete') }}">
                                                    <i class="bi bi-trash"></i>
                                                </span>
                                            </div>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif

                            <style>
                                /* The field hints make the input cells taller: pin the row to the top and level the +/delete icons with the input line. */
                                #documentTable > tbody > tr > td { vertical-align: top; }
                                #documentTable > tbody > tr > td.doc-actions { padding-top: calc(.5rem + 9px); }
                                #documentTable .doc-actions .action-icons { align-items: center; }
                            </style>
                            <table class="table align-middle mb-0" id="documentTable">
                                <thead>
                                <tr>
                                    <th>{{ __('Title') }}</th>
                                    <th>{{ __('File') }}</th>
                                    <th width="5%"></th>
                                </tr>
                                </thead>
                                <tbody>
                                <tr>
                                    <td>
                                        <input type="text" name="document_title[]" class="form-control"
                                               placeholder="{{ __('e.g. Trade License') }}">
                                    </td>
                                    <td>
                                        <input type="file" name="document_file[]" class="form-control">
                                    </td>
                                    <td class="doc-actions">
                                        <div class="d-flex justify-content-between gap-3 action-icons">
                                            <div class="add-document-row">
                                                <i class="bi bi-plus-circle text-muted"></i>
                                            </div>
                                            <div class="remove-row">
                                                <i class="bi bi-trash text-danger"></i>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                                </tbody>
                            </table>
                            <div class="form-text mt-2"><i class="bi bi-info-circle me-1"></i>{{ __('Each attachment must be 2 MB or less.') }}</div>
                        </div>
                    </div>

                </div>

            </form>
        </div>
    </div>
</div>
