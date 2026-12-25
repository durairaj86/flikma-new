{{-- "My tickets" tab of the Raise a ticket drawer (loaded by public/js/support-ticket.js from support-tickets.mine). --}}
@php($statusBadge = ['open' => 'danger', 'in_progress' => 'warning', 'resolved' => 'success', 'closed' => 'secondary'])
@forelse($tickets as $t)
    <button type="button" class="support-ticket-row" data-ticket-view="{{ route('support-tickets.mine.show', $t->id) }}">
        <span class="support-ticket-row-icon {{ $t->type === 'issue' ? 'is-issue' : 'is-suggestion' }}">
            <i class="bi {{ $t->type === 'issue' ? 'bi-bug' : 'bi-lightbulb' }}"></i>
        </span>
        <span class="support-ticket-row-main">
            <span class="d-flex align-items-center gap-2">
                <span class="support-ticket-row-no">{{ $t->number }}</span>
                <span class="badge bg-{{ $statusBadge[$t->status] ?? 'secondary' }}-subtle text-{{ $statusBadge[$t->status] ?? 'secondary' }}-emphasis">{{ __(\App\Models\Support\SupportTicket::STATUSES[$t->status] ?? $t->status) }}</span>
                @if($t->reply)<span class="badge bg-primary-subtle text-primary-emphasis"><i class="bi bi-reply-fill"></i> {{ __('Reply from support') }}</span>@endif
            </span>
            <span class="support-ticket-row-title">{{ $t->title }}</span>
            <span class="support-ticket-row-meta">
                {{ $t->created_at->timezone($tz)->translatedFormat('d M Y, h:i A') }}
                @if($showOwner && $t->user) · {{ $t->user->name }}@endif
            </span>
        </span>
        <i class="bi bi-chevron-right text-muted flip-rtl"></i>
    </button>
@empty
    <div class="text-center text-muted py-5">
        <i class="bi bi-ticket-perforated fs-1 d-block mb-2 opacity-50"></i>
        {{ __('You have not raised any tickets yet.') }}
    </div>
@endforelse
