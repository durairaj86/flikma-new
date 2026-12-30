{{--
    "Emails" tab of the enquiry drawer: one list, newest first, of every email of this enquiry: the ones Flikma sent (rate requests,
    one per recipient, with where each one stands) and the ones Auto Mail Detect read from the mailbox (the email the enquiry was made
    from, the agents' rate emails, and the rest of the same conversation). A row opens the email in the side drawer.
    Shown as one list or grouped by sender (the other side's company: its email domain; our own mailboxes' domain = our team).
    Needs: $enquiry, $emails (email_queues rows), $received (mail_messages rows), $recipients (message_id => to/cc), $agents (keyed by
    lower-case email), $agentsByDomain, $ownDomains, $senders (user id => name), $state (closure).
--}}
@php
    $labels = [
        'sent' => [__('Sent'), 'text-success', 'bi-check-circle'],
        'waiting' => [__('Waiting to send'), 'text-secondary', 'bi-hourglass-split'],
        'retrying' => [__('Retrying'), 'text-warning', 'bi-arrow-repeat'],
        'failed' => [__('Failed'), 'text-danger', 'bi-x-circle'],
        'skipped' => [__('Not sent'), 'text-secondary', 'bi-slash-circle'],
    ];
    // what Auto Mail Detect made of an email it read
    $outcomes = [
        'enquiry' => [__('Created this enquiry'), 'text-primary', 'bi-inbox'],
        'carrier_rate' => [__('Agent rate read'), 'text-success', 'bi-cash-coin'],
        'quotation_reply' => [__('Quotation reply'), 'text-primary', 'bi-reply'],
        'supplier_invoice' => [__('Supplier invoice'), 'text-primary', 'bi-receipt'],
        'waiting' => [__('Waiting for AI'), 'text-warning', 'bi-hourglass-split'],
        'error' => [__('Could not read'), 'text-danger', 'bi-exclamation-triangle'],
        'ignored' => [__('Read, not used'), 'text-secondary', 'bi-eye'],
    ];
    $counts = $emails->countBy(fn ($e) => $state($e));
    $open = ($counts['waiting'] ?? 0) + ($counts['retrying'] ?? 0);

    // one list: what Flikma sent and what came in, newest first
    $items = $emails->map(fn ($e) => ['kind' => 'out', 'at' => $e->sent_at ?? $e->created_at, 'row' => $e])
        ->concat($received->map(fn ($m) => ['kind' => 'in', 'at' => \Illuminate\Support\Carbon::parse($m->received_at ?: $m->created_at), 'row' => $m]))
        ->sortByDesc(fn ($i) => $i['at']?->timestamp ?? 0)->values();

    // by sender: who is on the other side of each email (the sender of a received one, the recipient of a sent one)
    $groups = $items->groupBy(function ($i) use ($ownDomains) {
        $email = strtolower(trim($i['kind'] === 'out' ? (string) $i['row']->to : (string) $i['row']->from_email));
        $domain = \App\Models\Sales\Agent::domainOf($email);

        return match (true) {
            $domain && in_array($domain, $ownDomains, true) => 'team',
            !$domain || in_array($domain, \App\Models\Sales\Agent::FREE_MAIL_DOMAINS, true) => $email ?: '?',
            default => $domain,
        };
    })->map(function ($list, $key) use ($agentsByDomain, $agents) {
        $first = $list->first(fn ($i) => $i['kind'] === 'in')['row'] ?? null;
        $label = match (true) {
            $key === 'team' => __('Our team'),
            str_contains($key, '@') => $agents->get($key)->name ?? ($first->from_name ?? null) ?: $key,
            default => $agentsByDomain->get($key)->name ?? \Illuminate\Support\Str::title(explode('.', $key)[0]),
        };

        return [
            'key' => $key, 'label' => $label, 'sub' => $key === 'team' ? __('Emails between your colleagues') : $key, 'items' => $list,
            'rates' => $list->filter(fn ($i) => $i['kind'] === 'in' && $i['row']->detected_type === 'carrier_rate')->count(),
            'sent' => $list->where('kind', 'out')->count(), 'received' => $list->where('kind', 'in')->count(),
        ];
    })->sortByDesc(fn ($g) => [$g['rates'] > 0 ? 1 : 0, $g['items']->first()['at']?->timestamp ?? 0])->values();
@endphp
<style>
    #enqEmails .em-tile{border:1px solid var(--bs-border-color);border-radius:10px;padding:8px 12px;background:var(--bs-body-bg)}
    #enqEmails .em-tile small{display:block;color:var(--bs-secondary-color);font-size:10.5px;text-transform:uppercase;letter-spacing:.04em;font-weight:600}
    #enqEmails .em-tile b{font-size:18px;font-variant-numeric:tabular-nums}
    #enqEmails th{background:var(--bs-tertiary-bg);color:var(--bs-secondary-color);font-size:11px;text-transform:uppercase;font-weight:600;white-space:nowrap}
    #enqEmails td{font-size:13px;vertical-align:top}
    #enqEmails .em-sub{display:block;font-size:11.5px;color:var(--bs-secondary-color)}
    #enqEmails .em-src{font-size:11px;font-weight:600;white-space:nowrap}
    #enqEmails tr.em-row{cursor:pointer}
    #enqEmails tr.em-row:hover td,#enqEmails tr.em-row:focus-visible td{background:var(--bs-tertiary-bg)}
    #enqEmails tr.em-row:focus-visible{outline:2px solid #6366f1;outline-offset:-2px}
    #enqEmails .em-subject{display:block;max-width:340px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
    #enqEmails .em-failed b{color:var(--bs-danger-text-emphasis)}
    #enqEmails .em-to{white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:260px}
    #enqEmails .em-group{border:1px solid var(--bs-border-color);border-radius:10px;margin-bottom:8px;background:var(--bs-body-bg)}
    #enqEmails .em-group>summary{list-style:none;cursor:pointer;padding:9px 12px;display:flex;align-items:center;gap:10px;flex-wrap:wrap}
    #enqEmails .em-group>summary::-webkit-details-marker{display:none}
    #enqEmails .em-group>summary:focus-visible{outline:2px solid #6366f1;outline-offset:-2px;border-radius:10px}
    #enqEmails .em-group>summary .bi-chevron-right{transition:transform .15s}
    #enqEmails .em-group[open]>summary .bi-chevron-right{transform:rotate(90deg)}
    [dir="rtl"] #enqEmails .em-group:not([open])>summary .bi-chevron-right{transform:scaleX(-1)}
    #enqEmails .em-group .table{margin:0;border-top:1px solid var(--bs-border-color)}
    #enqEmails .em-count{font-size:12px;color:var(--bs-secondary-color);white-space:nowrap}
    #enqEmails [data-view-pane]{display:none}
    #enqEmails[data-view="list"] [data-view-pane="list"],#enqEmails[data-view="group"] [data-view-pane="group"]{display:block}
</style>
<div id="enqEmails" data-open="{{ $open }}" data-enquiry="{{ $enquiry->id }}" data-view="group">
    @if($items->isEmpty())
        <div class="text-center text-muted py-5">
            <i class="bi bi-envelope fs-2 d-block mb-2"></i>
            {{ __('No emails for this enquiry yet. Emails read from your mailbox and rate requests sent from Flikma show here. Use Send Email in the row menu to ask agents for their rates.') }}
        </div>
    @else
        <div class="row g-2 mb-3">
            <div class="col-3"><div class="em-tile"><small>{{ __('Emails') }}</small><b>{{ $items->count() }}</b></div></div>
            <div class="col-3"><div class="em-tile"><small>{{ __('From mailbox') }}</small><b class="text-primary">{{ $received->count() }}</b></div></div>
            <div class="col-3"><div class="em-tile"><small>{{ __('Sent by Flikma') }}</small><b class="text-success">{{ $counts['sent'] ?? 0 }}</b>@if($open)<span class="em-sub">{{ __(':n waiting', ['n' => $open]) }}</span>@endif</div></div>
            <div class="col-3"><div class="em-tile"><small>{{ __('Failed') }}</small><b class="text-danger">{{ $counts['failed'] ?? 0 }}</b></div></div>
        </div>
        <div class="d-flex justify-content-between align-items-center mb-2">
            <small class="text-muted">
                @if($open){{ __('Emails waiting to send: this list refreshes by itself.') }}@else{{ __('Open an email to read it. Emails from the mailbox are read again from Outlook.') }}@endif
            </small>
            <div class="d-flex gap-2 align-items-center">
                <div class="btn-group btn-group-sm" role="group" aria-label="{{ __('Show') }}">
                    <button type="button" class="btn btn-outline-primary em-view" data-view="group"><i class="bi bi-people me-1"></i>{{ __('By sender') }}</button>
                    <button type="button" class="btn btn-outline-primary em-view" data-view="list"><i class="bi bi-list-ul me-1"></i>{{ __('List') }}</button>
                </div>
                <button type="button" class="btn btn-sm btn-light" id="enqEmailsRefresh" title="{{ __('Refresh') }}" aria-label="{{ __('Refresh') }}"><i class="bi bi-arrow-clockwise"></i></button>
            </div>
        </div>
        <div data-view-pane="group">
            @foreach($groups as $g)
                <details class="em-group" @if($loop->first) open @endif>
                    <summary>
                        <i class="bi bi-chevron-right text-muted"></i>
                        <span><b>{{ $g['label'] }}</b><span class="em-sub">{{ $g['sub'] }}</span></span>
                        <span class="ms-auto d-flex gap-3 align-items-center flex-wrap">
                            @if($g['rates'])<span class="em-src text-success"><i class="bi bi-cash-coin me-1"></i>{{ trans_choice(':n rate|:n rates', $g['rates'], ['n' => $g['rates']]) }}</span>@endif
                            @if($g['received'])<span class="em-count" title="{{ __('From mailbox') }}"><i class="bi bi-inbox me-1"></i>{{ $g['received'] }}</span>@endif
                            @if($g['sent'])<span class="em-count" title="{{ __('Sent by Flikma') }}"><i class="bi bi-send me-1"></i>{{ $g['sent'] }}</span>@endif
                            <span class="em-count">{{ $g['items']->first()['at']?->format('d-m-Y H:i') }}</span>
                        </span>
                    </summary>
                    <div class="table-responsive">
                        <table class="table align-middle mb-0"><tbody>
                            @foreach($g['items'] as $item)
                                @include('modules.enquiry.enquiry-email-row')
                            @endforeach
                        </tbody></table>
                    </div>
                </details>
            @endforeach
        </div>
        <div class="table-responsive" data-view-pane="list">
            <table class="table align-middle mb-0">
                <thead><tr>
                    <th>{{ __('Source') }}</th><th>{{ __('From') }} / {{ __('To') }}</th><th>{{ __('Subject') }}</th><th>{{ __('Status') }}</th><th>{{ __('Date') }}</th><th></th>
                </tr></thead>
                <tbody>
                @foreach($items as $item)
                    @include('modules.enquiry.enquiry-email-row')
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
