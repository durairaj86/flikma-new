{{--
    "Emails" tab of the enquiry drawer: every rate-request email sent for this enquiry (one per recipient) and where it stands.
    Needs: $enquiry, $emails (email_queues rows), $agents (keyed by lower-case email), $senders (user id => name), $state (closure).
--}}
@php
    $labels = [
        'sent' => [__('Sent'), 'bg-success-subtle text-success-emphasis', 'bi-check-circle'],
        'waiting' => [__('Waiting to send'), 'bg-secondary-subtle text-secondary-emphasis', 'bi-hourglass-split'],
        'retrying' => [__('Retrying'), 'bg-warning-subtle text-warning-emphasis', 'bi-arrow-repeat'],
        'failed' => [__('Failed'), 'bg-danger-subtle text-danger-emphasis', 'bi-x-circle'],
        'skipped' => [__('Not sent'), 'bg-secondary-subtle text-secondary-emphasis', 'bi-slash-circle'],
    ];
    $counts = $emails->countBy(fn ($e) => $state($e));
    $open = ($counts['waiting'] ?? 0) + ($counts['retrying'] ?? 0);
@endphp
<style>
    #enqEmails .em-tile{border:1px solid #e9ecef;border-radius:10px;padding:8px 12px;background:#fff}
    #enqEmails .em-tile small{display:block;color:#6c757d;font-size:10.5px;text-transform:uppercase;letter-spacing:.04em;font-weight:600}
    #enqEmails .em-tile b{font-size:18px;font-variant-numeric:tabular-nums}
    #enqEmails th{background:#f8f9fa;color:#6c757d;font-size:11px;text-transform:uppercase;font-weight:600;white-space:nowrap}
    #enqEmails td{font-size:13px;vertical-align:top}
    #enqEmails .em-sub{display:block;font-size:11.5px;color:#6c757d}
    #enqEmails tr.em-failed td{background:#fff5f5}
</style>
<div id="enqEmails" data-open="{{ $open }}" data-enquiry="{{ $enquiry->id }}">
    @if($emails->isEmpty())
        <div class="text-center text-muted py-5">
            <i class="bi bi-envelope fs-2 d-block mb-2"></i>
            {{ __('No rate request emails yet. Use Send Email in the row menu to ask agents for their rates.') }}
        </div>
    @else
        <div class="row g-2 mb-3">
            <div class="col-3"><div class="em-tile"><small>{{ __('Emails') }}</small><b>{{ $emails->count() }}</b></div></div>
            <div class="col-3"><div class="em-tile"><small>{{ __('Sent') }}</small><b class="text-success">{{ $counts['sent'] ?? 0 }}</b></div></div>
            <div class="col-3"><div class="em-tile"><small>{{ __('Waiting') }}</small><b class="text-secondary">{{ $open }}</b></div></div>
            <div class="col-3"><div class="em-tile"><small>{{ __('Failed') }}</small><b class="text-danger">{{ $counts['failed'] ?? 0 }}</b></div></div>
        </div>
        <div class="d-flex justify-content-between align-items-center mb-2">
            <small class="text-muted">
                @if($open){{ __('Emails waiting to send: this list refreshes by itself.') }}@else{{ __('Each recipient got their own email.') }}@endif
            </small>
            <button type="button" class="btn btn-sm btn-light" id="enqEmailsRefresh" title="{{ __('Refresh') }}" aria-label="{{ __('Refresh') }}"><i class="bi bi-arrow-clockwise"></i></button>
        </div>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead><tr>
                    <th>{{ __('To') }}</th><th>{{ __('Status') }}</th><th>{{ __('Sent by') }}</th><th>{{ __('Queued at') }}</th><th></th>
                </tr></thead>
                <tbody>
                @foreach($emails as $e)
                    @php($st = $state($e))
                    @php($agent = $agents->get(strtolower($e->to)))
                    <tr class="{{ $st === 'failed' ? 'em-failed' : '' }}">
                        <td>
                            <b>{{ $agent->name ?? $e->to }}</b>
                            @if($agent)<span class="em-sub">{{ $e->to }}@if($agent->country) · {{ $agent->country }}@endif</span>@endif
                            @if($e->cc)<span class="em-sub">{{ __('CC') }}: {{ $e->cc }}</span>@endif
                            @if($e->from_address)<span class="em-sub">{{ __('From') }}: {{ $e->from_address }}</span>@endif
                        </td>
                        <td>
                            <span class="badge rounded-pill {{ $labels[$st][1] }}"><i class="bi {{ $labels[$st][2] }} me-1"></i>{{ $labels[$st][0] }}</span>
                            @if($st === 'sent' && $e->sent_at)<span class="em-sub">{{ $e->sent_at->format('d-m-Y H:i') }}</span>@endif
                            @if($st === 'retrying')<span class="em-sub">{{ __('Try :n of :m', ['n' => $e->attempts + 1, 'm' => \App\Services\Mail\EmailQueueService::MAX_ATTEMPTS]) }}@if($e->available_at) · {{ $e->available_at->format('H:i') }}@endif</span>@endif
                            @if(in_array($st, ['failed', 'retrying'], true) && $e->error_message)<span class="em-sub text-danger text-break" title="{{ $e->error_message }}">{{ \Illuminate\Support\Str::limit($e->error_message, 120) }}</span>@endif
                        </td>
                        <td>{{ $senders[$e->created_by] ?? '—' }}</td>
                        <td class="text-nowrap">{{ $e->created_at?->format('d-m-Y H:i') }}</td>
                        <td class="text-end">
                            @if($st === 'failed')
                                <button type="button" class="btn btn-sm btn-outline-primary enq-email-retry" data-id="{{ $e->id }}"><i class="bi bi-arrow-repeat me-1"></i>{{ __('Send again') }}</button>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
