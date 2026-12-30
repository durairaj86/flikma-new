{{--
    One row of the enquiry's Emails tab (enquiry-emails.blade.php), in the list and in the groups. $item: ['kind' => 'out'|'in', 'at', 'row'].
    A mailbox email shows its recipients when the mailbox gave them ($recipients, keyed by message_id).
--}}
@php
    $e = $item['row'];
    $short = function (?string $list) {
        $names = collect(explode(',', (string) $list))->map(fn ($p) => trim(preg_replace('/\s*<[^>]*>\s*$/', '', $p)) ?: trim($p, ' <>'))->filter()->values();

        return $names->take(2)->implode(', ') . ($names->count() > 2 ? ' +' . ($names->count() - 2) : '');
    };
@endphp
@if($item['kind'] === 'out')
    @php($st = $state($e))
    @php($agent = $agents->get(strtolower($e->to)))
    <tr class="em-row open-linked {{ $st === 'failed' ? 'em-failed' : '' }}" tabindex="0" data-type="mail_view" data-id="out-{{ $e->id }}" data-title="{{ $e->subject }}">
        <td><span class="em-src text-success"><i class="bi bi-send me-1"></i>{{ __('Sent by Flikma') }}</span>
            @if($senders[$e->created_by] ?? null)<span class="em-sub">{{ $senders[$e->created_by] }}</span>@endif</td>
        <td>
            <span class="em-sub">{{ __('To') }}</span>
            <b>{{ $agent->name ?? $e->to }}</b>
            @if($agent)<span class="em-sub">{{ $e->to }}@if($agent->country) · {{ $agent->country }}@endif</span>@endif
            @if($e->cc)<span class="em-sub" title="{{ $e->cc }}">{{ __('CC') }}: {{ $short($e->cc) }}</span>@endif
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
    @php($to = $recipients[$e->message_id] ?? null)
    <tr class="em-row open-linked" tabindex="0" data-type="mail_view" data-id="in-{{ $e->id }}" data-title="{{ $e->subject }}">
        <td><span class="em-src text-primary"><i class="bi bi-microsoft me-1"></i>{{ __('From mailbox') }}</span>
            <span class="em-sub">{{ $e->mailbox }}</span></td>
        <td>
            <b>{{ $e->from_name ?: $e->from_email }}</b>
            @if($e->from_name)<span class="em-sub">{{ $e->from_email }}</span>@endif
            @if($to && $to['to'] !== '')<span class="em-sub em-to" title="{{ $to['to'] }}"><i class="bi bi-arrow-right-short"></i>{{ $short($to['to']) }}</span>@endif
            @if($to && $to['cc'] !== '')<span class="em-sub" title="{{ $to['cc'] }}">{{ __('CC') }}: {{ $short($to['cc']) }}</span>@endif
        </td>
        <td><span class="em-subject" title="{{ $e->subject }}">{{ $e->subject }}</span></td>
        <td><span class="em-src {{ $out[1] }}" title="{{ $e->note }}"><i class="bi {{ $out[2] }} me-1"></i>{{ $out[0] }}</span></td>
        <td class="text-nowrap">{{ $item['at']?->format('d-m-Y H:i') }}</td>
        <td></td>
    </tr>
@endif
