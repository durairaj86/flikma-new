@extends('includes.print-header')
@section('print-content')
    <div class="invoice-wrapper bg-white position-relative">

        {{-- DRAFT Watermark --}}
        @if($customerInvoice->status == 1)
            <div class="draft-watermark">{{ __('DRAFT') }}</div>
        @endif

        <!-- Action Buttons (screen only) -->
        <div class="d-print-none d-flex justify-content-end align-items-center gap-2 mb-3">
            <button type="button" class="btn btn-outline-secondary btn-sm" onclick="CUSTOMER_INVOICE.printPreview('{{ $customerInvoice->id }}')">
                <i class="bi bi-printer me-1"></i> {{ __('Print') }}
            </button>
            <button type="button" class="btn btn-outline-secondary btn-sm" onclick="CUSTOMER_INVOICE.downloadPDF('{{ $customerInvoice->id }}')">
                <i class="bi bi-file-earmark-pdf me-1"></i> {{ __('Download PDF') }}
            </button>
            <button type="button" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-x-circle me-1"></i> {{ __('Cancel') }}
            </button>
        </div>

        <!-- Header -->
        <div class="d-flex justify-content-between align-items-start mb-4 border-bottom pb-3">
            <div class="d-flex align-items-center">
                <img src="{{ companyLogo() }}" alt="Company Logo" style="height:70px;">
                <div class="ms-3">
                    <h5 class="mb-1 fw-bold text-dark">{{ companyName() }}</h5>
                    <small class="text-muted">
                        {{ companyAddress() }}
                    </small>
                </div>
            </div>

            <div class="text-end">
                <h3 class="text-uppercase fw-bold text-primary mb-1">{{ __('Invoice') }}</h3>
                <h5 class="fw-bold">{{ docNumber($customerInvoice, '#') }}</h5>
            </div>
        </div>

        <!-- Customer Info -->
        <div class="row mb-4">
            <div class="col-6">
                <h6><strong>{{ __('To,') }}</strong></h6>
                <div><strong>{{ $customerInvoice->customer->name }}</strong></div>
                <div>{{ $customerInvoice->customer->address ?? '-' }}</div>
                @if($customerInvoice->customer->email)
                    <div>{{ __('Email') }}: {{ $customerInvoice->customer->email }}</div>
                @endif
                @if($customerInvoice->customer->phone)
                    <div>{{ __('Phone') }}: {{ $customerInvoice->customer->phone }}</div>
                @endif
            </div>
            <div class="col-6">
                <div class="d-flex flex-column align-items-end gap-2">

                    <div class="d-flex w-100 justify-content-end">
                        <div class="text-end fw-semibold me-2" style="min-width: 120px;">{{ __('Invoice No') }}:</div>
                        <div class="text-end" style="min-width: 120px;">{{ docNumber($customerInvoice, '#') }}</div>
                    </div>

                    <div class="d-flex w-100 justify-content-end">
                        <div class="text-end fw-semibold me-2" style="min-width: 120px;">{{ __('Invoice Date') }}:</div>
                        <div class="text-end" style="min-width: 120px;">{{ $customerInvoice->invoice_date }}</div>
                    </div>

                    <div class="d-flex w-100 justify-content-end">
                        <div class="text-end fw-semibold me-2" style="min-width: 120px;">{{ __('Due Date') }}:</div>
                        <div class="text-end" style="min-width: 120px;">{{ $customerInvoice->due_at }}</div>
                    </div>

                    <div class="d-flex w-100 justify-content-end">
                        <div class="text-end fw-semibold me-2" style="min-width: 120px;">{{ __('Currency') }}:</div>
                        <div class="text-end" style="min-width: 120px;">{{ $customerInvoice->currency }}</div>
                    </div>

                    <div class="d-flex w-100 justify-content-end">
                        <div class="text-end fw-semibold me-2" style="min-width: 120px;">{{ __('Exchange Rate') }}:</div>
                        <div class="text-end" style="min-width: 120px;">{{ rateFormat($customerInvoice->currency_rate) }}</div>
                    </div>

                    <div class="d-flex w-100 justify-content-end">
                        <div class="text-end fw-semibold me-2" style="min-width: 120px;">{{ __('Job') }}:</div>
                        <div class="text-end" style="min-width: 120px;">{{ $customerInvoice->job_no }}</div>
                    </div>

                    <div class="d-flex w-100 justify-content-end">
                        <div class="text-end fw-semibold me-2" style="min-width: 120px;">{{ __('Status') }}:</div>
                        <div class="text-end" style="min-width: 120px;">
                            <span class="badge bg-warning text-dark">
                                {{ \App\Enums\CustomerInvoiceEnum::from($customerInvoice->status)->label() }}
                            </span>
                        </div>
                    </div>

                </div>
            </div>
        </div>

        <!-- Item Details -->
        @if($customerInvoice->customerInvoiceSubs && $customerInvoice->customerInvoiceSubs->count())
            <div>
                <table class="table table-invoice align-middle">
                    <thead>
                    <tr>
                        <th style="width: 40px;">#</th>
                        <th>{{ __('Description') }}</th>
                        <th class="text-end">{{ __('Qty') }}</th>
                        <th class="text-end">{{ __('Unit') }}</th>
                        <th class="text-end">{{ __('Unit Price') }}</th>
                        <th class="text-end">{{ __('Tax') }}</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach($customerInvoice->customerInvoiceSubs as $item)
                        <tr>
                            <td>{{ $loop->iteration }}</td>
                            <td>{{ $descriptions[$item->description_id] }}</td>
                            <td class="text-end">{{ $item->quantity }}</td>
                            <td class="text-end">{{ $item->unit }}</td>
                            <td class="text-end">{{ number_format($item->unit_price, lineDecimals()) }}</td>
                            <td class="text-end">{{ $item->tax_percent }}%</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <!-- Totals -->
        <div class="total-section d-flex justify-content-between mt-4">
            <div>
                @php
                    $qrData = "Customer Invoice: " . invoiceNumberLabel($customerInvoice) . "\n"
                        ."Customer: {$customerInvoice->customer->name}\n"
                        ."Date: {$customerInvoice->invoice_date}\n"
                        ."Total: ".amountFormat($customerInvoice->grand_total)." {$customerInvoice->currency}";
                @endphp
                {!! QrCode::encoding('UTF-8')->size(100)->generate($qrData) !!}
            </div>
            <table class="total-table">
                <tr>
                    <td><strong>{{ __('Subtotal') }}</strong></td>
                    <td class="text-end">{{ amountFormat($customerInvoice->sub_total) }}</td>
                </tr>
                <tr>
                    <td><strong>{{ __('Tax') }}</strong></td>
                    <td class="text-end">{{ amountFormat($customerInvoice->tax_total) }}</td>
                </tr>
                @if($customerInvoice->discount_total > 0)
                    <tr>
                        <td><strong>{{ __('Discount') }}</strong></td>
                        <td class="text-end">-{{ amountFormat($customerInvoice->discount_total) }}</td>
                    </tr>
                @endif
                <tr>
                    <td><strong>{{ __('Grand Total') }}</strong>
                        @if(strtoupper($customerInvoice->currency) !== 'SAR')
                            <div class="currency-note">{{ rateFormat($customerInvoice->currency_rate) }} SAR</div>
                        @endif
                    </td>
                    <td class="text-end">
                        {{ amountFormat($customerInvoice->grand_total) }} {{ $customerInvoice->currency }}
                        @if(strtoupper($customerInvoice->currency) !== 'SAR')
                            @php $converted = $customerInvoice->grand_total * $customerInvoice->currency_rate; @endphp
                            <div class="currency-note">{{ amountFormat($converted) }} SAR</div>
                        @endif
                    </td>
                </tr>
                <tr>
                    <td><strong>{{ __('Paid Amount') }}</strong></td>
                    <td class="text-end">
                        {{ amountFormat($customerInvoice->paid_amount ?? 0) }} {{ $customerInvoice->currency }}
                    </td>
                </tr>
                <tr class="table-secondary">
                    <td><strong>{{ __('Balance') }}</strong></td>
                    <td class="text-end fw-bold">
                        {{ amountFormat(($customerInvoice->grand_total ?? 0) - ($customerInvoice->paid_amount ?? 0)) }} {{ $customerInvoice->currency }}
                    </td>
                </tr>
            </table>
        </div>

        <!-- Amount in Words -->
        <div class="mt-2">
            <strong>{{ __('Amount in Words') }}:</strong>
            <span>{{ amountInWords(round($customerInvoice->grand_total, 2)) }} {{ $customerInvoice->currency }}</span>
        </div>

        <!-- Terms -->
        @if($customerInvoice->terms)
            <div class="terms-box mt-4">
                <h6 class="fw-semibold mb-2">{{ __('Terms & Conditions') }}</h6>
                <p class="mb-0">{{ $customerInvoice->terms }}</p>
            </div>
        @endif

        <!-- Footer -->
        <footer class="mt-5 pt-3 border-top text-center text-muted small">
            <div class="d-flex justify-content-between">
                <div>{{ __('Email') }}: {{ companyEmail() }}</div>
                <div>{{ __('Phone') }}: {{ companyPhone() }}</div>
            </div>
        </footer>
    </div>
@endsection
