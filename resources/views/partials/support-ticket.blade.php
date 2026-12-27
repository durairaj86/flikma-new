{{-- Right bar "Raise a ticket" drawer. Opened by any [data-support-ticket] button (rail, top header, error pages); behaviour in
     public/js/support-ticket.js: copies the page link, takes a screenshot when the page showed an error, posts to support-tickets.store.
     $ticketErrorPage: set by errors/layout so the page's own HTTP error counts as an error. --}}
@auth
    @php
        $ticketI18n = [
            'copied' => __('Page link copied'),
            'copyFailed' => __('Could not copy the link. Select it and copy.'),
            'capturing' => __('Taking a screenshot...'),
            'shotFailed' => __('Could not take a screenshot.'),
            'sending' => __('Sending...'),
            'failed' => __('Could not raise the ticket. Please try again.'),
            'required' => __('Enter a title and the details.'),
            'editorFailed' => __('Could not open the editor.'),
            'markUp' => __('Highlight / mark up'),
            'removeImage' => __('Remove image'),
            'maxImages' => __('Only :n image can be added.'),
            'imageFailed' => __('Could not read this image.'),
            'loading' => __('Loading...'),
            'loadFailed' => __('Could not load your tickets. Please try again.'),
            'viewMine' => __('View my tickets'),
        ];
        // labels of the mark-up editor (public/js/screenshot-editor.js)
        $editorI18n = collect([
            'Mark up screenshot', 'Select / move', 'Crop', 'Arrow', 'Line', 'Rectangle', 'Ellipse', 'Pen', 'Highlighter', 'Text', 'Numbered step',
            'Blur (hide private data)', 'Custom colour', 'Size', 'Undo', 'Redo', 'Delete selected', 'Fit / 100%', 'Cancel', 'Done', 'Apply',
            'Draw on the screenshot to show the problem. Hold Shift for straight lines. Blur hides private data.',
        ])->mapWithKeys(fn ($k) => [$k => __($k)]);
    @endphp
    <style>
        .support-ticket-panel {
            position: fixed;
            top: 0;
            right: 0;
            height: 100vh;
            width: 420px;
            max-width: 100vw;
            background: #fff;
            box-shadow: -12px 0 32px rgba(0, 0, 0, .18);
            z-index: 1065; /* above the rail (1090 drops to 1040 under a modal) and above an open modal (1055), so an error in a modal can be reported */
            transform: translateX(105%);
            visibility: hidden;
        }
        .support-ticket-panel.is-open { transform: translateX(0); visibility: visible; }
        /* the slide only after the page has loaded (support-ticket.js adds st-anim), so a refresh never shows the drawer sliding away */
        .support-ticket-panel.st-anim { transition: transform .25s ease, visibility 0s linear .25s; }
        .support-ticket-panel.st-anim.is-open { transition: transform .25s ease, visibility 0s; }
        body:not(.modal-open) .support-ticket-panel { z-index: 1100; }
        [dir="rtl"] .support-ticket-panel { right: auto; left: 0; transform: translateX(-105%); box-shadow: 12px 0 32px rgba(0, 0, 0, .18); }
        [dir="rtl"] .support-ticket-panel.is-open { transform: translateX(0); }
        .support-ticket-inner { display: flex; flex-direction: column; height: 100%; }
        .support-ticket-header { display: flex; align-items: center; justify-content: space-between; padding: 14px 16px; border-bottom: 1px solid #eef0f3; }
        .support-ticket-close { border: 0; background: transparent; color: #6c757d; padding: 4px 8px; border-radius: 6px; }
        .support-ticket-close:hover, .support-ticket-close:focus { background: #f1f3f5; color: #212529; }
        .support-ticket-body { flex: 1; overflow-y: auto; padding: 16px; }
        .support-ticket-tabs { display: flex; gap: 4px; padding: 8px 16px 0; border-bottom: 1px solid #eef0f3; }
        .support-ticket-tabs button { border: 0; background: transparent; padding: 8px 12px; font-size: .85rem; font-weight: 500; color: #6c757d; border-bottom: 2px solid transparent; margin-bottom: -1px; }
        .support-ticket-tabs button.is-active { color: #0d6efd; border-bottom-color: #0d6efd; }
        .support-ticket-tabs button:hover, .support-ticket-tabs button:focus-visible { color: #212529; }
        .support-ticket-row { display: flex; align-items: center; gap: 12px; width: 100%; text-align: start; border: 1px solid #eef0f3; border-radius: 10px; background: #fff; padding: 10px 12px; margin-bottom: 8px; }
        .support-ticket-row:hover, .support-ticket-row:focus-visible { border-color: #0d6efd; background: #f8fbff; outline: none; }
        .support-ticket-row-icon { flex: 0 0 34px; height: 34px; border-radius: 8px; display: flex; align-items: center; justify-content: center; }
        .support-ticket-row-icon.is-issue { background: #fee2e2; color: #b91c1c; }
        .support-ticket-row-icon.is-suggestion { background: #e0e7ff; color: #4338ca; }
        .support-ticket-row-main { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 2px; }
        .support-ticket-row-no { font-family: monospace; font-size: .75rem; color: #6c757d; }
        .support-ticket-row-title { font-weight: 600; color: #212529; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .support-ticket-row-meta { font-size: .75rem; color: #6c757d; }
        .support-ticket-reply { background: #eef6ff; border: 1px solid #cfe2ff; border-radius: 8px; padding: 10px 12px; }
        [dir="rtl"] .support-ticket-panel .flip-rtl { display: inline-block; transform: scaleX(-1); }
        [data-theme="dark"] .support-ticket-tabs { border-color: #2d313c; }
        [data-theme="dark"] .support-ticket-row { background: #262a33; border-color: #2d313c; }
        [data-theme="dark"] .support-ticket-row-title { color: #e5e7eb; }
        [data-theme="dark"] .support-ticket-reply { background: #1d2a3d; border-color: #2b4266; }
        .support-ticket-footer { display: flex; align-items: center; gap: 8px; padding: 12px 16px; border-top: 1px solid #eef0f3; }
        #supportTicketDescription { min-height: 140px; resize: vertical; }
        .support-ticket-note { min-height: 1.2em; color: #198754; }
        .support-ticket-note.is-error { color: #dc3545; }
        .support-ticket-errors { max-height: 110px; overflow-y: auto; font-family: monospace; font-size: .75rem; word-break: break-word; }
        .support-ticket-shot { margin-bottom: 8px; }
        .support-ticket-shot-view { display: block; width: 100%; padding: 0; border: 0; background: transparent; cursor: zoom-in; margin-bottom: 6px; }
        .support-ticket-shot img { display: block; width: 100%; max-height: 220px; object-fit: contain; border: 1px solid #dee2e6; border-radius: 6px; background: #f8f9fa; }
        .support-ticket-shot-view:hover img, .support-ticket-shot-view:focus-visible img { border-color: #0d6efd; box-shadow: 0 0 0 3px rgba(13, 110, 253, .15); }

        .support-ticket-images { display: grid; grid-template-columns: minmax(0, 1fr); gap: 8px; }
        .support-ticket-image img { display: block; width: 100%; max-height: 160px; object-fit: contain; border: 1px solid #dee2e6; border-radius: 6px; background: #f8f9fa; }
        .support-ticket-image .support-ticket-shot-view:hover img, .support-ticket-image .support-ticket-shot-view:focus-visible img { border-color: #0d6efd; box-shadow: 0 0 0 3px rgba(13, 110, 253, .15); }
        .support-ticket-image .support-ticket-shot-view { margin-bottom: 4px; }
        .support-ticket-panel.is-drop .support-ticket-body { outline: 3px dashed #0d6efd; outline-offset: -10px; }

        /* Screenshot mark-up editor (public/js/screenshot-editor.js): full screen above the drawer and any modal */
        .fk-shot-editor { position: fixed; inset: 0; z-index: 1200; display: none; flex-direction: column; background: #1f2229; color: #e5e7eb; }
        .fk-shot-editor.is-open { display: flex; }
        .fk-se-top { display: flex; align-items: center; gap: 12px; padding: 8px 12px; background: #fff; color: #212529; border-bottom: 1px solid #e5e7eb; }
        /* tools scroll sideways on a narrow screen; Cancel / Done always stay in view */
        .fk-se-bar { flex: 1 1 auto; min-width: 0; display: flex; align-items: center; gap: 4px; overflow-x: auto; scrollbar-width: thin; }
        .fk-se-bar > * { flex-shrink: 0; }
        .fk-se-actions { flex: 0 0 auto; display: flex; gap: 8px; }
        .fk-se-title { font-weight: 600; margin-inline-end: 10px; white-space: nowrap; }
        @media (max-width: 1399.98px) { .fk-se-title { display: none; } }
        .fk-se-tools, .fk-se-colors { display: flex; align-items: center; gap: 2px; flex-shrink: 0; }
        .fk-se-top button:not(.btn) { all: unset; flex-shrink: 0; width: 32px; height: 32px; display: grid; place-items: center; border-radius: 8px; cursor: pointer; color: #343a40; }
        .fk-se-top button:not(.btn):hover, .fk-se-top button:not(.btn):focus-visible { background: #f1f3f5; }
        .fk-se-top button:not(.btn):disabled { opacity: .35; cursor: default; background: transparent; }
        .fk-se-top button.active { background: #e7f1ff !important; color: #0d6efd; }
        .fk-se-top button svg { width: 19px; height: 19px; fill: currentColor; }
        .fk-se-top button svg[fill=none] { fill: none; }
        .fk-se-top .sep { width: 1px; height: 22px; background: #dee2e6; margin: 0 6px; }
        .fk-se-colors button.sw { width: 20px !important; height: 20px !important; border-radius: 50% !important; border: 2px solid #fff; box-shadow: 0 0 0 1px #ced4da; margin: 0 1px; }
        .fk-se-colors button.sw.active { box-shadow: 0 0 0 2px #0d6efd; }
        .fk-se-colors .custom { width: 22px; height: 22px; border-radius: 50%; overflow: hidden; cursor: pointer; position: relative; margin-inline-start: 4px;
            background: conic-gradient(red, yellow, lime, cyan, blue, magenta, red); }
        .fk-se-colors .custom input { opacity: 0; position: absolute; inset: 0; width: 100%; height: 100%; cursor: pointer; }
        .fk-se-width { display: flex; align-items: center; gap: 6px; color: #6c757d; margin: 0; }
        .fk-se-width svg { width: 18px; height: 18px; }
        .fk-se-width input { width: 84px; }
        .fk-se-zoom { display: flex; align-items: center; background: #f1f3f5; border-radius: 8px; margin-inline-start: 4px; }
        .fk-se-zoom button { width: auto !important; min-width: 28px; padding: 0 6px; font-weight: 600; font-size: .8rem; font-variant-numeric: tabular-nums; height: 28px !important; }
        .fk-se-stage { flex: 1; overflow: auto; position: relative; display: flex; }
        .fk-se-wrap { position: relative; margin: auto; box-shadow: 0 10px 40px rgba(0, 0, 0, .45); }
        .fk-se-wrap canvas { display: block; touch-action: none; cursor: crosshair; }
        .fk-se-stage[data-tool=select] canvas { cursor: default; }
        .fk-se-stage[data-tool=text] canvas { cursor: text; }
        .fk-se-stage canvas.moving { cursor: move; }
        .fk-se-text { position: absolute; margin: 0; padding: 0; border: 1px dashed #0d6efd; background: rgba(255, 255, 255, .08); outline: none; resize: none; overflow: hidden;
            font-family: system-ui, -apple-system, "Segoe UI", sans-serif; font-weight: 700; line-height: 1.2; white-space: pre; min-width: 40px; }
        .fk-se-cropbar { position: absolute; display: flex; align-items: center; gap: 8px; padding: 6px; background: #fff; color: #212529; border-radius: 10px; box-shadow: 0 6px 20px rgba(0, 0, 0, .3); z-index: 5; }
        .fk-se-cropbar span { font-weight: 600; padding: 0 6px; font-variant-numeric: tabular-nums; }
        .fk-se-hint { padding: 6px 14px; font-size: .78rem; color: #adb5bd; text-align: center; }
        [data-theme="dark"] .fk-se-top { background: #2a2e37; color: #e5e7eb; border-color: #3a3f4b; }
        [data-theme="dark"] .fk-se-top button:not(.btn) { color: #e5e7eb; }
        [data-theme="dark"] .fk-se-top button:not(.btn):hover { background: #3a3f4b; }
        [data-theme="dark"] .fk-se-zoom { background: #3a3f4b; }
        [data-theme="dark"] .support-ticket-panel { background: #1e2129; color: #e5e7eb; }
        [data-theme="dark"] .support-ticket-header, [data-theme="dark"] .support-ticket-footer { border-color: #2d313c; }
        .support-ticket-fab {
            display: none;
            position: fixed;
            top: 50%;
            right: 11px;
            width: 38px;
            height: 38px;
            border-radius: 50%;
            border: 0;
            align-items: center;
            justify-content: center;
            /* quiet over the backdrop: a muted grey disc, full colour only on hover / keyboard focus */
            background: rgba(233, 236, 239, .85);
            color: #495057;
            font-size: 1rem;
            box-shadow: 0 1px 4px rgba(0, 0, 0, .15);
            opacity: .85;
            transition: opacity .15s ease, background .15s ease, color .15s ease;
            z-index: 1061; /* above the modal (1055) and its backdrop (1050) */
        }
        .support-ticket-fab:hover, .support-ticket-fab:focus-visible { opacity: 1; background: #f8f9fa; color: #212529; }
        body.modal-open .support-ticket-fab { display: flex; }
        body.modal-open .support-ticket-panel.is-open ~ .support-ticket-fab { display: none; }
        [dir="rtl"] .support-ticket-fab { right: auto; left: 11px; }
        [data-theme="dark"] .support-ticket-fab { background: rgba(45, 49, 60, .85); color: #ced4da; }
        @media print { .support-ticket-panel, .support-ticket-fab { display: none !important; } }
    </style>
    <div id="supportTicketPanel" class="support-ticket-panel" role="dialog" aria-modal="false" aria-labelledby="supportTicketHeading" aria-hidden="true"
         data-url="{{ route('support-tickets.store') }}" data-csrf="{{ csrf_token() }}" data-error-page="{{ !empty($ticketErrorPage) ? $ticketErrorPage : '' }}"
         data-i18n='@json($ticketI18n)' data-editor-i18n='@json($editorI18n)'
         data-editor-src="{{ asset('js/screenshot-editor.js') }}?v={{ appVersion() }}"
         data-mine-url="{{ route('support-tickets.mine') }}">
        <form id="supportTicketForm" class="support-ticket-inner" novalidate>
            <div class="support-ticket-header">
                <div class="fw-bold d-flex align-items-center gap-2" id="supportTicketHeading">
                    <i class="bi bi-ticket-perforated text-primary"></i>
                    <span>{{ __('Raise a ticket') }}</span>
                </div>
                <button type="button" class="support-ticket-close" data-ticket-close aria-label="{{ __('Close') }}">
                    <i class="bi bi-x-lg"></i>
                </button>
            </div>

            <div class="support-ticket-tabs" role="tablist">
                <button type="button" role="tab" class="is-active" aria-selected="true" data-ticket-tab="new"><i class="bi bi-plus-circle"></i> {{ __('New ticket') }}</button>
                <button type="button" role="tab" aria-selected="false" data-ticket-tab="mine"><i class="bi bi-list-ul"></i> {{ __('My tickets') }}</button>
            </div>

            <div class="support-ticket-body support-ticket-mine d-none" data-ticket-pane="mine" role="tabpanel">
                <div data-ticket-mine></div>
            </div>

            <div class="support-ticket-body" data-ticket-pane="new" role="tabpanel">
                <label class="form-label small text-muted mb-1" for="supportTicketUrl">{{ __('Page link') }}</label>
                <div class="input-group input-group-sm mb-1">
                    <input type="text" class="form-control" id="supportTicketUrl" name="page_url" maxlength="2000" autocomplete="off">
                    <button type="button" class="btn btn-outline-secondary" data-ticket-copy title="{{ __('Copy link') }}" aria-label="{{ __('Copy link') }}">
                        <i class="bi bi-clipboard"></i>
                    </button>
                </div>
                <div class="support-ticket-note small mb-3" data-ticket-copy-note></div>

                <div class="alert alert-danger py-2 px-3 small mb-3 d-none" data-ticket-error-box>
                    <div class="fw-semibold mb-1"><i class="bi bi-exclamation-triangle"></i> {{ __('This page showed an error. A screenshot is attached to the ticket.') }}</div>
                    <ul class="mb-0 ps-3 support-ticket-errors" data-ticket-error-list></ul>
                </div>

                <div class="mb-3">
                    <div class="support-ticket-shot d-none" data-ticket-shot>
                        <button type="button" class="support-ticket-shot-view" data-ticket-shot-edit title="{{ __('Highlight / mark up') }}">
                            <img alt="{{ __('Screenshot') }}" data-ticket-shot-img>
                        </button>
                        <div class="d-flex flex-wrap gap-2">
                            <button type="button" class="btn btn-sm btn-primary" data-ticket-shot-edit>
                                <i class="bi bi-brush"></i> {{ __('Highlight / mark up') }}
                            </button>
                            <button type="button" class="btn btn-sm btn-light border" data-ticket-shot-remove>
                                <i class="bi bi-trash"></i> {{ __('Remove screenshot') }}
                            </button>
                        </div>
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-ticket-shot-add>
                        <i class="bi bi-camera"></i> {{ __('Attach screenshot') }}
                    </button>
                    <span class="small text-muted ms-2" data-ticket-shot-status></span>
                </div>

                <div class="mb-3">
                    <div class="support-ticket-images d-none mb-2" data-ticket-images></div>
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-ticket-image-add>
                        <i class="bi bi-image"></i> {{ __('Upload image') }}
                    </button>
                    <span class="small text-muted ms-2">{{ __('or paste / drop an image here') }}</span>
                    <input type="file" accept="image/png,image/jpeg,image/gif,image/webp" hidden data-ticket-image-input>
                    <div class="small text-danger mt-1" data-ticket-images-status></div>
                </div>

                <div class="mb-3" role="radiogroup" aria-label="{{ __('Type') }}">
                    <div class="form-label small text-muted mb-1">{{ __('Type') }}</div>
                    <div class="btn-group w-100" role="group">
                        <input type="radio" class="btn-check" name="type" id="supportTicketIssue" value="issue" checked>
                        <label class="btn btn-outline-danger btn-sm" for="supportTicketIssue"><i class="bi bi-bug"></i> {{ __('Issue') }}</label>
                        <input type="radio" class="btn-check" name="type" id="supportTicketSuggestion" value="suggestion">
                        <label class="btn btn-outline-primary btn-sm" for="supportTicketSuggestion"><i class="bi bi-lightbulb"></i> {{ __('Suggestion') }}</label>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label small text-muted mb-1" for="supportTicketTitle">{{ __('Title') }} <span class="text-danger">*</span></label>
                    <input type="text" class="form-control form-control-sm" id="supportTicketTitle" name="title" maxlength="150" required autocomplete="off">
                </div>

                <div class="mb-2">
                    <label class="form-label small text-muted mb-1" for="supportTicketDescription">{{ __('Details') }} <span class="text-danger">*</span></label>
                    <textarea class="form-control form-control-sm" id="supportTicketDescription" name="description" rows="6" maxlength="5000" required
                              placeholder="{{ __('What happened, or what would you like us to add?') }}"></textarea>
                </div>
                <div class="small text-danger" data-ticket-message></div>
            </div>

            <div class="support-ticket-footer" data-ticket-pane="new">
                <span class="small text-muted me-auto">Ctrl+Enter</span>
                <button type="button" class="btn btn-light btn-sm" data-ticket-close>{{ __('Cancel') }}</button>
                <button type="submit" class="btn btn-primary btn-sm" data-ticket-submit>
                    <i class="bi bi-send"></i> {{ __('Raise a ticket') }}
                </button>
            </div>
        </form>
    </div>

    {{-- While a modal is open the rail sits under its backdrop and cannot be clicked: this copy floats above it (shown by CSS only then). --}}
    <button type="button" class="support-ticket-fab" data-support-ticket title="{{ __('Raise a ticket') }} (Alt+T)" aria-label="{{ __('Raise a ticket') }}">
        <i class="bi bi-ticket-perforated"></i>
    </button>

@endauth
