{{--
    Best rate (linked sub drawer of the enquiry): the confirmed, unexpired carrier rates as plan cards, best value first,
    then the same scores as a table. Needs: $enquiry, $rows (CarrierRateScorer::rank), $weights, $cur, $locked, $why, $skipped.
    Rates read from email and not confirmed yet are compared too; their button confirms and selects in one go.
--}}
@php
    $fmt = fn ($v) => number_format((float) $v, decimals());
    $stars = fn ($n) => $n ? str_repeat('★', $n) . str_repeat('☆', 5 - $n) : null;
    $factor = ['price' => __('Rate'), 'days' => __('Transit days'), 'ontime' => __('On-time delivery'), 'trust' => __('Trust'), 'service' => __('Service'),
        'history' => __('Past business'), 'confirmed' => __('Confirmed before'), 'response' => __('Reply speed'), 'validity' => __('Validity'), 'confidence' => __('Confidence')];
    $best = $rows[0] ?? null;
    // what the best one leads on: the factors where no other rate scores higher
    $leads = $best ? collect(array_keys($weights))->filter(fn ($k) => collect($rows)->every(fn ($o) => $o['parts'][$k] <= $best['parts'][$k] + 1e-9)
        && collect($rows)->contains(fn ($o) => $o['parts'][$k] < $best['parts'][$k] - 1e-9))->map(fn ($k) => $factor[$k])->values() : collect();
@endphp
<style>
    /* colours as tokens so the page reads in light and dark theme (data-bs-theme on <html>, public/js/theme.js) */
    .br-scope, #brTable, .br-grid, .br-why{--br-card:#fff;--br-line:#e5e7eb;--br-soft-line:#eef0f4;--br-muted:#6c757d;--br-faint:#94a3b8;--br-strong:#111827;
        --br-best-col:#f5f5ff;--br-th:#f8f9fa;--br-why-bg:#eef2ff;--br-why-line:#c7d2fe;--br-why-text:#3730a3;--br-why-item:#1e1b4b;--br-info-bg:#fff;--br-info-text:#4338ca;
        --br-second-bg:#f0f9ff;--br-second-text:#0369a1;--br-dim-icon:#cbd5e1}
    [data-bs-theme="dark"] .br-scope, [data-bs-theme="dark"] #brTable, [data-bs-theme="dark"] .br-grid, [data-bs-theme="dark"] .br-why{
        --br-card:var(--bs-body-bg);--br-line:var(--bs-border-color);--br-soft-line:rgba(255,255,255,.08);--br-muted:var(--bs-secondary-color);--br-faint:#8b95a7;--br-strong:var(--bs-emphasis-color);
        --br-best-col:rgba(99,102,241,.16);--br-th:var(--bs-tertiary-bg);--br-why-bg:rgba(99,102,241,.12);--br-why-line:rgba(129,140,248,.35);--br-why-text:#c7d2fe;--br-why-item:var(--bs-body-color);
        --br-info-bg:transparent;--br-info-text:#a5b4fc;--br-second-bg:rgba(14,165,233,.12);--br-second-text:#7dd3fc;--br-dim-icon:#4b5563}
    .br-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:14px;align-items:stretch}
    .br-card{position:relative;border:1px solid var(--br-line);border-radius:14px;padding:18px 16px 16px;background:var(--br-card);display:flex;flex-direction:column}
    .br-card.best{border:2px solid #6366f1;box-shadow:0 10px 28px rgba(99,102,241,.18)}
    .br-ribbon{position:absolute;top:-12px;left:50%;transform:translateX(-50%);background:#6366f1;color:#fff;font-size:11px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;border-radius:999px;padding:3px 12px;white-space:nowrap}
    .br-card.second{border:2px solid #0ea5e9;box-shadow:0 6px 18px rgba(14,165,233,.14)}
    .br-ribbon.second{background:#0ea5e9}
    .br-second-why{font-size:12px;color:var(--br-second-text);background:var(--br-second-bg);border-radius:8px;padding:6px 8px;margin-top:8px}
    .br-rank{font-size:11px;color:var(--br-faint);font-weight:600;text-transform:uppercase;letter-spacing:.05em}
    .br-name{font-weight:700;font-size:15px;line-height:1.25}
    .br-agent{font-size:12px;color:var(--br-muted)}
    .br-price{font-size:22px;font-weight:800;color:var(--br-strong);font-variant-numeric:tabular-nums;line-height:1.15}
    .br-price-sub{font-size:12px;color:var(--br-muted);font-variant-numeric:tabular-nums}
    .br-score{display:flex;align-items:center;gap:8px;margin:12px 0 10px}
    .br-bar{flex:1;height:8px;border-radius:999px;background:var(--br-soft-line);overflow:hidden}
    .br-bar>span{display:block;height:100%;border-radius:999px;background:#94a3b8}
    .br-card.best .br-bar>span{background:#6366f1}
    .br-score b{font-size:13px;font-variant-numeric:tabular-nums;white-space:nowrap}
    .br-list{list-style:none;padding:0;margin:0 0 14px;font-size:12.5px;flex:1}
    .br-list li{display:flex;gap:8px;padding:4px 0;border-bottom:1px dashed var(--br-soft-line)}
    .br-list li:last-child{border-bottom:0}
    .br-list i{color:#10b981;flex:0 0 auto}
    .br-list li.muted i{color:var(--br-dim-icon)}
    .br-list li.muted{color:var(--br-faint)}
    .br-list .st{color:#f59e0b;letter-spacing:1px}
    .br-why{background:var(--br-why-bg);border:1px solid var(--br-why-line);border-radius:12px;padding:10px 14px;font-size:13px;color:var(--br-why-text)}
    .br-info{padding:1px 9px;border-radius:999px;background:var(--br-info-bg);border:1px solid var(--br-why-line);color:var(--br-info-text);font-size:12px;font-weight:600;vertical-align:1px}
    .br-info:hover,.br-info:focus-visible,.br-info[aria-expanded="true"]{background:#6366f1;color:#fff;border-color:#6366f1}
    .br-why-list{list-style:none;padding:10px 0 0;margin:10px 0 0;border-top:1px solid var(--br-why-line)}
    .br-why-list li{display:flex;gap:8px;padding:3px 0;color:var(--br-why-item)}
    .br-why-list li.plus i{color:#10b981}
    .br-why-list li.minus i{color:#f59e0b}
    #brTable th{background:var(--br-th);color:var(--br-muted);font-size:11px;text-transform:uppercase;font-weight:600;white-space:nowrap}
    #brTable td{font-size:12.5px;font-variant-numeric:tabular-nums}
    #brTable .br-col-best{background:var(--br-best-col)}
</style>

@if(!$rows)
    <div class="text-center text-muted py-5">
        <i class="bi bi-trophy fs-2 d-block mb-2"></i>
        {{ __('Best rate needs at least two rates with their exchange rate.') }}
        @if($skipped->isNotEmpty())<div class="small mt-2">{{ __('Left out until their exchange rate is entered: :list.', ['list' => $skipped->pluck('carrier')->implode(', ')]) }}</div>@endif
    </div>
@elseif(!$best['best'])
    <div class="alert alert-warning small">{{ collect($rows)->contains(fn ($x) => $x['doubt']) ? __('No rate can be chosen yet: expired, or a per-kg price saved as the total. Fix the qty on the rates marked below, or ask the agents for new rates.') : __('All these rates have expired. Ask the agents for new rates.') }}</div>
@else
    <div class="br-why mb-4">
        <i class="bi bi-trophy-fill me-1"></i>
        <b>{{ __('Best value') }}: {{ $best['rate']->carrier }}</b> · {{ __('Score') }} {{ $best['score'] }}/100
        <button type="button" class="btn btn-sm br-info ms-1" data-bs-toggle="collapse" data-bs-target="#brWhy" aria-expanded="false" aria-controls="brWhy"
                title="{{ __('Why this is the best rate') }}"><i class="bi bi-info-circle"></i> {{ __('Why?') }}</button>
        @if($leads->isNotEmpty())<span class="d-block small mt-1">{{ __('Leads on: :list', ['list' => $leads->implode(', ')]) }}</span>@endif
        @php($secondRow = collect($rows)->firstWhere('second', true))
        @if($secondRow)<span class="d-block small mt-1"><i class="bi bi-2-circle me-1"></i>{{ __('Second choice') }}: <b>{{ $secondRow['rate']->carrier }}</b> · {{ $secondRow['score'] }}/100 · {{ implode(' · ', $secondRow['second_reason']) }}</span>@endif
        <div class="collapse" id="brWhy">
            <ul class="br-why-list">
                @foreach($why['points'] as [$icon, $text, $plus])
                    <li class="{{ $plus ? 'plus' : 'minus' }}"><i class="bi {{ $icon }}"></i><span>{{ $text }}</span></li>
                @endforeach
            </ul>
            @foreach($why['versus'] as $line)<div class="small mt-1"><i class="bi bi-arrow-left-right me-1"></i>{{ $line }}</div>@endforeach
        </div>
    </div>

    @if($skipped->isNotEmpty())
        <div class="alert alert-warning small py-2 px-3 mb-3"><i class="bi bi-exclamation-triangle me-1"></i>{{ __('Left out until their exchange rate is entered: :list.', ['list' => $skipped->pluck('carrier')->implode(', ')]) }}</div>
    @endif
    <div class="br-grid mb-4" id="brBox" data-msg-selected="{{ __('Selected') }}">
        @foreach($rows as $i => $row)
            @php($r = $row['rate'])
            @php($received = $r->receivedByCurrency($cur))
            @php($foreign = count(array_diff_key($received, [$cur => 1])) > 0)
            <div class="br-card {{ $row['best'] ? 'best' : '' }} {{ !empty($row['second']) ? 'second' : '' }}">
                @if($row['best'])<span class="br-ribbon"><i class="bi bi-star-fill me-1"></i>{{ __('Best value') }}</span>@endif
                @if(!empty($row['second']))<span class="br-ribbon second"><i class="bi bi-2-circle me-1"></i>{{ __('Second choice') }}</span>@endif
                <div class="br-rank">#{{ $i + 1 }}@if($r->isExpired()) <span class="badge rounded-pill bg-danger-subtle text-danger-emphasis ms-1" style="text-transform:none;letter-spacing:0">{{ __('Expired') }}</span>@endif @if($r->isPending()) <span class="badge rounded-pill bg-warning-subtle text-warning-emphasis ms-1 text-none" style="text-transform:none;letter-spacing:0"><i class="bi bi-envelope-paper me-1"></i>{{ __('Read from email, not confirmed') }}</span>@endif</div>
                <div class="br-name">{{ $r->carrier }}</div>
                <div class="br-agent">@if($row['agent']){{ $row['agent']->name }}@if($row['agent']->country) · {{ $row['agent']->country }}@endif @else{{ __('Not linked to an agent') }}@endif</div>

                <div class="mt-3">
                    @if($foreign)
                        @foreach($received as $code => $amt)<div class="br-price">{{ $code }} {{ $fmt($amt) }}</div>@endforeach
                        <div class="br-price-sub">= {{ $cur }} {{ $fmt($r->cost_total) }}</div>
                        @if(!empty($r->fx_today))<div class="br-price-sub text-warning-emphasis"><i class="bi bi-info-circle me-1"></i>{{ __('Converted at today\'s rate for this comparison. Open the rate to save its exchange rate.') }}</div>@endif
                    @else
                        <div class="br-price">{{ $cur }} {{ $fmt($r->cost_total) }}</div>
                    @endif
                </div>

                @if($row['doubt'])<div class="alert alert-danger small py-1 px-2 mt-2 mb-0"><i class="bi bi-exclamation-triangle me-1"></i>{{ $row['doubt'] }}</div>@endif
                @if(!empty($row['second']))<div class="br-second-why"><i class="bi bi-lightbulb me-1"></i>{{ implode(' · ', $row['second_reason']) }}</div>@endif
                <div class="br-score" title="{{ __('Score out of 100') }}">
                    <div class="br-bar"><span style="width: {{ $row['score'] }}%"></span></div><b>{{ $row['score'] }}/100</b>
                </div>

                <ul class="br-list">
                    <li class="{{ $row['facts']['days_known'] ? '' : 'muted' }}"><i class="bi bi-clock"></i><span>{{ $row['facts']['days_known'] ? __('Transit') . ' ' . $r->transit_days . ' ' . __('days') : __('Transit days not given') }}</span></li>
                    <li class="{{ $r->valid_until ? '' : 'muted' }}"><i class="bi bi-calendar-check"></i><span>{{ $r->valid_until ? __('Valid until') . ' ' . $r->valid_until->format('d-m-Y') : __('No validity date') }}@if($row['facts']['days_left'] !== null && $row['facts']['days_left'] >= 0) <span class="text-muted">({{ __(':n days left', ['n' => $row['facts']['days_left']]) }})</span>@endif</span></li>
                    @php($fx = $row['facts'])
                    <li class="{{ $fx['jobs'] ? '' : 'muted' }}"><i class="bi bi-truck"></i><span>{{ $fx['jobs'] ? __('On time :n of :m jobs', ['n' => $fx['on_time'], 'm' => $fx['jobs']]) . ' (' . (int) round($fx['on_time'] * 100 / $fx['jobs']) . '%)' : __('No delivery history yet') }}</span></li>
                    <li class="{{ $fx['past_rates'] ? '' : 'muted' }}"><i class="bi bi-check2-square"></i><span>{{ $fx['past_rates'] ? __('Confirmed :n of :m past rates', ['n' => $fx['past_confirmed'], 'm' => $fx['past_rates']]) : __('No past rates') }}</span></li>
                    <li class="{{ $fx['response_hours'] !== null ? '' : 'muted' }}"><i class="bi bi-reply"></i><span>{{ $fx['response_hours'] !== null ? __('Replies in about :h hours', ['h' => $fx['response_hours']]) : __('Reply speed not known') }}</span></li>
                    <li class="{{ $row['facts']['trust'] ? '' : 'muted' }}"><i class="bi bi-shield-check"></i><span>{{ __('Trust') }} @if($row['facts']['trust'])<span class="st">{{ $stars($row['facts']['trust']) }}</span>@else{{ __('not rated') }}@endif</span></li>
                    <li class="{{ $row['facts']['service'] ? '' : 'muted' }}"><i class="bi bi-headset"></i><span>{{ __('Service') }} @if($row['facts']['service'])<span class="st">{{ $stars($row['facts']['service']) }}</span>@else{{ __('not rated') }}@endif</span></li>
                    <li class="{{ $row['facts']['wins'] ? '' : 'muted' }}"><i class="bi bi-briefcase"></i><span>{{ $row['facts']['wins'] ? trans_choice('Chosen once before|Chosen :n times before', $row['facts']['wins'], ['n' => $row['facts']['wins']]) : __('No past business yet') }}</span></li>
                    <li><i class="bi bi-patch-check"></i><span>{{ $r->ai_confidence !== null ? __('Read from email, :p% sure', ['p' => (int) round($row['facts']['confidence'] * 100)]) : ($r->isPending() && $r->source === 'Email' ? __('Read from email, not checked yet') : __('Entered by staff')) }}</span></li>
                </ul>

                @if($r->is_selected)
                    <button type="button" class="btn btn-success w-100 rounded-pill" disabled><i class="bi bi-check2-circle me-1"></i>{{ __('Selected') }}</button>
                @else
                    <button type="button" class="btn {{ $row['best'] ? 'btn-primary' : 'btn-outline-primary' }} w-100 rounded-pill br-use" data-id="{{ $r->id }}" data-pending="{{ $r->isPending() ? 1 : 0 }}" @disabled($locked || $r->isExpired())
                            title="{{ $locked ? __('A quotation from this enquiry is already accepted.') : ($r->isExpired() ? __('This rate has expired.') : ($r->isPending() ? __('Confirms this rate read from email, then uses it for the quotation') : __('Use this carrier for the quotation'))) }}">{{ $r->isPending() ? __('Confirm and use') : __('Use this rate') }}</button>
                @endif
            </div>
        @endforeach
    </div>

    <div class="fw-semibold small text-uppercase text-muted mb-2"><i class="bi bi-table me-1"></i>{{ __('How the score is made') }}</div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-2" id="brTable">
            <thead><tr>
                <th>{{ __('Factor') }}</th><th class="text-end">{{ __('Weight') }}</th>
                @foreach($rows as $row)<th class="text-end {{ $row['best'] ? 'br-col-best' : '' }}">{{ \Illuminate\Support\Str::limit($row['rate']->carrier, 18) }}</th>@endforeach
            </tr></thead>
            <tbody>
            @foreach($weights as $k => $w)
                <tr>
                    <td>{{ $factor[$k] }}</td><td class="text-end text-muted">{{ $w }}</td>
                    @foreach($rows as $row)<td class="text-end {{ $row['best'] ? 'br-col-best' : '' }}">{{ number_format($row['parts'][$k] * $w, 1) }}</td>@endforeach
                </tr>
            @endforeach
            <tr class="fw-bold">
                <td>{{ __('Total') }}</td><td class="text-end text-muted">100</td>
                @foreach($rows as $row)<td class="text-end {{ $row['best'] ? 'br-col-best' : '' }}">{{ $row['score'] }}</td>@endforeach
            </tr>
            </tbody>
        </table>
    </div>
    {{-- every charge side by side: the lowest of each charge in green, "—" where a rate does not quote it --}}
    @if($charges)
        <div class="fw-semibold small text-uppercase text-muted mb-2 mt-4"><i class="bi bi-list-columns me-1"></i>{{ __('Charges side by side') }}</div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-2" id="brCharges">
                <thead><tr>
                    <th>{{ __('Charge') }}</th>
                    @foreach($rows as $row)<th class="text-end {{ $row['best'] ? 'br-col-best' : '' }}">{{ \Illuminate\Support\Str::limit($row['rate']->carrier, 18) }}</th>@endforeach
                </tr></thead>
                <tbody>
                {{-- a rate whose per-kg price is saved as the total is never shown as the cheapest line --}}
                @php($doubtIds = collect($rows)->filter(fn ($x) => $x['doubt'])->map(fn ($x) => $x['rate']->id)->values()->all())
                @foreach($charges as $ch)
                    @php($locals = collect($ch['cells'])->except($doubtIds)->pluck('local')->filter(fn ($v) => $v > 0))
                    @php($low = $locals->count() > 1 ? $locals->min() : null)
                    <tr>
                        <td>{{ $ch['label'] }}</td>
                        @foreach($rows as $row)
                            @php($cell = $ch['cells'][$row['rate']->id] ?? null)
                            <td class="text-end {{ $row['best'] ? 'br-col-best' : '' }}">
                                @if($cell)
                                    <span class="{{ $low !== null && abs($cell['local'] - $low) < 0.005 ? 'text-success fw-semibold' : '' }}">{{ collect($cell['quoted'])->map(fn ($a, $c) => $c . ' ' . $fmt($a))->implode(' + ') }}</span>
                                    @if(count($cell['quoted']) > 1 || !isset($cell['quoted'][$cur]))<span class="d-block text-muted" style="font-size:11px">{{ $cur }} {{ $fmt($cell['local']) }}</span>@endif
                                @else
                                    <span class="text-muted" title="{{ __('Not quoted by this agent') }}">—</span>
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @endforeach
                {{-- the total as the agent quoted it (USD ...), with the company-currency amount under it when that differs --}}
                <tr class="fw-bold border-top">
                    <td>{{ __('Total') }}</td>
                    @foreach($rows as $row)
                        @php($quoted = array_filter($row['rate']->receivedByCurrency($cur), fn ($a) => abs($a) >= 0.005))
                        <td class="text-end {{ $row['best'] ? 'br-col-best' : '' }}">
                            @if($quoted && (count($quoted) > 1 || !isset($quoted[$cur])))
                                {{ collect($quoted)->map(fn ($a, $c) => $c . ' ' . $fmt($a))->implode(' + ') }}
                                <span class="d-block text-muted fw-normal" style="font-size:11px">= {{ $cur }} {{ $fmt($row['rate']->cost_total) }}</span>
                            @else
                                {{ $cur }} {{ $fmt($row['rate']->cost_total) }}
                            @endif
                        </td>
                    @endforeach
                </tr>
                </tbody>
            </table>
        </div>
        <p class="small text-muted">{{ __('Green is the lowest for that charge. "—" means the agent did not quote it: ask, or allow for it, before you compare totals.') }}</p>
    @endif

    <p class="small text-muted mb-0">{{ __('Rates read from email count as they were read; check them before you confirm.') }} {{ __('Rate and transit days compare with the cheapest and fastest offer. Trust and Service come from the agent\'s stars in Sales > Agents. On-time delivery looks at past jobs made from this agent\'s rates (arrival against the ETA, one day of grace); past business counts the times the agent was chosen; confirmed before is the share of their past rates you confirmed; reply speed is how fast they answered your rate requests. Anything not recorded counts as average.') }}</p>
@endif
