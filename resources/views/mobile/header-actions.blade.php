{{-- Right side of a mobile header: team chat (when this user may chat; the panel is team-chat::panel in layouts/app-mobile,
     opened by [data-team-chat-open], unread count in [data-team-chat-badge]) and the profile button. --}}
@php($fkCanChat = auth()->check() && app(\Durai\TeamChat\Contracts\ChatHost::class)->canChat(auth()->user()))
<div class="d-flex align-items-center gap-2 flex-shrink-0">
    @if($fkCanChat)
        <button type="button" class="ff-dash-header-btn fk-chat-btn" data-team-chat-open aria-label="{{ __('Team chat') }}" aria-expanded="false">
            <i class="bi bi-chat-dots-fill"></i>
            <span class="fk-badge d-none" data-team-chat-badge></span>
        </button>
    @endif
    @unless($noProfile ?? false)
        <a href="{{ url('/settings/account') }}" class="ff-dash-header-btn" aria-label="{{ __('Profile') }}">
            @if(auth()->user()?->profile_photo_path)
                <img src="{{ profilePhotoUrl(auth()->user()->profile_photo_path) }}" alt="{{ auth()->user()->name }}">
            @else
                <i class="bi bi-person-fill"></i>
            @endif
        </a>
    @endunless
</div>
