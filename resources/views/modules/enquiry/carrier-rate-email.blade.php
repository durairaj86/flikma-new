{{--
    The emails behind a carrier rate, in the linked sub drawer: on top (a toggle) the rate request Flikma sent to this agent, or the
    earlier emails the reply quotes; below, the agent's answer. Needs: $rate, $head (sender lines), $body (the answer),
    $quoted (earlier emails quoted in it), $sent (email_queues rows Flikma sent this agent for the enquiry), $users (id => name),
    $highlight (RateEmailHighlighter::analyse of the answer: safe html + key points).
--}}
@php
    $max = \App\Services\Mail\EmailQueueService::MAX_ATTEMPTS;
    $badge = fn ($e) => match (true) {
        $e->status === 'sent' => ['bg-success-subtle text-success-emphasis', __('Sent')],
        $e->status === 'failed' && $e->attempts >= $max => ['bg-danger-subtle text-danger-emphasis', __('Failed')],
        $e->status === 'failed' => ['bg-warning-subtle text-warning-emphasis', __('Retrying')],
        default => ['bg-secondary-subtle text-secondary-emphasis', __('Waiting to send')],
    };
@endphp
<style>
    .re-box{border:1px solid #e5e7eb;border-radius:10px;margin-bottom:14px;background:#fff}
    .re-toggle{width:100%;display:flex;align-items:center;gap:8px;padding:10px 12px;background:#f8fafc;border:0;border-radius:10px;text-align:start;font-weight:600;font-size:13px;color:#1f2937}
    .re-toggle[aria-expanded="true"]{border-radius:10px 10px 0 0;border-bottom:1px solid #e5e7eb}
    .re-toggle .bi-chevron-down{margin-inline-start:auto;transition:transform .2s}
    .re-toggle[aria-expanded="true"] .bi-chevron-down{transform:rotate(180deg)}
    .re-body{padding:10px 12px;font-size:13px}
    .re-meta{font-size:12px;color:#6b7280}
    .re-text{white-space:pre-wrap;overflow-wrap:anywhere}
    .re-label{font-size:11px;font-weight:600;letter-spacing:.05em;text-transform:uppercase;color:#6b7280;margin:0 0 6px}
    /* highlights in the agent's answer */
    .re-text mark{padding:0 2px;border-radius:3px;color:inherit}
    mark.hl-money{background:#dcfce7;font-weight:600}
    mark.hl-date{background:#dbeafe}
    mark.hl-time{background:#e0e7ff}
    mark.hl-warn{background:#fef3c7;font-weight:600}
    .hl-q{display:inline;background:#fdf2f8;box-shadow:-3px 0 0 #db2777}
    .re-key{border:1px solid #fde68a;background:#fffbeb;border-radius:10px;padding:10px 12px;margin-bottom:10px;font-size:12.5px}
    .re-key h6{font-size:11px;font-weight:700;letter-spacing:.05em;text-transform:uppercase;margin:6px 0 3px}
    .re-key h6:first-child{margin-top:0}
    .re-key ul{margin:0;padding-inline-start:18px}
    .re-legend{font-size:11px;color:#6b7280;display:flex;flex-wrap:wrap;gap:6px;margin-top:8px}
    .re-legend mark{padding:0 4px;border-radius:3px}
</style>

<div class="small">
    {{-- what we sent --}}
    <div class="re-label"><i class="bi bi-send me-1"></i>{{ __('Email sent') }}</div>
    @forelse($sent as $i => $e)
        @php([$cls, $label] = $badge($e))
        <div class="re-box">
            <button type="button" class="re-toggle" data-bs-toggle="collapse" data-bs-target="#reSent{{ $e->id }}" aria-expanded="false" aria-controls="reSent{{ $e->id }}">
                <i class="bi bi-envelope-arrow-up text-primary"></i>
                <span class="text-truncate">{{ $e->subject }}</span>
                <span class="badge rounded-pill {{ $cls }} flex-shrink-0">{{ $label }}</span>
                <i class="bi bi-chevron-down"></i>
            </button>
            <div class="collapse" id="reSent{{ $e->id }}">
                <div class="re-body">
                    <div class="re-meta mb-2">
                        <div>{{ __('To') }}: {{ $e->to }}@if($e->cc) · {{ __('CC') }}: {{ $e->cc }}@endif</div>
                        @if($e->from_address)<div>{{ __('From') }}: {{ $e->from_address }}</div>@endif
                        <div>{{ ($e->sent_at ?? $e->created_at)?->format('d-m-Y H:i') }}@if(!empty($users[$e->created_by])) · {{ __('Sent by') }} {{ $users[$e->created_by] }}@endif</div>
                    </div>
                    <div class="re-text">{{ $e->data_json['body'] ?? '' }}</div>
                    @if(!empty($e->data_json['signature']))<div class="re-text text-muted mt-2 pt-2 border-top">{{ $e->data_json['signature'] }}</div>@endif
                </div>
            </div>
        </div>
    @empty
        @if($quoted !== '')
            <div class="re-box">
                <button type="button" class="re-toggle" data-bs-toggle="collapse" data-bs-target="#reQuoted" aria-expanded="false" aria-controls="reQuoted">
                    <i class="bi bi-envelope-arrow-up text-primary"></i>
                    <span>{{ __('Earlier emails in this thread') }}</span>
                    <i class="bi bi-chevron-down"></i>
                </button>
                <div class="collapse" id="reQuoted">
                    <div class="re-body">
                        <div class="re-meta mb-2">{{ __('As quoted in the agent\'s reply (sent from outside Flikma, for example from Outlook).') }}</div>
                        <div class="re-text">{{ $quoted }}</div>
                    </div>
                </div>
            </div>
        @else
            <div class="re-meta mb-3">{{ __('Not sent from Flikma, so there is no copy here. The request was probably sent from Outlook.') }}</div>
        @endif
    @endforelse

    {{-- what the agent answered --}}
    <div class="re-label mt-3"><i class="bi bi-envelope-arrow-down me-1"></i>{{ __('Email received') }}</div>
    <div class="re-box">
        <div class="re-body">
            <div class="re-meta mb-2 pb-2 border-bottom">
                @foreach($head as $line)<div class="text-break">{{ $line }}</div>@endforeach
            </div>
            @php($kp = $highlight['points'])
            @if($kp['questions'] || $kp['prices'] || $kp['conditions'])
                <div class="re-key">
                    @if($kp['questions'])
                        <h6 class="text-danger"><i class="bi bi-question-circle me-1"></i>{{ __('Questions in this email') }}</h6>
                        <ul>@foreach($kp['questions'] as $l)<li>{{ $l }}</li>@endforeach</ul>
                    @endif
                    @if($kp['prices'])
                        <h6 class="text-success"><i class="bi bi-cash-coin me-1"></i>{{ __('Prices and percentages') }}</h6>
                        <ul>@foreach($kp['prices'] as $l)<li>{{ $l }}</li>@endforeach</ul>
                    @endif
                    @if($kp['conditions'])
                        <h6 class="text-warning-emphasis"><i class="bi bi-exclamation-triangle me-1"></i>{{ __('Surcharges and conditions') }}</h6>
                        <ul>@foreach($kp['conditions'] as $l)<li>{{ $l }}</li>@endforeach</ul>
                    @endif
                </div>
            @endif
            <div class="re-text">@if($body !== ''){!! $highlight['html'] !!}@else{{ __('No text.') }}@endif</div>
            <div class="re-legend">
                <mark class="hl-money">{{ __('Amount') }}</mark><mark class="hl-date">{{ __('Date / validity') }}</mark>
                <mark class="hl-time">{{ __('Days / transit') }}</mark><mark class="hl-warn">{{ __('Surcharge / condition') }}</mark>
                <span class="hl-q">&nbsp;{{ __('Question') }}&nbsp;</span>
            </div>
            @if($sent->isNotEmpty() && $quoted !== '')
                <button type="button" class="btn btn-link btn-sm p-0 mt-2" data-bs-toggle="collapse" data-bs-target="#reQuotedTail" aria-expanded="false">{{ __('Show the quoted earlier emails') }}</button>
                <div class="collapse" id="reQuotedTail"><div class="re-text text-muted mt-2 pt-2 border-top">{{ $quoted }}</div></div>
            @endif
        </div>
    </div>
</div>
