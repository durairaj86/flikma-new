{{-- One of "My tickets", shown inside the Raise a ticket drawer (support-tickets.mine.show). Internal admin notes are never shown here. --}}
@php
    $statusBadge = ['open' => 'danger', 'in_progress' => 'warning', 'resolved' => 'success', 'closed' => 'secondary'];
    $images = $ticket->imagePaths();
@endphp
<button type="button" class="btn btn-sm btn-light border mb-3" data-ticket-back>
    <i class="bi bi-arrow-left flip-rtl"></i> {{ __('My tickets') }}
</button>

<div class="d-flex align-items-center gap-2 flex-wrap mb-1">
    <span class="support-ticket-row-no">{{ $ticket->number }}</span>
    <span class="badge {{ $ticket->type === 'issue' ? 'bg-danger-subtle text-danger-emphasis' : 'bg-primary-subtle text-primary-emphasis' }}">
        <i class="bi {{ $ticket->type === 'issue' ? 'bi-bug' : 'bi-lightbulb' }}"></i> {{ __(\App\Models\Support\SupportTicket::TYPES[$ticket->type] ?? $ticket->type) }}
    </span>
    <span class="badge bg-{{ $statusBadge[$ticket->status] ?? 'secondary' }}-subtle text-{{ $statusBadge[$ticket->status] ?? 'secondary' }}-emphasis">{{ __(\App\Models\Support\SupportTicket::STATUSES[$ticket->status] ?? $ticket->status) }}</span>
</div>
<h6 class="fw-bold mb-1">{{ $ticket->title }}</h6>
<div class="small text-muted mb-3">
    {{ __('Raised') }} {{ $ticket->created_at->timezone($tz)->translatedFormat('d M Y, h:i A') }}@if($ticket->user) · {{ $ticket->user->name }}@endif
</div>

@if($ticket->reply)
    <div class="support-ticket-reply mb-3">
        <div class="fw-semibold small mb-1"><i class="bi bi-reply-fill"></i> {{ __('Reply from support') }}
            @if($ticket->replied_at)<span class="text-muted fw-normal">· {{ $ticket->replied_at->timezone($tz)->translatedFormat('d M Y, h:i A') }}</span>@endif
        </div>
        <div style="white-space: pre-line">{{ $ticket->reply }}</div>
    </div>
@elseif(in_array($ticket->status, ['open', 'in_progress'], true))
    <div class="small text-muted mb-3"><i class="bi bi-hourglass-split"></i> {{ __('Our support team is looking into it. You will see their reply here.') }}</div>
@endif

<div class="form-label small text-muted mb-1">{{ __('Details') }}</div>
<p class="mb-3" style="white-space: pre-line">{{ $ticket->description }}</p>

@if($ticket->page_url)
    <div class="form-label small text-muted mb-1">{{ __('Page link') }}</div>
    <p class="mb-3 small" style="word-break: break-all"><a href="{{ $ticket->page_url }}" target="_blank" rel="noopener noreferrer">{{ $ticket->page_url }}</a></p>
@endif

@foreach($images as $n => $path)
    @php($isShot = $path === $ticket->screenshot_path)
    <div class="form-label small text-muted mb-1">{{ $isShot ? __('Screenshot') : __('Image') }}</div>
    <a href="{{ route('support-tickets.mine.image', [$ticket->id, $n]) }}" target="_blank" rel="noopener" class="d-block mb-3">
        <img src="{{ route('support-tickets.mine.image', [$ticket->id, $n]) }}" alt="{{ $isShot ? __('Screenshot') : __('Image') }}" class="img-fluid rounded border" loading="lazy">
    </a>
@endforeach
