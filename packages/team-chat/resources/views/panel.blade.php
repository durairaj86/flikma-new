{{-- Team chat panel (bottom corner, beside the app's right bar). Behaviour: resources/assets/team-chat.js.
     Include once in the signed-in layout: @include('team-chat::panel', ['subtitle' => 'Company name'])
     Open it from any element with [data-team-chat-open]; elements with [data-team-chat-badge] show the unread count. --}}
@php
    $tcUser = auth()->user();
    $tcHost = app(\Durai\TeamChat\Contracts\ChatHost::class);
@endphp
@if($tcUser && $tcHost->canChat($tcUser))
    @php
        $tcEditor = config('team-chat.capture.editor');
        $tcEditor = $tcEditor && !preg_match('#^https?://#', $tcEditor) ? asset($tcEditor) . '?v=' . @filemtime(public_path($tcEditor)) : $tcEditor;
        // the mark-up editor's own labels, translated here (it shows them as given)
        $tcEditorI18n = collect([
            'Mark up screenshot', 'Select / move', 'Crop', 'Arrow', 'Line', 'Rectangle', 'Ellipse', 'Pen', 'Highlighter', 'Text', 'Numbered step',
            'Blur (hide private data)', 'Custom colour', 'Size', 'Undo', 'Redo', 'Delete selected', 'Fit / 100%', 'Cancel', 'Done', 'Apply',
            'Draw on the screenshot to show the problem. Hold Shift for straight lines. Blur hides private data.',
        ])->mapWithKeys(fn ($k) => [$k => __($k)]);
        $tcI18n = collect([
            'Team chat', 'Inbox', 'People', 'Search people or messages', 'Search people', 'New chat', 'Close', 'Minimise', 'Restore', 'Back',
            'No chats yet. Start one from People.', 'No one found.', 'No messages match.', 'Loading...', 'Could not load. Please try again.',
            'Type a message...', 'Send', 'Sending...', 'Could not send. Please try again.', 'Earlier messages', 'Today', 'Yesterday',
            'Active now', 'Offline', 'You', 'Sent', 'Read', 'Message deleted', ':n online', ':n unread', 'New message', 'Open chat',
            'Say hello to :name.', 'Get alerts when this page is in the background.', 'Turn on', 'Start chat',
            'Enter to send · Shift+Enter new line · Esc back', 'Former colleague', 'in :group',
            'Attach a file', 'Record a voice clip', 'Voice clip', 'Uploading :name... :p%', 'Download', 'Play', 'Pause', 'Cancel recording',
            'Recording...', 'max :t', 'Allow the microphone to record a voice clip.', 'This browser cannot record voice clips.',
            '":name" is :size. Files must be :max or smaller.', '":name" was not uploaded. SVG, HTML, script and program files are not allowed.',
            '":name" was not uploaded. Allowed file types: :types.', 'Document not available', 'Remove', 'No documents found.',
            'Type # and a number to link a job or invoice', 'Drop files to send',
            'Enter to send · # link a document · Alt+U file · Alt+V voice · Esc back', 'Enter stop & send · Esc cancel',
            'Could not play this voice clip.', 'Preview', 'Page :n', 'No preview for this file type. Download it to open.', 'Showing the first :n pages.',
            '":name" is larger than this server accepts (:max).',
            'Groups', 'New group', 'Group name', 'Search groups', 'No groups yet.', ':n members', 'Create group (:n)', 'Add people', 'Add (:n)', 'Cancel',
            'Group info', 'Rename', 'Save', 'Remove', 'Confirm remove', 'Leave group', 'Confirm leave', 'Manager', 'Group admin', 'Chat privately with :name', 'Retry', 'Not sent', 'Attach', 'Document', 'Photo', 'File', 'Screen', 'Screen capture and mark up', 'Taking the screen picture...', 'Could not take the screen picture.', 'screen-capture', 'React or see info', 'React', 'Info', 'Copy', 'Message info', 'Seen by', 'Delivered to', 'Not delivered yet', 'No one yet.', 'Everyone has seen it.', 'Seen', 'Seen by everyone', 'Seen by some', 'Delivered', 'Make admin', 'Remove as admin', 'Choose at least one person.',
            'Enter a group name.', 'You', 'Members', 'Mention someone', 'Read by everyone', 'Read by some', 'Managed by Flikma for this job',
            'Space to tick · Enter to create', 'No one else to add.',
            'You are no longer in this chat.', 'Emoji and stickers', 'Emoji', 'Stickers', 'Sticker', 'Recent', 'Smileys', 'Gestures', 'Work',
            'Travel', 'Symbols', 'Send sticker: :label', 'This sticker is not available.',
            'Enter send · / share · @ mention · Alt+U attach · Alt+V voice · F1 all keys', 'Voice clips need a secure address (https://). This page is open with http://, so the browser does not allow the microphone.', 'Open the secure page', 'Pick what to share', 'Search :module by number or name', 'No results.', 'Latest', 'Message ( / to share )',
            'Enter to send · / share a record · @ mention · Alt+U file · Alt+V voice · Esc back',
            'Your browser is asking to use the microphone. Choose Allow.', 'Try again', 'No sound. Is your microphone on and not muted?',
            'The microphone is blocked for this site. Click the lock icon next to the web address, set Microphone to Allow, then press Try again.',
            'No microphone was found. Connect one or turn it on, then press Try again.', 'The microphone is being used by another app. Close it, then press Try again.',
        ])->mapWithKeys(fn ($k) => [$k => __($k)]);
    @endphp
    <link rel="stylesheet" href="{{ \Durai\TeamChat\Http\Controllers\AssetController::url('team-chat.css') }}">
    <div id="teamChatPanel" class="tc-panel" role="dialog" aria-modal="false" aria-labelledby="tcTitle" hidden
         data-me="{{ $tcUser->getAuthIdentifier() }}" data-csrf="{{ csrf_token() }}"
         data-base="{{ url(config('team-chat.routes.prefix', 'team-chat')) }}"
         data-poll='@json(config('team-chat.poll_seconds'))' data-max="{{ (int) config('team-chat.messages.max_length', 2000) }}"
         data-upload-kb="{{ \Durai\TeamChat\Support\FileGuard::effectiveMaxKb() }}" data-pdfjs="{{ config('team-chat.pdfjs') }}" data-allowed='@json(config('team-chat.uploads.allowed_extensions'))'
         data-blocked='@json(config('team-chat.uploads.blocked_extensions'))' data-voice-max="{{ (int) config('team-chat.uploads.voice_max_seconds', 120) }}" data-reactions='@json(array_values(config('team-chat.reactions', [])))'
         data-capture-lib="{{ config('team-chat.capture.html2canvas') }}" data-editor-src="{{ $tcEditor }}" data-editor-i18n='@json($tcEditorI18n)'
         data-i18n='@json($tcI18n)'>

        {{-- home: inbox / people --}}
        <section class="tc-view" data-tc-view="home">
            <header class="tc-head">
                <div class="tc-head-row">
                    <i class="bi bi-chat-dots-fill tc-head-icon" aria-hidden="true"></i>
                    <div class="tc-head-text">
                        <h2 id="tcTitle">{{ __('Team chat') }}</h2>
                        <div class="tc-sub"><span>{{ $subtitle ?? '' }}</span> <span data-tc-online></span></div>
                    </div>
                    <button type="button" class="tc-icon-btn" data-tc-min title="{{ __('Minimise') }}" aria-label="{{ __('Minimise') }}"><i class="bi bi-dash-lg"></i></button>
                    <button type="button" class="tc-icon-btn" data-tc-close title="{{ __('Close') }} (Esc)" aria-label="{{ __('Close') }}"><i class="bi bi-x-lg"></i></button>
                </div>
                <div class="tc-tabs" role="tablist">
                    <button type="button" role="tab" class="tc-tab active" data-tc-tab="inbox" aria-selected="true">{{ __('Inbox') }} <span class="tc-count" data-tc-inbox-count hidden></span></button>
                    <button type="button" role="tab" class="tc-tab" data-tc-tab="people" aria-selected="false">{{ __('People') }}</button>
                    <button type="button" role="tab" class="tc-tab" data-tc-tab="groups" aria-selected="false">{{ __('Groups') }}</button>
                </div>
            </header>
            <div class="tc-alerts-bar" data-tc-alerts hidden>
                <i class="bi bi-bell"></i> <span>{{ __('Get alerts when this page is in the background.') }}</span>
                <button type="button" data-tc-alerts-on>{{ __('Turn on') }}</button>
            </div>
            <div class="tc-search">
                <i class="bi bi-search" aria-hidden="true"></i>
                <input type="search" data-tc-search autocomplete="off" maxlength="60" placeholder="{{ __('Search people or messages') }}" aria-label="{{ __('Search people or messages') }}">
            </div>
            <div class="tc-list" data-tc-list role="listbox" aria-label="{{ __('Inbox') }}"></div>
            <footer class="tc-foot">
                <button type="button" class="tc-btn tc-btn-primary" data-tc-new><i class="bi bi-pencil-square"></i> {{ __('New chat') }}</button>
                <button type="button" class="tc-btn tc-btn-light" data-tc-new-group><i class="bi bi-people"></i> {{ __('New group') }}</button>
            </footer>
        </section>

        {{-- one chat --}}
        <section class="tc-view" data-tc-view="chat" hidden>
            <header class="tc-chat-head">
                <button type="button" class="tc-icon-btn tc-plain" data-tc-back title="{{ __('Back') }} (Esc)" aria-label="{{ __('Back') }}"><i class="bi bi-chevron-left tc-flip"></i></button>
                <span class="tc-ava" data-tc-chat-ava></span>
                <button type="button" class="tc-chat-who" data-tc-info-open>
                    <span class="tc-chat-name" data-tc-chat-name></span>
                    <span class="tc-chat-status" data-tc-chat-status></span>
                </button>
                <button type="button" class="tc-icon-btn tc-plain" data-tc-min title="{{ __('Minimise') }}" aria-label="{{ __('Minimise') }}"><i class="bi bi-dash-lg"></i></button>
                <button type="button" class="tc-icon-btn tc-plain" data-tc-close title="{{ __('Close') }}" aria-label="{{ __('Close') }}"><i class="bi bi-x-lg"></i></button>
            </header>
            <div class="tc-msgs" data-tc-msgs aria-live="polite"></div>
            <div class="tc-error" data-tc-error role="alert" hidden></div>
            <div class="tc-info" data-tc-info aria-live="polite" hidden></div>
            <div class="tc-mic-help" data-tc-mic-help role="alert" hidden></div>
            <div class="tc-doc-chip" data-tc-doc-chip hidden></div>
            <div class="tc-compose-wrap">
                <div class="tc-emoji" data-tc-emoji-box role="dialog" aria-label="{{ __('Emoji and stickers') }}" hidden>
                    <div class="tc-emoji-tabs" role="tablist">
                        <button type="button" role="tab" class="active" data-tc-emoji-tab="emoji" aria-selected="true"><i class="bi bi-emoji-smile"></i> {{ __('Emoji') }}</button>
                        <button type="button" role="tab" data-tc-emoji-tab="stickers" aria-selected="false"><i class="bi bi-sticky"></i> {{ __('Stickers') }}</button>
                    </div>
                    <div class="tc-emoji-body" data-tc-emoji-body></div>
                </div>
                <div class="tc-picker" data-tc-picker role="listbox" aria-label="{{ __('Type # and a number to link a job or invoice') }}" hidden></div>
                {{-- the module picked in the "/" menu: its own line, so the search box keeps the full width --}}
                <div class="tc-slash-row"><span class="tc-slash" data-tc-slash hidden></span></div>
                {{-- the paperclip's menu: round coloured options (document, photo, file, screen picture) --}}
                <div class="tc-attach-menu" data-tc-attach-menu role="menu" aria-label="{{ __('Attach') }}" hidden>
                    <button type="button" role="menuitem" data-tc-att="doc" title="/"><span class="tc-att-ico" style="--att:#4f46e5"><i class="bi bi-file-earmark-text"></i></span>{{ __('Document') }}</button>
                    <button type="button" role="menuitem" data-tc-att="photo"><span class="tc-att-ico" style="--att:#db2777"><i class="bi bi-images"></i></span>{{ __('Photo') }}</button>
                    <button type="button" role="menuitem" data-tc-att="file" title="Alt+U"><span class="tc-att-ico" style="--att:#7c3aed"><i class="bi bi-file-earmark-fill"></i></span>{{ __('File') }}</button>
                    @if(config('team-chat.capture.html2canvas'))
                        <button type="button" role="menuitem" data-tc-att="screen" title="Alt+P"><span class="tc-att-ico" style="--att:#0891b2"><i class="bi bi-camera-fill"></i></span>{{ __('Screen') }}</button>
                    @endif
                </div>
                {{-- one rounded box: emoji, the message, the paperclip; the round voice button beside it turns into Send once something is typed --}}
                <div class="tc-compose" data-tc-compose>
                    <div class="tc-compose-box">
                        <button type="button" class="tc-ibtn" data-tc-emoji title="{{ __('Emoji and stickers') }} (Alt+E)" aria-label="{{ __('Emoji and stickers') }}" aria-expanded="false"><i class="bi bi-emoji-smile"></i></button>
                        <textarea data-tc-input rows="1" maxlength="{{ (int) config('team-chat.messages.max_length', 2000) }}"
                                  placeholder="{{ __('Message ( / to share )') }}" aria-label="{{ __('Type a message...') }}"></textarea>
                        <button type="button" class="tc-ibtn" data-tc-attach title="{{ __('Attach') }} (Alt+U)" aria-label="{{ __('Attach') }}" aria-haspopup="menu" aria-expanded="false"><i class="bi bi-paperclip"></i></button>
                    </div>
                    <input type="file" data-tc-file hidden multiple accept="{{ collect(config('team-chat.uploads.allowed_extensions'))->map(fn ($e) => '.' . $e)->implode(',') }}">
                    <input type="file" data-tc-photo hidden multiple accept="image/jpeg,image/png,image/webp,image/gif">
                    <button type="button" class="tc-send tc-mic" data-tc-mic title="{{ __('Record a voice clip') }} (Alt+V)" aria-label="{{ __('Record a voice clip') }}"><i class="bi bi-mic-fill"></i></button>
                    <button type="button" class="tc-send" data-tc-send title="{{ __('Send') }} (Enter)" aria-label="{{ __('Send') }}" hidden><i class="bi bi-send-fill tc-flip"></i></button>
                </div>
                <div class="tc-compose tc-recording" data-tc-recorder hidden>
                    <button type="button" class="tc-ibtn tc-danger" data-tc-rec-cancel title="{{ __('Cancel recording') }} (Esc)" aria-label="{{ __('Cancel recording') }}"><i class="bi bi-trash3"></i></button>
                    <div class="tc-rec"><span class="tc-rec-dot"></span><span data-tc-rec-time>0:00</span>
                        <span class="tc-rec-mid"><span class="tc-rec-label" data-tc-rec-label>{{ __('Recording...') }}</span><span class="tc-level"><i data-tc-rec-level></i></span></span>
                        <small data-tc-rec-max></small></div>
                    <button type="button" class="tc-send" data-tc-rec-send title="{{ __('Send') }} (Enter)" aria-label="{{ __('Send') }}"><i class="bi bi-send-fill tc-flip"></i></button>
                </div>
            </div>
            <div class="tc-hint" data-tc-hint>{{ __('Enter send · / share · @ mention · Alt+U attach · Alt+V voice · F1 all keys') }}</div>
            <div class="tc-drop" data-tc-drop hidden><i class="bi bi-cloud-arrow-up"></i> {{ __('Drop files to send') }}</div>
        </section>

        {{-- new group / add people --}}
        <section class="tc-view" data-tc-view="group-form" hidden>
            <header class="tc-chat-head">
                <button type="button" class="tc-icon-btn tc-plain" data-tc-form-back title="{{ __('Back') }} (Esc)" aria-label="{{ __('Back') }}"><i class="bi bi-chevron-left tc-flip"></i></button>
                <div class="tc-chat-who"><div class="tc-chat-name" data-tc-form-title>{{ __('New group') }}</div></div>
            </header>
            <label class="tc-field" data-tc-name-field><span>{{ __('Group name') }} *</span>
                <input type="text" data-tc-group-name maxlength="100" autocomplete="off"></label>
            <div class="tc-chips" data-tc-chips></div>
            <div class="tc-search"><i class="bi bi-search" aria-hidden="true"></i>
                <input type="search" data-tc-form-search autocomplete="off" maxlength="60" placeholder="{{ __('Search people') }}" aria-label="{{ __('Search people') }}"></div>
            <div class="tc-list" data-tc-form-list role="listbox" aria-multiselectable="true" aria-label="{{ __('People') }}"></div>
            <div class="tc-error" data-tc-form-error role="alert" hidden></div>
            <footer class="tc-foot tc-foot-2">
                <button type="button" class="tc-btn tc-btn-light" data-tc-form-back>{{ __('Cancel') }}</button>
                <button type="button" class="tc-btn tc-btn-primary" data-tc-form-save></button>
            </footer>
            <div class="tc-hint">{{ __('Space to tick · Enter to create') }}</div>
        </section>

        {{-- group info --}}
        <section class="tc-view" data-tc-view="info" hidden>
            <header class="tc-chat-head">
                <button type="button" class="tc-icon-btn tc-plain" data-tc-info-back title="{{ __('Back') }} (Esc)" aria-label="{{ __('Back') }}"><i class="bi bi-chevron-left tc-flip"></i></button>
                <div class="tc-chat-who"><div class="tc-chat-name">{{ __('Group info') }}</div></div>
            </header>
            <div class="tc-info-body" data-tc-info-body></div>
        </section>

        {{-- message info: who it reached / read, with times --}}
        <section class="tc-view" data-tc-view="msg-info" hidden>
            <header class="tc-chat-head">
                <button type="button" class="tc-icon-btn tc-plain" data-tc-msginfo-back title="{{ __('Back') }} (Esc)" aria-label="{{ __('Back') }}"><i class="bi bi-chevron-left tc-flip"></i></button>
                <div class="tc-chat-who"><div class="tc-chat-name">{{ __('Message info') }}</div></div>
            </header>
            <div class="tc-info-body" data-tc-msginfo-body></div>
        </section>
    </div>
    <div class="tc-toasts" data-tc-toasts aria-live="polite"></div>
    <script src="{{ \Durai\TeamChat\Http\Controllers\AssetController::url('team-chat.js') }}" defer></script>
@endif
