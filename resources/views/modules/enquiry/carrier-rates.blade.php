{{--
    "Carrier rates" tab of the enquiry drawer: the carriers' offers for this enquiry (internal buying costs, never printed or sent),
    compared side by side. The Selected rate fills the quotation made from this enquiry. Needs: $enquiry, $rates, $summary, $locked.
--}}
@php
    $cur = $summary['currency'];
    $fmt = fn ($v) => number_format((float) $v, decimals());
    $modeLabels = ['sea' => __('Sea'), 'air' => __('Air'), 'land' => __('Land')];
@endphp
<style>
    .cr-tile{border:1px solid #e9ecef;border-radius:10px;padding:8px 12px;background:#fff;height:100%}
    .cr-tile small{display:block;color:#6c757d;font-size:10.5px;text-transform:uppercase;letter-spacing:.04em;font-weight:600}
    .cr-tile b{font-size:16px;font-variant-numeric:tabular-nums}
    .cr-tile em{font-style:normal;font-size:11px;color:#94a3b8;margin-left:4px}
    #crTable th{background:#f8f9fa;color:#6c757d;font-size:11px;text-transform:uppercase;font-weight:600;white-space:nowrap;border-bottom:1px solid #e9ecef}
    #crTable th.hl{background:#eef4ff;color:#0d6efd}
    #crTable td.hl{background:#fafcff}
    #crTable tr.cr-sel td{background:#f3fbf6}
    #crTable tr.cr-pend td{background:#fffaf0}
    #crTable td{font-size:13px;vertical-align:top}
    .cr-sub{display:block;font-size:11.5px;color:#6c757d;line-height:1.35}
    .cr-mode{font-size:10px;font-weight:700;letter-spacing:.04em;border-radius:4px;padding:1px 5px;background:#e7f1ff;color:#0d6efd;margin-right:4px}
</style>
<div id="crBox" data-enquiry="{{ $enquiry->id }}" data-locked="{{ $locked ? 1 : 0 }}" data-msg-delete="{{ __('Delete this carrier rate?') }}" data-msg-yes="{{ __('Yes') }}" data-msg-no="{{ __('No') }}" data-msg-confirm="{{ __('Confirm') }}">
    <div class="row g-2 mb-3">
        <div class="col-6"><div class="cr-tile"><small>{{ __('Rates received') }}</small><b>{{ $summary['count'] }}</b></div></div>
        <div class="col-6"><div class="cr-tile"><small>{{ __('Selected') }}</small>
            @if($summary['selected'])<b>{{ $summary['selected']->carrier }}</b><em>{{ $cur }} {{ $fmt($summary['selected']->cost_total) }}</em>@else<b class="text-muted">—</b>@endif</div></div>
        <div class="col-6"><div class="cr-tile"><small>{{ __('Lowest cost') }}</small>
            @if($summary['lowest'])<b class="text-success">{{ $cur }} {{ $fmt($summary['lowest']->cost_total) }}</b><em>{{ $summary['lowest']->carrier }}</em>@else<b class="text-muted">—</b>@endif</div></div>
        <div class="col-6"><div class="cr-tile"><small>{{ __('Fastest') }}</small>
            @if($summary['fastest'])<b>{{ $summary['fastest']->transit_days }} {{ __('days') }}</b><em>{{ $summary['fastest']->carrier }}</em>@else<b class="text-muted">—</b>@endif</div></div>
        @if($summary['selected'] && $summary['selling'] > 0)
            @php($margin = $summary['selling'] - (float) $summary['selected']->cost_total)
            <div class="col-12"><div class="cr-tile"><small>{{ __('Margin on the approx. selling price') }}</small>
                <b class="{{ $margin < 0 ? 'text-danger' : 'text-success' }}">{{ $fmt($margin) }}</b><em>{{ $cur }} ({{ $fmt($summary['selling']) }} − {{ $fmt($summary['selected']->cost_total) }})</em></div></div>
        @endif
    </div>

    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
        <div class="btn-group btn-group-sm" role="group" id="crModes">
            <button type="button" class="btn btn-outline-primary active" data-mode="">{{ __('All modes') }}</button>
            @foreach($modeLabels as $k => $label)<button type="button" class="btn btn-outline-primary" data-mode="{{ $k }}">{{ $label }}</button>@endforeach
        </div>
        <div class="d-flex gap-2">
        @if($summary['comparable'] >= 2)
            <a href="#" class="open-linked btn btn-sm btn-warning rounded-pill px-3 fw-semibold" id="crBest" data-type="rate_compare" data-id="{{ $enquiry->id }}" data-title="{{ $enquiry->row_no }}" accesskey="b"
               title="{{ __('Compare the rates and see the best value') }}"><i class="bi bi-trophy me-1"></i>{{ __('Best rate') }}</a>
        @endif
        <button type="button" class="btn btn-sm btn-primary rounded-pill px-3" id="crAdd" accesskey="n"><i class="bi bi-plus-lg me-1"></i>{{ __('Add carrier rate') }}</button>
        </div>
    </div>

    @if($summary['pending'])
        <div class="alert alert-warning small py-2 px-3 mb-2"><i class="bi bi-envelope-paper me-1"></i>{{ trans_choice(':n rate was read from an agent\'s email and waits for your confirmation. It is not compared or selectable until you confirm it.|:n rates were read from agents\' emails and wait for your confirmation. They are not compared or selectable until you confirm them.', $summary['pending'], ['n' => $summary['pending']]) }}</div>
    @endif
    <div class="table-responsive">
        <table class="table align-middle mb-0" id="crTable">
            <thead><tr>
                <th></th><th>{{ __('Carrier') }}</th><th class="hl">{{ __('Route') }}</th><th class="hl text-end">{{ __('Cost') }}</th>
                <th class="hl">{{ __('Transit') }}</th><th class="hl">{{ __('Valid until') }}</th><th>{{ __('Note') }}</th><th>{{ __('Status') }}</th><th></th>
            </tr></thead>
            <tbody>
            @forelse($rates as $r)
                @php($expired = $r->isExpired())
                @php($pending = $r->isPending())
                @php($days = $r->valid_until ? (int) today()->diffInDays($r->valid_until, false) : null)
                <tr class="{{ $r->is_selected ? 'cr-sel' : '' }} {{ $pending ? 'cr-pend' : '' }}" data-mode="{{ $r->mode }}">
                    <td>
                        <input type="radio" class="form-check-input cr-pick" name="crPick" value="{{ $r->id }}" @checked($r->is_selected) @disabled($expired || $locked || $pending)
                               title="{{ $pending ? __('Confirm this rate first: it was read from an email.') : ($locked ? __('A quotation from this enquiry is already accepted.') : ($expired ? __('This rate has expired.') : __('Use this carrier for the quotation'))) }}" aria-label="{{ __('Select') }}">
                    </td>
                    <td><b>{{ $r->carrier }}</b>
                        @if($r->is_selected)<span class="badge rounded-pill bg-success-subtle text-success-emphasis">{{ __('Selected') }}</span>@endif
                        @if(!$pending && $summary['lowest'] && $summary['lowest']->id === $r->id && $summary['count'] > 1)<span class="badge rounded-pill bg-light text-secondary border">{{ __('Lowest') }}</span>@endif
                        @if(!$pending && $summary['fastest'] && $summary['fastest']->id === $r->id && $summary['count'] > 1)<span class="badge rounded-pill bg-light text-secondary border">{{ __('Fastest') }}</span>@endif
                        @if($r->contact)<span class="cr-sub">{{ $r->contact }}</span>@endif
                        @if($r->source)<span class="cr-sub">{{ $r->source }}</span>@endif
                    </td>
                    <td class="hl">@if($r->mode)<span class="cr-mode">{{ strtoupper($modeLabels[$r->mode] ?? $r->mode) }}</span>@endif<span title="{{ $r->origin }}">{{ \Illuminate\Support\Str::before($r->origin ?: '—', ' - ') }}</span> &rarr; <span title="{{ $r->destination }}">{{ \Illuminate\Support\Str::before($r->destination ?: '—', ' - ') }}</span>
                        @if($r->equipment)<span class="cr-sub">{{ $r->equipment }}</span>@endif</td>
                    @php($received = $r->receivedByCurrency($cur))
                    @php($isForeign = count(array_diff_key($received, [$cur => 1])) > 0)
                    <td class="hl text-end">
                        @if($isForeign)
                            @foreach($received as $code => $amt)<span class="d-block fw-bold text-primary">{{ $code }} {{ $fmt($amt) }}</span>@endforeach
                            @if($r->needsExchangeRate($cur))
                                <span class="cr-sub text-danger fw-semibold" title="{{ __('Open this rate and enter the exchange rate.') }}"><i class="bi bi-exclamation-triangle me-1"></i>{{ __('Exchange rate missing, not converted to :c', ['c' => $cur]) }}</span>
                            @else
                                <span class="cr-sub {{ $summary['lowest'] && $summary['lowest']->id === $r->id ? 'text-success fw-semibold' : '' }}">= {{ $cur }} {{ $fmt($r->cost_total) }}</span>
                                @if(!empty($r->fx_today))<span class="cr-sub text-warning-emphasis" title="{{ __('Open the rate to save its exchange rate.') }}"><i class="bi bi-info-circle me-1"></i>{{ __('At today\'s exchange rate') }}</span>@endif
                            @endif
                        @else
                            <b class="{{ $summary['lowest'] && $summary['lowest']->id === $r->id ? 'text-success' : '' }}">{{ $cur }} {{ $fmt($r->cost_total) }}</b>
                        @endif
                        @unless($isForeign && $r->needsExchangeRate($cur))<span class="cr-sub">{{ __('Freight') }} {{ $cur }} {{ $fmt($r->freight_total) }} · {{ __('Other') }} {{ $cur }} {{ $fmt($r->other_total) }}</span>@endunless
                        @if($doubt[$r->id] ?? null)<span class="cr-sub text-danger fw-semibold text-start" title="{{ __(':line has qty 1 but the cargo is :kg chargeable kg: the rate looks per kg. Edit the rate and enter the kg as qty.', ['line' => $doubt[$r->id], 'kg' => $cargo['chargeable_kg']]) }}"><i class="bi bi-exclamation-triangle me-1"></i>{{ __('Looks per kg: enter :kg kg as qty', ['kg' => $cargo['chargeable_kg']]) }}</span>@endif</td>
                    <td class="hl">{{ $r->transit_days !== null ? $r->transit_days . ' ' . __('days') : '—' }}@if($r->frequency)<span class="cr-sub">{{ $r->frequency }}</span>@endif</td>
                    <td class="hl">{{ $r->valid_until ? $r->valid_until->format('d-m-Y') : '—' }}
                        @if($r->valid_until)<span class="badge rounded-pill {{ $expired ? 'bg-danger-subtle text-danger-emphasis' : ($days <= 7 ? 'bg-warning-subtle text-warning-emphasis' : 'bg-success-subtle text-success-emphasis') }}">{{ $expired ? __('Expired') : $days . ' ' . __('days left') }}</span>@endif</td>
                    <td class="small" style="max-width:220px;">
                        @if(filled($r->note))
                            <a href="#" class="open-linked cr-mail text-muted text-decoration-none d-inline-block" data-type="rate_email" data-id="{{ $r->id }}" data-title="{{ $r->carrier }}" title="{{ __('Open the email') }}">
                                <i class="bi bi-caret-right-fill me-1"></i>{{ \Illuminate\Support\Str::limit(strtok($r->note, "\n"), 60) }}</a>
                        @endif
                    </td>
                    <td>
                        @if($pending)<span class="badge rounded-pill bg-warning-subtle text-warning-emphasis"><i class="bi bi-envelope-paper me-1"></i>{{ __('Auto-fetched') }}</span>
                        @else<span class="badge rounded-pill bg-success-subtle text-success-emphasis">{{ __('Confirmed') }}</span>@endif
                    </td>
                    <td class="text-nowrap">
                        @if($pending)<button type="button" class="btn btn-sm btn-success cr-confirm" data-id="{{ $r->id }}" title="{{ __('Confirm this rate') }}"><i class="bi bi-check-lg me-1"></i>{{ __('Confirm') }}</button>@endif
                        @if($r->source === 'Email')<button type="button" class="btn btn-sm btn-light cr-reread" data-id="{{ $r->id }}" title="{{ __('Read the email again: adds offers that were missed') }}" aria-label="{{ __('Read again') }}"><i class="bi bi-arrow-repeat"></i></button>@endif
                        <button type="button" class="btn btn-sm btn-light cr-edit" data-id="{{ $r->id }}" title="{{ __('Edit') }}" aria-label="{{ __('Edit') }}"><i class="bi bi-pencil"></i></button>
                        <button type="button" class="btn btn-sm btn-light text-danger cr-del" data-id="{{ $r->id }}" title="{{ __('Delete') }}" aria-label="{{ __('Delete') }}"><i class="bi bi-trash"></i></button>
                    </td>
                </tr>
            @empty
                <tr><td colspan="9" class="text-center text-muted py-4">{{ __('No carrier rates yet. Add the rates you receive from carriers and compare them here.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if($history->isNotEmpty())
        <div class="mt-4">
            <div class="fw-semibold small text-uppercase text-muted mb-2"><i class="bi bi-clock-history me-1"></i>{{ __('History') }}</div>
            <ul class="list-unstyled small mb-0">
                @foreach($history as $h)
                    <li class="py-1 border-bottom">
                        <span class="text-muted">{{ $h['at']?->format('d-m-Y H:i') }}</span> · {{ $h['by'] }} ·
                        <b>{{ ['created' => __('Added'), 'updated' => __('Changed'), 'deleted' => __('Deleted')][$h['action']] ?? $h['action'] }}</b> {{ $h['carrier'] }}
                        @if($h['changes'])<span class="d-block text-muted">{{ $h['changes'] }}</span>@endif
                    </li>
                @endforeach
            </ul>
        </div>
    @endif
    <p class="small text-muted mt-3 mb-0"><i class="bi bi-lock me-1"></i>{{ __('Internal only: carrier costs are never shown on the quotation print, email or accept page. Costs are in :c.', ['c' => $cur]) }}</p>
</div>
