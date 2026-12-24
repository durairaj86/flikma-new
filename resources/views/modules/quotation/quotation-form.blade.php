<div class="container-fluid px-4 py-3 align-items-center" id="modal-buttons" data-buttons="cancel,save"
     data-button-save="{{ __('Save Quotation') }}">
    <!-- Meta Info -->
    <div class="row g-3 align-items-center bg-white border-bottom py-2 mb-3 small">
        <div class="d-flex justify-content-between align-items-center flex-wrap">
            <div class="d-flex align-items-center justify-content-between flex-wrap gap-4">
                <div class="module-info">
                    <span
                        class="fw-semibold fs-5">{{ $quotation->row_no ?? (isset($enquiryData) ? __('New Quotation from Enquiry') : __('New Quotation')) }}</span>
                </div>

            </div>

            <!-- Save & Next Button -->
            <div id="show-buttons"></div>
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
    <div class="row">
        <div class="d-flex justify-content-center">
            <div class="d-inline-block p-1">
                <ul class="nav status-tabs align-items-center border-bottom mb-0 mt-0 justify-content-center"
                    id="modalTabs" role="tablist">
                    <li class="nav-item me-2">
                        <button
                            class="nav-link px-3 py-2 d-flex align-items-center justify-content-between status-btn active"
                            data-bs-toggle="tab" data-bs-target="#general"
                            type="button">
                            <i class="bi bi-info-circle me-1"></i> {{ __('General') }}
                        </button>
                    </li>
                    <li class="nav-item me-2">
                        <button class="nav-link px-3 py-2 d-flex align-items-center justify-content-between status-btn"
                                data-bs-toggle="tab" data-bs-target="#container"
                                type="button">
                            <i class="bi bi-layout-wtf me-1"></i> {{ __('Containers') }}
                        </button>
                    </li>
                    <li class="nav-item me-2">
                        <button class="nav-link px-3 py-2 d-flex align-items-center justify-content-between status-btn"
                                data-bs-toggle="tab" data-bs-target="#package"
                                type="button">
                            <i class="bi bi-box-seam me-1"></i> {{ __('Packages') }}
                        </button>
                    </li>
                    <li class="nav-item">
                        <button class="nav-link px-3 py-2 d-flex align-items-center justify-content-between status-btn"
                                data-bs-toggle="tab" data-bs-target="#other"
                                type="button">
                            <i class="bi bi bi-collection me-1"></i> {{ __('Notes & Terms') }}
                        </button>
                    </li>
                    <li class="nav-item me-2">
                        <button class="nav-link px-3 py-2 d-flex align-items-center justify-content-between status-btn"
                                data-bs-toggle="tab" data-bs-target="#charges"
                                type="button">
                            <i class="bi bi-receipt me-1"></i> {{ __('Charges') }}
                        </button>
                    </li>
                </ul>
            </div>
        </div>
        <form id="moduleForm" novalidate action="{{ request()->url() }}">
            @csrf
            <input type="hidden" name="data-id" value="{{ $quotation->id }}">
            <input type="hidden" name="enquiry_id" value="{{ $quotation->enquiry_id }}">

            <div class="tab-content" id="quotationTabsContent">

                <!-- General Tab -->
                <div class="tab-pane show active" id="general" role="tabpanel">

                    <!-- Quotation Info -->
                    <div class="model-form-tab-div">
                        <div class="model-form-sub-title">
                            <h5>{{ __('General') }}</h5>
                        </div>
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label d-flex align-items-center">
                                    {{ __('Customer') }}
                                    <i class="bi bi-info-circle ms-1 text-muted" data-bs-toggle="tooltip"
                                       data-bs-placement="right"
                                       title="{{ __('Enter customer name or select from database') }}"></i>
                                </label>
                                <x-common.customers :value="$quotation->customer_id" :required="true"></x-common.customers>
                                {{--<select id="customer" name="customer" autocomplete="off">
                                    @foreach(\App\Models\Customer\Customer::confirmedCustomers() as $customer)
                                        <option value="{{ encodeId($customer->id) }}"
                                                data-subtext="{{ $customer->email }}">{{ $customer->name_en }}</option>
                                    @endforeach
                                </select>--}}
                            </div>
                            <div class="col-md-4">
                                <label class="form-label d-flex justify-content-between align-items-center">
                                    {{ __('Prospect Customer') }}
                                </label>
                                <select name="prospect" id="prospect" class="tom-select"
                                        data-live-search="true" {{ $quotation->prospect_id ? 'data-has-prospect=true' : '' }}>
                                    <option value="">{{ __('--Select--') }}</option>
                                    @foreach(\App\Models\Prospect\Prospect::prospectCustomers() as $prospect)
                                        <option value="{{ encodeId($prospect->id) }}"
                                                data-subtext="{{ $prospect->row_no }}"
                                            @selected($prospect->id==$quotation->prospect_id)>
                                            {{ $prospect->name }}
                                        </option>
                                    @endforeach
                                    <option data-divider="true"></option>
                                    <option value="__new__" data-type="new" data-module="PROSPECT">{{ __('+ Add New Prospect') }}
                                    </option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label d-flex align-items-center">
                                    {{ __('Quotation Date') }}
                                    <i class="bi bi-info-circle ms-1 text-muted" data-bs-toggle="tooltip"
                                       data-bs-placement="right" title="{{ __('Date on which the quotation is created') }}"></i>
                                </label>
                                <input type="date" class="form-control datepicker" name="posted_at"
                                       autocomplete="off"
                                       value="{{ $quotation->posted_at }}"
                                       maxlength="10">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label d-flex align-items-center">
                                    {{ __('Valid Until') }}
                                    <i class="bi bi-info-circle ms-1 text-muted" data-bs-toggle="tooltip"
                                       data-bs-placement="right" title="{{ __('The last date this quotation is valid') }}"></i>
                                </label>
                                <input type="date" class="form-control datepicker" name="valid_until" autocomplete="off"
                                       value="{{ $quotation->valid_until }}"
                                       maxlength="10">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">{{ __('Select Services') }}</label>
                                <x-common.service :value="$quotation->services"/>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">{{ __('Salesman') }}</label>
                                <x-common.salesperson
                                    :value="$quotation->salesperson_id"></x-common.salesperson>
                            </div>
                            <div class="col-md-8">
                                <label class="form-label" for="q_subject">{{ __('Subject') }}</label>
                                <input type="text" class="form-control" name="subject" id="q_subject" autocomplete="off" maxlength="255"
                                       value="{{ $quotation->subject }}" placeholder="{{ __('e.g. Sea Freight from Chennai to Riyadh') }}">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="q_customer_ref">{{ __('Customer Ref / PO') }}</label>
                                <input type="text" class="form-control" name="customer_ref" id="q_customer_ref" autocomplete="off" maxlength="100"
                                       value="{{ $quotation->customer_ref }}" placeholder="{{ __('e.g. PO 4500020996') }}">
                            </div>
                            {{--<div class="col-md-4">
                                <label class="form-label">Prepared By</label>
                                <input type="text" class="form-control" name="prepared_by" autocomplete="off" maxlength="50">
                            </div>--}}
                        </div>
                    </div>

                    <!-- Cargo Routing -->
                    <div class="model-form-tab-div">
                        <div class="model-form-sub-title">
                            <h5>{{ __('Cargo Routing') }}</h5>
                        </div>
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label for="activity_id" class="form-label">{{ __('Department') }}</label>
                                <x-common.activity
                                    :value="$quotation->activity_id"></x-common.activity>
                            </div>
                            {{--<div class="col-md-4">
                                <label class="form-label">Shipment Mode</label>
                                <select class="form-control tom-select" name="shipment_mode" id="shipment_mode">
                                    @foreach(shipmentMode() as $modeId => $mode)
                                        <option
                                            value="{{ $modeId }}" @selected($quotation->shipment_mode == $modeId)>{{ $mode }}</option>
                                    @endforeach
                                </select>
                            </div>--}}
                            {{--<div class="col-md-4">
                                <label class="form-label">Shipment Category</label>
                                <select class="form-control tom-select" name="shipment_category">
                                    @foreach(shipmentCategory() as $shipmentId => $shipmentType)
                                        <option
                                            value="{{ $shipmentId }}" @selected($quotation->shipment_category == $shipmentId)>{{ $shipmentType }}</option>
                                    @endforeach
                                </select>
                            </div>--}}

                            <div class="col-md-4">
                                <label class="form-label">{{ __('Place of Receipt') }}</label>
                                <input type="text" class="form-control" name="place_of_receipt" autocomplete="off"
                                       value="{{ $quotation->place_of_receipt }}"
                                       maxlength="100">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">{{ __('Origin') }}</label>
                                <select id="pol" name="pol" class="tom-select-search" autocomplete="off"
                                        data-placeholder="{{ __('--Select Origin--') }}">
                                    <option value="">{{ __('--Select Origin--') }}</option>
                                    @if($quotation->pol)
                                        <option value="{{ $quotation->pol }}" selected>{{ $quotation->pol }}</option>
                                    @endif
                                    @foreach($polPod as $pol)
                                        <option value="{{ $pol->code . ' - ' . $pol->name }}" data-code="{{ $pol->code }}">{{ $pol->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">{{ __('Destination') }}</label>
                                <select id="pod" name="pod" class="tom-select-search" autocomplete="off"
                                        data-placeholder="{{ __('--Select Destination--') }}">
                                    <option value="" @selected(!$quotation->pod)>{{ __('--Select Destination--') }}
                                    </option>
                                    @if($quotation->pod)
                                        <option value="{{ $quotation->pod }}" selected>{{ $quotation->pod }}</option>
                                    @endif
                                    @foreach($polPod as $pod)
                                        <option value="{{ $pod->code . ' - ' . $pod->name }}" data-code="{{ $pod->code }}">{{ $pod->name }}</option>
                                    @endforeach
                                </select>
                                <div id="rateSheetHint" class="form-text text-primary" style="display:none;"></div>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">{{ __('Place of Delivery') }}</label>
                                <input type="text" class="form-control" name="place_of_delivery" autocomplete="off"
                                       value="{{ $quotation->place_of_delivery }}"
                                       maxlength="100">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">{{ __('Final Destination') }}</label>
                                <input type="text" class="form-control" name="final_destination" autocomplete="off"
                                       value="{{ $quotation->final_destination }}"
                                       maxlength="100">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">{{ __('Pickup Date') }}</label>
                                <input type="date" name="pickup_date" id="pickup_date"
                                       class="form-control rounded-3 datepicker"
                                       value="{{ $quotation->pickup_date }}">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">{{ __('Pickup Address') }}</label>
                                <textarea name="pickup_address" id="pickup_address"
                                          class="form-control rounded-3">{{ $quotation->pickup_address }}</textarea>
                            </div>
                            {{--<div class="col-md-6 ">
                                <label class="form-label d-flex align-items-center">
                                    Carrier / Line
                                    <i class="bi bi-info-circle ms-1 text-muted" data-bs-toggle="tooltip"
                                       data-bs-placement="right" title="Enter carrier name, suggestions will appear"></i>
                                </label>
                                <select class="form-control tom-select" data-live-search="true">
                                    <option value="">select</option>
                                </select>
                            </div>--}}
                        </div>
                    </div>
                    <div class="model-form-tab-div">
                        <div class="model-form-sub-title">
                            <h5>{{ __('Cargo Details') }}</h5>
                        </div>
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label" id="lbl-carrier">{{ __('Carrier / Line') }}</label>
                                <select id="carrier" name="carrier" class="tom-select-search" data-live-search="true"
                                        data-placeholder="{{ __('--Select Carrier--') }}" autocomplete="off">
                                    <option value="">{{ __('--Select--') }}</option>
                                    <option value="{{ $quotation->carrier }}" @selected(filled($quotation->carrier))>{{ $quotation->carrier }}</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">{{ __('Shipper') }}</label>
                                <input type="text" name="shipper" id="shipper"
                                       class="form-control rounded-3"
                                       value="{{ $quotation->shipper }}">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">{{ __('Incoterm') }}</label>
                                <select class="tom-select" name="incoterm" data-live-search="true">
                                    <option value="">{{ __('Select') }}</option>
                                    @foreach(incoterms() as $incoterm)
                                        <option value="{{ $incoterm->code }}"
                                                data-subtext="{{ $incoterm->description }}" @selected($quotation->incoterm == $incoterm->code)>{{ $incoterm->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">{{ __('Commodity') }}</label>
                                <input type="text" name="commodity" id="commodity" class="form-control rounded-3"
                                       value="{{ $quotation->commodity }}">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="q_shipment_category">{{ __('Shipment Category') }}</label>
                                <select class="tom-select" name="shipment_category" id="q_shipment_category">
                                    <option value="">{{ __('Select') }}</option>
                                    @foreach(shipmentCategory() as $categoryId => $categoryName)
                                        <option value="{{ $categoryId }}" @selected($quotation->shipment_category == $categoryId)>{{ __($categoryName) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="q_stackable">{{ __('Stackable') }}</label>
                                <select class="tom-select" name="stackable" id="q_stackable">
                                    <option value="">{{ __('Select') }}</option>
                                    <option value="1" @selected($quotation->stackable === true)>{{ __('Stackable') }}</option>
                                    <option value="0" @selected($quotation->stackable === false)>{{ __('Non-stackable') }}</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="q_cargo_type">{{ __('Cargo Type') }}</label>
                                <select class="tom-select" name="cargo_type" id="q_cargo_type">
                                    <option value="">{{ __('Select') }}</option>
                                    @foreach(\App\Models\Quotation\Quotation::CARGO_TYPES as $k => $label)
                                        <option value="{{ $k }}" @selected($quotation->cargo_type === $k)>{{ __($label) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="q_weight_class">{{ __('Weight') }}</label>
                                <select class="tom-select" name="weight_class" id="q_weight_class">
                                    <option value="">{{ __('Select') }}</option>
                                    @foreach(\App\Models\Quotation\Quotation::WEIGHT_CLASSES as $k => $label)
                                        <option value="{{ $k }}" @selected($quotation->weight_class === $k)>{{ __($label) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-8">
                                <label class="form-label d-flex align-items-center" for="q_cargo_summary">{{ __('Cargo Summary (print)') }}
                                    <i class="bi bi-info-circle ms-1 text-muted" data-bs-toggle="tooltip" data-bs-placement="right"
                                       title="{{ __('Leave empty to build it from volume, mode, category, stackable, cargo type and weight') }}"></i>
                                </label>
                                <input type="text" class="form-control" name="cargo_summary" id="q_cargo_summary" autocomplete="off" maxlength="255"
                                       value="{{ $quotation->cargo_summary }}" placeholder="{{ $quotation->exists ? $quotation->cargoSummaryLine() : __('e.g. 3 Crates / CW: 1568 KG / STACKABLE / NON-DG / GENERAL CARGO') }}">
                            </div>
                            {{--<div class="col-md-6 ">
                                <label class="form-label d-flex align-items-center">
                                    Carrier / Line
                                    <i class="bi bi-info-circle ms-1 text-muted" data-bs-toggle="tooltip"
                                       data-bs-placement="right" title="Enter carrier name, suggestions will appear"></i>
                                </label>
                                <select class="form-control tom-select" data-live-search="true">
                                    <option value="">select</option>
                                </select>
                            </div>--}}
                        </div>
                    </div>

                </div>

                <!-- Container Tab -->
                <div class="tab-pane mt-4" id="container" role="tabpanel">
                    <div class="mb-3">
                        <table class="table" id="containerTable">
                            <thead>
                            <tr>
                                <th>{{ __('Size') }}</th>
                                <th>{{ __('Type') }}</th>
                                <th>{{ __('Number') }}</th>
                                <th>{{ __('Seal No') }}</th>
                                <th>{{ __('Gross Weight (Kg)') }}</th>
                                <th>{{ __('Net Weight (Kg)') }}</th>
                                <th>{{ __('Volume (CBM)') }}</th>
                                <th>{{ __('Hazardous') }}</th>
                                <th>{{ __('Quantity & UOM') }}</th>
                                <th>{{ __('Remarks') }}</th>
                                <th width="5%"></th>
                            </tr>
                            </thead>
                            <tbody>
                            @php
                                $containers = $quotation->containers && $quotation->containers->count() > 0
                                    ? $quotation->containers
                                    : [new \App\Models\Quotation\QuotationContainer()];
                            @endphp
                            @foreach($containers as $container)
                                <tr>
                                    <td>
                                        <x-common.container_size :value="$container->container_size ?? ''"/>
                                    </td>

                                    <td>
                                        <x-common.container_types :value="$container->container_type ?? null"/>
                                    </td>

                                    <td>
                                        <input type="text" name="container_no[]" class="form-control"
                                               placeholder="ABC1234567" value="{{ $container->container_number ?? '' }}">
                                    </td>

                                    <td>
                                        <input type="text" name="seal_no[]" class="form-control"
                                               placeholder="SEAL001" value="{{ $container->seal_number ?? '' }}">
                                    </td>

                                    <td>
                                        <input type="text" name="gross[]" class="form-control float" maxlength="10"
                                               step="0.01" value="{{ $container->gross_weight ?? '' }}">
                                    </td>

                                    <td>
                                        <input type="text" name="net[]" class="form-control float"
                                               step="0.01" value="{{ $container->net_weight ?? '' }}">
                                    </td>

                                    <td>
                                        <input type="text" name="vol[]" class="form-control float"
                                               step="0.01" value="{{ $container->volume ?? '' }}">
                                    </td>

                                    <td>
                                        <select name="haz[]" class="tom-select">
                                            <option value="0" {{ ($container->hazardous ?? '') == 0 ? 'selected':'' }}>
                                                {{ __('No') }}
                                            </option>
                                            <option value="1" {{ ($container->hazardous ?? '') == 1 ? 'selected':'' }}>
                                                {{ __('Yes') }}
                                            </option>
                                        </select>
                                    </td>

                                    <td>
                                        <div class="input-group">
                                            <input type="text" step="0.01" name="container_qty[]"
                                                   class="form-control integer" maxlength="6"
                                                   placeholder="{{ __('Qty') }}"
                                                   value="{{ $container->qty ?? '' }}">
                                            <select name="container_uom[]" class="tom-select">
                                                <option value="PCS" {{ ($container->uom ?? '')=='PCS'?'selected':'' }}>
                                                    PCS
                                                </option>
                                                <option value="CTN" {{ ($container->uom ?? '')=='CTN'?'selected':'' }}>
                                                    CTN
                                                </option>
                                                <option value="PKG" {{ ($container->uom ?? '')=='PKG'?'selected':'' }}>
                                                    PKG
                                                </option>
                                                <option value="MT" {{ ($container->uom ?? '')=='MT'?'selected':'' }}>
                                                    MT
                                                </option>
                                            </select>
                                        </div>
                                    </td>

                                    <td>
                                        <input type="text" name="container_remark[]" class="form-control"
                                               placeholder="{{ __('Notes') }}" value="{{ $container->remarks ?? '' }}">
                                    </td>

                                    <td class=" align-content-center">
                                        <div class="d-flex justify-content-between gap-3 action-icons">
                                            <div class="addContainerRow">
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
                        </table>
                    </div>

                </div>

                <!-- Package Tab -->
                <div class="tab-pane mt-4" id="package" role="tabpanel">
                    <table class="table align-middle" id="packageTable">
                        <thead>
                        <tr>
                            <th>{{ __('Type') }}</th>
                            <th>{{ __('Description') }}</th>
                            <th>{{ __('Qty') }}</th>
                            <th>{{ __('L (cm)') }}</th>
                            <th>{{ __('W (cm)') }}</th>
                            <th>{{ __('H (cm)') }}</th>
                            <th>{{ __('Weight (Kg)') }}</th>
                            <th>{{ __('Volume (m3)') }}</th>
                            <th>{{ __('Total Weight (Kg)') }}</th>
                            <th>{{ __('Chargeable Weight (Kg)') }}</th>
                            <th width="5%"></th>
                        </tr>
                        </thead>
                        <tbody>
                        @php
                            $packages = $quotation->packages && $quotation->packages->count() > 0
                                ? $quotation->packages
                                : [new \App\Models\Quotation\QuotationPackage()];
                        @endphp
                        @foreach($packages as $package)
                            <tr>
                                <td>
                                    <select name="package_type[]" class="tom-select" data-max-width="100">
                                        <option value="">{{ __('Select') }}</option>
                                        @foreach(packageType() as $id => $name)
                                            <option value="{{ $id }}"
                                                {{ $package && $package->package_type == $id ? 'selected' : '' }}>
                                                {{ $name }}
                                            </option>
                                        @endforeach
                                    </select>
                                </td>

                                <td>
                                    <input type="text" name="description_goods[]" class="form-control"
                                           value="{{ $package->description_goods ?? '' }}">
                                </td>

                                <td>
                                    <input type="text" name="quantity[]" class="form-control integer quantity"
                                           data-decimal="3"
                                           value="{{ amountFormat($package->quantity,3) ?? '' }}">
                                </td>

                                <td>
                                    <input type="text" name="length[]" class="form-control float length"
                                           data-decimal="3"
                                           value="{{ amountFormat($package->length,3) ?? '' }}">
                                </td>

                                <td>
                                    <input type="text" name="width[]" class="form-control float width" data-decimal="3"
                                           value="{{ amountFormat($package->width,3) ?? '' }}">
                                </td>

                                <td>
                                    <input type="text" name="height[]" class="form-control float height"
                                           data-decimal="3"
                                           value="{{ amountFormat($package->height,3) ?? '' }}">
                                </td>

                                <td>
                                    <input type="text" name="package_weight[]" class="form-control float weight"
                                           data-decimal="3"
                                           value="{{ amountFormat($package->package_weight,3) ?? '' }}">
                                </td>

                                <td>
                                    <input type="text" name="package_volume[]" class="form-control float volume"
                                           value="{{ amountFormat($package->volume,3) ?? '' }}">
                                </td>

                                <td>
                                    <input type="text" name="total_weight[]" class="form-control float total_weight"
                                           data-decimal="3"
                                           value="{{ amountFormat($package->total_weight,3) ?? '' }}">
                                </td>

                                <td>
                                    <input type="text" name="chargeable_weight[]"
                                           class="form-control float chargeable_weight" data-decimal="3"
                                           value="{{ amountFormat($package->chargeable_weight,3) ?? '' }}">
                                </td>

                                <td class="align-content-center">
                                    <div class="d-flex justify-content-between gap-3 action-icons">
                                        <div class="addPackageRow">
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
                    </table>
                </div>

                <!-- Charges Tab -->
                <div class="tab-pane mt-4" id="charges" role="tabpanel">
                    {{-- Rates the company has agreed for this origin / destination (Sales > Rate Sheets) --}}
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <button type="button" id="btnRateSheets" class="btn btn-sm btn-outline-primary rounded-pill px-3">
                            <i class="bi bi-tags me-1"></i>{{ __('Rate sheets') }} <span class="badge bg-primary ms-1" id="rateSheetCount"></span>
                        </button>
                        <span class="small text-muted">{{ __('Add freight from the agreed rates for this origin and destination.') }}</span>
                    </div>
                    @if($quotation->cost_total)
                        {{-- cost from the carrier selected on the enquiry: internal, never printed or sent --}}
                        <input type="hidden" name="carrier_rate_id" value="{{ $quotation->carrier_rate_id }}">
                        <div class="alert alert-light border d-flex flex-wrap align-items-center gap-3 py-2 mb-3" id="carrierCostBar" data-cost="{{ $quotation->cost_total }}">
                            <span><i class="bi bi-truck me-1"></i>{{ __('Carrier cost') }}: <b>{{ $quotation->carrier }}</b> {{ number_format((float) $quotation->cost_total, decimals()) }}</span>
                            <span>{{ __('Selling total') }}: <b id="carrierSelling">0.00</b></span>
                            <span>{{ __('Margin') }}: <b id="carrierMargin">0.00</b> <small id="carrierMarginPct" class="text-muted"></small></span>
                            <small class="text-muted ms-auto"><i class="bi bi-lock me-1"></i>{{ __('Internal only: not shown to the customer.') }}</small>
                        </div>
                        <script>
                            setTimeout(function () {
                                const bar = document.getElementById('carrierCostBar'), tot = document.getElementById('chgGrandLocal');
                                if (!bar || !tot) return;
                                const cost = parseFloat(bar.dataset.cost) || 0;
                                const upd = function () {
                                    const sell = parseFloat(String(tot.textContent).replace(/,/g, '')) || 0, m = sell - cost;
                                    document.getElementById('carrierSelling').textContent = sell.toFixed(2);
                                    const el = document.getElementById('carrierMargin');
                                    el.textContent = m.toFixed(2);
                                    el.className = m < 0 ? 'text-danger' : 'text-success';
                                    document.getElementById('carrierMarginPct').textContent = sell > 0 ? '(' + (m / sell * 100).toFixed(1) + '%)' : '';
                                };
                                new MutationObserver(upd).observe(tot, {childList: true, characterData: true, subtree: true});
                                upd();
                            }, 0);
                        </script>
                    @endif
                    <div id="rateSheetPanel" class="border rounded-3 p-2 mb-3 bg-light" style="display:none;"></div>

                    {{-- Carrier options: the same lane with different carriers (Option 1 MSC, Option 2 Maersk ...). Each charge line below
                         belongs to one option or to all of them. Leave the row empty for a quotation with a single carrier. --}}
                    @php
                        $options = $quotation->relationLoaded('options') && $quotation->options->count() ? $quotation->options->values() : collect([null]);
                        $optNoById = $quotation->relationLoaded('options') ? $quotation->options->pluck('option_no', 'id')->all() : [];
                    @endphp
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                        <h6 class="mb-0 fw-semibold"><i class="bi bi-signpost-split me-1"></i>{{ __('Carrier Options') }}</h6>
                        <span class="small text-muted">{{ __('Same route, different carriers. Each option prints with its transit details and rates.') }}</span>
                        @if($quotation->enquiry_id)
                            <button type="button" id="btnPickCarrierRates" class="btn btn-sm btn-outline-primary rounded-pill px-3 ms-auto"
                                    data-enquiry="{{ $quotation->enquiry_id }}">
                                <i class="bi bi-truck me-1"></i>{{ __('Pick from carrier rates') }}
                            </button>
                        @endif
                    </div>
                    <div id="carrierRatePanel" class="border rounded-3 p-2 mb-2 bg-light" style="display:none;"></div>
                    <div class="table-responsive mb-4">
                        <table class="table table-bordered table-sm align-middle" id="optionsTable">
                            <thead class="table-light">
                            <tr>
                                <th class="text-center" style="width:62px" title="{{ __('The option the customer chose (counts in the quotation value and the job)') }}">{{ __('Chosen') }}</th>
                                <th class="text-center" style="width:62px">{{ __('Option') }}</th>
                                <th style="min-width:150px" class="opt-lbl-carrier">{{ __('Carrier') }}</th>
                                <th style="min-width:120px" class="opt-lbl-pol">{{ __('POL') }}</th>
                                <th style="min-width:120px" class="opt-lbl-pod">{{ __('POD') }}</th>
                                <th style="min-width:110px">{{ __('Transit Time') }}</th>
                                <th style="min-width:100px" class="opt-lbl-free">{{ __('Free Time at POD') }}</th>
                                <th style="min-width:100px" class="opt-col-etd">{{ __('Tentative ETD') }}</th>
                                <th style="min-width:120px">{{ __('Routing') }}</th>
                                <th style="min-width:110px" class="opt-col-truck">{{ __('Truck Type') }}</th>
                                <th style="min-width:160px">{{ __('Remarks') }}</th>
                                <th style="width:70px" class="text-center">{{ __('Action') }}</th>
                            </tr>
                            </thead>
                            <tbody id="optionsBody">
                            @foreach($options as $i => $opt)
                                <tr class="option-row">
                                    <td class="text-center">
                                        <input type="radio" class="form-check-input opt-primary" name="opt_primary" value="{{ $i + 1 }}"
                                               aria-label="{{ __('Chosen') }}" @checked($opt ? $opt->is_primary : $i === 0)>
                                    </td>
                                    <td class="text-center fw-semibold">
                                        <span class="opt-no-label">{{ $i + 1 }}</span>
                                        <input type="hidden" name="opt_no[]" class="opt-no" value="{{ $i + 1 }}">
                                        <input type="hidden" name="opt_rate_id[]" class="opt-rate-id" value="{{ $opt->carrier_rate_id ?? '' }}">
                                    </td>
                                    <td><input type="text" name="opt_carrier[]" class="form-control form-control-sm opt-carrier" maxlength="100" autocomplete="off"
                                               value="{{ $opt->carrier ?? '' }}" placeholder="{{ __('e.g. MSC') }}"></td>
                                    <td><input type="text" name="opt_pol[]" class="form-control form-control-sm" maxlength="100" autocomplete="off"
                                               value="{{ $opt->pol ?? '' }}" placeholder="{{ __('Same as route') }}"></td>
                                    <td><input type="text" name="opt_pod[]" class="form-control form-control-sm" maxlength="100" autocomplete="off"
                                               value="{{ $opt->pod ?? '' }}" placeholder="{{ __('Same as route') }}"></td>
                                    <td><input type="text" name="opt_transit[]" class="form-control form-control-sm" maxlength="50" autocomplete="off"
                                               value="{{ $opt->transit_time ?? '' }}" placeholder="{{ __('e.g. 26 days approx.') }}"></td>
                                    <td><input type="text" name="opt_free_time[]" class="form-control form-control-sm" maxlength="50" autocomplete="off"
                                               value="{{ $opt->free_time ?? '' }}" placeholder="{{ __('e.g. 14 days') }}"></td>
                                    <td class="opt-col-etd"><input type="text" name="opt_etd[]" class="form-control form-control-sm" maxlength="50" autocomplete="off"
                                               value="{{ $opt->etd ?? '' }}" placeholder="{{ __('e.g. 20th Dec') }}"></td>
                                    <td><input type="text" name="opt_routing[]" class="form-control form-control-sm" maxlength="100" autocomplete="off"
                                               value="{{ $opt->routing ?? '' }}" placeholder="{{ __('Direct / Via Khor Fakkan') }}"></td>
                                    <td class="opt-col-truck"><input type="text" name="opt_truck[]" class="form-control form-control-sm" maxlength="50" autocomplete="off"
                                               list="truckTypeList" value="{{ $opt->truck_type ?? '' }}" placeholder="{{ __('e.g. 3 Ton') }}"></td>
                                    <td><input type="text" name="opt_remarks[]" class="form-control form-control-sm" maxlength="500" autocomplete="off"
                                               value="{{ $opt->remarks ?? '' }}" placeholder="{{ __('e.g. Subject to EEC USD 200/CTNS') }}"></td>
                                    <td class="text-center">
                                        <div class="d-flex justify-content-center gap-2">
                                            <button type="button" class="btn btn-link p-0 opt-add-row" title="{{ __('Add option') }}" aria-label="{{ __('Add option') }}"><i class="bi bi-plus-circle text-muted"></i></button>
                                            <button type="button" class="btn btn-link p-0 opt-remove-row" title="{{ __('Remove option') }}" aria-label="{{ __('Remove option') }}"><i class="bi bi-trash text-danger"></i></button>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                        <datalist id="truckTypeList">
                            @foreach(\App\Models\Quotation\QuotationOption::TRUCK_TYPES as $truck)
                                <option value="{{ $truck }}"></option>
                            @endforeach
                        </datalist>
                    </div>
                    <h6 class="fw-semibold mb-2"><i class="bi bi-receipt me-1"></i>{{ __('Charges') }}
                        <span class="small text-muted fw-normal ms-2">{{ __('Fixed lines are counted; Approx. prints the amount as approximate; As per actual prints no amount.') }}</span></h6>
                    <div class="table-responsive">
                        <table class="table table-bordered table-sm align-middle" id="chargesTable">
                            <thead class="table-light">
                            <tr>
                                <th class="text-center" style="width:38px">#</th>
                                <th style="min-width:200px">{{ __('Charge Description') }}</th>
                                <th style="min-width:110px">{{ __('Option') }}</th>
                                <th style="min-width:110px">{{ __('Basis') }}</th>
                                <th style="min-width:110px">{{ __('Unit') }}</th>
                                <th style="min-width:60px">{{ __('Qty') }}</th>
                                <th style="min-width:85px">{{ __('Currency') }}</th>
                                <th style="min-width:80px">{{ __('Ex.Rate') }}</th>
                                <th style="min-width:100px">{{ __('Amount/Qty') }}</th>
                                <th style="min-width:105px">{{ __('FCY Amount') }}</th>
                                <th style="min-width:110px">{{ __('Amount (Local)') }}</th>
                                <th style="min-width:100px">{{ __('Tax Group') }}</th>
                                <th style="min-width:140px">{{ __('Remarks') }}</th>
                                <th style="width:70px" class="text-center">{{ __('Action') }}</th>
                            </tr>
                            </thead>
                            <tbody id="chargesBody">
                            @php
                                $charges = $quotation->charges && $quotation->charges->count() > 0
                                    ? $quotation->charges
                                    : [null];
                            @endphp
                            @foreach($charges as $i => $charge)
                                <tr class="charge-row">
                                    <td class="text-center text-muted small chg-line-no">{{ $i + 1 }}</td>
                                    <td>
                                        <select name="chg_description[]" class="tom-select chg-description" data-live-search="true" data-dropdown-parent="body" data-dropdown-width="300" data-placeholder="{{ __('— Select —') }}">
                                            <option value="">{{ __('— Select —') }}</option>
                                            @foreach($chargeDescriptions as $desc)
                                                <option value="{{ $desc->description }}"
                                                    @selected(($charge->charge_description ?? '') === $desc->description)>
                                                    {{ $desc->description }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td>
                                        @php
                                            $chgOptNo = !$charge ? 0 : ($charge->option_id ? (int) ($optNoById[$charge->option_id] ?? 0) : (int) ($charge->option_no ?? 0));
                                        @endphp
                                        <select name="chg_option[]" class="tom-select chg-option" data-live-search="true" data-dropdown-parent="body" data-dropdown-width="160">
                                            <option value="0">{{ __('All options') }}</option>
                                            @foreach($options as $oi => $opt)
                                                <option value="{{ $oi + 1 }}" @selected($chgOptNo === $oi + 1)>{{ __('Option :n', ['n' => $oi + 1]) }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td>
                                        <select name="chg_basis[]" class="tom-select chg-basis" data-live-search="true" data-dropdown-parent="body" data-dropdown-width="160">
                                            @foreach(\App\Models\Quotation\QuotationCharge::BASES as $bk => $bl)
                                                <option value="{{ $bk }}" @selected(($charge->basis ?? 'fixed') === $bk)>{{ __($bl) }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td>
                                        <select name="chg_unit[]" class="tom-select chg-unit" data-live-search="true" data-dropdown-parent="body" data-dropdown-width="200">
                                            <option value="">{{ __('— Select —') }}</option>
                                            @foreach(\App\Models\Master\Unit::units([], [$charge->unit ?? '']) as $unit)
                                                <option value="{{ $unit->unit_name }}" @if($unit->off) data-off="1" @endif
                                                    @selected(($charge->unit ?? '') === $unit->unit_name)>
                                                    {{ $unit->unit_name }}{{ $unit->unit_symbol ? ' ('.$unit->unit_symbol.')' : '' }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td>
                                        <input type="text" name="chg_qty[]"
                                               class="integer form-control form-control-sm chg-qty"
                                               value="{{ $charge->qty ?? 1 }}" min="1" step="1">
                                    </td>
                                    <td>
                                        <select name="chg_currency[]" class="tom-select chg-currency" data-live-search="true" data-dropdown-parent="body" data-dropdown-width="120">
                                            @foreach(currencies() as $code => $name)
                                                <option value="{{ $code }}"
                                                    @selected(($charge->currency ?? 'SAR') === $code)>{{ $code }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td>
                                        <input type="text" name="chg_ex_rate[]"
                                               class="decimal form-control form-control-sm chg-ex-rate"
                                               value="{{ $charge->ex_rate ?? 1 }}" data-decimals="6" min="0">
                                    </td>
                                    <td>
                                        <input type="text" name="chg_amt_qty[]"
                                               class="decimal form-control form-control-sm chg-amt-qty"
                                               value="{{ $charge->amount_per_qty ?? '' }}"
                                               data-decimals="4" min="0" placeholder="0.0000">
                                    </td>
                                    <td>
                                        <input type="text" name="chg_fcy_amount[]"
                                               class="decimal form-control form-control-sm chg-fcy-amount bg-light"
                                               value="{{ $charge->fcy_amount ?? '' }}"
                                               data-decimals="4" readonly placeholder="0.0000">
                                    </td>
                                    <td>
                                        <input type="text" name="chg_local_amount[]"
                                               class="decimal form-control form-control-sm chg-local-amount bg-light"
                                               value="{{ $charge->local_amount ?? '' }}"
                                               data-decimals="4" readonly placeholder="0.0000">
                                    </td>
                                    <td>
                                        <select name="chg_tax_group[]" class="tom-select chg-tax" data-live-search="true" data-dropdown-parent="body" data-dropdown-width="260">
                                            <option value="">—</option>
                                            @foreach(collect(vat())->whereNull('reason') as $vat)
                                                <option value="{{ $vat['code'] }}"
                                                        data-subtext="{{ $vat['description'] }}"
                                                    @selected(($charge->tax_group_code ?? '') === $vat['code'])>
                                                    {{ $vat['name'] }} ({{ $vat['percent'] }}%)
                                                </option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td>
                                        <input type="text" name="chg_remarks[]" class="form-control form-control-sm"
                                               value="{{ $charge->remarks ?? '' }}" autocomplete="off">
                                    </td>
                                    <td class="align-content-center">
                                        <div class="d-flex justify-content-between gap-2 action-icons">
                                            <div class="chg-add-row" title="{{ __('Add') }}">
                                                <i class="bi bi-plus-circle text-muted"></i>
                                            </div>
                                            <div class="chg-clone-row" title="{{ __('Clone') }}">
                                                <i class="bi bi-copy text-muted"></i>
                                            </div>
                                            <div class="chg-remove-row" title="{{ __('Delete') }}">
                                                <i class="bi bi-trash text-danger"></i>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                            <tfoot>
                            <tr class="table-light fw-semibold small">
                                <td colspan="9" class="text-end pe-2">{{ __('Totals:') }} <span class="fw-normal text-muted" id="chgTotalsFor"></span></td>
                                <td><span id="chgGrandFcy">0.00</span></td>
                                <td><span id="chgGrandLocal">0.00</span></td>
                                <td colspan="3"></td>
                            </tr>
                            <tr class="small" id="chgOptionTotalsRow" style="display:none;">
                                <td colspan="14" class="text-end pe-2" id="chgOptionTotals"></td>
                            </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>

                <!-- Other Info Tab: notes and the printed term sections -->
                <div class="tab-pane" id="other" role="tabpanel">
                    <div class="row g-3 mt-1">
                        <div class="col-12">
                            <label class="form-label" for="q_notes">{{ __('Notes') }}</label>
                            <textarea class="form-control" id="q_notes" name="notes" rows="3" maxlength="5000" style="min-height: 80px;"
                                      placeholder="{{ __('Printed right after the rates, e.g. X-Ray rate excludes ETD, EDD, PHS and VCK') }}">{{ $quotation->notes }}</textarea>
                        </div>
                        <div class="col-12 d-flex flex-wrap align-items-center gap-2">
                            <h6 class="mb-0 fw-semibold">{{ __('Terms Sections') }}</h6>
                            <span class="small text-muted">{{ __('Each section prints with its title and one bullet per line.') }}</span>
                            <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3 ms-auto" id="btnLoadTerms">
                                <i class="bi bi-arrow-repeat me-1"></i>{{ __('Load department terms') }}
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" id="btnAddTermSection">
                                <i class="bi bi-plus-lg me-1"></i>{{ __('Add section') }}
                            </button>
                        </div>
                        @php
                            $termSections = $quotation->termSectionsList();
                            if (!$termSections && isset($enquiryData) && $enquiryData) {
                                $termSections = [['title' => 'Terms & Conditions', 'body' => '']];
                            }
                            $termSections = $termSections ?: [['title' => 'Terms & Conditions', 'body' => '']];
                        @endphp
                        <div class="col-12" id="termSections">
                            @foreach($termSections as $sec)
                                <div class="term-section border rounded-3 p-2 mb-2">
                                    <div class="d-flex gap-2 mb-2">
                                        <input type="text" name="term_title[]" class="form-control form-control-sm fw-semibold" maxlength="150"
                                               value="{{ $sec['title'] ?? '' }}" placeholder="{{ __('Section title, e.g. Documents Required') }}" aria-label="{{ __('Section title') }}">
                                        <button type="button" class="btn btn-sm btn-outline-danger term-remove" title="{{ __('Remove section') }}" aria-label="{{ __('Remove section') }}"><i class="bi bi-trash"></i></button>
                                    </div>
                                    <textarea name="term_body[]" class="form-control form-control-sm" rows="6" maxlength="10000" style="min-height: 130px;"
                                              aria-label="{{ __('Section text') }}" placeholder="{{ __('One line per point') }}">{{ $sec['body'] ?? '' }}</textarea>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>

            </div>
                {{-- the carrier label follows the department's mode (the same field; only the wording changes) --}}
        @php($carrierLabels = ['sea' => __('Shipping Line'), 'air' => __('Airline'), 'road' => __('Transport Company'), 'courier' => __('Courier Company'), 'default' => __('Carrier / Line')])
        <script>
            (function () {
                const L = {!! json_encode($carrierLabels, JSON_UNESCAPED_UNICODE) !!};
                const set = function () {
                    const m = String($('#activity-id-hidden').val() || '').toLowerCase();
                    $('#lbl-carrier').text(L[m === 'land' ? 'road' : m] || L.default);
                };
                set();
                $(document).off('change.qtLabel', '#activity-id').on('change.qtLabel', '#activity-id', function () { setTimeout(set, 50); });
            })();
        </script>
        </form>
    </div>
</div>
