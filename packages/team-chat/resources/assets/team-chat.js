/* Team chat panel (markup: resources/views/panel.blade.php). Plain JavaScript, no library needed.
   - [data-team-chat-open] or Alt+C opens / closes the panel; [data-team-chat-badge] elements show the unread total.
   - Home view: Inbox (chats, unread first by time) and People (colleagues, online first). Chat view: messages + composer.
   - Checks for news every few seconds (faster while the panel is open, slower when the browser tab is in the background):
     the unread total, new messages for pop-ups, and the open chat's new messages and read mark.
   - Files: paperclip / Alt+U, paste or drop (checked here first: size, type, SVG; the server checks again). Voice clips: mic / Alt+V,
     Enter stops and sends, Esc cancels. "#" + a number links an app record (job, invoice ...), sent as doc {type, id}.
   - Keyboard: Alt+C toggle, Esc back / close, Up/Down move through lists, Enter opens / sends, Shift+Enter new line. */
(function () {
    'use strict';

    var panel, T = {}, base, csrf, me, polls, maxLen, uploadKb, allowed = [], blocked = [], voiceMax;
    var state = {view: 'home', tab: 'inbox', conv: null, lastId: 0, firstId: 0, readUpto: 0, since: 0, unread: 0, loadingOlder: false};
    var timer = null, polling = false, stopped = false, searchTimer = null, notifyAsked = false;
    var pendingDoc = null, picker = {items: [], index: 0, timer: null, token: null}, rec = null, player = null;

    function t(key, rep) {
        var s = T[key] || key;
        if (rep) Object.keys(rep).forEach(function (k) { s = s.split(':' + k).join(rep[k]); });
        return s;
    }
    function $(sel, root) { return (root || panel).querySelector(sel); }
    function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }
    function linkify(html) {
        return html.replace(/\bhttps?:\/\/[^\s<]+[^\s<.,;:!?)\]'"]/g, function (u) { return '<a href="' + u + '" target="_blank" rel="noopener noreferrer">' + u + '</a>'; });
    }

    function api(method, path, body) {
        var opts = {method: method, credentials: 'same-origin', headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}};
        if (method !== 'GET') {
            opts.headers['Content-Type'] = 'application/json';
            opts.headers['X-CSRF-TOKEN'] = csrf;
            opts.body = JSON.stringify(body || {});
        }
        return fetch(base + path, opts).then(function (r) {
            if (r.status === 401 || r.status === 419) { stopped = true; throw {status: r.status}; }
            return r.json().catch(function () { return {}; }).then(function (data) {
                if (!r.ok) throw {status: r.status, data: data};
                return data;
            });
        });
    }

    // ---- time -------------------------------------------------------------------------------------
    var lang = document.documentElement.lang || 'en';
    function fmt(iso, opts) { try { return new Intl.DateTimeFormat(lang, opts).format(new Date(iso)); } catch (e) { return ''; } }
    function sameDay(a, b) { return a.toDateString() === b.toDateString(); }
    function shortWhen(iso) {
        if (!iso) return '';
        var d = new Date(iso), now = new Date(), y = new Date(); y.setDate(now.getDate() - 1);
        if (sameDay(d, now)) return fmt(iso, {hour: '2-digit', minute: '2-digit'});
        if (sameDay(d, y)) return t('Yesterday');
        if (now - d < 6 * 864e5) return fmt(iso, {weekday: 'short'});
        return fmt(iso, {day: 'numeric', month: 'short'});
    }
    function dayLabel(iso) {
        var d = new Date(iso), now = new Date(), y = new Date(); y.setDate(now.getDate() - 1);
        if (sameDay(d, now)) return t('Today');
        if (sameDay(d, y)) return t('Yesterday');
        return fmt(iso, {weekday: 'long', day: 'numeric', month: 'long', year: d.getFullYear() === now.getFullYear() ? undefined : 'numeric'});
    }

    function avatar(p, cls) {
        p = p || {};
        var inner = p.photo ? '<img src="' + esc(p.photo) + '" alt="">' : esc(p.initials || '?');
        return '<span class="tc-ava' + (p.online ? ' tc-on' : '') + (cls ? ' ' + cls : '') + '" style="background:' + colour(p.id || 0) + '" aria-hidden="true">' + inner + '</span>';
    }
    function colour(id) {
        var c = ['#0ea5e9', '#ec4899', '#f59e0b', '#10b981', '#8b5cf6', '#64748b', '#14b8a6', '#ef4444', '#6366f1', '#84cc16'];
        return c[Math.abs(id) % c.length];
    }

    // ---- open / close -----------------------------------------------------------------------------
    function isOpen() { return panel && !panel.hidden; }
    function open(conversationId) {
        if (!panel) return;
        panel.hidden = false;
        document.querySelectorAll('[data-team-chat-open]').forEach(function (b) { b.setAttribute('aria-expanded', 'true'); b.classList.add('tc-active'); });
        showAlertsBar();
        if (conversationId) openConversation(conversationId);
        else if (state.view === 'chat' && state.conv) { focusComposer(); markRead(); }
        else { showHome(); }
        schedule(0);
    }
    function close() {
        if (!panel) return;
        panel.hidden = true;
        document.querySelectorAll('[data-team-chat-open]').forEach(function (b) { b.setAttribute('aria-expanded', 'false'); b.classList.remove('tc-active'); });
        var opener = document.querySelector('[data-team-chat-open]');
        if (opener && panel.contains(document.activeElement)) opener.focus();
        schedule();
    }
    function toggle() { isOpen() ? close() : open(); }

    // ---- home: inbox / people ---------------------------------------------------------------------
    function showHome(tab) {
        state.view = 'home'; state.conv = null;
        if (tab) state.tab = tab;
        $('[data-tc-view="home"]').hidden = false;
        $('[data-tc-view="chat"]').hidden = true;
        panel.querySelectorAll('[data-tc-tab]').forEach(function (b) {
            var on = b.getAttribute('data-tc-tab') === state.tab;
            b.classList.toggle('active', on); b.setAttribute('aria-selected', on ? 'true' : 'false');
        });
        var s = $('[data-tc-search]');
        s.placeholder = state.tab === 'people' ? t('Search people') : t('Search people or messages');
        s.setAttribute('aria-label', s.placeholder);
        loadList();
        setTimeout(function () { s.focus(); }, 0);
    }

    var lastListAt = 0;
    function loadList() {
        lastListAt = Date.now();
        var list = $('[data-tc-list]'), q = $('[data-tc-search]').value.trim(), tab = state.tab;
        if (!list.children.length) list.innerHTML = '<div class="tc-empty">' + esc(t('Loading...')) + '</div>';
        return api('GET', '/' + tab + (q ? '?q=' + encodeURIComponent(q) : '')).then(function (data) {
            if (state.view !== 'home' || state.tab !== tab) return;
            tab === 'people' ? renderPeople(data.items || [], q) : renderInbox(data.items || [], q);
        }).catch(function () { list.innerHTML = '<div class="tc-empty">' + esc(t('Could not load. Please try again.')) + '</div>'; });
    }

    function renderInbox(items, q) {
        var list = $('[data-tc-list]');
        list.setAttribute('aria-label', t('Inbox'));
        if (!items.length) { list.innerHTML = '<div class="tc-empty">' + esc(q ? t('No messages match.') : t('No chats yet. Start one from People.')) + '</div>'; return; }
        var unread = items.filter(function (i) { return i.unread > 0; }), rest = items.filter(function (i) { return !i.unread; });
        var html = '';
        if (unread.length && rest.length) html += '<div class="tc-sec">' + esc(t(':n unread', {n: unread.length})) + '</div>';
        unread.concat(rest).forEach(function (i, n) {
            if (n === unread.length && unread.length) html += '<div class="tc-sec">' + esc(t('Inbox')) + '</div>';
            var last = i.last ? (i.last.mine ? t('You') + ': ' : '') + i.last.text : '';
            html += '<button type="button" class="tc-item' + (i.unread ? ' tc-unread' : '') + '" role="option" data-tc-conv="' + i.id + '">' +
                avatar(i.person || {id: i.id, initials: (i.title || '?').slice(0, 1)}) +
                '<span class="tc-item-main"><span class="tc-item-top"><span>' + esc(i.title) + '</span><small>' + esc(shortWhen(i.at)) + '</small></span>' +
                '<span class="tc-item-sub"><span>' + esc(last) + '</span>' + (i.unread ? '<b class="tc-count">' + (i.unread > 99 ? '99+' : i.unread) + '</b>' : '') + '</span></span></button>';
        });
        list.innerHTML = html;
    }

    function renderPeople(items, q) {
        var list = $('[data-tc-list]');
        list.setAttribute('aria-label', t('People'));
        if (!items.length) { list.innerHTML = '<div class="tc-empty">' + esc(t('No one found.')) + '</div>'; return; }
        var online = items.filter(function (p) { return p.online; }).length;
        var on = $('[data-tc-online]');
        if (!q && on) on.textContent = online ? '· ' + t(':n online', {n: online}) : '';
        list.innerHTML = items.map(function (p) {
            return '<button type="button" class="tc-item" role="option" data-tc-person="' + p.id + '"' + (p.conversation_id ? ' data-tc-conv="' + p.conversation_id + '"' : '') + '>' +
                avatar(p) + '<span class="tc-item-main"><span class="tc-item-top"><span>' + esc(p.name) + '</span><small>' + esc(p.online ? t('Active now') : '') + '</small></span>' +
                '<span class="tc-item-sub"><span>' + esc(p.subtitle || '') + '</span></span></span></button>';
        }).join('');
    }

    // ---- chat -------------------------------------------------------------------------------------
    function openConversation(id) {
        state.view = 'chat'; state.conv = {id: id}; state.lastId = 0; state.firstId = 0; state.readUpto = 0; lastMarked = 0;
        $('[data-tc-view="home"]').hidden = true;
        $('[data-tc-view="chat"]').hidden = false;
        $('[data-tc-msgs]').innerHTML = '<div class="tc-hello">' + esc(t('Loading...')) + '</div>';
        $('[data-tc-chat-name]').textContent = '';
        $('[data-tc-chat-status]').textContent = '';
        $('[data-tc-chat-ava]').outerHTML = '<span class="tc-ava" data-tc-chat-ava></span>';
        hideError(); setDoc(null); closePicker();
        if (rec) stopRecording(false);
        focusComposer();
        return api('GET', '/conversations/' + id).then(function (data) {
            if (!state.conv || state.conv.id !== id) return;
            setHeader(data.conversation);
            $('[data-tc-msgs]').innerHTML = '';
            renderMessages(data.messages || [], 'replace');
            markRead();
        }).catch(function () {
            $('[data-tc-msgs]').innerHTML = '<div class="tc-hello">' + esc(t('Could not load. Please try again.')) + '</div>';
        });
    }

    function startWith(personId) {
        return api('POST', '/direct/' + personId).then(function (data) { openConversation(data.conversation.id); })
            .catch(function () { showError(t('Could not load. Please try again.')); });
    }

    function setHeader(c) {
        state.conv = c; state.readUpto = c.read_upto || 0;
        var p = c.person || {id: c.id, initials: (c.title || '?').slice(0, 1)};
        $('[data-tc-chat-ava]').outerHTML = avatar(p).replace('class="tc-ava', 'data-tc-chat-ava class="tc-ava');
        $('[data-tc-chat-name]').textContent = c.title;
        var st = $('[data-tc-chat-status]');
        st.textContent = c.person ? (c.person.online ? t('Active now') : t('Offline')) + (c.person.subtitle ? ' · ' + c.person.subtitle : '') : '';
        st.classList.toggle('tc-online', !!(c.person && c.person.online));
    }

    function size(bytes) { return bytes >= 1048576 ? (bytes / 1048576).toFixed(1).replace(/\.0$/, '') + ' MB' : Math.max(1, Math.round(bytes / 1024)) + ' KB'; }
    function clock(sec) { sec = Math.max(0, Math.round(sec || 0)); return Math.floor(sec / 60) + ':' + ('0' + sec % 60).slice(-2); }
    function fileIcon(f) {
        var n = (f.name || '').toLowerCase(), ext = n.split('.').pop();
        if (ext === 'pdf') return ['bi-file-earmark-pdf', '#ef4444'];
        if (/^(xls|xlsx|csv)$/.test(ext)) return ['bi-file-earmark-excel', '#16a34a'];
        if (/^(doc|docx)$/.test(ext)) return ['bi-file-earmark-word', '#2563eb'];
        if ((f.mime || '').indexOf('audio/') === 0) return ['bi-file-earmark-music', '#8b5cf6'];
        return ['bi-file-earmark', '#64748b'];
    }

    function kindOf(f) {
        var ext = (f.name || '').toLowerCase().split('.').pop();
        if (f.image) return 'image';
        if (f.mime === 'application/pdf' || ext === 'pdf') return 'pdf';
        if (/^(txt|csv)$/.test(ext) || (f.mime || '').indexOf('text/') === 0) return 'text';
        return 'other';
    }

    // ---- previews ---------------------------------------------------------------------------------
    var pdfjsUrl = '', pdfjsPromise = null;
    function pdfjs() {
        if (window.pdfjsLib) return Promise.resolve(window.pdfjsLib);
        if (!pdfjsUrl) return Promise.reject();
        return pdfjsPromise = pdfjsPromise || new Promise(function (resolve, reject) {
            var sc = document.createElement('script');
            sc.src = pdfjsUrl; sc.async = true;
            sc.onload = function () {
                if (!window.pdfjsLib) return reject();
                window.pdfjsLib.GlobalWorkerOptions.workerSrc = pdfjsUrl.replace(/pdf(\.min)?\.js$/, 'pdf.worker$1.js');
                resolve(window.pdfjsLib);
            };
            sc.onerror = reject;
            document.head.appendChild(sc);
        });
    }
    function renderPdfPage(pdf, n, width) {
        return pdf.getPage(n).then(function (page) {
            var v1 = page.getViewport({scale: 1}), scale = width / v1.width, vp = page.getViewport({scale: scale * (window.devicePixelRatio || 1)});
            var c = document.createElement('canvas');
            c.width = vp.width; c.height = vp.height; c.style.width = width + 'px';
            return page.render({canvasContext: c.getContext('2d'), viewport: vp}).promise.then(function () { return c; });
        });
    }
    /** First-page pictures for PDFs and the first lines of text files in the bubbles that just appeared. */
    function fillPreviews(root) {
        root.querySelectorAll('[data-tc-pdf-thumb]:not([data-done])').forEach(function (el) {
            el.setAttribute('data-done', '1');
            pdfjs().then(function (lib) { return lib.getDocument({url: el.getAttribute('data-tc-pdf-thumb'), withCredentials: true}).promise; })
                .then(function (pdf) { return renderPdfPage(pdf, 1, 220); })
                .then(function (c) { el.innerHTML = ''; el.appendChild(c); el.classList.add('tc-ready'); })
                .catch(function () {});
        });
        root.querySelectorAll('[data-tc-text-thumb]:not([data-done])').forEach(function (el) {
            el.setAttribute('data-done', '1');
            fetch(el.getAttribute('data-tc-text-thumb'), {credentials: 'same-origin', headers: {Range: 'bytes=0-1023'}})
                .then(function (r) { return r.ok ? r.text() : ''; })
                .then(function (txt) { el.textContent = txt.split(/\r?\n/).slice(0, 6).join('\n').slice(0, 400); if (!txt) el.remove(); })
                .catch(function () { el.remove(); });
        });
    }

    /** Full view over the page: picture, every PDF page (up to 30) or the text; Esc / the close button returns to the chat. */
    var viewerReturn = null;
    function openViewer(url, kind, name) {
        closeViewer();
        viewerReturn = document.activeElement;
        var v = document.createElement('div');
        v.className = 'tc-viewer'; v.setAttribute('role', 'dialog'); v.setAttribute('aria-modal', 'true'); v.setAttribute('aria-label', name); v.tabIndex = -1;
        v.innerHTML = '<div class="tc-viewer-bar"><span class="tc-viewer-name">' + esc(name) + '</span>' +
            '<a class="tc-viewer-btn" href="' + esc(url) + '?download=1" title="' + esc(t('Download')) + '"><i class="bi bi-download"></i></a>' +
            '<button type="button" class="tc-viewer-btn" data-tc-viewer-close title="' + esc(t('Close')) + ' (Esc)" aria-label="' + esc(t('Close')) + '"><i class="bi bi-x-lg"></i></button></div>' +
            '<div class="tc-viewer-body" data-tc-viewer-body><div class="tc-empty">' + esc(t('Loading...')) + '</div></div>';
        document.body.appendChild(v);
        v.addEventListener('click', function (e) { if (e.target.closest('[data-tc-viewer-close]') || e.target === v) closeViewer(); });
        v.addEventListener('keydown', function (e) { if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); closeViewer(); } });
        v.focus();
        var body = v.querySelector('[data-tc-viewer-body]');
        if (kind === 'image') {
            body.innerHTML = '<img src="' + esc(url) + '" alt="' + esc(name) + '">';
        } else if (kind === 'pdf') {
            pdfjs().then(function (lib) { return lib.getDocument({url: url, withCredentials: true}).promise; }).then(function (pdf) {
                body.innerHTML = '';
                var pages = Math.min(pdf.numPages, 30), width = Math.min(900, window.innerWidth - 48), chain = Promise.resolve();
                for (var n = 1; n <= pages; n++) (function (n) {
                    chain = chain.then(function () { return renderPdfPage(pdf, n, width); }).then(function (c) {
                        c.setAttribute('aria-label', t('Page :n', {n: n})); c.className = 'tc-viewer-page'; body.appendChild(c);
                    });
                })(n);
                if (pdf.numPages > pages) chain.then(function () { body.insertAdjacentHTML('beforeend', '<div class="tc-viewer-note">' + esc(t('Showing the first :n pages.', {n: pages})) + '</div>'); });
            }).catch(function () { body.innerHTML = '<div class="tc-viewer-note">' + esc(t('Could not load. Please try again.')) + '</div>'; });
        } else if (kind === 'text') {
            fetch(url, {credentials: 'same-origin'}).then(function (r) { return r.text(); })
                .then(function (txt) { body.innerHTML = '<pre class="tc-viewer-text"></pre>'; body.firstChild.textContent = txt.slice(0, 200000); })
                .catch(function () { body.innerHTML = '<div class="tc-viewer-note">' + esc(t('Could not load. Please try again.')) + '</div>'; });
        } else {
            body.innerHTML = '<div class="tc-viewer-note">' + esc(t('No preview for this file type. Download it to open.')) + '</div>';
        }
    }
    function closeViewer() {
        var v = document.querySelector('.tc-viewer');
        if (!v) return;
        v.remove();
        if (viewerReturn && document.contains(viewerReturn)) viewerReturn.focus();
        viewerReturn = null;
    }

    function docHtml(d) {
        if (!d) return '';
        if (d.missing) return '<span class="tc-doc tc-missing"><i class="bi bi-file-earmark-lock"></i><span class="tc-doc-main"><span class="tc-doc-no">' + esc(d.no) + '</span><span class="tc-doc-sub">' + esc(t('Document not available')) + '</span></span></span>';
        return '<a class="tc-doc" href="' + esc(d.url) + '" target="_blank" rel="noopener"><i class="bi ' + esc(d.icon || 'bi-file-earmark') + '"></i><span class="tc-doc-main">' +
            '<span class="tc-doc-no">' + esc(d.label) + ' ' + esc(d.no) + '</span><span class="tc-doc-sub">' + esc(d.sub || '') + '</span></span><i class="bi bi-box-arrow-up-right"></i></a>';
    }

    function fileHtml(m) {
        var f = m.file;
        if (m.type === 'voice' || (f.mime || '').indexOf('audio/') === 0) {
            return '<span class="tc-voice" data-tc-voice="' + esc(f.url) + '" data-tc-dur="' + (f.duration || 0) + '"><button type="button" class="tc-play" data-tc-play title="' + esc(t('Play')) +
                '" aria-label="' + esc(t('Play')) + ' ' + esc(t('Voice clip')) + '"><i class="bi bi-play-fill"></i></button><span class="tc-track" data-tc-track><i></i></span><small data-tc-time>' + clock(f.duration) + '</small></span>';
        }
        var attrs = ' data-tc-view-file="' + esc(f.url) + '" data-tc-kind="' + kindOf(f) + '" data-tc-name="' + esc(f.name) + '"';
        if (f.image) return '<button type="button" class="tc-thumb"' + attrs + ' title="' + esc(t('Preview')) + '"><img class="tc-img" src="' + esc(f.url) + '" alt="' + esc(f.name) + '" loading="lazy"></button>';
        var ic = fileIcon(f), kind = kindOf(f);
        var preview = kind === 'pdf' && pdfjsUrl ? '<span class="tc-pdf-thumb" data-tc-pdf-thumb="' + esc(f.url) + '"><i class="bi bi-file-earmark-pdf"></i></span>'
            : (kind === 'text' ? '<span class="tc-text-thumb" data-tc-text-thumb="' + esc(f.url) + '"></span>' : '');
        return '<span class="tc-file-card">' + (preview ? '<button type="button" class="tc-thumb tc-thumb-doc"' + attrs + ' title="' + esc(t('Preview')) + '">' + preview + '</button>' : '') +
            '<span class="tc-file"><span class="tc-file-ic" style="background:' + ic[1] + '"><i class="bi ' + ic[0] + '"></i></span>' +
            '<button type="button" class="tc-file-main"' + attrs + ' title="' + esc(t('Preview')) + '"><span class="tc-file-name">' + esc(f.name) + '</span><span class="tc-file-size">' + esc(size(f.size)) + '</span></button>' +
            '<a class="tc-dl" href="' + esc(f.url) + '?download=1" title="' + esc(t('Download')) + '" aria-label="' + esc(t('Download')) + ' ' + esc(f.name) + '"><i class="bi bi-download"></i></a></span></span>';
    }

    function messageHtml(m) {
        var media = !!(m.file && m.file.image);
        var cls = 'tc-b ' + (m.mine ? 'tc-out' : 'tc-in') + (m.deleted ? ' tc-deleted' : '') + (media ? ' tc-media' : '');
        var parts = '';
        if (m.deleted) parts = esc(t('Message deleted'));
        else {
            if (m.doc) parts += docHtml(m.doc);
            if (m.file) parts += fileHtml(m);
            if (m.body) parts += (parts ? '<span class="tc-cap">' : '') + linkify(esc(m.body)) + (parts ? '</span>' : '');
        }
        var tick = '';
        if (m.mine) {
            var read = m.id <= state.readUpto;
            tick = '<i class="bi ' + (read ? 'bi-check2-all tc-read' : 'bi-check2') + '" data-tc-tick title="' + esc(read ? t('Read') : t('Sent')) + '"></i>';
        }
        return '<div class="' + cls + '" data-tc-msg="' + m.id + '" data-tc-at="' + esc(m.at) + '">' + parts +
            '<span class="tc-meta">' + esc(fmt(m.at, {hour: '2-digit', minute: '2-digit'})) + tick + '</span></div>';
    }

    /** mode: replace (first page), append (new), prepend (older page) */
    function renderMessages(msgs, mode) {
        var box = $('[data-tc-msgs]');
        if (mode === 'replace' && !msgs.length) {
            box.innerHTML = '<div class="tc-hello">' + esc(t('Say hello to :name.', {name: state.conv.title || ''})) + '</div>';
            return;
        }
        if (!msgs.length) return;
        var hello = box.querySelector('.tc-hello');
        if (hello) hello.remove();

        if (mode === 'append') msgs = msgs.filter(function (m) { return m.id > state.lastId; });
        if (!msgs.length) return;
        var prevAt = mode === 'append' ? lastAt(box) : null, html = '';
        msgs.forEach(function (m) {
            if (!prevAt || !sameDay(new Date(prevAt), new Date(m.at))) html += '<div class="tc-day">' + esc(dayLabel(m.at)) + '</div>';
            prevAt = m.at;
            html += messageHtml(m);
        });

        var nearBottom = box.scrollHeight - box.scrollTop - box.clientHeight < 80;
        if (mode === 'prepend') {
            var oldHeight = box.scrollHeight, more = box.querySelector('.tc-more');
            if (more) more.remove();
            // the first day label of the old top is repeated by the new page: drop it
            var firstDay = box.querySelector('.tc-day');
            if (firstDay && firstDay.textContent === dayLabel(msgs[msgs.length - 1].at)) firstDay.remove();
            box.insertAdjacentHTML('afterbegin', html);
            box.scrollTop = box.scrollHeight - oldHeight;
        } else {
            box.insertAdjacentHTML('beforeend', html);
            if (mode === 'replace' || nearBottom || msgs[msgs.length - 1].mine) box.scrollTop = box.scrollHeight;
        }

        fillPreviews(box);
        state.lastId = Math.max(state.lastId, msgs[msgs.length - 1].id);
        if (!state.firstId || msgs[0].id < state.firstId) state.firstId = msgs[0].id;
        if ((mode === 'replace' || mode === 'prepend') && msgs.length >= 30 && !box.querySelector('.tc-more')) {
            box.insertAdjacentHTML('afterbegin', '<button type="button" class="tc-more" data-tc-more>' + esc(t('Earlier messages')) + '</button>');
        }
    }
    function lastAt(box) { var all = box.querySelectorAll('[data-tc-at]'); return all.length ? all[all.length - 1].getAttribute('data-tc-at') : null; }

    function loadOlder() {
        if (!state.conv || state.loadingOlder || !state.firstId) return;
        state.loadingOlder = true;
        var id = state.conv.id;
        api('GET', '/conversations/' + id + '?before=' + state.firstId).then(function (data) {
            if (state.conv && state.conv.id === id) renderMessages(data.messages || [], 'prepend');
        }).catch(function () {}).then(function () { state.loadingOlder = false; });
    }

    function updateTicks() {
        panel.querySelectorAll('.tc-out[data-tc-msg]').forEach(function (el) {
            var read = +el.getAttribute('data-tc-msg') <= state.readUpto, i = el.querySelector('[data-tc-tick]');
            if (i && read && !i.classList.contains('tc-read')) { i.className = 'bi bi-check2-all tc-read'; i.title = t('Read'); }
        });
    }

    var lastMarked = 0;
    function markRead() {
        if (!state.conv || !state.lastId || !isOpen() || document.hidden || state.view !== 'chat') return;
        if (state.lastId <= lastMarked && lastMarked) return;
        lastMarked = state.lastId;
        api('POST', '/conversations/' + state.conv.id + '/read', {message_id: state.lastId}).then(function () { schedule(300); }).catch(function () {});
    }

    function send() {
        var input = $('[data-tc-input]'), btn = $('[data-tc-send]'), body = input.value.trim();
        if ((!body && !pendingDoc) || !state.conv || btn.disabled) return;
        btn.disabled = true; hideError(); closePicker();
        var payload = {body: body};
        if (pendingDoc) payload.doc = {type: pendingDoc.type, id: pendingDoc.id};
        api('POST', '/conversations/' + state.conv.id + '/messages', payload).then(function (data) {
            input.value = ''; autosize(); setDoc(null);
            renderMessages([data.message], 'append');
            lastMarked = state.lastId;
        }).catch(function (e) {
            var d = e && e.data, errs = d && d.errors;
            showError((errs && (errs.body || errs['doc.id'] || errs['doc.type'] || [])[0]) || (d && d.message) || t('Could not send. Please try again.'));
        }).then(function () { btn.disabled = false; input.focus(); });
    }

    // ---- files ------------------------------------------------------------------------------------
    function checkFile(f) {
        var name = f.name || 'file', ext = name.indexOf('.') > 0 ? name.split('.').pop().toLowerCase() : '';
        var parts = name.toLowerCase().split('.').slice(1);
        if (parts.some(function (p) { return blocked.indexOf(p) !== -1; }) || /svg/i.test(f.type || '')) return t('":name" was not uploaded. SVG, HTML, script and program files are not allowed.', {name: name});
        if (allowed.length && allowed.indexOf(ext) === -1) return t('":name" was not uploaded. Allowed file types: :types.', {name: name, types: allowed.join(', ')});
        if (f.size > uploadKb * 1024) return t('":name" is :size. Files must be :max or smaller.', {name: name, size: size(f.size), max: size(uploadKb * 1024)});
        return null;
    }

    function uploadFiles(list) {
        var files = Array.prototype.slice.call(list || []);
        if (!files.length || !state.conv) return;
        hideError();
        var errors = [], queue = files.filter(function (f) { var e = checkFile(f); if (e) errors.push(e); return !e; });
        if (errors.length) showError(errors.join('\n'));
        (function next() {
            var f = queue.shift();
            if (!f) return;
            var caption = '';
            if (!queue.length) { caption = $('[data-tc-input]').value.trim(); }
            upload(f, {body: caption}).then(function (ok) { if (ok && caption) { $('[data-tc-input]').value = ''; autosize(); } next(); });
        })();
    }

    /** Posts one file with XHR (for the progress line); resolves true when sent. */
    function upload(file, extra, name) {
        var convId = state.conv.id, info = $('[data-tc-info]'), label = name || file.name || t('Voice clip');
        return new Promise(function (resolve) {
            var fd = new FormData();
            fd.append('file', file, name || file.name);
            Object.keys(extra || {}).forEach(function (k) { if (extra[k] !== '' && extra[k] != null) fd.append(k, extra[k]); });
            var xhr = new XMLHttpRequest();
            xhr.open('POST', base + '/conversations/' + convId + '/files');
            xhr.setRequestHeader('Accept', 'application/json');
            xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
            xhr.setRequestHeader('X-CSRF-TOKEN', csrf);
            xhr.upload.onprogress = function (e) {
                if (e.lengthComputable) { info.hidden = false; info.textContent = t('Uploading :name... :p%', {name: label, p: Math.round(e.loaded / e.total * 100)}); }
            };
            xhr.onload = function () {
                info.hidden = true;
                var data = {};
                try { data = JSON.parse(xhr.responseText || '{}'); } catch (e) {}
                if (xhr.status >= 200 && xhr.status < 300 && data.message) {
                    if (state.conv && state.conv.id === convId) { renderMessages([data.message], 'append'); lastMarked = state.lastId; }
                    resolve(true);
                } else {
                    var errs = data.errors || {};
                    showError((errs.file || errs.body || errs.duration || [])[0] || data.message || t('Could not send. Please try again.'));
                    resolve(false);
                }
            };
            xhr.onerror = function () { info.hidden = true; showError(t('Could not send. Please try again.')); resolve(false); };
            xhr.send(fd);
        });
    }

    // ---- voice clips ------------------------------------------------------------------------------
    function recorderMime() {
        // MP4/AAC first: it plays everywhere (Safari / iPhone cannot play the WebM that Chrome records by default)
        var types = ['audio/mp4;codecs=mp4a.40.2', 'audio/mp4', 'audio/webm;codecs=opus', 'audio/webm', 'audio/ogg;codecs=opus'];
        for (var i = 0; i < types.length; i++) if (window.MediaRecorder && MediaRecorder.isTypeSupported && MediaRecorder.isTypeSupported(types[i])) return types[i];
        return '';
    }

    function startRecording() {
        if (rec || !state.conv) return;
        if (!navigator.mediaDevices || !window.MediaRecorder) { showError(t('This browser cannot record voice clips.')); return; }
        hideError();
        navigator.mediaDevices.getUserMedia({audio: true}).then(function (stream) {
            var mime = recorderMime(), mr = new MediaRecorder(stream, mime ? {mimeType: mime} : undefined);
            rec = {mr: mr, stream: stream, chunks: [], started: Date.now(), send: false, tick: null, mime: mr.mimeType || mime};
            mr.ondataavailable = function (e) { if (e.data && e.data.size) rec.chunks.push(e.data); };
            mr.onstop = finishRecording;
            mr.start(250);
            $('[data-tc-compose]').hidden = true;
            $('[data-tc-recorder]').hidden = false;
            $('[data-tc-rec-max]').textContent = t('max :t', {t: clock(voiceMax)});
            $('[data-tc-hint]').textContent = t('Enter stop & send · Esc cancel');
            $('[data-tc-rec-send]').focus();
            rec.tick = setInterval(function () {
                var sec = (Date.now() - rec.started) / 1000;
                $('[data-tc-rec-time]').textContent = clock(sec);
                if (sec >= voiceMax) stopRecording(true);
            }, 250);
        }).catch(function () { showError(t('Allow the microphone to record a voice clip.')); });
    }

    function stopRecording(send) {
        if (!rec) return;
        rec.send = send;
        clearInterval(rec.tick);
        if (rec.mr.state !== 'inactive') rec.mr.stop(); else finishRecording();
    }

    function finishRecording() {
        var r = rec;
        rec = null;
        if (!r) return;
        r.stream.getTracks().forEach(function (tr) { tr.stop(); });
        $('[data-tc-recorder]').hidden = true;
        $('[data-tc-compose]').hidden = false;
        $('[data-tc-hint]').textContent = t('Enter to send · # link a document · Alt+U file · Alt+V voice · Esc back');
        $('[data-tc-rec-time]').textContent = '0:00';
        focusComposer();
        var seconds = Math.max(1, Math.round((Date.now() - r.started) / 1000));
        if (!r.send || !r.chunks.length || !state.conv) return;
        var type = (r.mime || 'audio/webm').split(';')[0], ext = type.indexOf('ogg') !== -1 ? 'ogg' : (type.indexOf('mp4') !== -1 ? 'm4a' : 'webm');
        var blob = new Blob(r.chunks, {type: type});
        if (blob.size > uploadKb * 1024) { showError(t('":name" is :size. Files must be :max or smaller.', {name: t('Voice clip'), size: size(blob.size), max: size(uploadKb * 1024)})); return; }
        upload(blob, {voice: 1, duration: Math.min(seconds, voiceMax)}, 'voice.' + ext);
    }

    /** One player for all clips: play / pause, progress on the bar, click the bar to jump. */
    function togglePlay(box) {
        var url = box.getAttribute('data-tc-voice'), dur = +box.getAttribute('data-tc-dur') || 0;
        if (player && player.box === box) {
            player.audio.paused ? player.audio.play() : player.audio.pause();
            return;
        }
        if (player) { player.audio.pause(); resetPlayer(player.box); }
        var audio = new Audio(url);
        player = {audio: audio, box: box};
        var icon = box.querySelector('[data-tc-play] i'), bar = box.querySelector('[data-tc-track] i'), time = box.querySelector('[data-tc-time]');
        audio.addEventListener('play', function () { icon.className = 'bi bi-pause-fill'; });
        audio.addEventListener('pause', function () { icon.className = 'bi bi-play-fill'; });
        audio.addEventListener('timeupdate', function () {
            var total = isFinite(audio.duration) && audio.duration > 0 ? audio.duration : dur;
            bar.style.width = total ? Math.min(100, audio.currentTime / total * 100) + '%' : '0';
            time.textContent = clock(audio.currentTime);
        });
        audio.addEventListener('ended', function () { resetPlayer(box); player = null; });
        audio.addEventListener('error', function () { resetPlayer(box); player = null; showError(t('Could not play this voice clip.')); });
        audio.play().catch(function (e) { if (e && e.name !== 'AbortError') { resetPlayer(box); player = null; showError(t('Could not play this voice clip.')); } });
    }
    function resetPlayer(box) {
        box.querySelector('[data-tc-play] i').className = 'bi bi-play-fill';
        box.querySelector('[data-tc-track] i').style.width = '0';
        box.querySelector('[data-tc-time]').textContent = clock(+box.getAttribute('data-tc-dur'));
    }
    function seek(track, e) {
        var box = track.closest('[data-tc-voice]');
        if (!player || player.box !== box) return togglePlay(box);
        var r = track.getBoundingClientRect(), rtl = getComputedStyle(track).direction === 'rtl';
        var ratio = Math.min(1, Math.max(0, (rtl ? r.right - e.clientX : e.clientX - r.left) / r.width));
        var total = isFinite(player.audio.duration) && player.audio.duration > 0 ? player.audio.duration : +box.getAttribute('data-tc-dur');
        if (total) player.audio.currentTime = ratio * total;
    }

    // ---- # document links -------------------------------------------------------------------------
    function hashToken() {
        var i = $('[data-tc-input]'), before = i.value.slice(0, i.selectionStart || 0), m = before.match(/(^|\s)#([^\s#]{2,30})$/);
        return m ? {q: m[2], start: before.length - m[2].length - 1, end: before.length} : null;
    }
    function checkPicker() {
        var tok = hashToken();
        clearTimeout(picker.timer);
        if (!tok) return closePicker();
        picker.token = tok;
        picker.timer = setTimeout(function () {
            api('GET', '/documents?q=' + encodeURIComponent(tok.q)).then(function (d) {
                if (!picker.token || picker.token.q !== tok.q) return;
                picker.items = d.items || []; picker.index = 0; renderPicker();
            }).catch(function () {});
        }, 220);
    }
    function renderPicker() {
        var box = $('[data-tc-picker]');
        box.hidden = false;
        box.innerHTML = picker.items.length ? picker.items.map(function (d, n) {
            return '<button type="button" class="tc-pick' + (n === picker.index ? ' active' : '') + '" role="option" data-tc-pick="' + n + '" aria-selected="' + (n === picker.index) + '">' +
                '<i class="bi ' + esc(d.icon || 'bi-file-earmark') + '"></i><span class="tc-pick-main"><span class="tc-pick-no">' + esc(d.no) + '<small>' + esc(d.label) + '</small></span>' +
                '<span class="tc-pick-sub">' + esc(d.sub || '') + '</span></span></button>';
        }).join('') : '<div class="tc-empty" style="padding:14px">' + esc(t('No documents found.')) + '</div>';
        var act = box.querySelector('.tc-pick.active');
        if (act) act.scrollIntoView({block: 'nearest'});
    }
    function closePicker() { picker.items = []; picker.token = null; var b = $('[data-tc-picker]'); if (b) { b.hidden = true; b.innerHTML = ''; } }
    function pick(n) {
        var d = picker.items[n], tok = picker.token, i = $('[data-tc-input]');
        if (!d || !tok) return;
        i.value = (i.value.slice(0, tok.start) + i.value.slice(tok.end)).replace(/\s{2,}/g, ' ');
        i.setSelectionRange(tok.start, tok.start);
        setDoc(d); closePicker(); autosize(); i.focus();
    }
    function setDoc(d) {
        pendingDoc = d;
        var chip = $('[data-tc-doc-chip]');
        chip.hidden = !d;
        chip.innerHTML = d ? '<i class="bi ' + esc(d.icon || 'bi-file-earmark') + '"></i><span>' + esc(d.label + ' ' + d.no + (d.sub ? ' · ' + d.sub : '')) +
            '</span><button type="button" data-tc-doc-remove title="' + esc(t('Remove')) + '" aria-label="' + esc(t('Remove')) + '"><i class="bi bi-x-lg"></i></button>' : '';
    }

    function showError(msg) { var e = $('[data-tc-error]'); e.textContent = msg; e.hidden = false; }
    function hideError() { var e = $('[data-tc-error]'); e.hidden = true; e.textContent = ''; }
    function focusComposer() { setTimeout(function () { var i = $('[data-tc-input]'); if (i && isOpen()) i.focus(); }, 0); }
    function autosize() { var i = $('[data-tc-input]'); i.style.height = 'auto'; i.style.height = Math.min(i.scrollHeight, 120) + 'px'; }

    // ---- polling ----------------------------------------------------------------------------------
    function delay() { return 1000 * (document.hidden ? polls.hidden : (isOpen() ? polls.open : polls.closed)); }
    function schedule(ms) {
        clearTimeout(timer);
        if (stopped) return;
        timer = setTimeout(poll, ms == null ? delay() : ms);
    }
    function poll() {
        if (polling || stopped) return;
        polling = true;
        var openId = isOpen() && state.view === 'chat' && state.conv ? state.conv.id : 0;
        var q = '?since=' + state.since + (openId ? '&open=' + openId + '&after=' + state.lastId : '');
        api('GET', '/poll' + q).then(function (data) {
            setUnread(data.unread_total || 0);
            var incoming = data.incoming || [];
            state.since = Math.max(state.since, data.latest_id || 0);
            if (data.open && state.conv && data.open.id === state.conv.id) {
                renderMessages(data.open.messages || [], 'append');
                if (data.open.read_upto > state.readUpto) { state.readUpto = data.open.read_upto; updateTicks(); }
                if (data.open.online) setOnline(data.open.online);
                if ((data.open.messages || []).length) markRead();
            }
            incoming.forEach(function (m) {
                var watching = isOpen() && !document.hidden && state.view === 'chat' && state.conv && state.conv.id === m.conversation_id;
                if (!watching) notify(m);
            });
            // the list also refreshes now and then, so online dots and times stay current
            if (isOpen() && state.view === 'home' && !$('[data-tc-search]').value.trim() && (incoming.length || Date.now() - lastListAt > 20000)) loadList();
        }).catch(function () {}).then(function () { polling = false; schedule(); });
    }

    /** Updates the open chat's header when the other person comes online or leaves. */
    function setOnline(map) {
        var c = state.conv, p = c && c.person;
        if (!p || !(p.id in map) || !!map[p.id] === !!p.online) return;
        p.online = !!map[p.id];
        c.read_upto = state.readUpto;
        setHeader(c);
    }

    function setUnread(n) {
        state.unread = n;
        var label = n > 99 ? '99+' : String(n);
        document.querySelectorAll('[data-team-chat-badge]').forEach(function (b) {
            b.textContent = label; b.hidden = n === 0; b.classList.toggle('d-none', n === 0);
        });
        var c = $('[data-tc-inbox-count]');
        if (c) { c.textContent = label; c.hidden = n === 0; }
    }

    // ---- notifications ----------------------------------------------------------------------------
    function notify(m) {
        var text = m.preview || m.body || '', title = m.name + (m.group ? ' · ' + m.group : '');
        if (document.hidden && 'Notification' in window && Notification.permission === 'granted') {
            try {
                var n = new Notification(title, {body: text.slice(0, 140), tag: 'team-chat-' + m.conversation_id, lang: lang});
                n.onclick = function () { window.focus(); open(m.conversation_id); n.close(); };
            } catch (e) {}
        }
        var box = document.querySelector('[data-tc-toasts]');
        if (!box) return;
        var old = box.querySelector('[data-tc-toast="' + m.conversation_id + '"]');
        if (old) old.remove();
        var el = document.createElement('button');
        el.type = 'button'; el.className = 'tc-toast'; el.setAttribute('data-tc-toast', m.conversation_id);
        el.innerHTML = avatar({id: m.user_id, initials: m.initials}) + '<span class="tc-toast-main"><span class="tc-toast-top"><span>' + esc(title) +
            '</span><small>' + esc(fmt(m.at, {hour: '2-digit', minute: '2-digit'})) + '</small></span><span class="tc-toast-text">' + esc(text) + '</span></span>';
        el.title = t('Open chat');
        el.addEventListener('click', function () { el.remove(); open(m.conversation_id); });
        box.prepend(el);
        while (box.children.length > 3) box.lastElementChild.remove();
        setTimeout(function () { el.remove(); }, 7000);
    }

    function showAlertsBar() {
        var bar = $('[data-tc-alerts]');
        bar.hidden = !('Notification' in window) || Notification.permission !== 'default' || notifyAsked;
    }

    // ---- events -----------------------------------------------------------------------------------
    function listNav(e) {
        var items = Array.prototype.slice.call(panel.querySelectorAll('[data-tc-list] .tc-item'));
        if (!items.length) return;
        var i = items.indexOf(document.activeElement);
        if (e.key === 'ArrowDown') { e.preventDefault(); items[Math.min(i + 1, items.length - 1)].focus(); }
        else if (e.key === 'ArrowUp') { e.preventDefault(); i <= 0 ? $('[data-tc-search]').focus() : items[i - 1].focus(); }
    }

    function hasFiles(e) { return e.dataTransfer && Array.prototype.indexOf.call(e.dataTransfer.types || [], 'Files') !== -1; }

    function bind() {
        document.addEventListener('click', function (e) {
            var opener = e.target.closest('[data-team-chat-open]');
            if (opener) { e.preventDefault(); toggle(); }
        });
        document.addEventListener('keydown', function (e) {
            if (e.altKey && !e.ctrlKey && !e.metaKey && !e.shiftKey && e.code === 'KeyC') { e.preventDefault(); e.stopPropagation(); toggle(); }
        }, true);

        panel.addEventListener('click', function (e) {
            var el;
            if (e.target.closest('[data-tc-close]')) return close();
            if (e.target.closest('[data-tc-back]')) return showHome();
            if (e.target.closest('[data-tc-new]')) { $('[data-tc-search]').value = ''; return showHome('people'); }
            if (e.target.closest('[data-tc-send]')) return send();
            if (e.target.closest('[data-tc-attach]')) return $('[data-tc-file]').click();
            if (e.target.closest('[data-tc-mic]')) return startRecording();
            if (e.target.closest('[data-tc-rec-send]')) return stopRecording(true);
            if (e.target.closest('[data-tc-rec-cancel]')) return stopRecording(false);
            if (e.target.closest('[data-tc-doc-remove]')) { setDoc(null); return focusComposer(); }
            if ((el = e.target.closest('[data-tc-pick]'))) return pick(+el.getAttribute('data-tc-pick'));
            if ((el = e.target.closest('[data-tc-play]'))) return togglePlay(el.closest('[data-tc-voice]'));
            if ((el = e.target.closest('[data-tc-view-file]'))) return openViewer(el.getAttribute('data-tc-view-file'), el.getAttribute('data-tc-kind'), el.getAttribute('data-tc-name'));
            if ((el = e.target.closest('[data-tc-track]'))) return seek(el, e);
            if (e.target.closest('[data-tc-more]')) return loadOlder();
            if (e.target.closest('[data-tc-alerts-on]')) {
                notifyAsked = true;
                Notification.requestPermission().then(showAlertsBar, showAlertsBar);
                return;
            }
            if ((el = e.target.closest('[data-tc-tab]'))) { $('[data-tc-search]').value = ''; $('[data-tc-list]').innerHTML = ''; return showHome(el.getAttribute('data-tc-tab')); }
            if ((el = e.target.closest('[data-tc-conv]'))) return openConversation(+el.getAttribute('data-tc-conv'));
            if ((el = e.target.closest('[data-tc-person]'))) return startWith(+el.getAttribute('data-tc-person'));
        });

        panel.addEventListener('keydown', function (e) {
            var pickerOpen = !$('[data-tc-picker]').hidden && picker.items.length;
            if (rec && (e.key === 'Escape' || e.key === 'Enter')) { e.preventDefault(); e.stopPropagation(); stopRecording(e.key === 'Enter'); return; }
            if (e.key === 'Escape') {
                e.preventDefault(); e.stopPropagation();
                if (!$('[data-tc-picker]').hidden) return closePicker();
                state.view === 'chat' ? showHome() : close();
                return;
            }
            if (state.view === 'chat' && e.altKey && !e.ctrlKey && !e.metaKey && (e.code === 'KeyU' || e.code === 'KeyV')) {
                e.preventDefault(); e.stopPropagation();
                return e.code === 'KeyU' ? $('[data-tc-file]').click() : startRecording();
            }
            if (pickerOpen && e.target.matches('[data-tc-input]')) {
                if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                    e.preventDefault();
                    picker.index = (picker.index + (e.key === 'ArrowDown' ? 1 : -1) + picker.items.length) % picker.items.length;
                    return renderPicker();
                }
                if (e.key === 'Enter' || e.key === 'Tab') { e.preventDefault(); return pick(picker.index); }
            }
            if (e.target.matches('[data-tc-input]') && e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); send(); return; }
            if (state.view === 'home' && (e.key === 'ArrowDown' || e.key === 'ArrowUp')) listNav(e);
            if (state.view === 'home' && (e.key === 'ArrowLeft' || e.key === 'ArrowRight') && e.target.matches('[data-tc-tab]')) {
                e.preventDefault();
                showHome(state.tab === 'inbox' ? 'people' : 'inbox');
                setTimeout(function () { panel.querySelector('[data-tc-tab].active').focus(); }, 0);
            }
        });

        $('[data-tc-search]').addEventListener('input', function () {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(loadList, 250);
        });
        $('[data-tc-search]').addEventListener('keydown', function (e) {
            if (e.key === 'Enter') { e.preventDefault(); var first = panel.querySelector('[data-tc-list] .tc-item'); if (first) first.click(); }
        });
        $('[data-tc-input]').addEventListener('input', function () { autosize(); checkPicker(); });
        $('[data-tc-input]').addEventListener('click', checkPicker);
        $('[data-tc-input]').addEventListener('blur', function () { setTimeout(function () { if (!panel.contains(document.activeElement) || !document.activeElement.closest('[data-tc-picker]')) closePicker(); }, 150); });
        $('[data-tc-input]').addEventListener('paste', function (e) {
            var files = e.clipboardData && e.clipboardData.files;
            if (files && files.length) { e.preventDefault(); uploadFiles(files); }
        });
        $('[data-tc-file]').addEventListener('change', function () { uploadFiles(this.files); this.value = ''; });
        var chatView = $('[data-tc-view="chat"]'), drop = $('[data-tc-drop]'), depth = 0;
        chatView.addEventListener('dragenter', function (e) { if (hasFiles(e)) { depth++; drop.hidden = false; } });
        chatView.addEventListener('dragleave', function () { if (--depth <= 0) { depth = 0; drop.hidden = true; } });
        chatView.addEventListener('dragover', function (e) { if (hasFiles(e)) e.preventDefault(); });
        chatView.addEventListener('drop', function (e) {
            depth = 0; drop.hidden = true;
            if (hasFiles(e)) { e.preventDefault(); uploadFiles(e.dataTransfer.files); }
        });
        $('[data-tc-msgs]').addEventListener('scroll', function () { if (this.scrollTop < 40 && this.querySelector('.tc-more')) loadOlder(); });

        document.addEventListener('visibilitychange', function () { if (!document.hidden) { markRead(); schedule(500); } else schedule(); });
    }

    function init() {
        panel = document.getElementById('teamChatPanel');
        if (!panel || panel.getAttribute('data-ready')) return;
        panel.setAttribute('data-ready', '1');
        try { T = JSON.parse(panel.getAttribute('data-i18n') || '{}'); } catch (e) { T = {}; }
        try { polls = JSON.parse(panel.getAttribute('data-poll') || '{}'); } catch (e) { polls = {}; }
        polls = {open: polls.open || 4, closed: polls.closed || 15, hidden: polls.hidden || 45};
        base = panel.getAttribute('data-base'); csrf = panel.getAttribute('data-csrf'); me = +panel.getAttribute('data-me');
        maxLen = +panel.getAttribute('data-max') || 2000;
        uploadKb = +panel.getAttribute('data-upload-kb') || 5120;
        pdfjsUrl = panel.getAttribute('data-pdfjs') || '';
        voiceMax = +panel.getAttribute('data-voice-max') || 120;
        try { allowed = JSON.parse(panel.getAttribute('data-allowed') || '[]'); blocked = JSON.parse(panel.getAttribute('data-blocked') || '[]'); } catch (e) {}
        if (!navigator.mediaDevices || !window.MediaRecorder) { var mic = $('[data-tc-mic]'); if (mic) mic.hidden = true; }
        // the panel and pop-ups sit outside page wrappers so no parent overflow / transform can clip them
        document.body.appendChild(panel);
        var toasts = document.querySelector('[data-tc-toasts]');
        if (toasts) document.body.appendChild(toasts);
        bind();
        api('GET', '/bootstrap').then(function (d) {
            state.since = d.latest_id || 0;
            setUnread(d.unread_total || 0);
            var on = $('[data-tc-online]');
            if (on && d.online) on.textContent = '· ' + t(':n online', {n: d.online});
        }).catch(function () {}).then(function () { schedule(); });
    }

    window.TeamChat = {open: open, close: close, toggle: toggle};
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
