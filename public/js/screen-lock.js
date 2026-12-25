/* Right bar lock icon / Alt+L: locks Flikma in this browser (App\Http\Middleware\ScreenLock, ScreenLockController).
   - [data-screen-lock] or Alt+L posts to /lock, tells the other open tabs (BroadcastChannel + localStorage fallback) and goes to
     the lock screen; the other tabs go there at once too. A tab opened later is locked by the server (the lock is in the session).
   - Any request that comes back 423 (locked meanwhile) sends the page to the lock screen.
   - After unlocking, the page the user lands on (meta screen-unlocked) tells the tabs still on the lock screen to come back. */
(function () {
    'use strict';
    var meta = function (n) { var m = document.querySelector('meta[name="' + n + '"]'); return m ? m.content : ''; };
    var LOCK_URL = meta('screen-lock-url') || '/lock';
    var channel = null;
    try { channel = new BroadcastChannel('flikma-screen-lock'); } catch (e) { channel = null; }
    var going = false;

    function here() { return location.pathname + location.search + location.hash; }

    function toLockScreen() {
        if (going) return;
        going = true;
        location.replace(LOCK_URL + '?r=' + encodeURIComponent(here()));
    }

    function tell(msg) {
        if (channel) { try { channel.postMessage(msg); } catch (e) { /* closed */ } }
        try { localStorage.setItem('flikma-screen-lock', msg + ':' + Date.now()); } catch (e) { /* private mode */ }
    }

    function lock() {
        if (going) return;
        var token = meta('csrf-token');
        fetch(LOCK_URL, {
            method: 'POST',
            headers: {'X-CSRF-TOKEN': token, 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
            body: JSON.stringify({r: here()}),
            credentials: 'same-origin'
        }).then(function (res) {
            if (!res.ok && res.status !== 423) throw new Error(res.status);
            tell('lock');
            toLockScreen();
        }).catch(function () {
            if (window.toastr) toastr.error(meta('screen-lock-failed') || 'Could not lock the screen.');
        });
    }
    window.FKScreenLock = {lock: lock};

    // other tabs
    if (channel) channel.onmessage = function (e) { if (e.data === 'lock') toLockScreen(); };
    window.addEventListener('storage', function (e) { if (e.key === 'flikma-screen-lock' && /^lock/.test(e.newValue || '')) toLockScreen(); });

    // just unlocked: bring back the other tabs that sit on the lock screen
    if (meta('screen-unlocked') === '1') tell('unlock');

    // locked meanwhile (another tab, or before this page's last request): requests answer 423
    if (window.fetch) {
        var nativeFetch = window.fetch;
        window.fetch = function () {
            return nativeFetch.apply(this, arguments).then(function (res) {
                if (res.status === 423) toLockScreen();
                return res;
            });
        };
    }
    if (window.jQuery) jQuery(document).ajaxError(function (ev, xhr) { if (xhr && xhr.status === 423) toLockScreen(); });

    // the browser's back button can show an app page from its cache after locking: ask the server
    window.addEventListener('pageshow', function (e) {
        if (!e.persisted) return;
        nativeFetchStatus();
    });
    function nativeFetchStatus() {
        var url = meta('screen-lock-status');
        if (!url) return;
        fetch(url, {headers: {'Accept': 'application/json'}, credentials: 'same-origin'})
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (d) { if (d && d.locked) toLockScreen(); })
            .catch(function () {});
    }

    document.addEventListener('click', function (e) {
        var b = e.target.closest && e.target.closest('[data-screen-lock]');
        if (b) { e.preventDefault(); lock(); }
    });
    // Alt+L from anywhere (keyboard-only staff), not while the screenshot editor owns the keyboard
    document.addEventListener('keydown', function (e) {
        if (e.altKey && !e.ctrlKey && !e.metaKey && !e.shiftKey && e.code === 'KeyL') {
            if (window.FKScreenshotEditor && FKScreenshotEditor.isOpen()) return;
            e.preventDefault();
            e.stopPropagation();
            lock();
        }
    }, true);
})();
