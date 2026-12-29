/* Team chat panel (markup: resources/views/panel.blade.php). Plain JavaScript, no library needed.
   - [data-team-chat-open] or Alt+C opens / closes the panel; [data-team-chat-badge] elements show the unread total.
   - Home view: Inbox (chats, unread first by time) and People (colleagues, online first). Chat view: messages + composer.
   - Checks for news every few seconds (faster while the panel is open, slower when the browser tab is in the background):
     the unread total, new messages for pop-ups, and the open chat's new messages and read mark.
   - Files: paperclip / Alt+U, paste or drop (checked here first: size, type, SVG; the server checks again). Voice clips: mic / Alt+V,
     Enter stops and sends, Esc cancels. "/" at the start opens a menu of modules (Job, Customer, Invoice ...): pick one, type a
     number or name, pick the record and it is shared as a card that opens it. "#" + a number still searches every module at once.
   - Groups: Groups tab, New group (name + people), group info (rename / add / remove for the creator, leave for anyone).
     "@" in a group picks a member to mention; only mentioned people get a pop-up (poll sends alert=false for the rest).
     Ticks: one = sent, grey double = read by some, blue double = read by everyone.
   - [data-team-chat-thread="url"] on any page: POSTs to the host's URL and opens the chat it returns (the job drawer's "Team chat").
   - Emoji and stickers: smiley button / Alt+E. Emoji go into the text (recently used kept in this browser); a sticker is sent
     at once (type "sticker", meta.sticker "pack/code"). A message of only 1–3 emoji shows large without a bubble, like WhatsApp.
   - Keyboard: Alt+C toggle, Esc back / close, Up/Down move through lists, Enter opens / sends, Shift+Enter new line. */
(function () {
    'use strict';

    var panel, T = {}, base, csrf, me, polls, maxLen, uploadKb, allowed = [], blocked = [], voiceMax;
    var state = {view: 'home', tab: 'inbox', conv: null, lastId: 0, firstId: 0, readUpto: 0, readAny: 0, delivUpto: 0, rx: 0, since: 0, unread: 0, loadingOlder: false, members: []};
    var form = {mode: 'new', selected: {}, people: [], index: -1};
    var timer = null, polling = false, stopped = false, searchTimer = null, notifyAsked = false;
    var modules = null, slash = null;   // "/" menu: the modules (loaded once) and the one picked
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
    function isOpen() { return panel && !panel.hidden && !panel.classList.contains('tc-min'); }
    /**
     * Bootstrap drawers and dialogs keep keyboard focus inside themselves (a focus trap); the panel sits above them, so while it
     * is open their traps are paused, and given back when it closes, or typing in the chat would jump back into the drawer.
     */
    var pausedTraps = [];
    function pauseFocusTraps() {
        if (!window.bootstrap) return;
        document.querySelectorAll('.offcanvas.show, .modal.show').forEach(function (el) {
            var inst = (bootstrap.Offcanvas && bootstrap.Offcanvas.getInstance(el)) || (bootstrap.Modal && bootstrap.Modal.getInstance(el));
            var trap = inst && inst._focustrap;
            if (trap && trap._isActive && !pausedTraps.some(function (p) { return p.trap === trap; })) { trap.deactivate(); pausedTraps.push({trap: trap, el: el}); }
        });
    }
    function resumeFocusTraps() {
        pausedTraps.forEach(function (p) { if (p.el.classList.contains('show')) p.trap.activate(); });
        pausedTraps = [];
    }

    /** opts.quiet: opened for an arriving message, so the cursor stays where the user is typing; opts.blink: message id to blink */
    function open(conversationId, opts) {
        if (!panel) return;
        panel.hidden = false;
        setMinimised(false);
        pauseFocusTraps();
        document.querySelectorAll('[data-team-chat-open]').forEach(function (b) { b.setAttribute('aria-expanded', 'true'); b.classList.add('tc-active'); });
        showAlertsBar();
        if (conversationId) openConversation(conversationId, opts);
        else if (state.view === 'chat' && state.conv) { focusComposer(); markRead(); }
        else { showHome(); }
        schedule(0);
    }
    function close() {
        if (!panel) return;
        panel.hidden = true;
        setMinimised(false);
        resumeFocusTraps();
        document.querySelectorAll('[data-team-chat-open]').forEach(function (b) { b.setAttribute('aria-expanded', 'false'); b.classList.remove('tc-active'); });
        var opener = document.querySelector('[data-team-chat-open]');
        if (opener && panel.contains(document.activeElement)) opener.focus();
        schedule();
    }
    function toggle() { isOpen() ? close() : open(); }
    function setMinimised(on) {
        panel.classList.toggle('tc-min', on);
        panel.querySelectorAll('[data-tc-min]').forEach(function (b) {
            var label = on ? t('Restore') : t('Minimise');
            b.title = label; b.setAttribute('aria-label', label);
        });
    }
    /** Shrinks the panel to its header bar; the open chat, draft and scroll stay as they were. */
    function minimise() {
        if (!panel) return;
        toggleEmoji(false); closeMsgMenu(); closePicker();
        setMinimised(true);
        resumeFocusTraps();
        var b = $('[data-tc-view="' + state.view + '"] [data-tc-min]');
        if (b) b.focus();
        schedule();
    }

    function showView(name) {
        state.view = name;
        panel.querySelectorAll('[data-tc-view]').forEach(function (v) { v.hidden = v.getAttribute('data-tc-view') !== name; });
    }
    function groupAvatar(id, cls) {
        return '<span class="tc-ava tc-group' + (cls ? ' ' + cls : '') + '" style="background:' + colour(id) + '" aria-hidden="true"><i class="bi bi-people-fill"></i></span>';
    }
    function convAvatar(c) { return c.type === 'group' ? groupAvatar(c.id) : avatar(c.person || {id: c.id, initials: (c.title || '?').slice(0, 1)}); }

    // ---- home: inbox / people / groups ------------------------------------------------------------
    function showHome(tab) {
        state.conv = null; state.members = [];
        if (tab) state.tab = tab;
        showView('home');
        panel.querySelectorAll('[data-tc-tab]').forEach(function (b) {
            var on = b.getAttribute('data-tc-tab') === state.tab;
            b.classList.toggle('active', on); b.setAttribute('aria-selected', on ? 'true' : 'false');
        });
        var s = $('[data-tc-search]');
        s.placeholder = state.tab === 'people' ? t('Search people') : (state.tab === 'groups' ? t('Search groups') : t('Search people or messages'));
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
            tab === 'people' ? renderPeople(data.items || [], q) : renderInbox(data.items || [], q, tab);
            if (state.notice) { list.insertAdjacentHTML('afterbegin', '<div class="tc-error" role="alert">' + esc(state.notice) + '</div>'); state.notice = null; }
        }).catch(function () { list.innerHTML = '<div class="tc-empty">' + esc(t('Could not load. Please try again.')) + '</div>'; });
    }

    function renderInbox(items, q, tab) {
        var list = $('[data-tc-list]'), groups = tab === 'groups';
        list.setAttribute('aria-label', groups ? t('Groups') : t('Inbox'));
        if (!items.length) { list.innerHTML = '<div class="tc-empty">' + esc(q ? t('No messages match.') : (groups ? t('No groups yet.') : t('No chats yet. Start one from People.'))) + '</div>'; return; }
        var unread = items.filter(function (i) { return i.unread > 0; }), rest = items.filter(function (i) { return !i.unread; });
        var html = '';
        if (unread.length && rest.length) html += '<div class="tc-sec">' + esc(t(':n unread', {n: unread.length})) + '</div>';
        unread.concat(rest).forEach(function (i, n) {
            if (n === unread.length && unread.length) html += '<div class="tc-sec">' + esc(groups ? t('Groups') : t('Inbox')) + '</div>';
            var last = i.last ? (i.last.mine ? t('You') + ': ' : '') + i.last.text : '';
            html += '<button type="button" class="tc-item' + (i.unread ? ' tc-unread' : '') + '" role="option" data-tc-conv="' + i.id + '">' +
                convAvatar(i) +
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
    function openConversation(id, opts) {
        opts = opts || {};
        // remembered for Alt+B: jump back to the chat you were in before (e.g. after answering a pop-up)
        // (kept through a visit to the Inbox, which clears state.conv)
        if (state.curId && state.curId !== id) state.prevId = state.curId;
        state.curId = id;
        state.conv = {id: id}; state.lastId = 0; state.firstId = 0; state.readUpto = 0; state.readAny = 0; state.delivUpto = 0; state.rx = 0; state.members = []; lastMarked = 0; closeMsgMenu();
        showView('chat');
        $('[data-tc-msgs]').innerHTML = '<div class="tc-hello">' + esc(t('Loading...')) + '</div>';
        $('[data-tc-chat-name]').textContent = '';
        $('[data-tc-chat-status]').textContent = '';
        $('[data-tc-chat-ava]').outerHTML = '<span class="tc-ava" data-tc-chat-ava></span>';
        hideError(); setDoc(null); endSlash(); closePicker(); toggleEmoji(false);
        if (rec) stopRecording(false);
        if (!opts.quiet) focusComposer();
        return api('GET', '/conversations/' + id).then(function (data) {
            if (!state.conv || state.conv.id !== id) return;
            setHeader(data.conversation);
            // group: members first, so names and @mentions are known when the messages are drawn
            var ready = data.conversation.type === 'group' ? loadMembers(id).catch(function () {}) : Promise.resolve();
            return ready.then(function () {
                if (!state.conv || state.conv.id !== id) return;
                $('[data-tc-msgs]').innerHTML = '';
                renderMessages(data.messages || [], 'replace');
                markRead();
                if (opts.blink) blinkMessage(opts.blink);
            });
        }).catch(function () {
            $('[data-tc-msgs]').innerHTML = '<div class="tc-hello">' + esc(t('Could not load. Please try again.')) + '</div>';
        });
    }

    /** Draws the eye to a message that just arrived: the bubble pulses a few times, and so does the panel's edge. */
    function blinkMessage(id) {
        var b = panel.querySelector('[data-tc-msgs] [data-tc-msg="' + id + '"]');
        if (b) {
            b.scrollIntoView({block: 'nearest'});
            b.classList.remove('tc-blink'); void b.offsetWidth; b.classList.add('tc-blink');
            setTimeout(function () { b.classList.remove('tc-blink'); }, 3200);
        }
        panel.classList.remove('tc-attn'); void panel.offsetWidth; panel.classList.add('tc-attn');
        setTimeout(function () { panel.classList.remove('tc-attn'); }, 3200);
    }

    /**
     * A message for the user (any direct message; in a group when mentioned or added) while the chat is closed or showing
     * the Inbox: the panel opens on that chat by itself and the message blinks, without taking the cursor away from the
     * page. Busy in another chat, recording, picking or marking up a screen picture: only the pop-up card, so nothing is
     * pulled away from under the user.
     */
    function canAutoOpen() {
        if (rec || capturing || (window.FKScreenshotEditor && FKScreenshotEditor.isOpen && FKScreenshotEditor.isOpen())) return false;
        if (!isOpen()) return true;
        return state.view === 'home' && !$('[data-tc-search]').value.trim();
    }

    function startWith(personId) {
        return api('POST', '/direct/' + personId).then(function (data) { openConversation(data.conversation.id); })
            .catch(function () { showError(t('Could not load. Please try again.')); });
    }

    function setHeader(c) {
        state.conv = c; state.readUpto = c.read_upto || 0; state.readAny = c.read_any || state.readUpto;
        if (c.delivered_upto != null) state.delivUpto = Math.max(state.delivUpto, c.delivered_upto);
        if (c.rx != null && !state.rx) state.rx = c.rx;
        $('[data-tc-chat-ava]').outerHTML = convAvatar(c).replace('class="tc-ava', 'data-tc-chat-ava class="tc-ava');
        $('[data-tc-chat-name]').textContent = c.title;
        var st = $('[data-tc-chat-status]'), who = $('[data-tc-info-open]');
        st.textContent = c.type === 'group' ? t(':n members', {n: c.members || 0}) + ' · ' + t('Group info')
            : (c.person ? (c.person.online ? t('Active now') : t('Offline')) + (c.person.subtitle ? ' · ' + c.person.subtitle : '') : '');
        who.disabled = c.type !== 'group';
        who.title = c.type === 'group' ? t('Group info') : '';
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
        if (f.image) return '<button type="button" class="tc-thumb"' + attrs + ' title="' + esc(t('Preview')) + '"><img class="tc-img" src="' + esc(f.thumb || f.url) + '" alt="' + esc(f.name) + '" loading="lazy"></button>';
        var ic = fileIcon(f), kind = kindOf(f);
        var preview = kind === 'pdf' && pdfjsUrl ? '<span class="tc-pdf-thumb" data-tc-pdf-thumb="' + esc(f.url) + '"><i class="bi bi-file-earmark-pdf"></i></span>'
            : (kind === 'text' ? '<span class="tc-text-thumb" data-tc-text-thumb="' + esc(f.url) + '"></span>' : '');
        return '<span class="tc-file-card">' + (preview ? '<button type="button" class="tc-thumb tc-thumb-doc"' + attrs + ' title="' + esc(t('Preview')) + '">' + preview + '</button>' : '') +
            '<span class="tc-file"><span class="tc-file-ic" style="background:' + ic[1] + '"><i class="bi ' + ic[0] + '"></i></span>' +
            '<button type="button" class="tc-file-main"' + attrs + ' title="' + esc(t('Preview')) + '"><span class="tc-file-name">' + esc(f.name) + '</span><span class="tc-file-size">' + esc(size(f.size)) + '</span></button>' +
            '<a class="tc-dl" href="' + esc(f.url) + '?download=1" title="' + esc(t('Download')) + '" aria-label="' + esc(t('Download')) + ' ' + esc(f.name) + '"><i class="bi bi-download"></i></a></span></span>';
    }

    function mentionHtml(html, m) {
        if (!m.mentions || !m.mentions.length) return html;
        state.members.filter(function (p) { return m.mentions.indexOf(p.id) !== -1 || (p.me && m.mentions.indexOf(me) !== -1); }).forEach(function (p) {
            // someone else's name opens a private chat with them (a side talk away from the group)
            var tag = p.id === me ? '<span class="tc-mention tc-me">' + esc('@' + p.name) + '</span>'
                : '<button type="button" class="tc-mention" data-tc-dm="' + p.id + '" title="' + esc(t('Chat privately with :name', {name: p.name})) + '">' + esc('@' + p.name) + '</button>';
            html = html.split(esc('@' + p.name)).join(tag);
        });
        return html;
    }
    function tickHtml(m) {
        var group = state.conv && state.conv.type === 'group', all = m.id <= state.readUpto, some = m.id <= state.readAny, got = m.id <= state.delivUpto;
        // our own marks (not ticks): plane = sent, filled plane = reached, eye = seen (blue when everyone has seen it)
        var cls = all ? 'bi-eye-fill tc-read' : (some ? 'bi-eye tc-some' : (got ? 'bi-send-fill tc-some' : 'bi-send'));
        var title = all ? (group ? t('Seen by everyone') : t('Seen')) : (some ? t('Seen by some') : (got ? t('Delivered') : t('Sent')));
        return '<i class="bi ' + cls + '" data-tc-tick title="' + esc(title) + '"></i>';
    }

    /** Chips under a bubble: "👍 2"; pressing one adds / takes away that reaction; the title lists who. */
    function reactsHtml(list) {
        if (!list || !list.length) return '<span class="tc-reacts" data-tc-reacts hidden></span>';
        return '<span class="tc-reacts" data-tc-reacts>' + list.map(function (r) {
            return '<button type="button" class="tc-react' + (r.mine ? ' tc-mine' : '') + '" data-tc-react="' + esc(r.emoji) + '" title="' + esc((r.names || []).join(', ')) + '">' +
                esc(r.emoji) + (r.count > 1 ? '<small>' + r.count + '</small>' : '') + '</button>';
        }).join('') + '</span>';
    }
    function setReactions(id, list) {
        var el = panel.querySelector('[data-tc-msg="' + id + '"] [data-tc-reacts]');
        if (el) el.outerHTML = reactsHtml(list);
    }
    function react(id, emoji) {
        closeMsgMenu();
        api('POST', '/messages/' + id + '/react', {emoji: emoji}).then(function (d) {
            setReactions(d.message_id, d.reactions);
            state.rx = Math.max(state.rx, d.rx || 0);
        }).catch(function (e) { showError((e && e.data && e.data.message) || t('Could not send. Please try again.')); });
    }

    // ---- long-press / right-click / ⌄ menu: reactions, Info (my messages), Copy -------------------------------
    function openMsgMenu(bubble) {
        var reactionList = [];
        try { reactionList = JSON.parse(panel.getAttribute('data-reactions') || '[]'); } catch (e) {}
        closeMsgMenu();
        if (!bubble || bubble.classList.contains('tc-deleted')) return;
        var id = +bubble.getAttribute('data-tc-msg'), mine = bubble.hasAttribute('data-tc-mine');
        var current = (bubble.querySelector('.tc-react.tc-mine') || {}).getAttribute ? bubble.querySelector('.tc-react.tc-mine').getAttribute('data-tc-react') : null;
        var text = (bubble.querySelector('.tc-cap') || bubble).cloneNode(true);
        text.querySelectorAll('.tc-meta, .tc-reacts, .tc-act, .tc-who, .tc-file-card, .tc-voice, .tc-thumb, .tc-doc').forEach(function (n) { n.remove(); });
        var copy = text.textContent.trim();
        var html = '<div class="tc-msgmenu" data-tc-msgmenu role="menu" data-for="' + id + '"><div class="tc-msgmenu-emojis">' + reactionList.map(function (e) {
            return '<button type="button" role="menuitem" data-tc-pick-react="' + esc(e) + '" class="' + (e === current ? 'tc-mine' : '') + '" aria-label="' + esc(t('React')) + ' ' + esc(e) + '">' + esc(e) + '</button>';
        }).join('') + '</div>' +
            (mine ? '<button type="button" role="menuitem" class="tc-msgmenu-row" data-tc-msg-info><i class="bi bi-info-circle"></i> ' + esc(t('Info')) + '</button>' : '') +
            (copy ? '<button type="button" role="menuitem" class="tc-msgmenu-row" data-tc-msg-copy><i class="bi bi-copy"></i> ' + esc(t('Copy')) + '</button>' : '') + '</div>';
        var box = $('[data-tc-msgs]');
        box.insertAdjacentHTML('beforeend', html);
        var menu = box.lastElementChild;
        menu._copy = copy;
        // above the bubble when there is room, else below; kept inside the message area
        var bt = bubble.offsetTop, bh = bubble.offsetHeight, mh = menu.offsetHeight, mw = menu.offsetWidth;
        var top = bt - mh - 6 >= box.scrollTop ? bt - mh - 6 : bt + bh + 6;
        menu.style.top = top + 'px';
        var left = mine ? bubble.offsetLeft + bubble.offsetWidth - mw : bubble.offsetLeft;
        menu.style.left = Math.max(6, Math.min(left, box.clientWidth - mw - 6)) + 'px';
        if (top + mh > box.scrollTop + box.clientHeight) box.scrollTop = top + mh - box.clientHeight + 8;
        menu.querySelector('button').focus();
    }
    function closeMsgMenu(refocus) {
        var m = panel && panel.querySelector('[data-tc-msgmenu]');
        if (!m) return;
        var id = m.getAttribute('data-for');
        m.remove();
        if (refocus) { var b = panel.querySelector('[data-tc-msg="' + id + '"] [data-tc-act]'); if (b) b.focus(); }
    }
    function menuNav(e) {
        var m = panel.querySelector('[data-tc-msgmenu]');
        if (!m || !m.contains(document.activeElement)) return false;
        var items = Array.prototype.slice.call(m.querySelectorAll('button')), at = items.indexOf(document.activeElement);
        if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); closeMsgMenu(true); return true; }
        if (e.key === 'ArrowRight' || e.key === 'ArrowDown' || e.key === 'ArrowLeft' || e.key === 'ArrowUp') {
            e.preventDefault();
            var step = e.key === 'ArrowRight' || e.key === 'ArrowDown' ? 1 : -1;
            if (document.dir === 'rtl' && (e.key === 'ArrowRight' || e.key === 'ArrowLeft')) step = -step;
            items[(at + step + items.length) % items.length].focus();
            return true;
        }
        if (e.key === 'Tab') { closeMsgMenu(); return false; }
        return false;
    }

    /** Message info (my own messages): who it reached and who read it, with times. */
    function openMsgInfo(id) {
        closeMsgMenu();
        showView('msg-info');
        var body = $('[data-tc-msginfo-body]');
        body.innerHTML = '<div class="tc-empty">' + esc(t('Loading...')) + '</div>';
        api('GET', '/messages/' + id + '/info').then(function (d) {
            if (state.view !== 'msg-info') return;
            var when = function (iso) { return iso ? esc(dayLabel(iso) + ' · ' + fmt(iso, {hour: '2-digit', minute: '2-digit'})) : ''; };
            var row = function (p, iso) { return '<div class="tc-item">' + avatar(p) + '<span class="tc-item-main"><span class="tc-item-top"><span>' + esc(p.name) + '</span></span>' +
                '<span class="tc-item-sub"><span>' + (iso ? when(iso) : '') + '</span></span></span></div>'; };
            var m = d.message, people = d.members || [];
            var read = people.filter(function (p) { return p.read; }), got = people.filter(function (p) { return p.delivered && !p.read; }), wait = people.filter(function (p) { return !p.delivered; });
            var html = '<div class="tc-msginfo-msg">' + messageHtml(Object.assign({}, m, {reactions: []}), false) + '</div>';
            html += '<div class="tc-sec"><i class="bi bi-eye-fill tc-read"></i> ' + esc(t('Seen by')) + '</div>' + (read.length ? read.map(function (p) { return row(p, p.read_at); }).join('') : '<div class="tc-empty tc-small">' + esc(t('No one yet.')) + '</div>');
            html += '<div class="tc-sec"><i class="bi bi-send-fill"></i> ' + esc(t('Delivered to')) + '</div>' + (got.length ? got.map(function (p) { return row(p, p.delivered_at); }).join('') : '<div class="tc-empty tc-small">' + esc(people.length && !wait.length ? t('Everyone has seen it.') : t('No one yet.')) + '</div>');
            if (wait.length) html += '<div class="tc-sec"><i class="bi bi-send"></i> ' + esc(t('Not delivered yet')) + '</div>' + wait.map(function (p) { return row(p, null); }).join('');
            body.innerHTML = html;
            body.querySelectorAll('.tc-act').forEach(function (b) { b.remove(); });
            $('[data-tc-msginfo-back]').focus();
        }).catch(function () { body.innerHTML = '<div class="tc-empty">' + esc(t('Could not load. Please try again.')) + '</div>'; });
    }

    function messageHtml(m, showName) {
        if (m.type === 'system') return '<div class="tc-sys" data-tc-msg="' + m.id + '" data-tc-at="' + esc(m.at) + '">' + esc(m.system || '') + '</div>';
        var media = !!(m.file && m.file.image), jumbo = !m.deleted && m.type === 'text' && !m.doc && emojiOnly(m.body);
        var cls = 'tc-b ' + (m.mine ? 'tc-out' : 'tc-in') + (m.deleted ? ' tc-deleted' : '') + (media ? ' tc-media' : '') +
            (jumbo ? ' tc-jumbo' : '') + (m.sticker ? ' tc-stickerb' : '');
        var parts = '';
        if (m.deleted) parts = esc(t('Message deleted'));
        else if (m.sticker) {
            parts = m.sticker.url ? '<img class="tc-sticker-img" src="' + esc(m.sticker.url) + '" alt="' + esc(m.sticker.label) + '" title="' + esc(m.sticker.label) + '" loading="lazy">'
                : '🏷 ' + esc(m.sticker.label);
        } else {
            if (m.doc) parts += docHtml(m.doc);
            if (m.file) parts += fileHtml(m);
            if (m.body) parts += (parts ? '<span class="tc-cap">' : '') + mentionHtml(linkify(esc(m.body)), m) + (parts ? '</span>' : '');
        }
        var tick = m.mine ? tickHtml(m) : '';
        var name = showName && !m.mine ? '<span class="tc-who" style="color:' + colour(m.user_id) + '">' + esc(m.name) + '</span>' : '';
        var act = m.deleted ? '' : '<button type="button" class="tc-act" data-tc-act title="' + esc(t('React or see info')) + '" aria-label="' + esc(t('React or see info')) + '"><i class="bi bi-chevron-down"></i></button>';
        return '<div class="' + cls + '" data-tc-msg="' + m.id + '" data-tc-user="' + m.user_id + '" data-tc-at="' + esc(m.at) + '"' + (m.mine ? ' data-tc-mine' : '') + '>' + act + name + parts +
            '<span class="tc-meta">' + esc(fmt(m.at, {hour: '2-digit', minute: '2-digit'})) + tick + '</span>' + reactsHtml(m.reactions) + '</div>';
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
        var prevAt = mode === 'append' ? lastAt(box) : null, html = '', group = state.conv && state.conv.type === 'group';
        var prevUser = mode === 'append' ? lastUser(box) : 0;
        msgs.forEach(function (m) {
            var newDay = !prevAt || !sameDay(new Date(prevAt), new Date(m.at));
            if (newDay) html += '<div class="tc-day">' + esc(dayLabel(m.at)) + '</div>';
            prevAt = m.at;
            html += messageHtml(m, group && (newDay || prevUser !== m.user_id));
            prevUser = m.type === 'system' ? 0 : m.user_id;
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
            var sending = mode === 'append' && box.querySelector('.tc-pending');
            if (sending) sending.insertAdjacentHTML('beforebegin', html); else box.insertAdjacentHTML('beforeend', html);
            if (mode === 'replace' || nearBottom || msgs[msgs.length - 1].mine) box.scrollTop = box.scrollHeight;
        }

        fillPreviews(box);
        state.lastId = Math.max(state.lastId, msgs[msgs.length - 1].id);
        if (!state.firstId || msgs[0].id < state.firstId) state.firstId = msgs[0].id;
        if ((mode === 'replace' || mode === 'prepend') && msgs.length >= 30 && !box.querySelector('.tc-more')) {
            box.insertAdjacentHTML('afterbegin', '<button type="button" class="tc-more" data-tc-more>' + esc(t('Earlier messages')) + '</button>');
        }
    }
    function lastUser(box) { var all = box.querySelectorAll('[data-tc-msg]'), l = all[all.length - 1]; return l ? +l.getAttribute('data-tc-user') || 0 : 0; }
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
            var i = el.querySelector('[data-tc-tick]');
            if (i) i.outerHTML = tickHtml({id: +el.getAttribute('data-tc-msg')});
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
        if (slash) return;   // the box holds the search while a module is picked
        toggleEmoji(false);
        if ((!body && !pendingDoc) || !state.conv || btn.disabled) return;
        btn.disabled = true; hideError(); closePicker();
        var payload = {body: body};
        var mentions = state.members.filter(function (p) { return !p.me && body.indexOf('@' + p.name) !== -1; }).map(function (p) { return p.id; });
        if (mentions.length) payload.mentions = mentions;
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

    // ---- emoji + stickers -------------------------------------------------------------------------
    var EMOJI = {
        Smileys: '😀 😃 😄 😁 😆 😅 😂 🤣 😊 🙂 😉 😍 🥰 😘 😋 😎 🤩 🥳 😏 🤔 🤨 😐 😑 😶 🙄 😬 😴 😌 😔 😢 😭 😤 😠 😡 🤯 😳 😱 😨 😰 🤗 🤭 🤫 😇 🤓 🥲 😮‍💨 🤒 🤧 😷',
        Gestures: '👍 👎 👌 ✌️ 🤞 🤝 🙏 👏 🙌 👐 🤲 👋 🤙 💪 ☝️ 👆 👇 👈 👉 ✋ 🖐️ 🤚 ✍️ 👀 🫡 🤷 🤦 🙋 🙆 🙅 💁',
        Work: '✅ ☑️ ✔️ ❌ ⚠️ ⏰ ⏳ 📅 📆 📌 📍 📎 📝 📄 📃 📑 📊 📈 📉 🧾 💰 💵 💳 🏦 📦 📫 📮 ✉️ 📧 📞 ☎️ 📱 💻 🖨️ 🔍 🔒 🔑 🗂️ 📁 🏷️ 💼 🧮',
        Travel: '🚚 🚛 🚢 ⛴️ 🛳️ ✈️ 🛫 🛬 🚆 🚉 🚗 🏭 🏢 🏬 ⚓ 🛃 🛂 🌍 🌎 🌏 🗺️ 🧭 ⛽ 🚧 🌙 ☀️ 🌧️ ⛅',
        Symbols: '❤️ 🧡 💛 💚 💙 💜 🖤 🤍 💯 🔥 ⭐ 🌟 ✨ 🎉 🎊 🎁 🏆 🥇 💡 🔔 📣 💬 💭 ❓ ❗ ➕ ➖ 🆗 🆕 🆘 🔴 🟠 🟡 🟢 🔵 ⚪'
    };
    var emojiTab = 'emoji', stickerPacks = null;
    function recentEmoji() { try { return JSON.parse(localStorage.getItem('tc-recent-emoji') || '[]'); } catch (e) { return []; } }
    function rememberEmoji(e) {
        try { var r = recentEmoji().filter(function (x) { return x !== e; }); r.unshift(e); localStorage.setItem('tc-recent-emoji', JSON.stringify(r.slice(0, 24))); } catch (err) {}
    }
    function toggleEmoji(force) {
        var box = $('[data-tc-emoji-box]'), show = force === undefined ? box.hidden : force;
        box.hidden = !show;
        $('[data-tc-emoji]').setAttribute('aria-expanded', show ? 'true' : 'false');
        if (show) { closePicker(); renderEmoji(); setTimeout(function () { var f = box.querySelector('.tc-emo, .tc-stk'); if (f) f.focus(); }, 0); }
    }
    function renderEmoji() {
        var body = $('[data-tc-emoji-body]');
        panel.querySelectorAll('[data-tc-emoji-tab]').forEach(function (b) { var on = b.getAttribute('data-tc-emoji-tab') === emojiTab; b.classList.toggle('active', on); b.setAttribute('aria-selected', on); });
        if (emojiTab === 'stickers') {
            if (!stickerPacks) {
                body.innerHTML = '<div class="tc-empty">' + esc(t('Loading...')) + '</div>';
                api('GET', '/stickers').then(function (d) { stickerPacks = d.packs || []; renderEmoji(); }).catch(function () { body.innerHTML = '<div class="tc-empty">' + esc(t('Could not load. Please try again.')) + '</div>'; });
                return;
            }
            body.innerHTML = stickerPacks.map(function (p) {
                return '<div class="tc-stk-grid">' + p.items.map(function (it) {
                    return '<button type="button" class="tc-stk" data-tc-sticker="' + esc(it.code) + '" title="' + esc(it.label) + '" aria-label="' + esc(t('Send sticker: :label', {label: it.label})) + '"><img src="' + esc(it.url) + '" alt="" loading="lazy"></button>';
                }).join('') + '</div>';
            }).join('');
            return;
        }
        var recent = recentEmoji(), html = '';
        var cats = (recent.length ? [['Recent', recent]] : []).concat(Object.keys(EMOJI).map(function (k) { return [k, EMOJI[k].split(' ')]; }));
        cats.forEach(function (c) {
            html += '<div class="tc-emo-sec">' + esc(t(c[0])) + '</div><div class="tc-emo-grid">' + c[1].map(function (e) {
                return '<button type="button" class="tc-emo" data-tc-emo="' + esc(e) + '" aria-label="' + esc(e) + '">' + esc(e) + '</button>';
            }).join('') + '</div>';
        });
        body.innerHTML = html;
    }
    function insertEmoji(e) {
        var i = $('[data-tc-input]'), at = i.selectionStart == null ? i.value.length : i.selectionStart, end = i.selectionEnd == null ? at : i.selectionEnd;
        i.value = i.value.slice(0, at) + e + i.value.slice(end);
        i.setSelectionRange(at + e.length, at + e.length);
        rememberEmoji(e); autosize();
    }
    function sendSticker(code) {
        if (!state.conv) return;
        toggleEmoji(false); hideError();
        api('POST', '/conversations/' + state.conv.id + '/sticker', {code: code}).then(function (d) {
            renderMessages([d.message], 'append'); lastMarked = state.lastId; focusComposer();
        }).catch(function (e) { showError((e && e.data && e.data.message) || t('Could not send. Please try again.')); });
    }
    /** Arrow keys move through the emoji / sticker grid (rows by position on screen). */
    function emojiNav(e) {
        var cells = Array.prototype.slice.call(panel.querySelectorAll('[data-tc-emoji-body] .tc-emo, [data-tc-emoji-body] .tc-stk'));
        var i = cells.indexOf(document.activeElement);
        if (i === -1 || !/^Arrow/.test(e.key)) return false;
        var cur = cells[i].getBoundingClientRect(), rtl = getComputedStyle(panel).direction === 'rtl', target = null;
        if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') target = cells[i + ((e.key === 'ArrowRight') !== rtl ? 1 : -1)];
        else {
            var down = e.key === 'ArrowDown', best = Infinity;
            cells.forEach(function (c) {
                var r = c.getBoundingClientRect(), dy = r.top - cur.top;
                if ((down && dy > 4) || (!down && dy < -4)) { var d = Math.abs(dy) * 10 + Math.abs(r.left - cur.left); if (d < best) { best = d; target = c; } }
            });
        }
        if (target) { target.focus(); target.scrollIntoView({block: 'nearest'}); }
        e.preventDefault();
        return true;
    }
    /** Only 1–3 emoji and no other text: shown large, without a bubble. */
    function emojiOnly(text) {
        if (!text || text.length > 40) return false;
        try { return /^(?:\s*(?:\p{Extended_Pictographic}|\p{Regional_Indicator}{2})(?:\uFE0F|\u200D(?:\p{Extended_Pictographic})|[\u{1F3FB}-\u{1F3FF}]|\uFE0F\u20E3)*){1,3}\s*$/u.test(text); } catch (e) { return false; }
    }

    // ---- groups -----------------------------------------------------------------------------------
    function loadMembers(id) {
        return api('GET', '/conversations/' + id + '/members').then(function (d) {
            if (!state.conv || state.conv.id !== id) return d;
            state.members = d.items || [];
            return d;
        });
    }
    function refreshGroupHeader() {
        var id = state.conv.id;
        loadMembers(id).then(function (d) {
            if (d && d.conversation && state.conv && state.conv.id === id) { d.conversation.read_upto = state.readUpto; d.conversation.read_any = state.readAny; setHeader(d.conversation); }
        }).catch(function () {});
    }

    /** mode "new": name + people; mode "add": people not yet in the open group. */
    function openGroupForm(mode) {
        form = {mode: mode, selected: {}, people: [], index: -1, back: state.view};
        showView('group-form');
        $('[data-tc-form-title]').textContent = mode === 'new' ? t('New group') : t('Add people');
        $('[data-tc-name-field]').hidden = mode !== 'new';
        $('[data-tc-group-name]').value = '';
        $('[data-tc-form-search]').value = '';
        $('[data-tc-form-error]').hidden = true;
        $('[data-tc-form-list]').innerHTML = '<div class="tc-empty">' + esc(t('Loading...')) + '</div>';
        renderForm();
        var taken = mode === 'add' ? state.members.map(function (p) { return p.id; }) : [];
        api('GET', '/people').then(function (d) {
            form.people = (d.items || []).filter(function (p) { return taken.indexOf(p.id) === -1; });
            renderForm();
        }).catch(function () { $('[data-tc-form-list]').innerHTML = '<div class="tc-empty">' + esc(t('Could not load. Please try again.')) + '</div>'; });
        setTimeout(function () { (mode === 'new' ? $('[data-tc-group-name]') : $('[data-tc-form-search]')).focus(); }, 0);
    }
    function formMatches() {
        var q = $('[data-tc-form-search]').value.trim().toLowerCase();
        return form.people.filter(function (p) { return !q || p.name.toLowerCase().indexOf(q) !== -1 || (p.subtitle || '').toLowerCase().indexOf(q) !== -1; });
    }
    function renderForm() {
        var ids = Object.keys(form.selected), n = ids.length, list = $('[data-tc-form-list]');
        $('[data-tc-form-save]').textContent = form.mode === 'new' ? t('Create group (:n)', {n: n + 1}) : t('Add (:n)', {n: n});
        $('[data-tc-chips]').innerHTML = ids.map(function (id) {
            var p = form.selected[id];
            return '<button type="button" class="tc-chip" data-tc-unpick="' + p.id + '" title="' + esc(t('Remove')) + '">' + avatar(p) + esc(p.name) + ' <i class="bi bi-x"></i></button>';
        }).join('');
        if (!form.people.length && list.querySelector('.tc-empty') && list.textContent === t('Loading...')) return;
        var rows = formMatches();
        list.innerHTML = rows.length ? rows.map(function (p) {
            var on = !!form.selected[p.id];
            return '<button type="button" class="tc-item" role="option" aria-selected="' + on + '" data-tc-toggle="' + p.id + '">' + avatar(p) +
                '<span class="tc-item-main"><span class="tc-item-top"><span>' + esc(p.name) + '</span></span><span class="tc-item-sub"><span>' + esc(p.subtitle || '') + '</span></span></span>' +
                '<span class="tc-chk"><i class="bi bi-check"></i></span></button>';
        }).join('') : '<div class="tc-empty">' + esc(form.mode === 'add' && !form.people.length ? t('No one else to add.') : t('No one found.')) + '</div>';
    }
    function toggleFormPerson(id) {
        var p = form.people.filter(function (x) { return x.id === id; })[0];
        if (!p) return;
        if (form.selected[id]) delete form.selected[id]; else form.selected[id] = p;
        var focused = document.activeElement && document.activeElement.getAttribute('data-tc-toggle');
        renderForm();
        var again = focused && panel.querySelector('[data-tc-toggle="' + focused + '"]');
        if (again) again.focus();
    }
    function saveForm() {
        var err = $('[data-tc-form-error]'), ids = Object.keys(form.selected).map(Number), btn = $('[data-tc-form-save]');
        err.hidden = true;
        if (form.mode === 'new' && !$('[data-tc-group-name]').value.trim()) { err.textContent = t('Enter a group name.'); err.hidden = false; return $('[data-tc-group-name]').focus(); }
        if (!ids.length) { err.textContent = t('Choose at least one person.'); err.hidden = false; return $('[data-tc-form-search]').focus(); }
        btn.disabled = true;
        var req = form.mode === 'new' ? api('POST', '/groups', {name: $('[data-tc-group-name]').value.trim(), members: ids})
            : api('POST', '/conversations/' + state.conv.id + '/members', {members: ids});
        req.then(function (d) {
            if (form.mode === 'new') { openConversation(d.conversation.id); } else { state.members = d.items || state.members; openInfo(); }
        }).catch(function (e) {
            var dd = e && e.data, errs = dd && dd.errors;
            err.textContent = (errs && (errs.name || errs.members || [])[0]) || (dd && dd.message) || t('Could not send. Please try again.');
            err.hidden = false;
        }).then(function () { btn.disabled = false; });
    }
    function closeForm() {
        if (form.back === 'info') return openInfo();
        showHome(form.mode === 'new' ? state.tab : undefined);
    }

    function openInfo() {
        if (!state.conv || state.conv.type !== 'group') return;
        showView('info');
        var body = $('[data-tc-info-body]'), id = state.conv.id;
        body.innerHTML = '<div class="tc-empty">' + esc(t('Loading...')) + '</div>';
        loadMembers(id).then(function (d) {
            if (state.view !== 'info' || !state.conv || state.conv.id !== id) return;
            var c = d.conversation, items = d.items || [];
            setHeader(Object.assign(c, {read_upto: state.readUpto, read_any: state.readAny}));
            var html = '<div class="tc-info-head">' + groupAvatar(c.id) + '<div><div class="tc-info-title">' + esc(c.title) + '</div><div class="tc-info-sub">' +
                esc(t(':n members', {n: c.members})) + (c.managed ? ' · ' + esc(t('Managed by Flikma for this job')) : '') + '</div></div></div>';
            if (c.can_manage) {
                html += '<div class="tc-rename"><input type="text" data-tc-rename-input maxlength="100" value="' + esc(c.title) + '" aria-label="' + esc(t('Group name')) + '">' +
                    '<button type="button" data-tc-rename>' + esc(t('Save')) + '</button></div>' +
                    '<button type="button" class="tc-btn tc-btn-light" data-tc-add-people><i class="bi bi-person-plus"></i> ' + esc(t('Add people')) + '</button>';
            }
            html += '<div class="tc-sec">' + esc(t('Members')) + '</div><div class="tc-members">' + items.map(function (p) {
                var admin = p.is_admin || p.manager;
                var actions = c.can_manage && !p.me ? '<span class="tc-mini-row"><button type="button" class="tc-mini" data-tc-admin="' + p.id + '" data-tc-admin-set="' + (admin ? 0 : 1) + '">' +
                    esc(admin ? t('Remove as admin') : t('Make admin')) + '</button><button type="button" class="tc-mini" data-tc-remove="' + p.id + '">' + esc(t('Remove')) + '</button></span>' : '';
                return '<div class="tc-item">' + avatar(p) + '<span class="tc-item-main"><span class="tc-item-top"><span>' + esc(p.me ? t('You') : p.name) +
                    (admin ? '<b class="tc-badge">' + esc(t('Group admin')) + '</b>' : '') + '</span></span><span class="tc-item-sub"><span>' + esc(p.online ? t('Active now') : (p.subtitle || '')) +
                    '</span></span></span>' + actions + '</div>';
            }).join('') + '</div>';
            html += '<button type="button" class="tc-btn tc-btn-danger" data-tc-leave><i class="bi bi-box-arrow-right tc-flip"></i> ' + esc(t('Leave group')) + '</button>';
            body.innerHTML = html;
            var first = body.querySelector('input, button');
            if (first) first.focus();
        }).catch(function () { body.innerHTML = '<div class="tc-empty">' + esc(t('Could not load. Please try again.')) + '</div>'; });
    }
    /** Two steps for remove / leave: the first press turns the button red ("Confirm ..."), the second does it. */
    function confirmStep(btn, label) {
        if (btn.classList.contains('tc-confirm')) return true;
        btn.classList.add('tc-confirm');
        btn.textContent = label;
        setTimeout(function () { if (document.contains(btn)) { btn.classList.remove('tc-confirm'); btn.textContent = btn.hasAttribute('data-tc-leave') ? t('Leave group') : t('Remove'); } }, 4000);
        return false;
    }
    function removeMember(userId, btn) {
        var leaving = userId === me;
        if (!confirmStep(btn, leaving ? t('Confirm leave') : t('Confirm remove'))) return;
        api('DELETE', '/conversations/' + state.conv.id + '/members/' + userId).then(function () {
            if (leaving) { showHome('groups'); } else { openInfo(); }
        }).catch(function (e) { showError((e && e.data && e.data.message) || t('Could not send. Please try again.')); });
    }
    function setAdmin(userId, admin, btn) {
        btn.disabled = true;
        api('PATCH', '/conversations/' + state.conv.id + '/members/' + userId, {admin: admin}).then(function () {
            openInfo();
        }).catch(function (e) { btn.disabled = false; showError((e && e.data && e.data.message) || t('Could not send. Please try again.')); });
    }
    function renameGroup() {
        var name = $('[data-tc-rename-input]').value.trim();
        if (!name) return;
        api('PATCH', '/conversations/' + state.conv.id, {name: name}).then(function () { openInfo(); })
            .catch(function (e) {
                var d = e && e.data;
                var b = $('[data-tc-info-body]');
                b.insertAdjacentHTML('afterbegin', '<div class="tc-error" role="alert">' + esc((d && d.errors && d.errors.name && d.errors.name[0]) || (d && d.message) || t('Could not send. Please try again.')) + '</div>');
            });
    }

    // ---- files ------------------------------------------------------------------------------------
    function checkFile(f) {
        var name = f.name || 'file', ext = name.indexOf('.') > 0 ? name.split('.').pop().toLowerCase() : '';
        var parts = name.toLowerCase().split('.').slice(1);
        if (parts.some(function (p) { return blocked.indexOf(p) !== -1; }) || /svg/i.test(f.type || '')) return t('":name" was not uploaded. SVG, HTML, script and program files are not allowed.', {name: name});
        if (allowed.length && allowed.indexOf(ext) === -1) return t('":name" was not uploaded. Allowed file types: :types.', {name: name, types: allowed.join(', ')});
        return null;
    }
    function checkSize(f) {
        if (f.size > uploadKb * 1024) return t('":name" is :size. Files must be :max or smaller.', {name: f.name || 'file', size: size(f.size), max: size(uploadKb * 1024)});
        return null;
    }

    /**
     * Big photos are made smaller before upload, keeping what the eye sees: at most 2560 px on the long side, JPEG at 0.88
     * (PNGs with see-through parts stay PNG). The smaller copy is used only when it really is smaller; GIFs (animation) are
     * left alone. The server still checks every file (type, content, 5 MB).
     */
    function shrinkPhoto(f) {
        var type = (f.type || '').toLowerCase();
        if (!/^image\/(jpeg|png|webp)$/.test(type) || !window.createImageBitmap || f.size < 400 * 1024) return Promise.resolve(f);
        return createImageBitmap(f, {imageOrientation: 'from-image'}).then(function (bmp) {
            var max = 2560, k = Math.min(1, max / Math.max(bmp.width, bmp.height));
            var c = document.createElement('canvas');
            c.width = Math.round(bmp.width * k); c.height = Math.round(bmp.height * k);
            var g = c.getContext('2d');
            g.drawImage(bmp, 0, 0, c.width, c.height);
            if (bmp.close) bmp.close();
            var keepPng = false;
            if (type === 'image/png') {
                var px = g.getImageData(0, 0, c.width, c.height).data;
                for (var i = 3; i < px.length; i += 16) { if (px[i] < 255) { keepPng = true; break; } }
            }
            var outType = keepPng ? 'image/png' : 'image/jpeg';
            return new Promise(function (resolve) { c.toBlob(resolve, outType, 0.88); }).then(function (blob) {
                if (!blob || blob.size >= f.size) return f;
                var name = keepPng ? f.name : String(f.name || 'photo').replace(/\.[^.]+$/, '') + '.jpg';
                return new File([blob], name, {type: outType, lastModified: Date.now()});
            });
        }).catch(function () { return f; });
    }

    function uploadFiles(list) {
        var files = Array.prototype.slice.call(list || []);
        if (!files.length || !state.conv) return;
        hideError();
        var errors = [], ok = files.filter(function (f) { var e = checkFile(f); if (e) errors.push(e); return !e; });
        Promise.all(ok.map(shrinkPhoto)).then(function (shrunk) {
            var queue = shrunk.filter(function (f) { var e = checkSize(f); if (e) errors.push(e); return !e; });
            if (errors.length) showError(errors.join('\n'));
            next(queue);
        });
        function next(queue) {
            var f = queue.shift();
            if (!f) return;
            var caption = '';
            if (!queue.length) { caption = $('[data-tc-input]').value.trim(); }
            upload(f, {body: caption}).then(function (sent) { if (sent && caption) { $('[data-tc-input]').value = ''; autosize(); } next(queue); });
        }
    }

    /**
     * WhatsApp style: the file shows at once as my own bubble (photo / file card / voice) with a progress ring; the ring's ×
     * cancels. When the server answers, the real message replaces it; on failure it stays with "Not sent" and Retry.
     */
    function pendingHtml(file, label, extra) {
        var ring = '<span class="tc-ring" data-tc-ring><svg viewBox="0 0 36 36" aria-hidden="true"><circle class="tc-ring-bg" cx="18" cy="18" r="15.5"/>' +
            '<circle class="tc-ring-fg" cx="18" cy="18" r="15.5" pathLength="100"/></svg><button type="button" data-tc-cancel title="' + esc(t('Cancel')) + '" aria-label="' + esc(t('Cancel')) + ' ' + esc(label) + '"><i class="bi bi-x-lg"></i></button></span>';
        var isImage = /^image\/(png|jpe?g|gif|webp|bmp)$/i.test(file.type || ''), body;
        if (extra && extra.voice) {
            body = '<span class="tc-voice">' + ring + '<span class="tc-track"><i></i></span><small>' + clock(extra.duration || 0) + '</small></span>';
        } else if (isImage) {
            body = '<span class="tc-thumb tc-pending-img"><img class="tc-img" src="' + esc(URL.createObjectURL(file)) + '" alt="' + esc(label) + '">' + ring + '</span>';
        } else {
            var ic = fileIcon({name: label, mime: file.type || ''});
            body = '<span class="tc-file-card"><span class="tc-file"><span class="tc-file-ic" style="background:' + ic[1] + '"><i class="bi ' + ic[0] + '"></i></span>' +
                '<span class="tc-file-main"><span class="tc-file-name">' + esc(label) + '</span><span class="tc-file-size">' + esc(size(file.size || 0)) + '</span></span>' + ring + '</span></span>';
        }
        var cap = extra && extra.body ? '<span class="tc-cap">' + linkify(esc(extra.body)) + '</span>' : '';
        return '<div class="tc-b tc-out tc-pending' + (isImage ? ' tc-media' : '') + '">' + body + cap +
            '<span class="tc-meta"><span data-tc-pending-state>' + esc(fmt(new Date().toISOString(), {hour: '2-digit', minute: '2-digit'})) + '</span><i class="bi bi-clock" title="' + esc(t('Sending...')) + '"></i></span></div>';
    }

    // ---- screen capture + mark up (Alt+P) ------------------------------------------------------------
    function loadScript(src, ready) {
        if (ready()) return Promise.resolve(ready());
        return new Promise(function (resolve, reject) {
            var s = document.createElement('script');
            s.src = src;
            s.onload = function () { ready() ? resolve(ready()) : reject(new Error(src)); };
            s.onerror = reject;
            document.head.appendChild(s);
        });
    }
    /**
     * A picture of the page as the user sees it (this panel and its pop-ups left out), opened in the mark-up editor when
     * the app has one (arrows, boxes, highlighter, blur ...); Done sends it like an attached photo, Cancel sends nothing.
     */
    var capturing = false;
    function captureScreen() {
        var lib = panel.getAttribute('data-capture-lib'), editorSrc = panel.getAttribute('data-editor-src');
        if (!lib || !state.conv || capturing) return;
        capturing = true;
        var info = $('[data-tc-info]'), btn = $('[data-tc-att="screen"]'), convId = state.conv.id;
        info.hidden = false; info.textContent = t('Taking the screen picture...');
        if (btn) btn.disabled = true;
        closeMsgMenu(); toggleEmoji(false);
        var toasts = document.querySelector('[data-tc-toasts]');
        loadScript(lib, function () { return window.html2canvas; }).then(function (h2c) {
            return h2c(document.body, {
                useCORS: true, logging: false, scale: Math.min(window.devicePixelRatio || 1, 1.5),
                x: window.scrollX, y: window.scrollY, width: window.innerWidth, height: window.innerHeight,
                ignoreElements: function (el) { return el === panel || el === toasts; }
            });
        }).then(function (canvas) {
            return new Promise(function (resolve) { canvas.toBlob(resolve, 'image/jpeg', 0.85); });
        }).then(function (blob) {
            if (!blob) throw new Error('empty');
            info.hidden = true;
            if (!editorSrc) return blob;
            var strings = {};
            try { strings = JSON.parse(panel.getAttribute('data-editor-i18n') || '{}'); } catch (e) {}
            return loadScript(editorSrc, function () { return window.FKScreenshotEditor; }).then(function (ed) { return ed.open(blob, strings, {unchangedAsBlob: true}); });
        }).then(function (edited) {
            if (!edited || !state.conv || state.conv.id !== convId) return;
            var stamp = new Date().toISOString().slice(0, 16).replace(/[-:T]/g, '');
            uploadFiles([new File([edited], t('screen-capture') + '-' + stamp + '.jpg', {type: 'image/jpeg'})]);
        }).catch(function () {
            info.hidden = true;
            showError(t('Could not take the screen picture.'));
        }).then(function () {
            capturing = false;
            if (btn) btn.disabled = false;
            focusComposer();
        });
    }

    /** Posts one file with XHR (for the progress ring); resolves true when sent. */
    function upload(file, extra, name) {
        var convId = state.conv.id, label = name || file.name || t('Voice clip');
        if (extra && extra.voice) label = t('Voice clip');
        var box = $('[data-tc-msgs]'), hello = box.querySelector('.tc-hello');
        if (hello) hello.remove();
        box.insertAdjacentHTML('beforeend', pendingHtml(file, label, extra));
        var el = box.lastElementChild, fg = el.querySelector('.tc-ring-fg'), img = el.querySelector('.tc-pending-img img');
        box.scrollTop = box.scrollHeight;
        var done = function () { if (img) URL.revokeObjectURL(img.src); el.remove(); };

        return new Promise(function (resolve) {
            var fd = new FormData();
            fd.append('file', file, name || file.name);
            Object.keys(extra || {}).forEach(function (k) { if (extra[k] !== '' && extra[k] != null) fd.append(k, extra[k]); });
            var xhr = new XMLHttpRequest();
            xhr.open('POST', base + '/conversations/' + convId + '/files');
            xhr.setRequestHeader('Accept', 'application/json');
            xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
            xhr.setRequestHeader('X-CSRF-TOKEN', csrf);
            var failed = function (msg) {
                // stays in the chat as "Not sent": Retry sends the same file again, × drops it
                el.classList.add('tc-failed');
                var r = el.querySelector('[data-tc-ring]');
                if (r) r.outerHTML = '<button type="button" class="tc-retry" data-tc-retry title="' + esc(t('Retry')) + '" aria-label="' + esc(t('Retry')) + ' ' + esc(label) + '"><i class="bi bi-arrow-clockwise"></i></button>';
                el.querySelector('.tc-meta').innerHTML = '<span class="tc-notsent"><i class="bi bi-exclamation-circle"></i> ' + esc(t('Not sent')) + '</span>' +
                    '<button type="button" class="tc-mini" data-tc-drop>' + esc(t('Remove')) + '</button>';
                el.querySelector('[data-tc-retry]').addEventListener('click', function () { done(); if (state.conv && state.conv.id === convId) upload(file, extra, name); });
                el.querySelector('[data-tc-drop]').addEventListener('click', done);
                if (msg) showError(msg);
                resolve(false);
            };
            el.querySelector('[data-tc-cancel]').addEventListener('click', function () { xhr.abort(); done(); resolve(false); });
            xhr.upload.onprogress = function (e) {
                if (e.lengthComputable && fg) fg.style.strokeDashoffset = String(100 - Math.max(4, Math.round(e.loaded / e.total * 100)));
            };
            xhr.onload = function () {
                var data = {};
                try { data = JSON.parse(xhr.responseText || '{}'); } catch (e) {}
                if (xhr.status >= 200 && xhr.status < 300 && data.message) {
                    done();
                    if (state.conv && state.conv.id === convId) { renderMessages([data.message], 'append'); lastMarked = state.lastId; }
                    resolve(true);
                } else {
                    var errs = data.errors || {};
                    failed((errs.file || errs.body || errs.duration || [])[0] || data.message || t('Could not send. Please try again.'));
                }
            };
            xhr.onerror = function () { failed(t('Could not send. Please try again.')); };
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

    /**
     * Asks for the microphone first. Blocked → a note on how to allow it (the browser will not ask again by itself) with Try again;
     * not decided yet → a note to press Allow while the browser asks. While recording, a level meter shows sound is coming in; after
     * 3 seconds of silence a warning says the microphone may be off or muted.
     */
    function startRecording() {
        if (rec || !state.conv) return;
        toggleEmoji(false);
        // browsers only give the microphone to https:// or localhost pages; on plain http:// mediaDevices does not exist at all
        if (window.isSecureContext === false) return showMicHelp('insecure');
        if (!navigator.mediaDevices || !window.MediaRecorder) { showError(t('This browser cannot record voice clips.')); return; }
        hideError(); hideMicHelp();
        // made now, inside the click: an audio context created later (after the permission prompt) often starts "suspended"
        // and then hears nothing, which would show the "No sound" warning while the microphone works
        if (!meterCtx) {
            try { var AC = window.AudioContext || window.webkitAudioContext; meterCtx = new AC(); } catch (e) { meterCtx = null; }
        }
        if (meterCtx && meterCtx.state === 'suspended') meterCtx.resume().catch(function () {});
        var ask = navigator.permissions && navigator.permissions.query ? navigator.permissions.query({name: 'microphone'}).catch(function () { return null; }) : Promise.resolve(null);
        ask.then(function (perm) {
            if (perm && perm.state === 'denied') return showMicHelp('blocked');
            if (perm && perm.state === 'prompt') showMicHelp('asking');
            return navigator.mediaDevices.getUserMedia({audio: true}).then(beginRecording, function (err) {
                var name = err && err.name;
                showMicHelp(name === 'NotFoundError' || name === 'OverconstrainedError' ? 'none' : (name === 'NotReadableError' || name === 'AbortError' ? 'busy' : 'blocked'));
            });
        });
    }

    function showMicHelp(kind) {
        var text = {
            asking: t('Your browser is asking to use the microphone. Choose Allow.'),
            blocked: t('The microphone is blocked for this site. Click the lock icon next to the web address, set Microphone to Allow, then press Try again.'),
            none: t('No microphone was found. Connect one or turn it on, then press Try again.'),
            busy: t('The microphone is being used by another app. Close it, then press Try again.'),
            insecure: t('Voice clips need a secure address (https://). This page is open with http://, so the browser does not allow the microphone.')
        }[kind];
        var box = $('[data-tc-mic-help]'), action = '';
        if (kind === 'insecure') {
            var secure = location.href.replace(/^http:/, 'https:');
            action = '<a href="' + esc(secure) + '" data-tc-secure>' + esc(t('Open the secure page')) + '</a>';
        } else if (kind !== 'asking') {
            action = '<button type="button" data-tc-mic-retry>' + esc(t('Try again')) + '</button>';
        }
        box.innerHTML = '<i class="bi bi-mic-mute"></i><span>' + esc(text) + '</span>' + action;
        box.hidden = false;
        var retry = box.querySelector('[data-tc-mic-retry], [data-tc-secure]');
        if (retry) retry.focus();
    }
    function hideMicHelp() { var b = $('[data-tc-mic-help]'); if (b) { b.hidden = true; b.innerHTML = ''; } }

    var meterCtx = null;   // one audio context for the level meter, reused for every clip

    function beginRecording(stream) {
        hideMicHelp();
        var mime = recorderMime(), mr = new MediaRecorder(stream, mime ? {mimeType: mime} : undefined);
        rec = {mr: mr, stream: stream, chunks: [], started: Date.now(), send: false, tick: null, mime: mr.mimeType || mime, heard: 0};
        mr.ondataavailable = function (e) { if (e.data && e.data.size) rec.chunks.push(e.data); };
        mr.onstop = finishRecording;
        mr.start(250);
        // level meter: is sound really coming in?
        try {
            var ac = meterCtx, an = ac.createAnalyser();
            an.fftSize = 1024;
            rec.src = ac.createMediaStreamSource(stream);
            rec.src.connect(an);
            if (ac.state === 'suspended') ac.resume().catch(function () {});
            rec.an = an; rec.buf = new Float32Array(an.fftSize);
        } catch (e) { rec.an = null; }
        $('[data-tc-compose]').hidden = true;
        $('[data-tc-recorder]').hidden = false;
        $('[data-tc-rec-max]').textContent = t('max :t', {t: clock(voiceMax)});
        $('[data-tc-rec-label]').textContent = t('Recording...');
        $('[data-tc-hint]').textContent = t('Enter stop & send · Esc cancel');
        $('[data-tc-rec-send]').focus();
        rec.tick = setInterval(function () {
            var sec = (Date.now() - rec.started) / 1000;
            $('[data-tc-rec-time]').textContent = clock(sec);
            // the meter only judges while its audio context really runs; otherwise it stays quiet instead of warning
            if (rec.an && meterCtx && meterCtx.state === 'running') {
                rec.an.getFloatTimeDomainData(rec.buf);
                var sum = 0;
                for (var i = 0; i < rec.buf.length; i++) sum += rec.buf[i] * rec.buf[i];
                var rms = Math.sqrt(sum / rec.buf.length);   // 0 … 1; normal speech is about 0.02 – 0.2
                $('[data-tc-rec-level]').style.width = Math.min(100, Math.sqrt(rms) * 260) + '%';
                if (rms > 0.0015) rec.heard = Date.now();   // a quiet voice or a distant microphone still counts
                var silent = sec > 4 && Date.now() - (rec.heard || rec.started) > 4000;
                $('[data-tc-rec-label]').textContent = silent ? t('No sound. Is your microphone on and not muted?') : t('Recording...');
                $('[data-tc-recorder]').classList.toggle('tc-silent', silent);
            }
            if (sec >= voiceMax) stopRecording(true);
        }, 200);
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
        if (r.src) { try { r.src.disconnect(); } catch (e) {} }
        $('[data-tc-recorder]').hidden = true;
        $('[data-tc-recorder]').classList.remove('tc-silent');
        $('[data-tc-compose]').hidden = false;
        $('[data-tc-hint]').textContent = t('Enter send · / share · @ mention · Alt+U attach · Alt+V voice · F1 all keys');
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
    function mentionToken() {
        if (!state.conv || state.conv.type !== 'group' || !state.members.length) return null;
        var i = $('[data-tc-input]'), before = i.value.slice(0, i.selectionStart || 0), m = before.match(/(^|\s)@([^\s@]{0,20})$/);
        return m ? {q: m[2], start: before.length - m[2].length - 1, end: before.length} : null;
    }
    function loadModules() {
        if (modules) return Promise.resolve(modules);
        return api('GET', '/document-types').then(function (d) { modules = d.items || []; return modules; }).catch(function () { modules = []; return modules; });
    }
    function startSlash(mod) {
        slash = mod;
        var tag = $('[data-tc-slash]'), i = $('[data-tc-input]');
        tag.hidden = false;
        tag.innerHTML = '<i class="bi ' + esc(mod.icon) + '"></i>' + esc(mod.label) + '<button type="button" data-tc-slash-off title="' + esc(t('Remove')) + ' (Esc)" aria-label="' + esc(t('Remove')) + '"><i class="bi bi-x"></i></button>';
        i.value = ''; autosize();
        i.placeholder = t('Search :module by number or name', {module: mod.label});
        i.focus();
        searchSlash();
    }
    function endSlash(keepText) {
        if (!slash) return;
        slash = null;
        var i = $('[data-tc-input]');
        $('[data-tc-slash]').hidden = true; $('[data-tc-slash]').innerHTML = '';
        i.placeholder = t('Message ( / to share )');
        if (!keepText) i.value = '';
        closePicker();
    }
    function searchSlash() {
        var mod = slash, q = $('[data-tc-input]').value.trim();
        clearTimeout(picker.timer);
        picker.timer = setTimeout(function () {
            api('GET', '/documents?type=' + encodeURIComponent(mod.type) + (q ? '&q=' + encodeURIComponent(q) : '')).then(function (d) {
                if (slash !== mod || $('[data-tc-input]').value.trim() !== q) return;
                picker.mode = 'doc'; picker.token = {slash: true}; picker.items = d.items || []; picker.index = 0; picker.empty = t('No results.');
                renderPicker();
            }).catch(function () {});
        }, q ? 220 : 0);
    }
    function checkPicker() {
        if (slash) return searchSlash();
        var i0 = $('[data-tc-input]'), sm = i0.value.match(/^\/(\S*)$/);
        if (sm && (i0.selectionStart || 0) === i0.value.length) {
            clearTimeout(picker.timer);
            return loadModules().then(function (list) {
                var now = $('[data-tc-input]').value.match(/^\/(\S*)$/);
                if (!now || slash || !list.length) return closePicker();
                var q = now[1].toLowerCase();
                picker.mode = 'modules'; picker.token = {modules: true}; picker.index = 0; picker.empty = t('No results.');
                picker.items = list.filter(function (m) { return !q || m.label.toLowerCase().indexOf(q) !== -1 || m.type.indexOf(q) !== -1; });
                renderPicker();
            });
        }
        var mt = mentionToken();
        clearTimeout(picker.timer);
        if (mt) {
            var q = mt.q.toLowerCase();
            picker.mode = 'mention'; picker.token = mt; picker.index = 0;
            picker.items = state.members.filter(function (p) { return !p.me && p.name.toLowerCase().indexOf(q) !== -1; }).slice(0, 8);
            if (!picker.items.length) return closePicker();
            return renderPicker();
        }
        picker.mode = 'doc';
        var tok = hashToken();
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
        box.setAttribute('aria-label', picker.mode === 'mention' ? t('Mention someone') : (picker.mode === 'modules' ? t('Pick what to share') : t('Type # and a number to link a job or invoice')));
        var head = picker.mode === 'modules' ? '<div class="tc-pick-head">' + esc(t('Pick what to share')) + '</div>'
            : (picker.token && picker.token.slash && !$('[data-tc-input]').value.trim() && picker.items.length ? '<div class="tc-pick-head">' + esc(t('Latest')) + '</div>' : '');
        box.innerHTML = head + (picker.items.length ? picker.items.map(function (d, n) {
            if (picker.mode === 'modules') {
                return '<button type="button" class="tc-pick tc-pick-module' + (n === picker.index ? ' active' : '') + '" role="option" data-tc-pick="' + n + '" aria-selected="' + (n === picker.index) + '">' +
                    '<i class="bi ' + esc(d.icon) + '"></i><span class="tc-pick-main"><span class="tc-pick-no">' + esc(d.label) + '</span></span><i class="bi bi-chevron-right tc-flip"></i></button>';
            }
            if (picker.mode === 'mention') {
                return '<button type="button" class="tc-pick' + (n === picker.index ? ' active' : '') + '" role="option" data-tc-pick="' + n + '" aria-selected="' + (n === picker.index) + '">' +
                    avatar(d) + '<span class="tc-pick-main"><span class="tc-pick-no">' + esc(d.name) + '</span><span class="tc-pick-sub">' + esc(d.subtitle || '') + '</span></span></button>';
            }
            return '<button type="button" class="tc-pick' + (n === picker.index ? ' active' : '') + '" role="option" data-tc-pick="' + n + '" aria-selected="' + (n === picker.index) + '">' +
                '<i class="bi ' + esc(d.icon || 'bi-file-earmark') + '"></i><span class="tc-pick-main"><span class="tc-pick-no">' + esc(d.no) + '<small>' + esc(d.label) + '</small></span>' +
                '<span class="tc-pick-sub">' + esc(d.sub || '') + '</span></span></button>';
        }).join('') : '<div class="tc-empty" style="padding:14px">' + esc(picker.empty || t('No documents found.')) + '</div>');
        picker.empty = null;
        var act = box.querySelector('.tc-pick.active');
        if (act) act.scrollIntoView({block: 'nearest'});
    }
    function closePicker() { picker.items = []; picker.token = null; var b = $('[data-tc-picker]'); if (b) { b.hidden = true; b.innerHTML = ''; } }
    function pick(n) {
        var d = picker.items[n], tok = picker.token, i = $('[data-tc-input]');
        if (!d || !tok) return;
        if (picker.mode === 'modules') { closePicker(); return startSlash(d); }
        if (tok.slash) { endSlash(); setDoc(d); return i.focus(); }
        if (picker.mode === 'mention') {
            var ins = '@' + d.name + ' ';
            i.value = i.value.slice(0, tok.start) + ins + i.value.slice(tok.end);
            i.setSelectionRange(tok.start + ins.length, tok.start + ins.length);
            closePicker(); autosize(); i.focus();
            return;
        }
        i.value = (i.value.slice(0, tok.start) + i.value.slice(tok.end)).replace(/\s{2,}/g, ' ');
        i.setSelectionRange(tok.start, tok.start);
        setDoc(d); closePicker(); autosize(); i.focus();
    }
    function setDoc(d) {
        pendingDoc = d;
        var chip = $('[data-tc-doc-chip]');
        chip.hidden = !d;
        if (panel) syncSend();
        chip.innerHTML = d ? '<i class="bi ' + esc(d.icon || 'bi-file-earmark') + '"></i><span>' + esc(d.label + ' ' + d.no + (d.sub ? ' · ' + d.sub : '')) +
            '</span><button type="button" data-tc-doc-remove title="' + esc(t('Remove')) + '" aria-label="' + esc(t('Remove')) + '"><i class="bi bi-x-lg"></i></button>' : '';
    }

    function showError(msg) {
        if (state.view === 'home') { state.notice = msg; return loadList(); }   // the home view shows it above the list
        var e = $('[data-tc-error]'); e.textContent = msg; e.hidden = false;
    }
    function hideError() { var e = $('[data-tc-error]'); e.hidden = true; e.textContent = ''; }
    function focusComposer() { setTimeout(function () { var i = $('[data-tc-input]'); if (i && isOpen()) i.focus(); }, 0); }
    function autosize() {
        var i = $('[data-tc-input]'); i.style.height = 'auto'; i.style.height = Math.min(i.scrollHeight, 120) + 'px';
        syncSend();
    }
    /** The round button is the microphone until something is typed (or a document is picked), then Send. */
    function syncSend() {
        var i = $('[data-tc-input]'), has = !!(i.value.trim() || pendingDoc) && !slash;
        $('[data-tc-send]').hidden = !has;
        $('[data-tc-mic]').hidden = has;
    }

    // ---- the paperclip's menu ---------------------------------------------------------------------
    function toggleAttach(force) {
        var m = $('[data-tc-attach-menu]'), btn = $('[data-tc-attach]'), show = force == null ? m.hidden : force;
        if (show) { toggleEmoji(false); closePicker(); }
        m.hidden = !show;
        btn.setAttribute('aria-expanded', show ? 'true' : 'false');
        if (show) m.querySelector('button').focus();
    }
    function attachPick(kind) {
        toggleAttach(false);
        if (kind === 'file') return $('[data-tc-file]').click();
        if (kind === 'photo') return $('[data-tc-photo]').click();
        if (kind === 'screen') return captureScreen();
        // document: the "/" share menu
        var i = $('[data-tc-input]');
        if (!i.value.trim()) { i.value = '/'; }
        i.focus(); i.setSelectionRange(i.value.length, i.value.length);
        autosize(); checkPicker();
    }
    function attachNav(e) {
        var m = $('[data-tc-attach-menu]');
        if (m.hidden || !m.contains(document.activeElement)) return false;
        var items = Array.prototype.slice.call(m.querySelectorAll('button')), at = items.indexOf(document.activeElement);
        if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); toggleAttach(false); $('[data-tc-attach]').focus(); return true; }
        if (/^Arrow/.test(e.key)) {
            e.preventDefault();
            var step = e.key === 'ArrowRight' || e.key === 'ArrowDown' ? 1 : -1;
            if (document.dir === 'rtl' && (e.key === 'ArrowRight' || e.key === 'ArrowLeft')) step = -step;
            items[(at + step + items.length) % items.length].focus();
            return true;
        }
        if (e.key === 'Tab') toggleAttach(false);
        return false;
    }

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
        var q = '?since=' + state.since + (openId ? '&open=' + openId + '&after=' + state.lastId + '&rx=' + state.rx : '');
        api('GET', '/poll' + q).then(function (data) {
            setUnread(data.unread_total || 0);
            var incoming = data.incoming || [];
            state.since = Math.max(state.since, data.latest_id || 0);
            if (data.open_gone && state.conv && data.open_gone === state.conv.id) {
                state.notice = t('You are no longer in this chat.');
                showHome('inbox');
            }
            if (data.open && state.conv && data.open.id === state.conv.id) {
                renderMessages(data.open.messages || [], 'append');
                if (data.open.reactions) Object.keys(data.open.reactions).forEach(function (mid) { setReactions(mid, data.open.reactions[mid]); });
                if (data.open.rx) state.rx = Math.max(state.rx, data.open.rx);
                if ((data.open.delivered_upto || 0) > state.delivUpto) { state.delivUpto = data.open.delivered_upto; updateTicks(); }
                if (data.open.read_upto > state.readUpto || (data.open.read_any || 0) > state.readAny) {
                    state.readUpto = Math.max(state.readUpto, data.open.read_upto); state.readAny = Math.max(state.readAny, data.open.read_any || 0); updateTicks();
                }
                // someone joined, left or the group was renamed: refresh the header and the member list
                // someone joined (also added by another app without a system line), left, or the group was renamed
                var joined = state.conv.type === 'group' && data.open.members && data.open.members !== state.conv.members;
                if (joined || ((data.open.messages || []).some(function (m) { return m.type === 'system'; }) && state.conv.type === 'group')) refreshGroupHeader();
                if (data.open.online) setOnline(data.open.online);
                if ((data.open.messages || []).length) markRead();
            }
            var opened = false;
            incoming.forEach(function (m) {
                var watching = isOpen() && !document.hidden && state.view === 'chat' && state.conv && state.conv.id === m.conversation_id;
                if (watching) { if (m.alert !== false) blinkMessage(m.id); return; }
                if (m.alert === false) return;
                // the first such message opens its chat; any more from other chats show as pop-up cards
                if (!opened && canAutoOpen()) {
                    opened = true;
                    if (document.hidden) notify(m, true);   // desktop notification only
                    open(m.conversation_id, {quiet: true, blink: m.id});
                    return;
                }
                notify(m);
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

    // ---- tab title ---------------------------------------------------------------------------------
    // A message that comes while this tab is in the background shows in the tab's title, swapping every 1.5 s with
    // "(unread) page title", like WhatsApp Web; coming back to the tab puts the page's own title back.
    var baseTitle = null, titleTimer = null;
    function titleAlert(who, text) {
        if (!document.hidden) return;
        if (baseTitle === null) baseTitle = document.title;
        clearInterval(titleTimer);
        var line = '💬 ' + who + ': ' + (text || t('New message')).replace(/\s+/g, ' ').slice(0, 60), on = true;
        var swap = function () {
            document.title = on ? line : (state.unread ? '(' + (state.unread > 99 ? '99+' : state.unread) + ') ' : '') + baseTitle;
            on = !on;
        };
        swap();
        titleTimer = setInterval(swap, 1500);
    }
    function titleRestore() {
        clearInterval(titleTimer); titleTimer = null;
        if (baseTitle !== null) { document.title = baseTitle; baseTitle = null; }
    }

    // ---- notifications ----------------------------------------------------------------------------
    function notify(m, desktopOnly) {
        var text = m.preview || m.body || '', title = m.name + (m.group ? ' · ' + m.group : '');
        titleAlert(title, text);
        if (document.hidden && 'Notification' in window && Notification.permission === 'granted') {
            try {
                var n = new Notification(title, {body: text.slice(0, 140), tag: 'team-chat-' + m.conversation_id, lang: lang});
                n.onclick = function () { window.focus(); open(m.conversation_id); n.close(); };
            } catch (e) {}
        }
        var box = document.querySelector('[data-tc-toasts]');
        if (!box || desktopOnly) return;
        var old = box.querySelector('[data-tc-toast="' + m.conversation_id + '"]');
        if (old) old.remove();
        var el = document.createElement('button');
        el.type = 'button'; el.className = 'tc-toast tc-blink'; el.setAttribute('data-tc-toast', m.conversation_id);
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
            // a host button that opens a chat of its own (e.g. a job's group): POST to its URL, which answers {conversation: {id}}
            var thread = e.target.closest('[data-team-chat-thread]');
            if (thread && !thread.disabled) {
                e.preventDefault();
                thread.disabled = true;
                fetch(thread.getAttribute('data-team-chat-thread'), {method: 'POST', credentials: 'same-origin',
                    headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf}})
                    .then(function (r) { return r.json().then(function (d) { if (!r.ok) throw d; return d; }); })
                    .then(function (d) { open(d.conversation.id); })
                    .catch(function (d) { if (window.toastr) toastr.error((d && d.message) || t('Could not load. Please try again.')); })
                    .then(function () { thread.disabled = false; });
            }
        });
        document.addEventListener('keydown', function (e) {
            if (e.altKey && !e.ctrlKey && !e.metaKey && !e.shiftKey && e.code === 'KeyC') { e.preventDefault(); e.stopPropagation(); toggle(); }
        }, true);

        // a press anywhere outside the emoji box (other than its own button) closes it
        document.addEventListener('mousedown', function (e) {
            var box = panel && $('[data-tc-emoji-box]');
            if (box && !box.hidden && !box.contains(e.target) && !e.target.closest('[data-tc-emoji]')) toggleEmoji(false);
        }, true);

        // right-click, or a long press (finger or held mouse button), opens the message menu (like WhatsApp)
        var msgs = $('[data-tc-msgs]'), pressTimer = null, longPressed = false;
        msgs.addEventListener('contextmenu', function (e) {
            var b = e.target.closest('[data-tc-msg]');
            if (!b || b.classList.contains('tc-sys') || String(window.getSelection() || '').trim() || e.target.closest('a')) return;
            e.preventDefault();
            openMsgMenu(b);
        });
        msgs.addEventListener('pointerdown', function (e) {
            longPressed = false;
            var b = e.target.closest('[data-tc-msg]');
            if (e.button !== 0 || !b || b.classList.contains('tc-sys') || e.target.closest('[data-tc-act], .tc-react, a, audio, [data-tc-play], [data-tc-track]')) return;
            clearTimeout(pressTimer);
            pressTimer = setTimeout(function () { longPressed = true; openMsgMenu(b); if (navigator.vibrate) navigator.vibrate(15); }, 480);
        });
        // the click that ends a long press must not open the photo / close the menu it just opened
        msgs.addEventListener('click', function (e) {
            if (longPressed) { longPressed = false; e.preventDefault(); e.stopPropagation(); }
        }, true);
        ['pointerup', 'pointercancel', 'pointermove'].forEach(function (ev) {
            msgs.addEventListener(ev, function (e) { if (ev !== 'pointermove' || Math.abs(e.movementX) + Math.abs(e.movementY) > 6) clearTimeout(pressTimer); });
        });
        msgs.addEventListener('scroll', function () { clearTimeout(pressTimer); });

        panel.addEventListener('click', function (e) {
            var el;
            if (e.target.closest('[data-tc-close]')) return close();
            if (panel.classList.contains('tc-min')) { if (e.target.closest('header')) open(); return; }
            if (e.target.closest('[data-tc-min]')) return minimise();
            if (e.target.closest('[data-tc-back]')) return showHome();
            if (e.target.closest('[data-tc-new]')) { $('[data-tc-search]').value = ''; return showHome('people'); }
            if (e.target.closest('[data-tc-new-group]')) return openGroupForm('new');
            if (e.target.closest('[data-tc-form-back]')) return closeForm();
            if (e.target.closest('[data-tc-form-save]')) return saveForm();
            if ((el = e.target.closest('[data-tc-toggle]'))) return toggleFormPerson(+el.getAttribute('data-tc-toggle'));
            if ((el = e.target.closest('[data-tc-unpick]'))) { delete form.selected[el.getAttribute('data-tc-unpick')]; renderForm(); return $('[data-tc-form-search]').focus(); }
            if (e.target.closest('[data-tc-info-open]')) return openInfo();
            if (e.target.closest('[data-tc-info-back]')) { showView('chat'); return focusComposer(); }
            if (e.target.closest('[data-tc-add-people]')) return openGroupForm('add');
            if (e.target.closest('[data-tc-rename]')) return renameGroup();
            if ((el = e.target.closest('[data-tc-pick-react]'))) return react(+el.closest('[data-tc-msgmenu]').getAttribute('data-for'), el.getAttribute('data-tc-pick-react'));
            if ((el = e.target.closest('[data-tc-msg-info]'))) return openMsgInfo(+el.closest('[data-tc-msgmenu]').getAttribute('data-for'));
            if ((el = e.target.closest('[data-tc-msg-copy]'))) {
                var mm = el.closest('[data-tc-msgmenu]'), txt = mm._copy || '';
                if (navigator.clipboard) navigator.clipboard.writeText(txt).catch(function () {});
                return closeMsgMenu(true);
            }
            if ((el = e.target.closest('[data-tc-msginfo-back]'))) { showView('chat'); return focusComposer(); }
            if ((el = e.target.closest('[data-tc-act]'))) return openMsgMenu(el.closest('[data-tc-msg]'));
            if ((el = e.target.closest('[data-tc-react]'))) return react(+el.closest('[data-tc-msg]').getAttribute('data-tc-msg'), el.getAttribute('data-tc-react'));
            if (!e.target.closest('[data-tc-msgmenu]')) closeMsgMenu();
            if ((el = e.target.closest('[data-tc-dm]'))) return startWith(+el.getAttribute('data-tc-dm'));
            if ((el = e.target.closest('[data-tc-admin]'))) return setAdmin(+el.getAttribute('data-tc-admin'), el.getAttribute('data-tc-admin-set') === '1', el);
            if ((el = e.target.closest('[data-tc-remove]'))) return removeMember(+el.getAttribute('data-tc-remove'), el);
            if ((el = e.target.closest('[data-tc-leave]'))) return removeMember(me, el);
            if (e.target.closest('[data-tc-send]')) return send();
            if (e.target.closest('[data-tc-attach]')) return toggleAttach();
            if ((el = e.target.closest('[data-tc-att]'))) return attachPick(el.getAttribute('data-tc-att'));
            if (!e.target.closest('[data-tc-attach-menu]')) toggleAttach(false);
            if (e.target.closest('[data-tc-emoji]')) return toggleEmoji();
            if ((el = e.target.closest('[data-tc-emoji-tab]'))) { emojiTab = el.getAttribute('data-tc-emoji-tab'); renderEmoji(); return el.focus(); }
            if ((el = e.target.closest('[data-tc-emo]'))) { insertEmoji(el.getAttribute('data-tc-emo')); return el.focus(); }
            if ((el = e.target.closest('[data-tc-sticker]'))) return sendSticker(el.getAttribute('data-tc-sticker'));
            if (e.target.closest('[data-tc-mic]') || e.target.closest('[data-tc-mic-retry]')) return startRecording();
            if (e.target.closest('[data-tc-rec-send]')) return stopRecording(true);
            if (e.target.closest('[data-tc-rec-cancel]')) return stopRecording(false);
            if (e.target.closest('[data-tc-doc-remove]')) { setDoc(null); return focusComposer(); }
            if (e.target.closest('[data-tc-slash-off]')) { endSlash(); return focusComposer(); }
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
            if (panel.classList.contains('tc-min')) { if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); close(); } return; }
            var pickerOpen = !$('[data-tc-picker]').hidden && picker.items.length;
            if (rec && (e.key === 'Escape' || e.key === 'Enter')) { e.preventDefault(); e.stopPropagation(); stopRecording(e.key === 'Enter'); return; }
            if (slash && e.target.matches('[data-tc-input]') && e.key === 'Backspace' && !e.target.value) {
                e.preventDefault(); endSlash(); e.target.value = '/'; return checkPicker();
            }
            if (!$('[data-tc-emoji-box]').hidden && emojiNav(e)) return;
            if (menuNav(e)) return;
            if (attachNav(e)) return;
            if (e.key === 'Escape' && state.view === 'msg-info') { e.preventDefault(); e.stopPropagation(); showView('chat'); return focusComposer(); }
            if (e.key === 'Escape') {
                e.preventDefault(); e.stopPropagation();
                if (!$('[data-tc-emoji-box]').hidden) { toggleEmoji(false); return $('[data-tc-input]').focus(); }
                if (slash) return endSlash();
                if (!$('[data-tc-picker]').hidden) return closePicker();
                if (state.view === 'group-form') return closeForm();
                if (state.view === 'info') { showView('chat'); return focusComposer(); }
                state.view === 'chat' ? showHome() : close();
                return;
            }
            if (state.view === 'group-form') {
                var rows = Array.prototype.slice.call(panel.querySelectorAll('[data-tc-form-list] .tc-item')), at = rows.indexOf(document.activeElement);
                if (e.key === 'Enter' && e.target.matches('[data-tc-group-name]')) { e.preventDefault(); return $('[data-tc-form-search]').focus(); }
                if (e.key === 'ArrowDown' && rows.length) { e.preventDefault(); return rows[Math.min(at + 1, rows.length - 1)].focus(); }
                if (e.key === 'ArrowUp' && rows.length) { e.preventDefault(); return at <= 0 ? $('[data-tc-form-search]').focus() : rows[at - 1].focus(); }
                if (e.key === ' ' && at !== -1) { e.preventDefault(); return toggleFormPerson(+rows[at].getAttribute('data-tc-toggle')); }
                if (e.key === 'Enter' && (at !== -1 || e.target.matches('[data-tc-form-search]'))) { e.preventDefault(); return saveForm(); }
                return;
            }
            if (state.view === 'info' && e.key === 'Enter' && e.target.matches('[data-tc-rename-input]')) { e.preventDefault(); return renameGroup(); }
            if (e.altKey && !e.ctrlKey && !e.metaKey && !e.shiftKey && e.code === 'KeyB' && state.prevId) {
                e.preventDefault(); e.stopPropagation();
                return openConversation(state.prevId);
            }
            if (state.view === 'chat' && e.altKey && !e.ctrlKey && !e.metaKey && e.code === 'KeyP' && $('[data-tc-att="screen"]')) {
                e.preventDefault(); e.stopPropagation();
                return captureScreen();
            }
            if (state.view === 'chat' && e.altKey && !e.ctrlKey && !e.metaKey && (e.code === 'KeyU' || e.code === 'KeyV' || e.code === 'KeyE')) {
                e.preventDefault(); e.stopPropagation();
                return e.code === 'KeyU' ? toggleAttach() : (e.code === 'KeyE' ? toggleEmoji() : startRecording());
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
                var tabs = ['inbox', 'people', 'groups'], ti = tabs.indexOf(state.tab);
                showHome(tabs[(ti + (e.key === 'ArrowRight' ? 1 : 2)) % 3]);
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
        $('[data-tc-form-search]').addEventListener('input', renderForm);
        $('[data-tc-input]').addEventListener('click', checkPicker);
        // leaving the box closes the list, unless focus moved into the list or came straight back (a pick by mouse refocuses the box)
        $('[data-tc-input]').addEventListener('blur', function () {
            setTimeout(function () {
                var el = document.activeElement;
                if (el && (el.matches('[data-tc-input]') || el.closest('[data-tc-picker]'))) return;
                closePicker();
            }, 150);
        });
        $('[data-tc-input]').addEventListener('paste', function (e) {
            var files = e.clipboardData && e.clipboardData.files;
            if (files && files.length) { e.preventDefault(); uploadFiles(files); }
        });
        $('[data-tc-file]').addEventListener('change', function () { uploadFiles(this.files); this.value = ''; });
        $('[data-tc-photo]').addEventListener('change', function () { uploadFiles(this.files); this.value = ''; });
        var chatView = $('[data-tc-view="chat"]'), drop = $('[data-tc-drop]'), depth = 0;
        chatView.addEventListener('dragenter', function (e) { if (hasFiles(e)) { depth++; drop.hidden = false; } });
        chatView.addEventListener('dragleave', function () { if (--depth <= 0) { depth = 0; drop.hidden = true; } });
        chatView.addEventListener('dragover', function (e) { if (hasFiles(e)) e.preventDefault(); });
        chatView.addEventListener('drop', function (e) {
            depth = 0; drop.hidden = true;
            if (hasFiles(e)) { e.preventDefault(); uploadFiles(e.dataTransfer.files); }
        });
        $('[data-tc-msgs]').addEventListener('scroll', function () { if (this.scrollTop < 40 && this.querySelector('.tc-more')) loadOlder(); });

        document.addEventListener('visibilitychange', function () { if (!document.hidden) { titleRestore(); markRead(); schedule(500); } else schedule(); });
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
        // the mic stays visible on http:// so pressing it can explain why recording needs https://
        if (window.isSecureContext !== false && (!navigator.mediaDevices || !window.MediaRecorder)) { var mic = $('[data-tc-mic]'); if (mic) mic.hidden = true; }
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
