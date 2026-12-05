// Period dropdown (resources/views/components/common/period.blade.php): fills the From / To date inputs from a ready-made range.
(function () {
    var ALL_FROM = '2000-01-01', ALL_TO = '2099-12-31';
    var pad = function (n) { return String(n).padStart(2, '0'); };
    var ymd = function (d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); };

    // calendar months / quarters / years (the company's financial year is not used here)
    function range(key) {
        var t = new Date(), y = t.getFullYear(), m = t.getMonth(), q = Math.floor(m / 3);
        var n = /^q([1-4])$/.exec(key);
        if (n) { var i = parseInt(n[1], 10); return [new Date(y, (i - 1) * 3, 1), new Date(y, i * 3, 0)]; }
        switch (key) {
            case 'this_month': return [new Date(y, m, 1), new Date(y, m + 1, 0)];
            case 'last_month': return [new Date(y, m - 1, 1), new Date(y, m, 0)];
            case 'this_quarter': return [new Date(y, q * 3, 1), new Date(y, q * 3 + 3, 0)];
            case 'last_quarter': return [new Date(y, (q - 1) * 3, 1), new Date(y, q * 3, 0)];
            case 'this_year': return [new Date(y, 0, 1), new Date(y, 11, 31)];
            case 'last_year': return [new Date(y - 1, 0, 1), new Date(y - 1, 11, 31)];
        }
        return null;
    }

    function field(id, value, disabled) {
        var el = document.getElementById(id);
        if (!el) return;
        var fp = el._flatpickr;
        if (value !== null) { if (fp) fp.setDate(value, false); else el.value = value; }
        // pages that keep a hidden twin of the date (id + "-hidden", e.g. wire:model on Livewire reports) get the value too
        var twin = document.getElementById(id + '-hidden');
        if (twin && value !== null) { twin.value = value; twin.dispatchEvent(new Event('input', {bubbles: true})); }
        el.disabled = disabled;
        if (fp && fp.altInput) fp.altInput.disabled = disabled;
    }

    function apply(select) {
        var key = select.value, fromId = select.dataset.periodFrom, toId = select.dataset.periodTo, from = null, to = null;
        var f = document.getElementById(fromId), t = document.getElementById(toId);
        // remember the dates before "All transactions", so Custom brings them back
        if (key === 'all' && f && t && f.value !== ALL_FROM) { select.dataset.prevFrom = f.value; select.dataset.prevTo = t.value; }
        if (key === 'all') { from = ALL_FROM; to = ALL_TO; }
        else if (key === 'custom' && select.dataset.prevFrom) { from = select.dataset.prevFrom; to = select.dataset.prevTo; delete select.dataset.prevFrom; delete select.dataset.prevTo; }
        else if (key !== 'custom') { var r = range(key); if (r) { from = ymd(r[0]); to = ymd(r[1]); } }
        var all = key === 'all';
        field(fromId, from, all);
        field(toId, to, all);
        select.dispatchEvent(new CustomEvent('period:changed', {bubbles: true, detail: {key: key, from: from, to: to, all: all}}));
    }

    // a ready-made range was picked
    document.addEventListener('change', function (e) {
        if (e.target && e.target.matches && e.target.matches('select[data-period]')) apply(e.target);
    });

    // a date typed or picked by hand: the range is custom now
    document.addEventListener('change', function (e) {
        var id = e.target && e.target.id;
        if (!id) return;
        document.querySelectorAll('select[data-period]').forEach(function (s) {
            if ((s.dataset.periodFrom === id || s.dataset.periodTo === id) && s.value !== 'custom') {
                if (s.tomselect) s.tomselect.setValue('custom', true); else s.value = 'custom';
            }
        });
    });

    window.initPeriodFilters = function (root) {
        document.querySelectorAll((root || document).querySelectorAll ? 'select[data-period]' : '').forEach(function (s) {
            if (!s.tomselect && window.initTomSelectForm && window.$) window.initTomSelectForm(window.$(s.closest('[data-period-wrap]')));
        });
    };
    document.addEventListener('DOMContentLoaded', function () { window.initPeriodFilters(); });
    document.addEventListener('livewire:navigated', function () { window.initPeriodFilters(); });
})();
