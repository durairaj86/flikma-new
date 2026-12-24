<!doctype html>
<html lang="{{ $rtl ? 'ar' : 'en' }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>{{ __('Quotation') }} {{ $quotation->row_no }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap{{ $rtl ? '.rtl' : '' }}.min.css" rel="stylesheet">
    <style>
        body { background: #f6f7f9; }
        .q-card { max-width: 760px; }
        .q-head { background: linear-gradient(135deg, #2d3a4f 0%, #4f46e5 100%); color: #fff; border-radius: 12px 12px 0 0; }
        .q-stat small { display: block; opacity: .75; font-size: .72rem; text-transform: uppercase; letter-spacing: .04em; }
        .q-stat b { font-size: .95rem; }
        .table th { font-size: .75rem; text-transform: uppercase; color: #6b7280; }
    </style>
</head>
<body>
<div class="container py-4 q-card">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div class="d-flex align-items-center gap-2">
            @if(!empty($company->logo))
                <img src="{{ asset('storage/' . $company->logo) }}" alt="" style="height:36px">
            @endif
            <span class="fw-bold">{{ $rtl ? ($company->name_ar ?: $company->name) : $company->name }}</span>
        </div>
        <a class="small" href="?lang={{ $rtl ? 'en' : 'ar' }}">{{ $rtl ? 'English' : 'العربية' }}</a>
    </div>

    @if(session('notice'))
        <div class="alert alert-info">{{ session('notice') }}</div>
    @endif

    <div class="card border-0 shadow-sm">
        <div class="q-head p-4">
            <div class="small opacity-75">{{ __('Quotation') }}</div>
            <h3 class="fw-bold mb-1">{{ $quotation->row_no }}</h3>
            <div class="opacity-75">{{ $party }}</div>
            <div class="row g-3 mt-2">
                <div class="col-6 col-md-3 q-stat"><small>{{ __('Route') }}</small><b>{{ $quotation->pol ?: '—' }} → {{ $quotation->pod ?: '—' }}</b></div>
                <div class="col-6 col-md-3 q-stat"><small>{{ __('Quotation Date') }}</small><b>{{ $quotation->posted_at }}</b></div>
                <div class="col-6 col-md-3 q-stat"><small>{{ __('Valid Until') }}</small><b>{{ $quotation->valid_until }}</b></div>
                <div class="col-6 col-md-3 q-stat"><small>{{ $quotation->options->count() > 1 ? __('Options') : __('Total') }}</small><b>{{ $quotation->options->count() > 1 ? $quotation->options->count() . ' ' . __('carriers') : number_format($total, 2) . ' ' . $currency }}</b></div>
            </div>
        </div>
        <div class="card-body p-4">
            @if($quotation->incoterm || $quotation->carrier || $quotation->commodity)
                <div class="row small mb-3 g-2">
                    @if($quotation->incoterm)<div class="col-md-4"><span class="text-muted">{{ __('Incoterm') }}:</span> {{ $quotation->incoterm }}</div>@endif
                    @if($quotation->carrier && $quotation->options->count() < 2)<div class="col-md-4"><span class="text-muted">{{ __('Carrier') }}:</span> {{ $quotation->carrier }}</div>@endif
                    @if($quotation->commodity)<div class="col-md-4"><span class="text-muted">{{ __('Commodity') }}:</span> {{ $quotation->commodity }}</div>@endif
                </div>
            @endif

            @if($quotation->containers->isNotEmpty())
                <div class="small mb-3"><span class="text-muted">{{ __('Containers') }}:</span>
                    {{ $quotation->containers->map(fn($c) => trim(((float) $c->qty > 0 ? (float) $c->qty . ' x ' : '') . $c->container_size))->filter()->implode(', ') }}</div>
            @endif

            {{-- the charges grouped by carrier option (Option 1, 2 ...), then the lines for every option; with several options the customer picks one --}}
            @php
                $opts = $quotation->options;
                $several = $opts->count() > 1;
                $groups = $opts->map(fn($o) => ['option' => $o, 'lines' => $quotation->charges->where('option_id', $o->id)->values()])->values();
                $commonLines = $quotation->charges->whereNull('option_id')->values();
                if ($commonLines->isNotEmpty() || $groups->isEmpty()) {
                    $groups->push(['option' => null, 'lines' => $commonLines]);
                }
                // the rate as the print shows it: 3.601 USD / Kilogram; "x 2" only for counted units (containers, trucks), never for a per-weight rate
                $rateText = function ($c) {
                    if (($c->basis ?? 'fixed') === 'actual' || $c->amount_per_qty === null) return __('As per actual');
                    $perWeight = preg_match('/kilogram|gram|cubic|weight|\bkg\b|cbm/i', (string) $c->unit);
                    return rtrim(rtrim(number_format((float) $c->amount_per_qty, 4), '0'), '.') . ' ' . $c->currency . ($c->unit ? ' / ' . $c->unit : '')
                        . ((int) $c->qty > 1 && !$perWeight ? ' x ' . (int) $c->qty : '') . (($c->basis ?? 'fixed') === 'approx' ? ' (' . __('approx.') . ')' : '');
                };
            @endphp
            @error('option_id')<div class="alert alert-danger py-2">{{ $message }}</div>@enderror
            @foreach($groups as $g)
                @php
                    $o = $g['option'];
                @endphp
                <div class="border rounded-3 p-3 mb-3 {{ $o && $o->is_primary && (int) $quotation->customer_status === \App\Models\Quotation\Quotation::CUSTOMER_ACCEPTED ? 'border-success' : '' }}">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                        <div class="fw-semibold">
                            @if($o)
                                @if($several && !$closed)
                                    <input class="form-check-input me-1" type="radio" name="option_id" form="qResponseForm" value="{{ $o->id }}" id="opt{{ $o->id }}"
                                           @checked((int) old('option_id') === $o->id)>
                                    <label for="opt{{ $o->id }}">{{ __('Option :n', ['n' => $o->option_no]) }}: {{ $o->carrier ?: '—' }}</label>
                                @else
                                    {{ $several ? __('Option :n', ['n' => $o->option_no]) . ': ' : '' }}{{ $o->carrier ?: '' }}
                                @endif
                                @if($o->is_primary && (int) $quotation->customer_status === \App\Models\Quotation\Quotation::CUSTOMER_ACCEPTED)
                                    <span class="badge bg-success ms-1">{{ __('Chosen') }}</span>
                                @endif
                            @else
                                {{ $several ? __('Applicable to all options') : __('Charges') }}
                            @endif
                        </div>
                        @if($o && $several)
                            <span class="small text-muted">{{ __('Total') }}: <b>{{ number_format($optionTotals[$o->id] ?? 0, 2) }} {{ $currency }}</b></span>
                        @endif
                    </div>
                    @if($o)
                        <div class="small text-muted mb-2">
                            @foreach(array_filter([__('Transit Time') => $o->transit_time, __('Free Time') => $o->free_time, __('Tentative ETD') => $o->etd, __('Routing') => $o->routing, __('Truck Type') => $o->truck_type, __('POL') => $o->pol, __('POD') => $o->pod]) as $k => $v)
                                <span class="me-3">{{ $k }}: <b class="text-dark">{{ $v }}</b></span>
                            @endforeach
                            @if($o->remarks)<div class="mt-1">{{ $o->remarks }}</div>@endif
                        </div>
                    @endif
                    @if($g['lines']->isNotEmpty())
                        <table class="table table-sm align-middle mb-0">
                            <tbody>
                            @foreach($g['lines'] as $c)
                                <tr>
                                    <td>{{ $c->charge_description }}@if($c->remarks)<div class="small text-muted">{{ $c->remarks }}</div>@endif</td>
                                    <td class="text-end text-nowrap"><span dir="ltr">{{ $rateText($c) }}</span></td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    @else
                        <div class="small text-muted">{{ __('No charges listed.') }}</div>
                    @endif
                </div>
            @endforeach
            @if(!$several)
                <div class="text-end fw-bold mb-3">{{ __('Total') }}: {{ number_format($total, 2) }} {{ $currency }}</div>
            @endif

            @if($quotation->notes)
                <div class="small mb-3" style="white-space:pre-line">{{ $quotation->notes }}</div>
            @endif
            @foreach($quotation->termSectionsList() as $sec)
                <div class="small text-muted mb-3" style="white-space:pre-line"><b>{{ $sec['title'] ?: __('Terms & Conditions') }}</b>
{{ $sec['body'] }}</div>
            @endforeach

            <hr>
            @if($closed)
                <div class="alert {{ (int) $quotation->customer_status === \App\Models\Quotation\Quotation::CUSTOMER_ACCEPTED ? 'alert-success' : 'alert-secondary' }} mb-0">
                    {{ $closed }}
                    @if($quotation->customer_response_at)
                        <div class="small mt-1">{{ (int) $quotation->customer_status === \App\Models\Quotation\Quotation::CUSTOMER_ACCEPTED ? __('Accepted on') : __('Answered on') }}
                            {{ $quotation->customer_response_at->translatedFormat('d-M-Y H:i') }}</div>
                    @endif
                </div>
            @else
                <form method="POST" id="qResponseForm" action="{{ url('/q/' . $quotation->customer_token . '/respond') }}">
                    @csrf
                    <input type="hidden" name="lang" value="{{ $rtl ? 'ar' : 'en' }}">
                    <label for="note" class="form-label fw-semibold">{{ __('Your note (optional)') }}</label>
                    <textarea id="note" name="note" class="form-control mb-3" rows="2" maxlength="1000"
                              placeholder="{{ __('e.g. Please book for the first week of next month') }}">{{ old('note') }}</textarea>
                    @error('decision')<div class="text-danger small mb-2">{{ $message }}</div>@enderror
                    <div class="d-flex flex-wrap gap-2">
                        <button type="submit" name="decision" value="accept" class="btn btn-success px-4">{{ __('Accept quotation') }}</button>
                        <button type="submit" name="decision" value="reject" class="btn btn-outline-danger px-4"
                                onclick="return confirm({{ Illuminate\Support\Js::from(__('Reject this quotation?')) }})">{{ __('Reject') }}</button>
                    </div>
                    <div class="small text-muted mt-2">{{ $quotation->options->count() > 1 ? __('Choose one option above, then accept. Our team will contact you to book the shipment.') : __('Accepting confirms the rates above. Our team will contact you to book the shipment.') }}</div>
                </form>
            @endif
        </div>
    </div>
    @if(!empty($company->email) || !empty($company->phone))
        <div class="text-center small text-muted mt-3">{{ __('Questions?') }} {{ $company->email }} @if($company->email && $company->phone)·@endif {{ $company->phone }}</div>
    @endif
</div>
</body>
</html>
