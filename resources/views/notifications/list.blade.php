@php $unread = $items->whereNull('read_at')->count(); @endphp
<div class="d-flex justify-content-between align-items-center px-3 py-2 border-bottom">
    <span class="small text-muted">{{ $unread ? __(':n unread', ['n' => $unread]) : __('You are all caught up.') }}</span>
    @if($unread)
        <button type="button" class="btn btn-link btn-sm p-0" id="notifReadAll">{{ __('Mark all as read') }}</button>
    @endif
</div>
@forelse($items as $n)
    <a href="{{ $n->url ?: '#' }}" class="notif-item d-flex gap-3 px-3 py-3 border-bottom text-decoration-none text-body {{ $n->read_at ? '' : 'bg-primary-subtle' }}"
       data-notif-id="{{ $n->id }}" @if(!$n->url) data-notif-nourl @endif>
        <i class="bi {{ $n->icon }} fs-5 text-primary flex-shrink-0"></i>
        <span class="flex-grow-1 min-w-0">
            <span class="d-block {{ $n->read_at ? '' : 'fw-semibold' }}">{{ $n->title }}</span>
            @if($n->body)<span class="d-block small text-muted">{{ $n->body }}</span>@endif
            <span class="d-block small text-muted mt-1">{{ $n->created_at->diffForHumans() }}</span>
        </span>
    </a>
@empty
    <div class="text-center text-muted py-5 px-3">
        <i class="bi bi-bell-slash fs-1 d-block mb-2"></i>
        {{ __('No notifications yet.') }}
    </div>
@endforelse
