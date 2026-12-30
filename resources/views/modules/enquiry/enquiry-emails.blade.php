{{--
    "Emails" tab of the enquiry drawer: one list, newest first, of every email of this enquiry: the ones Flikma sent (rate requests,
    one per recipient, with where each one stands) and the ones Auto Mail Detect read from the mailbox (the email the enquiry was made
    from, the agents' rate emails, and the rest of the same conversation). A row opens the email in the side drawer.
    Needs: $enquiry, $emails (email_queues rows), $received (mail_messages rows), $agents (keyed by lower-case email),
    $senders (user id => name), $state (closure).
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
</style>
<div id="enqEmails" data-open="{{ $open }}" data-enquiry="{{ $enquiry->id }}">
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
            <button type="button" class="btn btn-sm btn-light" id="enqEmailsRefresh" title="{{ __('Refresh') }}" aria-label="{{ __('Refresh') }}"><i class="bi bi-arrow-clockwise"></i></button>
        </div>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead><tr>
                    <th>{{ __('Source') }}</th><th>{{ __('From') }} / {{ __('To') }}</th><th>{{ __('Subject') }}</th><th>{{ __('Status') }}</th><th>{{ __('Date') }}</th><th></th>
                </tr></thead>
                <tbody>
                @foreach($items as $item)
                    @php($e = $item['row'])
                    @if($item['kind'] === 'out')
                        @php($st = $state($e))
                        @php($agent = $agents->get(strtolower($e->to)))
                        <tr class="em-row open-linked {{ $st === 'failed' ? 'em-failed' : '' }}" tabindex="0" data-type="mail_view" data-id="out-{{ $e->id }}" data-title="{{ $e->subject }}">
                            <td><span class="em-src text-success"><i class="bi bi-send me-1"></i>{{ __('Sent by Flikma') }}</span>
                                @if($senders[$e->created_by] ?? null)<span class="em-sub">{{ $senders[$e->created_by] }}</span>@endif</td>
                            <td>
                                <b>{{ $agent->name ?? $e->to }}</b>
                                @if($agent)<span class="em-sub">{{ $e->to }}@if($agent->country) · {{ $agent->country }}@endif</span>@endif
                                @if($e->cc)<span class="em-sub">{{ __('CC') }}: {{ $e->cc }}</span>@endif
                            </td>
                            <td><span class="em-subject" title="{{ $e->subject }}">{{ $e->subject }}</span></td>
                            <td>
                                <span class="em-src {{ $labels[$st][1] }}"><i class="bi {{ $labels[$st][2] }} me-1"></i>{{ $labels[$st][0] }}</span>
                                @if($st === 'retrying')<span class="em-sub">{{ __('Try :n of :m', ['n' => $e->attempts + 1, 'm' => \App\Services\Mail\EmailQueueService::MAX_ATTEMPTS]) }}@if($e->available_at) · {{ $e->available_at->format('H:i') }}@endif</span>@endif
                                @if(in_array($st, ['failed', 'retrying'], true) && $e->error_message)<span class="em-sub text-danger text-break" title="{{ $e->error_message }}">{{ \Illuminate\Support\Str::limit($e->error_message, 120) }}</span>@endif
                            </td>
                            <td class="text-nowrap">{{ $item['at']?->format('d-m-Y H:i') }}</td>
                            <td class="text-end">
                                @if($st === 'failed')
                                    <button type="button" class="btn btn-sm btn-outline-primary enq-email-retry" data-id="{{ $e->id }}"><i class="bi bi-arrow-repeat me-1"></i>{{ __('Send again') }}</button>
                                @endif
                            </td>
                        </tr>
                    @else
                        @php($out = $outcomes[$e->detected_type] ?? $outcomes['ignored'])
                        <tr class="em-row open-linked" tabindex="0" data-type="mail_view" data-id="in-{{ $e->id }}" data-title="{{ $e->subject }}">
                            <td><span class="em-src text-primary"><i class="bi bi-microsoft me-1"></i>{{ __('From mailbox') }}</span>
                                <span class="em-sub">{{ $e->mailbox }}</span></td>
                            <td>
                                <b>{{ $e->from_name ?: $e->from_email }}</b>
                                @if($e->from_name)<span class="em-sub">{{ $e->from_email }}</span>@endif
                            </td>
                            <td><span class="em-subject" title="{{ $e->subject }}">{{ $e->subject }}</span></td>
                            <td><span class="em-src {{ $out[1] }}" title="{{ $e->note }}"><i class="bi {{ $out[2] }} me-1"></i>{{ $out[0] }}</span></td>
                            <td class="text-nowrap">{{ $item['at']?->format('d-m-Y H:i') }}</td>
                            <td></td>
                        </tr>
                    @endif
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
