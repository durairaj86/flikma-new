/* Right bar "Raise a ticket" (markup: resources/views/partials/support-ticket.blade.php).
   1. From page load it notes the errors the page shows: JavaScript errors, failed requests (jQuery, fetch / Livewire),
      error toasts and error alerts. Loaded in <head> right after jQuery, toastr and SweetAlert so it can wrap them.
   2. [data-support-ticket] or Alt+T opens the drawer: the page link is copied, and when an error was seen a screenshot is taken first
      (html2canvas-pro, loaded only then; plain html2canvas fails on the app's CSS colour functions). The link can be edited, and up to
      MAX_IMAGES more image(s) can be added (button, paste or drop; a new one replaces the last when full). Screenshot and images can be marked up (screenshot-editor.js).
      The ticket is posted with the link, the screenshot, the images and the errors. */
(function () {
    'use strict';

    var errors = window.FKTicketErrors = window.FKTicketErrors || [];

    function addError(kind, message) {
        message = String(message || '').replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim();
        if (!message) return;
        for (var i = 0; i < errors.length; i++) if (errors[i].message === message) return;
        errors.push({kind: kind, message: message.slice(0, 500), at: new Date().toISOString()});
        if (errors.length > 20) errors.shift();
    }
    window.FKTicketAddError = addError;

    function shortUrl(url) {
        try { var u = new URL(url, location.href); return u.pathname + u.search; } catch (e) { return String(url || ''); }
    }

    // ---- 1. catch errors -------------------------------------------------------------------------
    window.addEventListener('error', function (e) {
        if (!e.message || e.message === 'Script error.') return; // other-origin scripts give no detail
        addError('JavaScript', e.message + (e.filename ? ' (' + e.filename.split('/').pop().split('?')[0] + ':' + e.lineno + ')' : ''));
    });
    window.addEventListener('unhandledrejection', function (e) {
        var r = e.reason;
        if (r && r.name === 'AbortError') return;
        addError('JavaScript', r && r.message ? r.message : r);
    });

    if (window.fetch) {
        var nativeFetch = window.fetch;
        window.fetch = function (input, init) {
            var url = typeof input === 'string' ? input : (input && input.url) || '';
            return nativeFetch.apply(this, arguments).then(function (res) {
                if (res.status >= 500) addError('Server', res.status + ' ' + shortUrl(url));
                return res;
            }, function (err) {
                if (!err || err.name !== 'AbortError') addError('Network', (err && err.message ? err.message : 'failed') + ' ' + shortUrl(url));
                throw err;
            });
        };
    }

    var wrapped = {};
    function wrapLibraries() {
        if (window.jQuery && !wrapped.jq) {
            wrapped.jq = true;
            jQuery(document).ajaxError(function (ev, xhr, settings) {
                if (!xhr || xhr.statusText === 'abort') return;
                if ([401, 419, 422, 423].indexOf(xhr.status) !== -1) return; // signed out / expired / form validation / screen locked: not a fault
                var msg = xhr.responseJSON && xhr.responseJSON.message ? ' - ' + xhr.responseJSON.message : '';
                addError(xhr.status ? 'Server' : 'Network', (xhr.status || '') + ' ' + shortUrl(settings && settings.url) + msg);
            });
        }
        if (window.toastr && toastr.error && !wrapped.toastr) {
            wrapped.toastr = true;
            var nativeToastrError = toastr.error;
            toastr.error = function (message, title) {
                addError('Message', (title ? title + ': ' : '') + (message || ''));
                return nativeToastrError.apply(this, arguments);
            };
        }
        if (window.Swal && Swal.fire && !wrapped.swal) {
            wrapped.swal = true;
            var nativeFire = Swal.fire;
            Swal.fire = function (a, b, c) {
                if (a && typeof a === 'object' && a.icon === 'error') addError('Message', (a.title || '') + ' ' + (a.text || a.html || ''));
                else if (typeof a === 'string' && c === 'error') addError('Message', a + ' ' + (b || ''));
                return nativeFire.apply(this, arguments);
            };
        }
    }
    wrapLibraries();

    // ---- 2. the drawer ---------------------------------------------------------------------------
    var MAX_IMAGES = 1; // same as SupportTicket::MAX_IMAGES
    var panel, form, i18n = {}, shotBlob = null, capturing = null, lastFocus = null, pausedTraps = [], images = [];

    function $q(sel) { return panel.querySelector(sel); }
    function t(key) { return i18n[key] || key; }

    function setNote(text, isError) {
        var note = $q('[data-ticket-copy-note]');
        note.textContent = text || '';
        note.classList.toggle('is-error', !!isError);
    }

    function copyUrl() {
        var input = $q('#supportTicketUrl');
        var done = function () { setNote(t('copied')); };
        var fallback = function () {
            try { input.select(); document.execCommand('copy') ? done() : setNote(t('copyFailed'), true); } catch (e) { setNote(t('copyFailed'), true); }
        };
        if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(input.value).then(done, fallback);
        else fallback();
    }

    function loadHtml2canvas() {
        if (window.html2canvas) return Promise.resolve(window.html2canvas);
        return new Promise(function (resolve, reject) {
            var s = document.createElement('script');
            s.src = 'https://cdn.jsdelivr.net/npm/html2canvas-pro@1.5.8/dist/html2canvas-pro.min.js';
            s.onload = function () { window.html2canvas ? resolve(window.html2canvas) : reject(new Error('html2canvas')); };
            s.onerror = reject;
            document.head.appendChild(s);
        });
    }

    /** Screenshot of what the user sees (the drawer itself left out, so it can stay open meanwhile). */
    function takeScreenshot() {
        if (capturing) return capturing;
        var status = $q('[data-ticket-shot-status]');
        status.textContent = t('capturing');
        $q('[data-ticket-shot-add]').disabled = true;
        capturing = loadHtml2canvas().then(function (h2c) {
            return h2c(document.body, {
                useCORS: true,
                logging: false,
                scale: Math.min(window.devicePixelRatio || 1, 1.5),
                x: window.scrollX, y: window.scrollY, width: window.innerWidth, height: window.innerHeight,
                ignoreElements: function (el) { return el === panel; }
            });
        }).then(function (canvas) {
            return new Promise(function (resolve) { canvas.toBlob(resolve, 'image/jpeg', 0.82); });
        }).then(function (blob) {
            if (!blob) throw new Error('empty');
            setShot(blob);
            status.textContent = '';
        }).catch(function () {
            status.textContent = t('shotFailed');
        }).finally(function () {
            capturing = null;
            $q('[data-ticket-shot-add]').disabled = false;
        });
        return capturing;
    }

    function setShot(blob) {
        shotBlob = blob;
        var img = $q('[data-ticket-shot-img]');
        if (img.src) URL.revokeObjectURL(img.src);
        img.removeAttribute('src');
        if (blob) img.src = URL.createObjectURL(blob);
        $q('[data-ticket-shot]').classList.toggle('d-none', !blob);
        $q('[data-ticket-shot-add]').classList.toggle('d-none', !!blob);
    }

    function loadEditor() {
        if (window.FKScreenshotEditor) return Promise.resolve(window.FKScreenshotEditor);
        return new Promise(function (resolve, reject) {
            var s = document.createElement('script');
            s.src = panel.dataset.editorSrc;
            s.onload = function () { window.FKScreenshotEditor ? resolve(window.FKScreenshotEditor) : reject(new Error('editor')); };
            s.onerror = reject;
            document.head.appendChild(s);
        });
    }

    /** Opens an image in the mark-up editor (arrows, boxes, highlighter, blur ...); Done hands the edited image to onDone. */
    function markUp(blob, onDone, focusAfter) {
        var strings = {};
        try { strings = JSON.parse(panel.dataset.editorI18n || '{}'); } catch (e) { strings = {}; }
        loadEditor().then(function (editor) {
            return editor.open(blob, strings);
        }).then(function (edited) {
            if (edited) onDone(edited);
            var btn = focusAfter && focusAfter();
            if (btn) btn.focus();
        }).catch(function () {
            $q('[data-ticket-shot-status]').textContent = t('editorFailed');
        });
    }

    function editShot() {
        if (!shotBlob) return;
        markUp(shotBlob, setShot, function () { return $q('[data-ticket-shot] .btn-primary[data-ticket-shot-edit]'); });
    }

    // ---- extra images (uploaded, pasted or dropped) ----
    /** Large photos are scaled down (longest side 2400 px, JPEG) so they stay well under the upload limit. */
    function shrink(file) {
        if (file.size <= 1.5 * 1024 * 1024 && /^image\/(png|jpe?g|webp)$/.test(file.type)) return Promise.resolve(file);
        return (window.createImageBitmap ? createImageBitmap(file) : Promise.reject(new Error('no bitmap'))).then(function (bmp) {
            var k = Math.min(1, 2400 / Math.max(bmp.width, bmp.height));
            var c = document.createElement('canvas');
            c.width = Math.round(bmp.width * k);
            c.height = Math.round(bmp.height * k);
            c.getContext('2d').drawImage(bmp, 0, 0, c.width, c.height);
            if (bmp.close) bmp.close();
            return new Promise(function (resolve) { c.toBlob(resolve, 'image/jpeg', 0.85); });
        });
    }

    function addImages(files) {
        var status = $q('[data-ticket-images-status]');
        status.textContent = '';
        files = Array.prototype.filter.call(files || [], function (f) { return f && /^image\//.test(f.type); });
        if (!files.length) return;
        if (files.length > MAX_IMAGES) status.textContent = t('maxImages').replace(':n', MAX_IMAGES);
        files.slice(0, MAX_IMAGES).forEach(function (f) {
            shrink(f).then(function (blob) {
                if (!blob) return;
                if (images.length >= MAX_IMAGES) { var old = images.pop(); URL.revokeObjectURL(old.url); } // full: the new image replaces the last
                images.push({blob: blob, url: URL.createObjectURL(blob)});
                renderImages();
            }, function () { status.textContent = t('imageFailed'); });
        });
    }

    function renderImages() {
        var list = $q('[data-ticket-images]');
        list.innerHTML = '';
        images.forEach(function (im, i) {
            var item = document.createElement('div');
            item.className = 'support-ticket-image';
            item.innerHTML = '<button type="button" class="support-ticket-shot-view" data-image-edit="' + i + '" title="' + t('markUp') + '"><img alt=""></button>' +
                '<div class="d-flex flex-wrap gap-2"><button type="button" class="btn btn-sm btn-primary" data-image-edit="' + i + '"><i class="bi bi-brush"></i> ' + t('markUp') + '</button>' +
                '<button type="button" class="btn btn-sm btn-light border" data-image-remove="' + i + '"><i class="bi bi-trash"></i> ' + t('removeImage') + '</button></div>';
            item.querySelector('img').src = im.url;
            list.appendChild(item);
        });
        list.classList.toggle('d-none', !images.length);
        $q('[data-ticket-image-add]').classList.toggle('d-none', images.length >= MAX_IMAGES);
    }

    function removeImage(i) {
        var im = images.splice(i, 1)[0];
        if (im) URL.revokeObjectURL(im.url);
        renderImages();
        var next = $q('[data-image-remove="' + Math.min(i, images.length - 1) + '"]') || $q('[data-ticket-image-add]');
        if (next) next.focus();
    }

    function editImage(i) {
        var im = images[i];
        if (!im) return;
        markUp(im.blob, function (edited) {
            URL.revokeObjectURL(im.url);
            im.blob = edited;
            im.url = URL.createObjectURL(edited);
            renderImages();
        }, function () { return $q('.btn[data-image-edit="' + i + '"]'); });
    }

    function renderErrors() {
        var list = $q('[data-ticket-error-list]');
        list.innerHTML = '';
        errors.forEach(function (e) {
            var li = document.createElement('li');
            li.textContent = e.kind + ': ' + e.message;
            list.appendChild(li);
        });
        $q('[data-ticket-error-box]').classList.toggle('d-none', !errors.length);
    }

    // A Bootstrap modal / offcanvas keeps focus inside itself; pause that while the drawer is open over it.
    function pauseFocusTraps() {
        if (!window.bootstrap) return;
        document.querySelectorAll('.modal.show, .offcanvas.show').forEach(function (el) {
            var inst = (bootstrap.Modal && bootstrap.Modal.getInstance(el)) || (bootstrap.Offcanvas && bootstrap.Offcanvas.getInstance(el));
            if (inst && inst._focustrap && inst._focustrap._isActive) { inst._focustrap.deactivate(); pausedTraps.push(inst._focustrap); }
        });
    }
    function resumeFocusTraps() {
        pausedTraps.forEach(function (trap) { try { trap.activate(); } catch (e) { /* element gone */ } });
        pausedTraps = [];
    }

    // ---- "My tickets" tab: the user's tickets with status and support's reply (HTML from support-tickets.mine) ----
    function showTab(tab) {
        panel.querySelectorAll('[data-ticket-tab]').forEach(function (b) {
            var on = b.dataset.ticketTab === tab;
            b.classList.toggle('is-active', on);
            b.setAttribute('aria-selected', on ? 'true' : 'false');
        });
        panel.querySelectorAll('[data-ticket-pane]').forEach(function (el) { el.classList.toggle('d-none', el.dataset.ticketPane !== tab); });
        if (tab === 'mine') loadMine(panel.dataset.mineUrl);
        else setTimeout(function () { $q('#supportTicketTitle').focus(); }, 50);
    }

    /** Loads the list or one ticket into the My tickets pane, then focuses its first button (keyboard users). */
    function loadMine(url) {
        var box = $q('[data-ticket-mine]');
        box.innerHTML = '<div class="text-center text-muted py-5"><span class="spinner-border spinner-border-sm"></span> ' + t('loading') + '</div>';
        fetch(url, {headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html'}, credentials: 'same-origin'})
            .then(function (res) { if (!res.ok) throw new Error(res.status); return res.text(); })
            .then(function (html) {
                box.innerHTML = html;
                $q('[data-ticket-pane="mine"]').scrollTop = 0;
                var first = box.querySelector('button');
                if (first) first.focus();
            })
            .catch(function () { box.innerHTML = '<div class="text-danger small py-3">' + t('loadFailed') + '</div>'; });
    }

    function open(tab) {
        tab = tab === 'mine' ? 'mine' : 'new';
        if (!panel) return;
        if (panel.classList.contains('is-open')) { showTab(tab); return; }
        lastFocus = document.activeElement;
        pauseFocusTraps();
        // the slide is switched on at the first open, never during page load (see the CSS)
        if (!panel.classList.contains('st-anim')) { panel.classList.add('st-anim'); void panel.offsetWidth; }
        panel.classList.add('is-open');
        panel.setAttribute('aria-hidden', 'false');
        if (tab === 'new') {
            $q('#supportTicketUrl').value = location.href;
            $q('[data-ticket-message]').textContent = '';
            renderErrors();
            copyUrl();
            if (errors.length) {
                $q('#supportTicketIssue').checked = true;
                if (!shotBlob) takeScreenshot();
            }
        }
        showTab(tab);
    }

    function close() {
        if (!panel.classList.contains('is-open')) return;
        panel.classList.remove('is-open');
        panel.setAttribute('aria-hidden', 'true');
        resumeFocusTraps();
        if (lastFocus && lastFocus.focus) lastFocus.focus();
    }

    function reset() {
        form.reset();
        setShot(null);
        images.forEach(function (im) { URL.revokeObjectURL(im.url); });
        images = [];
        renderImages();
        $q('[data-ticket-images-status]').textContent = '';
        setNote('');
        errors.length = 0; // reported: a new ticket starts clean
    }

    function submit(e) {
        if (e) e.preventDefault();
        var title = $q('#supportTicketTitle'), desc = $q('#supportTicketDescription'), msg = $q('[data-ticket-message]');
        if (!title.value.trim() || !desc.value.trim()) {
            msg.textContent = t('required');
            (title.value.trim() ? desc : title).focus();
            return;
        }
        var btn = $q('[data-ticket-submit]');
        btn.disabled = true;
        msg.textContent = '';
        var label = btn.innerHTML;
        btn.textContent = t('sending');
        // a screenshot still being taken goes with the ticket
        Promise.resolve(capturing).then(function () { send(btn, label, title, desc, msg); });
    }

    function send(btn, label, title, desc, msg) {
        var fd = new FormData();
        fd.append('type', form.querySelector('input[name="type"]:checked').value);
        fd.append('title', title.value.trim());
        fd.append('description', desc.value.trim());
        fd.append('page_url', $q('#supportTicketUrl').value.trim());
        fd.append('page_title', document.title);
        fd.append('errors', JSON.stringify(errors));
        if (shotBlob) fd.append('screenshot', shotBlob, 'screenshot.jpg');
        images.forEach(function (im, i) { fd.append('images[]', im.blob, 'image-' + (i + 1) + '.' + ((im.blob.type || '').split('/')[1] || 'jpg')); });

        fetch(panel.dataset.url, {
            method: 'POST',
            headers: {'X-CSRF-TOKEN': panel.dataset.csrf, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
            body: fd,
            credentials: 'same-origin'
        }).then(function (res) {
            return res.json().catch(function () { return {}; }).then(function (data) { return {ok: res.ok, data: data}; });
        }).then(function (r) {
            if (!r.ok || !r.data.success) {
                var first = r.data.errors ? Object.values(r.data.errors)[0] : null;
                msg.textContent = (first && first[0]) || r.data.message || t('failed');
                return;
            }
            close();
            reset();
            // toastr shows HTML: the link reopens the drawer on My tickets
            var link = '<br><a href="#" class="fw-semibold text-white text-decoration-underline" data-ticket-open-mine>' + t('viewMine') + '</a>';
            if (window.toastr) toastr.success(String(r.data.message).replace(/</g, '&lt;') + link, String(r.data.greeting || '').replace(/</g, '&lt;'), {timeOut: 8000});
            else alert((r.data.greeting ? r.data.greeting + '\n' : '') + r.data.message);
        }).catch(function () {
            msg.textContent = t('failed');
        }).finally(function () {
            btn.disabled = false;
            btn.innerHTML = label;
        });
    }

    function init() {
        wrapLibraries();
        panel = document.getElementById('supportTicketPanel');
        if (!panel) return;
        form = document.getElementById('supportTicketForm');
        try { i18n = JSON.parse(panel.dataset.i18n || '{}'); } catch (e) { i18n = {}; }
        if (panel.dataset.errorPage) addError('Page', panel.dataset.errorPage);

        document.addEventListener('click', function (e) {
            var trigger = e.target.closest('[data-support-ticket]');
            if (trigger) { e.preventDefault(); e.stopPropagation(); panel.classList.contains('is-open') ? close() : open(); }
            else if (e.target.closest('[data-ticket-open-mine]')) { e.preventDefault(); open('mine'); }
        });
        panel.addEventListener('click', function (e) {
            if (e.target.closest('[data-ticket-close]')) close();
            else if (e.target.closest('[data-ticket-tab]')) showTab(e.target.closest('[data-ticket-tab]').dataset.ticketTab);
            else if (e.target.closest('[data-ticket-view]')) loadMine(e.target.closest('[data-ticket-view]').dataset.ticketView);
            else if (e.target.closest('[data-ticket-back]')) loadMine(panel.dataset.mineUrl);
            else if (e.target.closest('[data-ticket-copy]')) copyUrl();
            else if (e.target.closest('[data-ticket-shot-remove]')) setShot(null);
            else if (e.target.closest('[data-ticket-shot-add]')) takeScreenshot();
            else if (e.target.closest('[data-ticket-shot-edit]')) editShot();
            else if (e.target.closest('[data-image-edit]')) editImage(+e.target.closest('[data-image-edit]').dataset.imageEdit);
            else if (e.target.closest('[data-image-remove]')) removeImage(+e.target.closest('[data-image-remove]').dataset.imageRemove);
            else if (e.target.closest('[data-ticket-image-add]')) $q('[data-ticket-image-input]').click();
        });
        // Alt+T from anywhere, also inside a modal or while typing (keyboard-only staff)
        document.addEventListener('keydown', function (e) {
            if (e.altKey && !e.ctrlKey && !e.metaKey && !e.shiftKey && e.code === 'KeyT') {
                if (window.FKScreenshotEditor && FKScreenshotEditor.isOpen()) return;
                e.preventDefault();
                e.stopPropagation();
                panel.classList.contains('is-open') ? close() : open();
            }
        }, true);
        $q('[data-ticket-image-input]').addEventListener('change', function () { addImages(this.files); this.value = ''; });
        // an image pasted (Ctrl+V) or dropped anywhere on the drawer is added too
        panel.addEventListener('paste', function (e) {
            var files = Array.prototype.map.call((e.clipboardData && e.clipboardData.items) || [], function (it) { return it.kind === 'file' ? it.getAsFile() : null; })
                .filter(function (f) { return f && /^image\//.test(f.type); });
            if (files.length) { e.preventDefault(); addImages(files); }
        });
        panel.addEventListener('dragover', function (e) {
            if (e.dataTransfer && Array.prototype.indexOf.call(e.dataTransfer.types || [], 'Files') !== -1) { e.preventDefault(); panel.classList.add('is-drop'); }
        });
        panel.addEventListener('dragleave', function (e) { if (!panel.contains(e.relatedTarget)) panel.classList.remove('is-drop'); });
        panel.addEventListener('drop', function (e) {
            panel.classList.remove('is-drop');
            if (e.dataTransfer && e.dataTransfer.files.length) { e.preventDefault(); addImages(e.dataTransfer.files); }
        });
        form.addEventListener('submit', submit);
        panel.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') { e.stopPropagation(); close(); }
            else if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) { e.preventDefault(); if (!$q('[data-ticket-pane="new"]').classList.contains('d-none')) submit(); }
            else if (e.key === 'Enter' && e.target.id === 'supportTicketUrl') { e.preventDefault(); e.stopPropagation(); $q('#supportTicketTitle').focus(); }
            else if (e.key === 'Enter' && e.target.id === 'supportTicketTitle') { e.preventDefault(); e.stopPropagation(); $q('#supportTicketDescription').focus(); }
        });
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();

    window.FKSupportTicket = {open: function (tab) { panel && open(tab); }, close: function () { panel && close(); }};
})();
