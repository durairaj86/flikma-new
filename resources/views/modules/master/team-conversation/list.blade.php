@section('page-title', __('Team Conversation'))
@section('page-subtitle', __('Read what your team writes in the team chat, with the files they send. Only you (the Super User) can open this page.'))
@php
    // stored in UTC; shown in the company's own time zone
    $tz = \Illuminate\Support\Facades\DB::table('companies')->where('id', companyId())->value('timezone') ?: config('app.timezone');
    $at = function ($time) use ($tz) { try { return $time?->copy()->setTimezone($tz); } catch (\Throwable) { return $time; } };
    $who = fn ($id) => $users[(int) $id]->name ?? __('Former colleague');
    $link = fn (array $extra = []) => url('/masters/team-conversations') . '?' . http_build_query(array_filter(array_merge(['q' => $search, 'files' => $filesOnly ? 1 : null], $extra)));
    $systemText = function ($m) use ($who) {
        $rep = ['actor' => $who($m->user_id), 'users' => collect($m->meta['users'] ?? [])->map($who)->implode(', '), 'name' => (string) ($m->meta['name'] ?? '')];
        return match ($m->meta['event'] ?? '') {
            'created' => __(':actor created the group ":name"', $rep),
            'added' => __(':actor added :users', $rep),
            'removed' => __(':actor removed :users', $rep),
            'left' => __(':actor left the group', $rep),
            'renamed' => __(':actor renamed the group to ":name"', $rep),
            'admin_added' => __(':actor made :users an admin', $rep),
            'admin_removed' => __(':actor removed :users as admin', $rep),
            default => '',
        };
    };
@endphp
<x-app-layout>
    <main class="gmail-content bg-white d-flex">
        @include('includes.master-navigation')
        <section class="flex-grow-1 px-4 d-flex flex-column">
            @include('includes.master-page-title')

            <div class="border bdr-r-10 d-flex tcm-box mb-3">
                {{-- Left: every conversation, newest first --}}
                <div class="tcm-list border-end d-flex flex-column">
                    <form method="get" action="{{ url('/masters/team-conversations') }}" class="p-2 border-bottom" id="tcm-filter">
                        @if($open)<input type="hidden" name="c" value="{{ $open->id }}">@endif
                        <input type="search" name="q" value="{{ $search }}" class="form-control form-control-sm" id="tcm-search"
                               placeholder="{{ __('Search name, person or message') }}" autocomplete="off" maxlength="60">
                        <div class="form-check form-switch small mt-2 mb-0">
                            <input class="form-check-input" type="checkbox" role="switch" name="files" value="1" id="tcm-files" @checked($filesOnly) onchange="this.form.submit()">
                            <label class="form-check-label" for="tcm-files">{{ __('Show files only') }}</label>
                        </div>
                    </form>
                    <div class="overflow-auto flex-grow-1" id="tcm-conversations">
                        @forelse($conversations as $c)
                            <a href="{{ $link(['c' => $c->id]) }}" class="tcm-item d-block px-3 py-2 border-bottom text-decoration-none {{ $open && $open->id === $c->id ? 'active' : '' }}">
                                <div class="d-flex align-items-center gap-2">
                                    <i class="bi {{ $c->type === 'group' ? 'bi-people' : 'bi-person' }} tcm-muted"></i>
                                    <span class="fw-semibold text-truncate tcm-name">{{ $c->title }}</span>
                                    <span class="ms-auto small tcm-muted text-nowrap">{{ $at($c->last_message_at)?->translatedFormat('d M') }}</span>
                                </div>
                                <div class="small tcm-muted d-flex gap-3 mt-1">
                                    <span><i class="bi bi-chat-text me-1"></i>{{ $c->messages_count }}</span>
                                    @if($c->files_count)<span><i class="bi bi-paperclip me-1"></i>{{ $c->files_count }}</span>@endif
                                    @if($c->type === 'group')<span class="text-truncate">{{ $c->participants->count() }} {{ __('people') }}</span>@endif
                                </div>
                            </a>
                        @empty
                            <div class="text-center tcm-muted small p-4">{{ $search !== '' ? __('Nothing matches your search.') : __('No team conversations yet.') }}</div>
                        @endforelse
                    </div>
                </div>

                {{-- Right: the chosen conversation, read only --}}
                <div class="flex-grow-1 d-flex flex-column tcm-chat">
                    @if(!$open)
                        <div class="m-auto text-center tcm-muted p-4">
                            <i class="bi bi-chat-square-text fs-1 d-block mb-2"></i>
                            {{ __('Pick a conversation on the left to read it.') }}
                        </div>
                    @else
                        <div class="px-3 py-2 border-bottom">
                            <div class="fw-semibold">{{ $open->title }}</div>
                            @if($open->people)<div class="small tcm-muted text-truncate">{{ $open->people }}</div>@endif
                        </div>
                        <div class="overflow-auto flex-grow-1 px-3 py-2" id="tcm-messages">
                            @if($older)
                                <div class="text-center my-2">
                                    <a href="{{ $link(['c' => $open->id, 'before' => $messages->first()->id]) }}" class="btn btn-sm btn-outline-secondary rounded-pill">{{ __('Show older messages') }}</a>
                                </div>
                            @endif
                            @php $day = null; @endphp
                            @forelse($messages as $m)
                                @if($day !== $at($m->created_at)->toDateString())
                                    @php $day = $at($m->created_at)->toDateString(); @endphp
                                    <div class="text-center my-2"><span class="tcm-day small">{{ $at($m->created_at)->translatedFormat('l, d M Y') }}</span></div>
                                @endif
                                @if($m->type === 'system')
                                    <div class="text-center small tcm-muted my-1">{{ $systemText($m) }} · {{ $at($m->created_at)->format('h:i A') }}</div>
                                    @continue
                                @endif
                                <div class="tcm-msg d-flex gap-2 py-1">
                                    <span class="tcm-avatar flex-shrink-0">{{ mb_strtoupper(mb_substr($who($m->user_id), 0, 1)) }}</span>
                                    <div class="min-w-0 flex-grow-1">
                                        <div class="small">
                                            <span class="fw-semibold">{{ $who($m->user_id) }}</span>
                                            <span class="tcm-muted ms-1">{{ $at($m->created_at)->format('h:i A') }}</span>
                                            @if($m->trashed())<span class="tcm-deleted ms-1"><i class="bi bi-trash3"></i> {{ __('Deleted') }} {{ $at($m->deleted_at)->format('d M h:i A') }}</span>@endif
                                        </div>
                                        @if($m->type === 'sticker' && str_contains((string) ($m->meta['sticker'] ?? ''), '/'))
                                            @php [$pack, $code] = explode('/', $m->meta['sticker'], 2); @endphp
                                            <img src="{{ route('team-chat.sticker', [$pack, $code]) }}" alt="{{ __('Sticker') }}" class="tcm-sticker mt-1">
                                        @elseif($m->type === 'voice')
                                            <audio controls preload="none" class="mt-1" src="{{ url('/masters/team-conversations/file/'.$m->id) }}"></audio>
                                        @elseif($m->type === 'file')
                                            @php $fileUrl = url('/masters/team-conversations/file/'.$m->id); @endphp
                                            @if(preg_match('#^image/(jpeg|png|gif|webp)$#', (string) $m->file_mime))
                                                <a href="{{ $fileUrl }}" target="_blank" rel="noopener" class="d-inline-block mt-1"><img src="{{ $fileUrl }}" alt="{{ $m->file_name }}" class="tcm-image" loading="lazy"></a>
                                            @endif
                                            <div class="mt-1">
                                                <a href="{{ $fileUrl }}" target="_blank" rel="noopener" class="tcm-file d-inline-flex align-items-center gap-2 text-decoration-none">
                                                    <i class="bi bi-paperclip"></i><span class="text-truncate">{{ $m->file_name }}</span>
                                                    <span class="small tcm-muted">{{ $m->file_size ? number_format($m->file_size / 1024, 0) . ' KB' : '' }}</span>
                                                </a>
                                                <a href="{{ $fileUrl }}?download=1" class="small ms-2" title="{{ __('Download') }}"><i class="bi bi-download"></i> {{ __('Download') }}</a>
                                            </div>
                                            @if($m->body)<div class="tcm-body" dir="auto">{{ $m->body }}</div>@endif
                                        @else
                                            <div class="tcm-body" dir="auto">{{ $m->body }}</div>
                                            @if(isset($m->meta['location']['lat'], $m->meta['location']['lng']))
                                                <a href="https://www.google.com/maps?q={{ (float) $m->meta['location']['lat'] }},{{ (float) $m->meta['location']['lng'] }}" target="_blank" rel="noopener noreferrer" class="small"><i class="bi bi-geo-alt"></i> {{ __('Location') }}</a>
                                            @endif
                                        @endif
                                    </div>
                                </div>
                            @empty
                                <div class="text-center tcm-muted small p-4">{{ $filesOnly ? __('No files in this conversation.') : __('No messages yet.') }}</div>
                            @endforelse
                        </div>
                    @endif
                </div>
            </div>
        </section>
    </main>

    <style>
        .tcm-box { height: calc(100vh - 130px); min-height: 420px; overflow: hidden; }
        .tcm-list { width: 320px; flex-shrink: 0; }
        .tcm-muted { color: var(--fk-text-muted, #667085); }
        .tcm-item { color: var(--fk-text, #1d2939); }
        .tcm-item:hover, .tcm-item:focus { background: var(--fk-surface-2, #f5f6fa); outline: 0; }
        .tcm-item.active { background: var(--fk-surface-3, #eef2ff); border-inline-start: 3px solid #4f46e5; }
        .tcm-item.active .tcm-name { color: var(--fk-link, #4f46e5); }
        .tcm-day { color: var(--fk-text-muted, #667085); border: 1px solid var(--fk-border, #e4e7ec); border-radius: 20px; padding: 1px 10px; }
        .tcm-avatar { width: 30px; height: 30px; border-radius: 50%; background: #4f46e5; color: #fff; display: inline-flex; align-items: center; justify-content: center; font-size: .8rem; font-weight: 600; }
        .tcm-body { white-space: pre-wrap; word-break: break-word; }
        .tcm-deleted { color: #d92d20; }
        html[data-theme="dark"] .tcm-deleted { color: #ff7b72; }
        .tcm-image { max-width: 240px; max-height: 180px; border-radius: 8px; border: 1px solid var(--fk-border, #e4e7ec); }
        .tcm-sticker { width: 90px; height: 90px; object-fit: contain; }
        .tcm-file { max-width: 100%; color: var(--fk-link, #4f46e5); }
        .tcm-msg audio { height: 36px; max-width: 100%; }
        .min-w-0 { min-width: 0; }
        @media (max-width: 767.98px) {
            .tcm-box { flex-direction: column; height: auto; }
            .tcm-list { width: 100%; max-height: 260px; }
            .tcm-list.border-end { border-right: 0 !important; border-bottom: 1px solid var(--fk-border, #e4e7ec); }
            .tcm-chat { min-height: 420px; }
        }
    </style>
    <script>
        // newest message in view; "/" focuses the search (keyboard.js), Up/Down moves through the list
        (function () {
            var box = document.getElementById('tcm-messages');
            if (box && !/[?&]before=/.test(location.search)) {
                box.scrollTop = box.scrollHeight;
                // pictures load later and push the newest message down again
                box.querySelectorAll('img').forEach(function (img) { img.addEventListener('load', function () { box.scrollTop = box.scrollHeight; }); });
            }
            var list = document.getElementById('tcm-conversations');
            list && list.addEventListener('keydown', function (e) {
                if (e.key !== 'ArrowDown' && e.key !== 'ArrowUp') return;
                var items = Array.prototype.slice.call(list.querySelectorAll('.tcm-item'));
                var i = items.indexOf(document.activeElement);
                var next = items[e.key === 'ArrowDown' ? i + 1 : i - 1];
                if (next) { e.preventDefault(); next.focus(); }
            });
            var active = list && list.querySelector('.tcm-item.active');
            if (active) { active.scrollIntoView({ block: 'nearest' }); active.focus({ preventScroll: true }); }
        })();
    </script>
</x-app-layout>
