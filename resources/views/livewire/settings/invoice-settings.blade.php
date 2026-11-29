<div>
    <div class="row">
        <!-- Left side - Preview -->
        <div class="col-md-6 border-end">
            <div class="p-3">
                <h5 class="fw-bold mb-3 text-primary d-flex align-items-center"><i class="bi bi-eye me-2"></i> {{ __('Invoice Preview') }}</h5>
                <div id="invoice-preview" class="border rounded p-3" style="height: 75vh; overflow-y: auto;">
                    <!-- Include the actual print.blade.php template for the preview -->
                    <div class="invoice-wrapper vh-100">
                        @if($customerInvoice->status == 1)
                            <div class="draft-watermark">DRAFT</div>
                        @endif
                        <div class="border border-dark h-100 border-h-100-relative">
                            <div class="header-top border-bottom border-dark p-2">
                                <div class="logo-box">
                                    <img src="{{ companyLogo() }}" alt="Company Logo">
                                </div>
                                <div class="address-box">
                                    <h6 class="mb-0 pb-0 fw-bold">{{ $company->name }}</h6>
                                    <h6 class="mb-0 arabic-name">{{ $company->name_ar }}</h6>
                                    <p class="fw-bold">{{ $company->address_1 }}</p>
                                    <p class="fw-bold">{{ $company->city }} {{ $company->postal_code }}
                                        , {{ $company->city_sub_division }}</p>
                                    <p class="fw-bold">SAUDI ARABIA</p>
                                    @if($company->tax_number)
                                        <p class="fw-bold">CR NO: {{ $company->cr_number }}, VAT NO: {{ $company->tax_number }}</p>
                                    @endif
                                </div>
                            </div>

                            <div class="invoice-title-row border-bottom border-dark">
                                <h2 class="english-title text-center">TAX INVOICE</h2>
                                <h2 class="arabic-title text-center">فاتورة ضريبية</h2>
                            </div>

                            <div class="details-section">
                                <div class="customer-address-split border-bottom border-dark">
                                    <div class="customer-address-english customer-split-flex">
                                        <div class="customer-label-col">
                                            <p class="customer-name-bold mb-0 px-1">Customer:</p>
                                        </div>
                                        <div class="customer-details-col">
                                            <p class="customer-name-bold text-uppercase">{{ $customer->name_en }}</p>
                                            <p class="text-uppercase">{{ $customer->address1_en }}</p>
                                            <p class="text-uppercase">{{ $customer->city_en }}
                                                , {{ $customer->country_en }}
                                                , {{ $customer->postal_code }}</p>
                                            <p>Phone: {{ $customer->phone }}</p>
                                            <p style="font-weight: 700;">VAT No.: {{ $customer->vat_number }}
                                                /{{ $customer->cr_number }}</p>
                                            <p>Credit Term: CASH</p>
                                        </div>
                                    </div>

                                    <div class="customer-address-arabic customer-split-flex">
                                        <div class="customer-details-col">
                                            <p class="customer-name-bold">{{ $customer->name_ar }}</p>
                                            <p>{{ $customer->address1_ar }}</p>
                                            <p>{{ $customer->city_ar }}, العربية
                                                السعودية, {{ $customer->postal_code }}</p>
                                            <p>{{ $customer->phone }} هاتف: </p>
                                            <p>رقم ضريبة القيمة المضافة للعميل: {{ $customer->vat_number }}
                                                /{{ $customer->cr_number }}</p>
                                        </div>
                                        <div class="customer-label-col">
                                            <p class="mb-0">العميل:</p>
                                        </div>
                                    </div>
                                </div>

                                <div class="border-bottom border-dark">
                                    <div class="metadata-grid-row">
                                        <div class="label-english">Customer VAT No.:</div>
                                        <div class="data-value">{{ $customer->vat_number }}
                                            /{{ $customer->cr_number }}</div>
                                        <div class="label-arabic">رقم ضريبة القيمة المضافة للعميل:</div>
                                    </div>
                                    <div class="metadata-grid-row">
                                        <div class="label-english">Invoice No.:</div>
                                        <div class="data-value">{{ $customerInvoice->row_no }}</div>
                                        <div class="label-arabic">رقم الفاتورة:</div>
                                    </div>
                                    <div class="metadata-grid-row">
                                        <div class="label-english">Invoice Date:</div>
                                        <div
                                            class="data-value text-uppercase">{{ \Carbon\Carbon::parse($customerInvoice->invoice_date)->translatedFormat('d-M-y') }}
                                        </div>
                                        <div class="label-arabic">تاريخ:</div>
                                    </div>
                                    <div class="metadata-grid-row">
                                        <div class="label-english">Payment Due Date:</div>
                                        <div
                                            class="data-value text-uppercase">{{ \Carbon\Carbon::parse($customerInvoice->due_date)->translatedFormat('d-M-y') }}</div>
                                        <div class="label-arabic">تاريخ الاستحقاق للدفع:</div>
                                    </div>
                                </div>
                            </div>

                            <div class="shipping-job-section">
                                <table>
                                    @if($this->invoiceDetails['shipper'] ?? false)
                                    <tr>
                                        <td class="label-col">Shipper</td>
                                        <td class="separator-col">:</td>
                                        <td class="data-col">{{ $job->shipper }}</td>
                                    </tr>
                                    @endif
                                    @if($this->invoiceDetails['consignee'] ?? false)
                                    <tr>
                                        <td class="label-col">Consignee</td>
                                        <td class="separator-col">:</td>
                                        <td class="data-col">{{ $job->consignee }}</td>
                                    </tr>
                                    @endif
                                    @if($this->awbHbl)
                                    <tr>
                                        <td class="label-col">HBL No</td>
                                        <td class="separator-col">:</td>
                                        <td class="data-col">{{ $job->hbl_no }}</td>
                                    </tr>
                                    @endif
                                    @if($this->polPod)
                                    <tr>
                                        <td class="label-col">Place of Origin</td>
                                        <td class="separator-col">:</td>
                                        <td class="data-col">{{ $job->pol }}</td>
                                    </tr>
                                    <tr>
                                        <td class="label-col">Final destination</td>
                                        <td class="separator-col">:</td>
                                        <td class="data-col">{{ $job->pod }}</td>
                                    </tr>
                                    @endif
                                    @if($this->carrier)
                                    <tr>
                                        <td class="label-col">Vessel / Flight</td>
                                        <td class="separator-col">:</td>
                                        <td class="data-col">{{ $job->carrier }}</td>
                                    </tr>
                                    @endif
                                    @if($this->voyageFlight)
                                    <tr>
                                        <td class="label-col">Voyage/Flight No.</td>
                                        <td class="separator-col">:</td>
                                        <td class="data-col">{{ $job->voyage_flight_no }}</td>
                                    </tr>
                                    @endif
                                    @if($this->invoiceDetails['shipping_ref'] ?? false)
                                    <tr>
                                        <td class="label-col">Shipper Ref No.</td>
                                        <td class="separator-col">:</td>
                                        <td class="data-col">{{ $job->shipping_ref }}</td>
                                    </tr>
                                    @endif
                                    @if($this->invoiceDetails['customer_po'] ?? false)
                                    <tr>
                                        <td class="label-col">Customer P/O No.</td>
                                        <td class="separator-col">:</td>
                                        <td class="data-col"></td>
                                    </tr>
                                    @endif
                                    @if($this->invoiceDetails['remarks'] ?? false)
                                    <tr>
                                        <td class="label-col">Remarks</td>
                                        <td class="separator-col">:</td>
                                        <td class="data-col">{{ $job->remarks }}</td>
                                    </tr>
                                    @endif
                                </table>

                                <table>
                                    @if($this->invoiceDetails['job_number'] ?? false)
                                    <tr>
                                        <td class="label-col">Job Number</td>
                                        <td class="separator-col">:</td>
                                        <td class="data-col">{{ $job->row_no }}
                                            / {{ \Carbon\Carbon::parse($job->posted_at)->translatedFormat('d-M-y') }}</td>
                                    </tr>
                                    @endif
                                    @if($this->invoiceDetails['job_date'] ?? false)
                                    <tr>
                                        <td class="label-col">Job Date</td>
                                        <td class="separator-col">:</td>
                                        <td class="data-col text-uppercase">{{ \Carbon\Carbon::parse($job->posted_at)->translatedFormat('d-M-y') }}</td>
                                    </tr>
                                    @endif
                                    @if($this->invoiceDetails['master_number'] ?? false)
                                    <tr>
                                        <td class="label-col">Master Number</td>
                                        <td class="separator-col">:</td>
                                        <td class="data-col text-uppercase">{{ $job->awb_no }}
                                            / {{ \Carbon\Carbon::parse($job->posted_at)->translatedFormat('d-M-y') }}</td>
                                    </tr>
                                    @endif
                                    @if($this->invoiceDetails['house_no'] ?? false)
                                    <tr>
                                        <td class="label-col">House No.</td>
                                        <td class="separator-col">:</td>
                                        <td class="data-col"></td>
                                    </tr>
                                    @endif
                                    @if($this->invoiceDetails['no_of_pieces'] ?? false)
                                    <tr>
                                        <td class="label-col">Number of Packs</td>
                                        <td class="separator-col">:</td>
                                        <td class="data-col">{{ $job->no_of_pieces }}</td>
                                    </tr>
                                    @endif
                                    @if($this->invoiceDetails['weight'] ?? false)
                                    <tr>
                                        <td class="label-col">Weight in Kgs</td>
                                        <td class="separator-col">:</td>
                                        <td class="data-col">{{ $job->weight }}</td>
                                    </tr>
                                    @endif
                                    @if($this->invoiceDetails['volume'] ?? false)
                                    <tr>
                                        <td class="label-col">Volume in CBM</td>
                                        <td class="separator-col">:</td>
                                        <td class="data-col">{{ $job->volume }}</td>
                                    </tr>
                                    @endif
                                    @if($this->invoiceDetails['etd'] ?? false)
                                    <tr>
                                        <td class="label-col">ETD</td>
                                        <td class="separator-col">:</td>
                                        <td class="data-col text-uppercase">{{ \Carbon\Carbon::parse($job->etd)->translatedFormat('d-M-y') }}</td>
                                    </tr>
                                    @endif
                                    @if($this->invoiceDetails['eta'] ?? false)
                                    <tr>
                                        <td class="label-col">ETA</td>
                                        <td class="separator-col">:</td>
                                        <td class="data-col text-uppercase">{{ \Carbon\Carbon::parse($job->eta)->translatedFormat('d-M-y') }}</td>
                                    </tr>
                                    @endif
                                    @if($this->invoiceDetails['narration'] ?? false)
                                    <tr>
                                        <td class="label-col">Narration</td>
                                        <td class="separator-col">:</td>
                                        <td class="data-col"></td>
                                    </tr>
                                    @endif
                                </table>
                            </div>
                            <table class="charges-table">
                                <thead>
                                <tr>
                                    <th class="charge-desc">Charge Description <br> بيان الرسوم</th>
                                    <th style="width: 5%;">Curr. <br> العملة</th>
                                    @if($this->rate)
                                    <th style="width: 8%;">Rate Per Unit <br> السعر لكل وحدة</th>
                                    @endif
                                    @if($this->unit)
                                    <th style="width: 5%;">Unit <br> وحدة</th>
                                    @endif
                                    <th style="width: 10%;">Curr. Amount <br> مبلغ العملة</th>
                                    <th style="width: 5%;">/ROE <br> سعر الصرف</th>
                                    <th style="width: 10%;">Total Price excl. VAT <br> السعر الجمالي بدون الضريبة</th>
                                    <th style="width: 5%;">VAT% <br> الضربة %</th>
                                    <th style="width: 10%;">VAT Amount <br> قيمة الضريبة</th>
                                    <th style="width: 12%;">Total <br> المجموع {{ $customerInvoice->currency }}</th>
                                </tr>
                                </thead>
                                <tbody>
                                @foreach($customerInvoice->customerInvoiceSubs as $items)
                                    <tr>
                                        <td class="charge-desc text-uppercase">{{ $items->description }} @if($items->comment)
                                                - <span>{{ $items->comment }}</span>
                                            @endif</td>
                                        <td>{{ $customerInvoice->currency }}</td>
                                        @if($this->rate)
                                        <td>{{ number_format($items->unit_price, 2) }}</td>
                                        @endif
                                        @if($this->unit)
                                        <td>{{ $items->quantity }}</td>
                                        @endif
                                        <td>{{ number_format($items->total, 2) }}</td>
                                        <td>1.000000</td>
                                        <td>{{ number_format($items->total, 2) }}</td>
                                        <td>{{ $items->tax_percent }}</td>
                                        <td>{{ number_format($items->tax_amount, 2) }}</td>
                                        <td>{{ number_format($items->total_with_tax, 2) }}</td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>

                            <div class="page">
                                <div class="total-summary-section">
                                    <div class="total-summary-row">
                                        <div class="text-and-label-col">
                                            <div class="words-group">
                                                <div class="english-text">One thousand one hundred and fifty Saudi Riyals only</div>
                                                <div class="arabic-text">فقط ألف ومائة وخمسون ريالاً سعودياً لا غير</div>
                                            </div>
                                            <div class="label-group">
                                                <div class="english-text">Total in: {{ $customerInvoice->currency }}</div>
                                                <div class="arabic-text">الإجمالي بـ: ر.س</div>
                                            </div>
                                        </div>
                                        <div class="label-group col-total-excl-vat">
                                            <div class="english-text">{{ number_format($customerInvoice->sub_total, 2) }}</div>
                                            <div class="arabic-text">{{ $customerInvoice->sub_total }}</div>
                                        </div>
                                        <div class="col-vat-percent"></div>
                                        <div class="label-group col-vat-amount">
                                            <div class="english-text">{{ number_format($customerInvoice->tax_total, 2) }}</div>
                                            <div class="arabic-text">{{ $customerInvoice->tax_total }}</div>
                                        </div>
                                        <div class="label-group col-final-total">
                                            <div class="english-text">{{ number_format($customerInvoice->grand_total, 2) }}</div>
                                            <div class="arabic-text">{{ $customerInvoice->grand_total }}</div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="footer-section px-2">
                                <div class="bank-details">
                                    <p style="font-weight: 700; margin-bottom: 5px;">Bank Details</p>
                                    <table style="font-size: 10px">
                                        <tr>
                                            <td>Account Name:</td>
                                            <td>{{ $bank->account_holder }}</td>
                                        </tr>
                                        <tr>
                                            <td>Account Name (Arabic):</td>
                                            <td>{{ $bank->account_holder_arabic }}</td>
                                        </tr>
                                        <tr>
                                            <td>Bank Name:</td>
                                            <td>{{ $bank->bank_name }}</td>
                                        </tr>
                                        <tr>
                                            <td>Account No:</td>
                                            <td>{{ $bank->account_number }}</td>
                                        </tr>
                                        <tr>
                                            <td>IBAN No:</td>
                                            <td>{{ $bank->iban_code }}</td>
                                        </tr>
                                        <tr>
                                            <td>Bank Address:</td>
                                            <td>{{ $bank->bank_address }}</td>
                                        </tr>
                                        <tr>
                                            <td>SWIFT Code:</td>
                                            <td>{{ $bank->swift_code }}</td>
                                        </tr>
                                    </table>
                                </div>
                                <div>
                                    <!-- QR code would go here -->
                                </div>
                            </div>

                            <div class="center-footer-text">
                                <p>This is a computer generated document and does not require a signature</p>
                                <p class="arabic">هذا المستند تم انتاجه بواسطة الكمبيوتر ولا يحتاج الى توقيع .</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Right side - Settings -->
        <div class="col-md-6">
            <div class="overflow-auto" style="max-height: 85vh;">
                <div class="p-4 p-md-5 border-bottom">
                    <h5 class="fw-bold mb-4 text-primary d-flex align-items-center"><i class="bi bi-palette me-2"></i> {{ __('Design & Branding') }}</h5>

                    <div class="mb-4 pb-4 border-bottom">
                        <div class="d-flex align-items-center mb-3">
                            <label class="form-check-label radio-container d-flex align-items-center me-3" for="defaultThemeRadio">
                                <input class="form-check-input" type="radio" name="themeMode" id="defaultThemeRadio" checked>
                                <span class="fw-bold fs-6 ms-2">{{ __('Select Default Theme') }}</span>
                            </label>
                        </div>

                                                            <style>
                                                                .theme-show { align-items: stretch; }
                                                                .theme-show .theme-container { display: flex; }
                                                                .theme-show .theme { display: flex; flex-direction: column; flex: 1 1 auto; }
                                                                .theme-show .theme-name { min-height: 2.8em; display: flex; align-items: flex-end; justify-content: center; text-align: center; }
                                                                .theme-show .theme-container > .btn { flex: 1 1 auto; height: auto !important; min-height: 120px; }
                                                            </style>


                                                            <div class="d-flex flex-wrap theme-show gap-3 pt-2">
                            <div class="theme-container" style="width: 140px;">
                                <div class="theme active border border-primary p-2 rounded-3 text-center shadow-sm" data-theme="standard" style="cursor:pointer; transform: translateY(-3px);" wire:click="$set('theme', 'standard')">
                                    <div class="image-container" style="height: 80px; display:flex; align-items:center; justify-content:center;">
                                        <svg viewBox="0 0 100 80" width="100%" height="100%" style="max-height:100%;">
                                                <rect x="4" y="4" width="92" height="72" fill="#fff" stroke="#333" stroke-width="1.5"/>
                                                <rect x="4" y="4" width="92" height="14" fill="none" stroke="#333" stroke-width="1"/>
                                                <text x="50" y="13" font-size="7" font-weight="700" text-anchor="middle" fill="#333">TAX INVOICE</text>
                                                <line x1="4" y1="30" x2="96" y2="30" stroke="#999" stroke-width="0.5"/>
                                                <line x1="4" y1="38" x2="96" y2="38" stroke="#999" stroke-width="0.5"/>
                                                <rect x="8" y="46" width="84" height="8" fill="#e0e0e0"/>
                                                <line x1="8" y1="58" x2="92" y2="58" stroke="#ccc" stroke-width="0.5"/>
                                                <line x1="8" y1="64" x2="92" y2="64" stroke="#ccc" stroke-width="0.5"/>
                                                </svg>
                                    </div>
                                    <div class="theme-name small fw-medium mt-2 text-primary">{{ __('Standard') }}</div>
                                </div>
                            </div>

                            <div class="theme-container" style="width: 140px;">
                                            <div class="theme border p-2 rounded-3 text-center" data-theme="bilingual" style="cursor:pointer;" wire:click="$set('theme', 'bilingual')">
                                                <div class="image-container" style="height: 80px; display:flex; align-items:center; justify-content:center;">
                                                    <svg viewBox="0 0 100 80" width="100%" height="100%" style="max-height:100%;">
                                                        <rect x="4" y="4" width="92" height="72" fill="#fff" stroke="#2FA36B" stroke-width="1.5"/>
                                                        <text x="50" y="14" font-size="6.5" font-weight="700" text-anchor="middle" fill="#2FA36B">فاتورة ضريبية</text>
                                                        <text x="50" y="21" font-size="5" text-anchor="middle" fill="#2FA36B">TAX INVOICE</text>
                                                        <rect x="66" y="8" width="26" height="12" rx="2" fill="#2FA36B"/>
                                                        <line x1="4" y1="25" x2="96" y2="25" stroke="#2FA36B" stroke-width="1.5"/>
                                                        <rect x="8" y="29" width="38" height="16" rx="2" fill="none" stroke="#2FA36B" stroke-width="0.75"/>
                                                        <rect x="54" y="29" width="38" height="16" rx="2" fill="none" stroke="#2FA36B" stroke-width="0.75"/>
                                                        <rect x="8" y="49" width="84" height="7" fill="#2FA36B"/>
                                                        <line x1="8" y1="60" x2="92" y2="60" stroke="#e5e7eb" stroke-width="0.5"/>
                                                        <line x1="8" y1="66" x2="92" y2="66" stroke="#e5e7eb" stroke-width="0.5"/>
                                                        <rect x="8" y="70" width="84" height="4" fill="#2FA36B"/>
                                                    </svg>
                                                </div>
                                                <div class="theme-name small fw-medium mt-2">{{ __('Bilingual') }}</div>
                                            </div>
                                        </div>

                                        <div class="theme-container" style="width: 140px;">
                                            <div class="theme border p-2 rounded-3 text-center" data-theme="fastfatoora" style="cursor:pointer;" wire:click="$set('theme', 'fastfatoora')">
                                                <div class="image-container" style="height: 80px; display:flex; align-items:center; justify-content:center;">
                                                    <svg viewBox="0 0 100 80" width="100%" height="100%" style="max-height:100%;">
                                                        <rect x="4" y="4" width="92" height="72" fill="#fff" stroke="#15803d" stroke-width="1.5"/>
                                                        <text x="24" y="15" font-size="7" font-weight="700" text-anchor="middle" fill="#15803d">فاتورة ضريبية</text>
                                                        <text x="24" y="22" font-size="5.5" text-anchor="middle" fill="#15803d">TAX INVOICE</text>
                                                        <rect x="64" y="9" width="28" height="14" rx="2" fill="#15803d"/>
                                                        <text x="78" y="18" font-size="5" font-weight="700" text-anchor="middle" fill="#fff">INV. NO.</text>
                                                        <rect x="8" y="28" width="84" height="7" fill="#15803d"/>
                                                        <line x1="8" y1="38" x2="92" y2="38" stroke="#e5e7eb" stroke-width="0.5"/>
                                                        <line x1="8" y1="44" x2="92" y2="44" stroke="#e5e7eb" stroke-width="0.5"/>
                                                        <rect x="52" y="50" width="40" height="14" rx="2" fill="none" stroke="#15803d" stroke-width="0.75"/>
                                                        <rect x="72" y="52" width="14" height="10" fill="#111" opacity="0.85"/>
                                                        <rect x="8" y="70" width="84" height="4" fill="#15803d"/>
                                                    </svg>
                                                </div>
                                                <div class="theme-name small fw-medium mt-2">{{ __('FastFatoora Style') }}</div>
                                            </div>
                                        </div>

                                        <div class="theme-container" style="width: 140px;">
                                            <div class="theme border p-2 rounded-3 text-center" data-theme="ai-fatoora" style="cursor:pointer;" wire:click="$set('theme', 'ai-fatoora')">
                                                <div class="image-container" style="height: 80px; display:flex; align-items:center; justify-content:center;">
                                                    <svg viewBox="0 0 100 80" width="100%" height="100%" style="max-height:100%;">
                                                        <rect x="4" y="4" width="92" height="72" fill="#fff" stroke="#0f2a52" stroke-width="1.5"/>
                                                        <rect x="4" y="4" width="56" height="18" fill="#0f2a52"/>
                                                        <text x="32" y="12" font-size="4.5" fill="#fff" text-anchor="middle" opacity="0.85">TAX INVOICE فاتورة ضريبية</text>
                                                        <text x="32" y="19" font-size="5.5" font-weight="700" fill="#fff" text-anchor="middle">COMPANY NAME</text>
                                                        <rect x="66" y="6" width="28" height="16" fill="none" stroke="#0f2a52" stroke-width="0.75"/>
                                                        <rect x="4" y="22" width="92" height="1.5" fill="#b8860b"/>
                                                        <rect x="8" y="27" width="40" height="18" fill="none" stroke="#0f2a52" stroke-width="0.75"/>
                                                        <rect x="8" y="27" width="40" height="2" fill="#0f2a52"/>
                                                        <rect x="54" y="27" width="38" height="18" fill="none" stroke="#0f2a52" stroke-width="0.75"/>
                                                        <rect x="54" y="27" width="38" height="2" fill="#0f2a52"/>
                                                        <rect x="8" y="49" width="84" height="7" fill="#0f2a52"/>
                                                        <line x1="8" y1="60" x2="92" y2="60" stroke="#e5e7eb" stroke-width="0.5"/>
                                                        <line x1="8" y1="66" x2="92" y2="66" stroke="#e5e7eb" stroke-width="0.5"/>
                                                        <line x1="4" y1="72" x2="96" y2="72" stroke="#0f2a52" stroke-width="1.5"/>
                                                    </svg>
                                                </div>
                                                <div class="theme-name small fw-medium mt-2">{{ __('AI Fatoora') }}</div>
                                            </div>
                                        </div>

                                        <div class="theme-container" style="width: 140px;">
                                            <div class="theme border p-2 rounded-3 text-center" data-theme="fastfatoora-classic" style="cursor:pointer;" wire:click="$set('theme', 'fastfatoora-classic')">
                                                <div class="image-container" style="height: 80px; display:flex; align-items:center; justify-content:center;">
                                                    <svg viewBox="0 0 100 80" width="100%" height="100%" style="max-height:100%;">
                                                        <rect x="4" y="4" width="92" height="72" fill="#fff" stroke="#0d9488" stroke-width="1.5"/>
                                                        <text x="8" y="14" font-size="7" font-weight="700" letter-spacing="0.5" fill="#0d9488">TAX INVOICE</text>
                                                        <text x="8" y="20" font-size="4.5" fill="#9ca3af">فاتورة ضريبية</text>
                                                        <rect x="8" y="23" width="84" height="2.5" fill="#0d9488"/>
                                                        <line x1="8" y1="30" x2="48" y2="30" stroke="#e5e7eb" stroke-width="0.75"/>
                                                        <line x1="54" y1="30" x2="92" y2="30" stroke="#e5e7eb" stroke-width="0.75"/>
                                                        <line x1="8" y1="42" x2="92" y2="42" stroke="#0d9488" stroke-width="1.25"/>
                                                        <line x1="8" y1="48" x2="92" y2="48" stroke="#f3f4f6" stroke-width="0.5"/>
                                                        <line x1="8" y1="55" x2="92" y2="55" stroke="#f3f4f6" stroke-width="0.5"/>
                                                        <line x1="52" y1="61" x2="92" y2="61" stroke="#0d9488" stroke-width="1.25"/>
                                                        <line x1="8" y1="70" x2="92" y2="70" stroke="#e5e7eb" stroke-width="0.5"/>
                                                        <rect x="8" y="73" width="84" height="2" fill="#0d9488"/>
                                                    </svg>
                                                </div>
                                                <div class="theme-name small fw-medium mt-2">{{ __('FastFatoora Classic Print') }}</div>
                                            </div>
                                        </div>

                            <div class="theme-container" style="width: 140px;">
                                <div class="theme border p-2 rounded-3 text-center" data-theme="advance-gst-tally" style="cursor:pointer;" wire:click="$set('theme', 'advance-gst-tally')">
                                    <div class="image-container" style="height: 80px; display:flex; align-items:center; justify-content:center;">
                                        <svg viewBox="0 0 100 80" width="100%" height="100%" style="max-height:100%;">
                                                <rect x="4" y="4" width="92" height="72" fill="#fff" stroke="#000" stroke-width="2"/>
                                                <rect x="4" y="4" width="92" height="10" fill="#eee" stroke="#000" stroke-width="1"/>
                                                <text x="50" y="11.5" font-size="6" font-family="monospace" font-weight="700" text-anchor="middle" fill="#000">TAX INVOICE</text>
                                                <line x1="4" y1="24" x2="96" y2="24" stroke="#000" stroke-width="1"/>
                                                <line x1="50" y1="14" x2="50" y2="24" stroke="#000" stroke-width="0.5"/>
                                                <line x1="4" y1="38" x2="96" y2="38" stroke="#000" stroke-width="1"/>
                                                <line x1="50" y1="24" x2="50" y2="38" stroke="#000" stroke-width="0.5"/>
                                                <rect x="4" y="44" width="92" height="7" fill="#000"/>
                                                <line x1="4" y1="58" x2="96" y2="58" stroke="#666" stroke-width="0.5"/>
                                                <line x1="4" y1="65" x2="96" y2="65" stroke="#666" stroke-width="0.5"/>
                                                </svg>
                                    </div>
                                    <div class="theme-name small fw-medium mt-2">{{ __('Advanced GST (Tally)') }}</div>
                                </div>
                            </div>

                            <div class="theme-container" style="width: 140px;">
                                <button class="btn btn-outline-secondary w-100 h-100 border-2 border-dashed" style="height: 100%; min-height: 120px;">
                                    <i class="bi bi-grid-3x3-gap me-1"></i> {{ __('See All Themes') }}
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="select-color pt-3">
                        <div class="fw-bold fs-6 mb-3">{{ __('Select Primary Accent Color') }}</div>
                        <div class="d-flex align-items-center gap-3">
                            <div class="color-show rounded-circle border border-dark border-opacity-25 selected" data-color="#0b6aa0" style="background:#0b6aa0; width: 32px; height: 32px; cursor:pointer; outline: 3px solid rgba(13,110,253,0.3);" wire:click="$set('primaryColor', '#0b6aa0')"></div>
                            <div class="color-show rounded-circle border border-dark border-opacity-25" data-color="#000000" style="background:#000; width: 32px; height: 32px; cursor:pointer;" wire:click="$set('primaryColor', '#000000')"></div>
                            <div class="color-show rounded-circle border border-dark border-opacity-25" data-color="#407400" style="background:#407400; width: 32px; height: 32px; cursor:pointer;" wire:click="$set('primaryColor', '#407400')"></div>
                            <div class="color-show rounded-circle border border-dark border-opacity-25" data-color="#840bb2" style="background:#840bb2; width: 32px; height: 32px; cursor:pointer;" wire:click="$set('primaryColor', '#840bb2')"></div>
                            <div class="color-show rounded-circle border border-dark border-opacity-25" data-color="#c11111" style="background:#c11111; width: 32px; height: 32px; cursor:pointer;" wire:click="$set('primaryColor', '#c11111')"></div>
                            <div class="color-show rounded-circle border border-dark border-opacity-25" data-color="#5b57ae" style="background:#5b57ae; width: 32px; height: 32px; cursor:pointer;" wire:click="$set('primaryColor', '#5b57ae')"></div>
                            <div class="color-show rounded-circle border border-dark border-opacity-25" data-color="#cd9d23" style="background:#cd9d23; width: 32px; height: 32px; cursor:pointer;" wire:click="$set('primaryColor', '#cd9d23')"></div>
                            <div class="color-show rounded-circle border border-dark border-opacity-25" data-color="#bf6200" style="background:#bf6200; width: 32px; height: 32px; cursor:pointer;" wire:click="$set('primaryColor', '#bf6200')"></div>
                            <button class="btn btn-outline-secondary btn-sm ms-3"><i class="bi bi-eyedropper me-1"></i> {{ __('Custom') }}</button>
                        </div>
                    </div>
                </div>

                <div class="p-4 p-md-5 border-bottom">
                    <h5 class="fw-bold mb-4 text-primary d-flex align-items-center"><i class="bi bi-gear me-2"></i> {{ __('Display Options') }}</h5>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                                <div>
                                    <label class="fw-medium mb-0">{{ __('Show party balance in invoice') }}</label>
                                    <i class="bi bi-question-circle ms-2 text-muted small" data-bs-toggle="tooltip" title="{{ __("Displays the customer's total outstanding balance.") }}"></i>
                                </div>
                                <div class="form-check form-switch m-0">
                                    <input class="form-check-input" type="checkbox" role="switch" id="togglePartyBalance" data-key="partyBalance" wire:model="partyBalance">
                                </div>
                            </div>
                        </div>

                        {{-- hidden: invoice lines have no free quantity / second unit, so no layout can print it (kept for later) --}}
                        <div class="col-md-6 d-none">
                            <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                                <div>
                                    <label class="fw-medium mb-0">{{ __('Enable free item quantity') }}</label>
                                </div>
                                <div class="form-check form-switch m-0">
                                    <input class="form-check-input" type="checkbox" role="switch" id="toggleFreeItem" data-key="freeItemQty" wire:model="freeItemQty">
                                </div>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                                <div>
                                    <label class="fw-medium mb-0">{{ __('Show item description in invoice') }}</label>
                                </div>
                                <div class="form-check form-switch m-0">
                                    <input class="form-check-input" type="checkbox" role="switch" id="toggleItemDesc" data-key="itemDescription" wire:model="itemDescription">
                                </div>
                            </div>
                        </div>

                        {{-- hidden: invoice lines have no free quantity / second unit, so no layout can print it (kept for later) --}}
                        <div class="col-md-6 d-none">
                            <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                                <div>
                                    <label class="fw-medium mb-0">{{ __('Show Alternate Unit in Invoice') }}</label>
                                </div>
                                <div class="form-check form-switch m-0">
                                    <input class="form-check-input" type="checkbox" role="switch" id="toggleAltUnit" data-key="altUnit" wire:model="altUnit">
                                </div>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                                <div>
                                    <label class="fw-medium mb-0">{{ __('Show phone number on Invoice') }}</label>
                                </div>
                                <div class="form-check form-switch m-0">
                                    <input class="form-check-input" type="checkbox" role="switch" id="toggleShowPhone" data-key="showPhone" wire:model="showPhone">
                                </div>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                                <div>
                                    <label class="fw-medium mb-0">{{ __('Show time on Invoices') }}</label>
                                    <i class="bi bi-info-circle ms-2 text-muted small" data-bs-toggle="tooltip" title="{{ __("Time will be shown only if Invoice Date is today's Date.") }}"></i>
                                </div>
                                <div class="form-check form-switch m-0">
                                    <input class="form-check-input" type="checkbox" role="switch" id="toggleShowTime" data-key="showTime" wire:model="showTime">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="p-4 p-md-5">
                    <h5 class="fw-bold mb-4 text-primary d-flex align-items-center"><i class="bi bi-sliders me-2"></i> {{ __('Advanced Invoice Structure') }}</h5>

                    <div class="card mb-3 border-secondary border-opacity-25">
                        <div class="card-header bg-white p-3 collapsed" id="headingInvoiceDetails" data-bs-toggle="collapse" data-bs-target="#collapseInvoiceDetails" aria-expanded="false" aria-controls="collapseInvoiceDetails" style="cursor: pointer;">
                            <h6 class="mb-0 fw-bold d-flex justify-content-between align-items-center">
                                {{ __('Invoice Details') }}
                                <i class="bi bi-chevron-down ms-2"></i>
                            </h6>
                        </div>
                        <div id="collapseInvoiceDetails" class="collapse" aria-labelledby="headingInvoiceDetails">
                            <div class="card-body">
                                <div class="row">
                                    <!-- Original 6 columns -->
                                    <div class="col-md-4 mb-2"><div class="form-check"><input class="form-check-input" type="checkbox" id="colAwb" data-invoice-detail="awb_hbl" wire:model="awbHbl"><label class="form-check-label">{{ __('AWB / HBL No') }}</label></div></div>
                                    <div class="col-md-4 mb-2"><div class="form-check"><input class="form-check-input" type="checkbox" id="colIncoterm" data-invoice-detail="incoterm" wire:model="incoterm"><label class="form-check-label">{{ __('Incoterm') }}</label></div></div>
                                    <div class="col-md-4 mb-2"><div class="form-check"><input class="form-check-input" type="checkbox" id="colPolPod" data-invoice-detail="pol_pod" wire:model="polPod"><label class="form-check-label">{{ __('POL / POD') }}</label></div></div>
                                    <div class="col-md-4 mb-2"><div class="form-check"><input class="form-check-input" type="checkbox" id="colVoyage" data-invoice-detail="voyage_flight" wire:model="voyageFlight"><label class="form-check-label">{{ __('Voyage / Flight No') }}</label></div></div>
                                    <div class="col-md-4 mb-2"><div class="form-check"><input class="form-check-input" type="checkbox" id="colShipMode" data-invoice-detail="shipment_mode" wire:model="shipmentMode"><label class="form-check-label">{{ __('Shipment Mode') }}</label></div></div>
                                    <div class="col-md-4 mb-2"><div class="form-check"><input class="form-check-input" type="checkbox" id="colCarrier" data-invoice-detail="carrier" wire:model="carrier"><label class="form-check-label">{{ __('Carrier') }}</label></div></div>

                                    <!-- Additional job columns -->
                                    <div class="col-md-4 mb-2"><div class="form-check"><input class="form-check-input" type="checkbox" id="colJobNumber" wire:model="invoiceDetails.job_number"><label class="form-check-label">{{ __('Job Number') }}</label></div></div>
                                    <div class="col-md-4 mb-2"><div class="form-check"><input class="form-check-input" type="checkbox" id="colRefNumber" wire:model="invoiceDetails.reference_number"><label class="form-check-label">{{ __('Reference Number') }}</label></div></div>
                                    <div class="col-md-4 mb-2"><div class="form-check"><input class="form-check-input" type="checkbox" id="colActivity" wire:model="invoiceDetails.activity"><label class="form-check-label">{{ __('Logistics Activity') }}</label></div></div>
                                    <div class="col-md-4 mb-2"><div class="form-check"><input class="form-check-input" type="checkbox" id="colShipCategory" wire:model="invoiceDetails.shipment_category"><label class="form-check-label">{{ __('Shipment Category') }}</label></div></div>
                                    <div class="col-md-4 mb-2"><div class="form-check"><input class="form-check-input" type="checkbox" id="colPlaceReceipt" wire:model="invoiceDetails.place_of_receipt"><label class="form-check-label">{{ __('Place of Receipt') }}</label></div></div>
                                    <div class="col-md-4 mb-2"><div class="form-check"><input class="form-check-input" type="checkbox" id="colPlaceDelivery" wire:model="invoiceDetails.place_of_delivery"><label class="form-check-label">{{ __('Place of Delivery') }}</label></div></div>
                                    <div class="col-md-4 mb-2"><div class="form-check"><input class="form-check-input" type="checkbox" id="colFinalDest" wire:model="invoiceDetails.final_destination"><label class="form-check-label">{{ __('Final Destination') }}</label></div></div>
                                    <div class="col-md-4 mb-2"><div class="form-check"><input class="form-check-input" type="checkbox" id="colCommodity" wire:model="invoiceDetails.commodity"><label class="form-check-label">{{ __('Commodity') }}</label></div></div>
                                    <div class="col-md-4 mb-2"><div class="form-check"><input class="form-check-input" type="checkbox" id="colPickupDate" wire:model="invoiceDetails.pickup_date"><label class="form-check-label">{{ __('Pickup Date') }}</label></div></div>
                                    <div class="col-md-4 mb-2"><div class="form-check"><input class="form-check-input" type="checkbox" id="colDeliveryDate" wire:model="invoiceDetails.delivery_date"><label class="form-check-label">{{ __('Delivery Date') }}</label></div></div>
                                    <div class="col-md-4 mb-2"><div class="form-check"><input class="form-check-input" type="checkbox" id="colEta" wire:model="invoiceDetails.eta"><label class="form-check-label">{{ __('ETA') }}</label></div></div>
                                    <div class="col-md-4 mb-2"><div class="form-check"><input class="form-check-input" type="checkbox" id="colEtd" wire:model="invoiceDetails.etd"><label class="form-check-label">{{ __('ETD') }}</label></div></div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="card mb-3 border-secondary border-opacity-25">
                        <div class="card-header bg-white p-3" id="headingPartyDetails" data-bs-toggle="collapse" data-bs-target="#collapsePartyDetails" aria-expanded="true" aria-controls="collapsePartyDetails" style="cursor: pointer;">
                            <h6 class="mb-0 fw-bold d-flex justify-content-between align-items-center">
                                {{ __('Party Details: Custom Fields') }}
                                <i class="bi bi-chevron-up ms-2"></i>
                            </h6>
                        </div>
                        <div id="collapsePartyDetails" class="collapse show" aria-labelledby="headingPartyDetails">
                            <div class="card-body">
                                <h6 class="mb-3">{{ __('Customer Information') }}</h6>
                                <div class="row">
                                    <div class="col-md-4 mb-2"><div class="form-check"><input class="form-check-input" type="checkbox" id="partyCode" wire:model="partyDetails.code"><label class="form-check-label">{{ __('Customer Code') }}</label></div></div>
                                    <div class="col-md-4 mb-2"><div class="form-check"><input class="form-check-input" type="checkbox" id="partyUniqueCode" wire:model="partyDetails.unique_code"><label class="form-check-label">{{ __('Unique Code') }}</label></div></div>
                                    <div class="col-md-4 mb-2"><div class="form-check"><input class="form-check-input" type="checkbox" id="partyBusinessType" wire:model="partyDetails.business_type"><label class="form-check-label">{{ __('Business Type') }}</label></div></div>
                                    <div class="col-md-4 mb-2"><div class="form-check"><input class="form-check-input" type="checkbox" id="partyCrNumber" wire:model="partyDetails.cr_number"><label class="form-check-label">{{ __('CR Number') }}</label></div></div>
                                    <div class="col-md-4 mb-2"><div class="form-check"><input class="form-check-input" type="checkbox" id="partyVatNumber" wire:model="partyDetails.vat_number"><label class="form-check-label">{{ __('VAT Number') }}</label></div></div>
                                    <div class="col-md-4 mb-2"><div class="form-check"><input class="form-check-input" type="checkbox" id="partyCreditLimit" wire:model="partyDetails.credit_limit"><label class="form-check-label">{{ __('Credit Limit') }}</label></div></div>
                                    <div class="col-md-4 mb-2"><div class="form-check"><input class="form-check-input" type="checkbox" id="partyCreditDays" wire:model="partyDetails.credit_days"><label class="form-check-label">{{ __('Credit Days') }}</label></div></div>
                                    <div class="col-md-4 mb-2"><div class="form-check"><input class="form-check-input" type="checkbox" id="partyRegion" wire:model="partyDetails.region"><label class="form-check-label">{{ __('Region') }}</label></div></div>
                                    <div class="col-md-4 mb-2"><div class="form-check"><input class="form-check-input" type="checkbox" id="partyPostalCode" wire:model="partyDetails.postal_code"><label class="form-check-label">{{ __('Postal Code') }}</label></div></div>
                                    <div class="col-md-4 mb-2"><div class="form-check"><input class="form-check-input" type="checkbox" id="partyCountry" wire:model="partyDetails.country"><label class="form-check-label">{{ __('Country') }}</label></div></div>
                                    <div class="col-md-4 mb-2"><div class="form-check"><input class="form-check-input" type="checkbox" id="partyEmail" wire:model="partyDetails.email"><label class="form-check-label">{{ __('Email') }}</label></div></div>
                                    <div class="col-md-4 mb-2"><div class="form-check"><input class="form-check-input" type="checkbox" id="partyAltPhone" wire:model="partyDetails.alt_phone"><label class="form-check-label">{{ __('Alternative Phone') }}</label></div></div>
                                    <div class="col-md-4 mb-2"><div class="form-check"><input class="form-check-input" type="checkbox" id="partyPreferredShipping" wire:model="partyDetails.preferred_shipping"><label class="form-check-label">{{ __('Preferred Shipping') }}</label></div></div>
                                    <div class="col-md-4 mb-2"><div class="form-check"><input class="form-check-input" type="checkbox" id="partyPreferredCarrier" wire:model="partyDetails.preferred_carrier"><label class="form-check-label">{{ __('Preferred Carrier') }}</label></div></div>
                                    <div class="col-md-4 mb-2"><div class="form-check"><input class="form-check-input" type="checkbox" id="partyDefaultPort" wire:model="partyDetails.default_port"><label class="form-check-label">{{ __('Default Port') }}</label></div></div>
                                    <div class="col-md-4 mb-2"><div class="form-check"><input class="form-check-input" type="checkbox" id="partyPaymentMethod" wire:model="partyDetails.payment_method"><label class="form-check-label">{{ __('Payment Method') }}</label></div></div>
                                    <div class="col-md-4 mb-2"><div class="form-check"><input class="form-check-input" type="checkbox" id="partyIban" wire:model="partyDetails.iban"><label class="form-check-label">{{ __('IBAN') }}</label></div></div>
                                    <div class="col-md-4 mb-2"><div class="form-check"><input class="form-check-input" type="checkbox" id="partyPaymentTerms" wire:model="partyDetails.payment_terms"><label class="form-check-label">{{ __('Payment Terms') }}</label></div></div>
                                    <div class="col-md-4 mb-2"><div class="form-check"><input class="form-check-input" type="checkbox" id="partySalesperson" wire:model="partyDetails.salesperson"><label class="form-check-label">{{ __('Salesperson') }}</label></div></div>
                                </div>

                                <hr class="my-3">

                                <h6 class="mb-3">{{ __('Custom Fields') }}</h6>
                                <button class="btn btn-outline-primary btn-sm border-dashed fw-medium" id="addCustomFieldBtn"><i class="bi bi-plus me-1"></i> {{ __('Add Custom Field') }}</button>
                                <div id="customFieldsList" class="mt-3 small text-muted">
                                    <p class="mb-0">{{ __('No custom fields added yet.') }}</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="card mb-3 border-secondary border-opacity-25">
                        <div class="card-header bg-white p-3 collapsed" id="headingItemCols" data-bs-toggle="collapse" data-bs-target="#collapseItemCols" aria-expanded="false" aria-controls="collapseItemCols" style="cursor: pointer;">
                            <h6 class="mb-0 fw-bold d-flex justify-content-between align-items-center">
                                {{ __('Item Table Columns Visibility') }}
                                <i class="bi bi-chevron-down ms-2"></i>
                            </h6>
                        </div>
                        <div id="collapseItemCols" class="collapse" aria-labelledby="headingItemCols">
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-4">
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" value="" id="colHsn" wire:model="hsnSac">
                                            <label class="form-check-label" for="colHsn">{{ __('HSN / SAC') }}</label>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" value="" id="colUnit" wire:model="unit">
                                            <label class="form-check-label" for="colUnit">{{ __('Unit') }}</label>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" value="" id="colRate" wire:model="rate">
                                            <label class="form-check-label" for="colRate">{{ __('Rate') }}</label>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="form-check mt-2">
                                            <input class="form-check-input" type="checkbox" value="" id="colDiscount" wire:model="discount">
                                            <label class="form-check-label" for="colDiscount">{{ __('Discount') }}</label>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="card mb-3 border-secondary border-opacity-25">
                        <div class="card-header bg-white p-3 collapsed" id="headingMisc" data-bs-toggle="collapse" data-bs-target="#collapseMisc" aria-expanded="false" aria-controls="collapseMisc" style="cursor: pointer;">
                            <h6 class="mb-0 fw-bold d-flex justify-content-between align-items-center">
                                {{ __('Miscellaneous Details') }} <span class="badge bg-info text-dark ms-3">{{ __('New') }}</span>
                                <i class="bi bi-chevron-down ms-2"></i>
                            </h6>
                        </div>
                        <div id="collapseMisc" class="collapse" aria-labelledby="headingMisc">
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-4 mb-2"><div class="form-check"><input class="form-check-input" type="checkbox" id="miscInvoiceNotes" wire:model="miscDetails.invoice_notes"><label class="form-check-label">{{ __('Invoice Notes') }}</label></div></div>
                                    <div class="col-md-4 mb-2"><div class="form-check"><input class="form-check-input" type="checkbox" id="miscTermsConditions" wire:model="miscDetails.terms_conditions"><label class="form-check-label">{{ __('Terms & Conditions') }}</label></div></div>
                                    <div class="col-md-4 mb-2"><div class="form-check"><input class="form-check-input" type="checkbox" id="miscPaymentInstructions" wire:model="miscDetails.payment_instructions"><label class="form-check-label">{{ __('Payment Instructions') }}</label></div></div>
                                    <div class="col-md-4 mb-2"><div class="form-check"><input class="form-check-input" type="checkbox" id="miscDeliveryInstructions" wire:model="miscDetails.delivery_instructions"><label class="form-check-label">{{ __('Delivery Instructions') }}</label></div></div>
                                    <div class="col-md-4 mb-2"><div class="form-check"><input class="form-check-input" type="checkbox" id="miscHandlingInstructions" wire:model="miscDetails.handling_instructions"><label class="form-check-label">{{ __('Special Handling') }}</label></div></div>
                                    <div class="col-md-4 mb-2"><div class="form-check"><input class="form-check-input" type="checkbox" id="miscAdditionalContacts" wire:model="miscDetails.additional_contacts"><label class="form-check-label">{{ __('Additional Contacts') }}</label></div></div>
                                    <div class="col-md-4 mb-2"><div class="form-check"><input class="form-check-input" type="checkbox" id="miscReferenceNumbers" wire:model="miscDetails.reference_numbers"><label class="form-check-label">{{ __('Reference Numbers') }}</label></div></div>
                                    <div class="col-md-4 mb-2"><div class="form-check"><input class="form-check-input" type="checkbox" id="miscAttachments" wire:model="miscDetails.attachments"><label class="form-check-label">{{ __('Attachments') }}</label></div></div>
                                    <div class="col-md-4 mb-2"><div class="form-check"><input class="form-check-input" type="checkbox" id="miscPackingSlip" wire:model="miscDetails.packing_slip"><label class="form-check-label">{{ __('Packing Slip') }}</label></div></div>
                                    <div class="col-md-4 mb-2"><div class="form-check"><input class="form-check-input" type="checkbox" id="miscTransportInfo" wire:model="miscDetails.transport_info"><label class="form-check-label">{{ __('Transport Information') }}</label></div></div>
                                    <div class="col-md-4 mb-2"><div class="form-check"><input class="form-check-input" type="checkbox" id="miscCustomsInfo" wire:model="miscDetails.customs_info"><label class="form-check-label">{{ __('Customs Information') }}</label></div></div>
                                    <div class="col-md-4 mb-2"><div class="form-check"><input class="form-check-input" type="checkbox" id="miscInsuranceInfo" wire:model="miscDetails.insurance_info"><label class="form-check-label">{{ __('Insurance Information') }}</label></div></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Toast for success/error messages -->
    <div id="settings-toast" class="position-fixed bottom-0 end-0 p-3" style="z-index: 5; display: none;">
        <div class="toast show" role="alert" aria-live="assertive" aria-atomic="true">
            <div class="toast-header" id="toast-header">
                <strong class="me-auto" id="toast-title">{{ __('Notification') }}</strong>
                <button type="button" class="btn-close" data-bs-dismiss="toast" aria-label="{{ __('Close') }}"></button>
            </div>
            <div class="toast-body" id="toast-message">
                {{ __('Settings updated successfully') }}
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('livewire:initialized', () => {
            // Listen for settings-saved event
            @this.on('settings-saved', (data) => {
                const toast = document.getElementById('settings-toast');
                const toastHeader = document.getElementById('toast-header');
                const toastTitle = document.getElementById('toast-title');
                const toastMessage = document.getElementById('toast-message');

                toastHeader.classList.add('bg-success');
                toastHeader.classList.add('text-white');
                toastHeader.classList.remove('bg-danger');
                toastTitle.innerText = '{{ __('Success') }}';
                toastMessage.innerText = data.message;

                toast.style.display = 'block';
                setTimeout(() => {
                    toast.style.display = 'none';
                }, 3000);
            });

            // Listen for settings-error event
            @this.on('settings-error', (data) => {
                const toast = document.getElementById('settings-toast');
                const toastHeader = document.getElementById('toast-header');
                const toastTitle = document.getElementById('toast-title');
                const toastMessage = document.getElementById('toast-message');

                toastHeader.classList.add('bg-danger');
                toastHeader.classList.add('text-white');
                toastHeader.classList.remove('bg-success');
                toastTitle.innerText = '{{ __('Error') }}';
                toastMessage.innerText = data.message;

                toast.style.display = 'block';
                setTimeout(() => {
                    toast.style.display = 'none';
                }, 3000);
            });
        });
    </script>
</div>
