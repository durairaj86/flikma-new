{{--
    One email of the enquiry's Emails tab, in the side drawer (EnquiryController::showEmail). $mail['kind'] 'out' = sent by Flikma
    (rendered as it was sent), 'in' = read from the mailbox (fetched from Outlook / IMAP again; Flikma keeps only its header).
    The body is shown in a sandboxed frame: no scripts, links open in a new tab.
--}}
@php
    $isIn = $mail['kind'] === 'in';
    $status = $isIn
        ? ([
            'enquiry' => [__('Created this enquiry'), 'text-primary', 'bi-inbox'],
            'carrier_rate' => [__('Agent rate read'), 'text-success', 'bi-cash-coin'],
            'quotation_reply' => [__('Quotation reply'), 'text-primary', 'bi-reply'],
            'supplier_invoice' => [__('Supplier invoice'), 'text-primary', 'bi-receipt'],
            'waiting' => [__('Waiting for AI'), 'text-warning', 'bi-hourglass-split'],
            'error' => [__('Could not read'), 'text-danger', 'bi-exclamation-triangle'],
        ][$mail['detected']] ?? [__('Read, not used'), 'text-secondary', 'bi-eye'])
        : ([
            'sent' => [__('Sent'), 'text-success', 'bi-check-circle'],
            'failed' => [__('Failed'), 'text-danger', 'bi-x-circle'],
            'skipped' => [__('Not sent'), 'text-secondary', 'bi-slash-circle'],
        ][$mail['status']] ?? [__('Waiting to send'), 'text-secondary', 'bi-hourglass-split']);
    $body = (string) ($mail['body'] ?? '');
    $doc = $mail['is_html'] && $body !== ''
        ? '<base target="_blank"><style>body{font-family:system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;font-size:14px;color:#212529;background:#fff;margin:12px;word-wrap:break-word}img{max-width:100%;height:auto}table{max-width:100%}</style>' . $body
        : null;
@endphp
<style>
    #mailView .mv-head{border:1px solid var(--bs-border-color);border-radius:10px;padding:12px 14px;background:var(--bs-body-bg)}
    #mailView .mv-subject{font-size:15px;font-weight:600;word-break:break-word}
    #mailView .mv-meta{display:grid;grid-template-columns:auto 1fr;gap:2px 10px;font-size:12.5px;margin-top:8px}
    #mailView .mv-meta dt{color:var(--bs-secondary-color);font-weight:500}
    #mailView .mv-meta dd{margin:0;word-break:break-word}
    #mailView .mv-tag{font-size:12px;font-weight:600;white-space:nowrap}
    #mailView .mv-frame{width:100%;min-height:320px;border:1px solid var(--bs-border-color);border-radius:10px;background:#fff}
    #mailView .mv-text{white-space:pre-wrap;word-break:break-word;font-size:13.5px;border:1px solid var(--bs-border-color);border-radius:10px;padding:12px 14px;background:var(--bs-body-bg)}
    #mailView .mv-key{border:1px solid var(--bs-warning-border-subtle);background:var(--bs-warning-bg-subtle);border-radius:10px;padding:10px 12px;margin-bottom:10px;font-size:12.5px}
    #mailView .mv-key h6{font-size:11px;font-weight:700;letter-spacing:.05em;text-transform:uppercase;margin:6px 0 3px}
    #mailView .mv-key h6:first-child{margin-top:0}
    #mailView .mv-key ul{margin:0;padding-inline-start:18px}
    #mailView .mv-legend{font-size:11px;color:var(--bs-secondary-color);display:flex;flex-wrap:wrap;gap:6px;margin:0 0 8px}
    #mailView mark{padding:0 4px;border-radius:3px;color:#1f2937}
    #mailView mark.hl-money{background:#dcfce7;font-weight:600}
    #mailView mark.hl-date{background:#dbeafe}
    #mailView mark.hl-time{background:#e0e7ff}
    #mailView mark.hl-warn{background:#fef3c7;font-weight:600}
    #mailView .hl-q{background:#fdf2f8;box-shadow:-3px 0 0 #db2777;color:#1f2937}
    #mailView .mv-att{display:inline-flex;align-items:center;gap:6px;border:1px solid var(--bs-border-color);border-radius:999px;padding:3px 10px;font-size:12px;margin:0 6px 6px 0}
</style>
<div id="mailView">
    <div class="mv-head mb-3">
        <div class="d-flex flex-wrap gap-3 align-items-center mb-2">
            @if($isIn)
                <span class="mv-tag text-primary"><i class="bi bi-microsoft me-1"></i>{{ __('From mailbox') }}</span>
            @else
                <span class="mv-tag text-success"><i class="bi bi-send me-1"></i>{{ __('Sent by Flikma') }}</span>
            @endif
            <span class="mv-tag {{ $status[1] }}"><i class="bi {{ $status[2] }} me-1"></i>{{ $status[0] }}</span>
            @if($isIn && $mail['is_read'] !== null)
                <span class="mv-tag {{ $mail['is_read'] ? 'text-secondary' : 'text-warning' }}"><i class="bi {{ $mail['is_read'] ? 'bi-envelope-open' : 'bi-envelope-fill' }} me-1"></i>{{ $mail['is_read'] ? __('Read in Outlook') : __('Unread in Outlook') }}</span>
            @endif
            @if(!empty($mail['web_link']))
                <a href="{{ $mail['web_link'] }}" target="_blank" rel="noopener" class="ms-auto btn btn-sm btn-outline-primary rounded-pill"><i class="bi bi-box-arrow-up-right me-1"></i>{{ __('Open in Outlook') }}</a>
            @endif
        </div>
        <div class="mv-subject">{{ $mail['subject'] ?: __('(no subject)') }}</div>
        <dl class="mv-meta mb-0">
            <dt>{{ __('From') }}</dt><dd>{{ $mail['from'] ?: '—' }}</dd>
            <dt>{{ __('To') }}</dt><dd>{{ $mail['to'] ?: '—' }}</dd>
            @if(!empty($mail['cc']))<dt>{{ __('CC') }}</dt><dd>{{ $mail['cc'] }}</dd>@endif
            <dt>{{ __('Date') }}</dt><dd>{{ $mail['at'] ? $mail['at']->translatedFormat('d M Y, H:i') : '—' }}</dd>
            @if(!$isIn && !empty($mail['by']))<dt>{{ __('Sent by') }}</dt><dd>{{ $mail['by'] }}</dd>@endif
            @if($isIn && !empty($mail['note']))<dt>{{ __('Flikma') }}</dt><dd class="text-muted">{{ \Illuminate\Support\Str::limit($mail['note'], 240) }}</dd>@endif
        </dl>
        @if(!$isIn && $mail['status'] === 'failed' && !empty($mail['error']))
            <div class="small text-danger mt-2 text-break"><i class="bi bi-exclamation-triangle me-1"></i>{{ $mail['error'] }}</div>
        @endif
        @if($isIn && $mail['related_type'] === \App\Models\Enquiry\EnquiryCarrierRate::class && $mail['related_id'])
            <a href="#" class="open-linked small d-inline-block mt-2" data-type="rate_email" data-id="{{ $mail['related_id'] }}"><i class="bi bi-cash-coin me-1"></i>{{ __('Open the rate read from this email') }}</a>
        @endif
    </div>

    @if(!empty($mail['attachments']))
        <div class="mb-2">
            @foreach($mail['attachments'] as $a)
                <span class="mv-att"><i class="bi bi-paperclip"></i>{{ $a['name'] }}@if(!empty($a['size']))<span class="text-muted">{{ number_format($a['size'] / 1024, 0) }} KB</span>@endif</span>
            @endforeach
        </div>
    @endif

    @if($isIn && $mail['gone'])
        <div class="small mb-2 {{ $body !== '' ? 'text-warning-emphasis' : 'text-danger' }}">
            <i class="bi bi-info-circle me-1"></i>
            @if($body !== ''){{ __('The mailbox could not give this email now; showing the text saved with the agent\'s rate.') }}
            @else{{ __('The mailbox could not give this email now (moved, deleted, or the mailbox is not reachable).') }}@if(!empty($mail['error'])) <span class="text-break">{{ \Illuminate\Support\Str::limit($mail['error'], 200) }}</span>@endif
            @endif
        </div>
    @endif

    @php($hl = $mail['highlight'] ?? null)
    @if($hl && ($hl['points']['questions'] || $hl['points']['prices'] || $hl['points']['conditions']))
        @php($kp = $hl['points'])
        <div class="mv-key">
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
    @if($hl)
        <div class="mv-legend">
            <mark class="hl-money">{{ __('Amount') }}</mark><mark class="hl-date">{{ __('Date / validity') }}</mark>
            <mark class="hl-time">{{ __('Days / transit') }}</mark><mark class="hl-warn">{{ __('Surcharge / condition') }}</mark>
            <span class="hl-q px-1">{{ __('Question') }}</span>
        </div>
    @endif

    @if($doc !== null)
        {{-- the email as sent, with amounts / dates / days / surcharges marked in place (text only: links, images and layout stay) --}}
        <iframe class="mv-frame" sandbox="allow-same-origin allow-popups allow-popups-to-escape-sandbox" srcdoc="{{ $doc }}" title="{{ $mail['subject'] }}"
                data-hl="{{ $hl ? json_encode(\App\Services\Sales\RateEmailHighlighter::jsPatterns()) : '' }}"
                onload="window.mvMark && mvMark(this);try{this.style.height=Math.min(30000,this.contentDocument.documentElement.scrollHeight+24)+'px'}catch(e){}"></iframe>
    @elseif($body !== '')
        <div class="mv-text">@if($hl){!! $hl['html'] !!}@else{{ $body }}@endif</div>
    @elseif(!$isIn)
        <div class="text-muted small">{{ __('The text of this email is not kept (it carried a code), or it can no longer be shown.') }}</div>
    @endif
</div>
