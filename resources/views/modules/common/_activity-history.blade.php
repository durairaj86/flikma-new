{{--
    Activity (created / last updated, plus any $extra boxes such as Approved) and the change history of a record, newest first.
    Needs $activity and $history from App\Services\Log\RecordHistory::build(); optional $extra = [[label, who, at], ...].
--}}
<style>
    .rh-h { font-size: 11px; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; color: #6b7280; padding-bottom: .4rem; margin: 1.5rem 0 .6rem; border-bottom: 1px solid #e5e7eb; }
    .rh-act { display: grid; grid-template-columns: repeat(3, 1fr); gap: .6rem; }
    .rh-act > div { border: 1px solid #e5e7eb; border-radius: 6px; padding: .5rem .7rem; font-size: 13px; }
    .rh-act label { display: block; font-size: 12px; color: #6b7280; }
    .rh-act b { display: block; font-weight: 600; color: #1f2933; }
    .rh-act small { color: #6b7280; }
    .rh-log { list-style: none; margin: 0; padding: 0; }
    .rh-log > li { padding: .55rem 0; border-bottom: 1px solid #e5e7eb; font-size: 13px; }
    .rh-log > li:last-child { border-bottom: 0; }
    .rh-log .meta { font-size: 12px; color: #6b7280; }
    .rh-log .what { font-weight: 500; color: #1f2933; }
    .rh-log table { margin-top: .3rem; font-size: 12px; }
    .rh-log td { padding: .1rem .75rem .1rem 0; vertical-align: top; }
    .rh-log td:first-child { color: #6b7280; white-space: nowrap; }
    .rh-was { color: #9ca3af; text-decoration: line-through; }
    #linkedDrawerBody .rh-act { grid-template-columns: 1fr; }
    @media (max-width: 640px) { .rh-act { grid-template-columns: 1fr; } }
</style>
@php($rhAt = fn ($at) => $at ? \Illuminate\Support\Carbon::parse($at)->format('d-m-Y H:i') : '')
<div class="rh-h">{{ __('Activity') }}</div>
<div class="rh-act">
    <div><label>{{ __('Created') }}</label><b>{{ $activity['created'][1] ?? '—' }}</b><small>{{ $rhAt($activity['created'][0] ?? null) }}</small></div>
    @foreach($extra ?? [] as [$exLabel, $exWho, $exAt])
        <div><label>{{ $exLabel }}</label><b class="{{ $exWho ? '' : 'fw-normal text-muted' }}">{{ $exWho ?: '—' }}</b><small>{{ $rhAt($exAt) }}</small></div>
    @endforeach
    <div><label>{{ __('Last updated') }}</label><b>{{ $activity['updated'][1] ?? '—' }}</b><small>{{ $rhAt($activity['updated'][0] ?? null) }}</small></div>
</div>
<div class="rh-h">{{ __('History') }}</div>
@if(count($history))
    <ul class="rh-log">
        @foreach($history as $h)
            <li>
                <div class="meta">{{ $rhAt($h['at']) }} · {{ $h['by'] }}</div>
                <div class="what">{{ $h['title'] }}</div>
                @if($h['items'])
                    <table>
                        @foreach($h['items'] as $it)
                            <tr><td>{{ $it['field'] }}</td><td><span class="rh-was">{{ $it['old'] }}</span> → {{ $it['new'] }}</td></tr>
                        @endforeach
                    </table>
                @endif
            </li>
        @endforeach
    </ul>
@else
    <div class="text-muted small">{{ __('No changes recorded.') }}</div>
@endif
