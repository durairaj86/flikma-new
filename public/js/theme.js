/*
 * Flikma appearance: Light / Dark / System.
 * The choice is kept per device in localStorage ("flikma-theme"); "system" follows the operating system live.
 * This file is loaded in <head> before the stylesheets, so the right colours are on the page before anything paints.
 *
 *   FKTheme.pref()          → 'light' | 'dark' | 'system'   (what the user chose)
 *   FKTheme.effective()     → 'light' | 'dark'              (what is shown now)
 *   FKTheme.set('dark')     → choose and apply
 *   document event "fk:themechange" (detail: {pref, theme}) fires on every change, for charts etc.
 */
(function () {
    var KEY = 'flikma-theme';
    var root = document.documentElement;
    var mq = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;

    function stored() {
        try {
            var v = localStorage.getItem(KEY);
            return v === 'dark' || v === 'light' || v === 'system' ? v : 'light';
        } catch (e) { return 'light'; }
    }

    function resolve(pref) {
        return pref === 'system' ? (mq && mq.matches ? 'dark' : 'light') : pref;
    }

    // The sidebar has its own picker (Light, Dark, Indigo, Ocean, Forest). In a dark app its "Light" choice would be a white
    // slab, so there it shows the dark preset; the other presets are unaffected.
    function sidebarAttr(theme) {
        var s = 'light';
        try { s = localStorage.getItem('flikma-sidebar-theme') || 'gray'; } catch (e) {}
        return theme === 'dark' && s === 'light' ? 'dark' : s;
    }

    function apply(fire) {
        var pref = stored(), theme = resolve(pref);
        root.setAttribute('data-theme', theme);
        root.setAttribute('data-bs-theme', theme);       // Bootstrap 5.3's own dark mode (cards, forms, modals, tables…)
        root.setAttribute('data-theme-pref', pref);
        root.setAttribute('data-sidebar-theme', sidebarAttr(theme));
        root.style.colorScheme = theme;                   // native scrollbars, date inputs, autofill
        var meta = document.querySelector('meta[name="theme-color"]');
        if (meta) { meta.setAttribute('content', theme === 'dark' ? '#0d1117' : '#0d6efd'); }
        if (fire) {
            document.dispatchEvent(new CustomEvent('fk:themechange', { detail: { pref: pref, theme: theme } }));
        }
    }

    // Chart.js: axis text and grid lines follow the theme; charts already drawn are repainted when it changes.
    function charts() {
        if (!window.Chart || !Chart.defaults) { return; }
        var dark = resolve(stored()) === 'dark';
        Chart.defaults.color = dark ? '#9aa7b6' : '#666';
        Chart.defaults.borderColor = dark ? 'rgba(255,255,255,.09)' : 'rgba(0,0,0,.1)';
        var all = (Chart.instances && (Array.isArray(Chart.instances) ? Chart.instances : Object.values(Chart.instances))) || [];
        all.forEach(function (c) { try { c.update('none'); } catch (e) {} });
    }
    document.addEventListener('fk:themechange', charts);
    window.addEventListener('load', charts);

    window.FKTheme = {
        pref: stored,
        effective: function () { return resolve(stored()); },
        set: function (pref) {
            try { localStorage.setItem(KEY, pref); } catch (e) {}
            apply(true);
        },
        refreshSidebar: function () { apply(false); },
    };

    if (mq) {
        var onSystem = function () { if (stored() === 'system') { apply(true); } };
        if (mq.addEventListener) { mq.addEventListener('change', onSystem); } else if (mq.addListener) { mq.addListener(onSystem); }
    }
    // another tab changed it
    window.addEventListener('storage', function (e) { if (e.key === KEY || e.key === 'flikma-sidebar-theme') { apply(true); } });

    apply(false);
})();
