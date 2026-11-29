{{-- Customer details in the side drawer (opened from any document's customer link). Needs $customer and $due (CustomerController::dueDetail). --}}
@php
    $cuStatus = [
        1 => ['label' => __('Pending'), 'class' => 'bg-warning-subtle text-warning'],
        2 => ['label' => __('Verified'), 'class' => 'bg-info-subtle text-info'],
        3 => ['label' => __('Confirmed'), 'class' => 'bg-success-subtle text-success'],
        4 => ['label' => __('Blocked'), 'class' => 'bg-danger-subtle text-danger'],
        5 => ['label' => __('Rejected'), 'class' => 'bg-secondary-subtle text-secondary'],
    ];
    $cuInfo = $cuStatus[(int) ($customer->status instanceof \BackedEnum ? $customer->status->value : $customer->status)] ?? null;
    $cuCur = $customer->currency ?: '';
    $cuDash = fn ($v) => ($v === null || trim((string) $v) === '') ? '—' : $v;
    // country code -> name: the English name through ar.json first, then the server's own country names, else the code
    $cuCountry = null;
    if ($customer->country) {
        $cuCountryEn = class_exists(\Locale::class) ? (\Locale::getDisplayRegion('-' . $customer->country, 'en') ?: $customer->country) : $customer->country;
        $cuCountry = __($cuCountryEn);
        if ($cuCountry === $cuCountryEn && app()->getLocale() !== 'en' && class_exists(\Locale::class)) $cuCountry = \Locale::getDisplayRegion('-' . $customer->country, app()->getLocale()) ?: $cuCountryEn;
    }
    $cuCity = app()->getLocale() === 'ar' ? ($customer->city_ar ?: $customer->city_en) : ($customer->city_en ?: $customer->city_ar);
    $cuName = $customer->name ?: $customer->name_en;
    $cuName2 = app()->getLocale() === 'ar' ? $customer->name_en : $customer->name_ar;
    $cuAddress = trim(implode("\n", array_filter([$customer->address1_en, $customer->address2_en])));
    $cuDue = (float) ($due['total_due'] ?? 0);
    $cuOverdue = (int) ($due['overdue'] ?? 0);
    $cuDays = (int) $customer->credit_days;
@endphp
<style>
    .cuv { --cuv-ink: #1f2933; --cuv-muted: #6b7280; --cuv-line: #e5e7eb; color: var(--cuv-ink); font-size: 13.5px; container-type: inline-size; }
    .cuv .num { font-variant-numeric: tabular-nums; }
    .cuv-label { font-size: 11px; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; color: var(--cuv-muted); }
    .cuv-top { display: flex; align-items: flex-start; justify-content: space-between; gap: 1rem; }
    .cuv-top .name { font-size: 16px; font-weight: 600; line-height: 1.3; }
    .cuv-top .sub { color: var(--cuv-muted); font-size: 12.5px; margin-top: .15rem; }
    .cuv-top .badge { font-weight: 500; flex-shrink: 0; }
    .cuv-strip { display: grid; grid-template-columns: repeat(4, 1fr); border: 1px solid var(--cuv-line); border-radius: 6px; margin-top: 1rem; }
    .cuv-strip > div { padding: .6rem .8rem; border-inline-start: 1px solid var(--cuv-line); min-width: 0; }
    .cuv-strip > div:first-child { border-inline-start: 0; }
    .cuv-strip .v { font-size: 1rem; font-weight: 600; margin-top: .15rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .cuv-strip .v small { font-size: .72rem; font-weight: 500; color: var(--cuv-muted); }
    .cuv-strip .note { font-size: 11.5px; color: var(--cuv-muted); }
    .cuv-due { color: #b42318; }
    .cuv-section { margin-top: 1.4rem; }
    .cuv-section > .cuv-label { display: block; padding-bottom: .4rem; margin-bottom: .6rem; border-bottom: 1px solid var(--cuv-line); }
    .cuv-dl { display: grid; grid-template-columns: auto 1fr; gap: .4rem 1rem; margin: 0; }
    .cuv-dl dt { font-weight: 500; color: var(--cuv-muted); white-space: nowrap; }
    .cuv-dl dd { margin: 0; text-align: end; overflow-wrap: break-word; min-width: 0; }
    .cuv-dl dd.empty { color: #9ca3af; }
    .cuv-dl a { color: #1d4ed8; text-decoration: none; }
    @container (max-width: 520px) {
        .cuv-strip { grid-template-columns: repeat(2, 1fr); }
        .cuv-strip > div:nth-child(3) { border-inline-start: 0; }
        .cuv-strip > div:nth-child(n+3) { border-top: 1px solid var(--cuv-line); }
    }
</style>

<div class="cuv p-1">
    <div class="cuv-top">
        <div>
            <div class="name">{{ $cuName }}</div>
            <div class="sub">{{ $customer->row_no }}@if($cuName2 && $cuName2 !== $cuName) · {{ $cuName2 }}@endif</div>
        </div>
        @if($cuInfo)<span class="badge rounded-pill {{ $cuInfo['class'] }}">{{ $cuInfo['label'] }}</span>@endif
    </div>

    <div class="cuv-strip">
        <div>
            <div class="cuv-label">{{ __('Outstanding') }}</div>
            <div class="v num {{ $cuOverdue ? 'cuv-due' : '' }}">{{ amountFormat($cuDue) }} <small>{{ $cuCur }}</small></div>
            @if($cuOverdue)<div class="note">{{ __(':n overdue', ['n' => $cuOverdue]) }}</div>@endif
        </div>
        <div>
            <div class="cuv-label">{{ __('Credit Limit') }}</div>
            <div class="v num">{{ (float) $customer->credit_limit > 0 ? amountFormat($customer->credit_limit) : '—' }} @if((float) $customer->credit_limit > 0)<small>{{ $cuCur }}</small>@endif</div>
        </div>
        <div>
            <div class="cuv-label">{{ __('Credit Days') }}</div>
            <div class="v num">{{ $cuDays > 0 ? $cuDays . ' ' . __('days') : '—' }}</div>
        </div>
        <div>
            <div class="cuv-label">{{ __('Currency') }}</div>
            <div class="v">{{ $cuCur ?: '—' }}</div>
        </div>
    </div>

    <div class="cuv-section">
        <span class="cuv-label">{{ __('Contact') }}</span>
        <dl class="cuv-dl">
            <dt>{{ __('Contact Person') }}</dt><dd class="{{ $customer->contact_person ? '' : 'empty' }}">{{ $cuDash($customer->contact_person) }}</dd>
            <dt>{{ __('Email') }}</dt><dd class="{{ $customer->email ? '' : 'empty' }}">@if($customer->email)<a href="mailto:{{ $customer->email }}">{!! str_replace('@', '@<wbr>', e($customer->email)) !!}</a>@else — @endif</dd>
            <dt>{{ __('Phone') }}</dt><dd class="{{ $customer->phone ? '' : 'empty' }}">@if($customer->phone)<a href="tel:{{ $customer->phone }}"><span dir="ltr">{{ $customer->phone }}</a>@else — @endif</span></dd>
            @if($customer->alt_phone)<dt>{{ __('Alternate Phone') }}</dt><dd><a href="tel:{{ $customer->alt_phone }}"><span dir="ltr">{{ $customer->alt_phone }}</a></span></dd>@endif
            <dt>{{ __('Salesperson') }}</dt><dd class="{{ $customer->salesperson ? '' : 'empty' }}">{{ $cuDash($customer->salesperson?->name) }}</dd>
        </dl>
    </div>

    <div class="cuv-section">
        <span class="cuv-label">{{ __('Business') }}</span>
        <dl class="cuv-dl">
            <dt>{{ __('Business Type') }}</dt><dd class="{{ $customer->business_type ? '' : 'empty' }}">{{ $customer->business_type ? __(ucfirst($customer->business_type)) : '—' }}</dd>
            <dt>{{ __('VAT No') }}</dt><dd class="{{ $customer->vat_number ? '' : 'empty' }}"><span dir="ltr">{{ $cuDash($customer->vat_number) }}</span></dd>
            <dt>{{ __('CR Number') }}</dt><dd class="{{ $customer->cr_number ? '' : 'empty' }}"><span dir="ltr">{{ $cuDash($customer->cr_number) }}</span></dd>
            <dt>{{ __('Payment Terms') }}</dt><dd class="{{ $customer->payment_terms ? '' : 'empty' }}">{{ $cuDash($customer->payment_terms) }}</dd>
            <dt>{{ __('Customer Since') }}</dt><dd>{{ $customer->created_at?->translatedFormat('d M Y') ?? '—' }}</dd>
        </dl>
    </div>

    <div class="cuv-section">
        <span class="cuv-label">{{ __('Address') }}</span>
        <dl class="cuv-dl">
            <dt>{{ __('Street') }}</dt><dd class="{{ $cuAddress ? '' : 'empty' }}">@if($cuAddress){!! nl2br(e($cuAddress)) !!}@else — @endif</dd>
            <dt>{{ __('Building Number') }}</dt><dd class="{{ $customer->building_number ? '' : 'empty' }}">{{ $cuDash($customer->building_number) }}</dd>
            <dt>{{ __('Plot Number') }}</dt><dd class="{{ $customer->plot_no ? '' : 'empty' }}">{{ $cuDash($customer->plot_no) }}</dd>
            <dt>{{ __('City') }}</dt><dd class="{{ $cuCity ? '' : 'empty' }}">{{ $cuDash($cuCity) }}</dd>
            <dt>{{ __('Postal Code') }}</dt><dd class="{{ $customer->postal_code ? '' : 'empty' }}">{{ $cuDash($customer->postal_code) }}</dd>
            <dt>{{ __('Country') }}</dt><dd class="{{ $cuCountry ? '' : 'empty' }}">{{ $cuDash($cuCountry) }}</dd>
        </dl>
    </div>

    @if($customer->preferred_shipping || $customer->preferred_carrier || $customer->default_port)
        <div class="cuv-section">
            <span class="cuv-label">{{ __('Logistics') }}</span>
            <dl class="cuv-dl">
                @if($customer->preferred_shipping)<dt>{{ __('Preferred Shipping') }}</dt><dd>{{ __(ucfirst($customer->preferred_shipping)) }}</dd>@endif
                @if($customer->preferred_carrier)<dt>{{ __('Preferred Carrier') }}</dt><dd>{{ $customer->preferred_carrier }}</dd>@endif
                @if($customer->default_port)<dt>{{ __('Default Port') }}</dt><dd>{{ $customer->default_port }}</dd>@endif
            </dl>
        </div>
    @endif
</div>
