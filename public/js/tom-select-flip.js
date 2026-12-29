/**
 * Every Tom Select list opens upwards when there is not enough room below its box (near the bottom of the page, a modal or a
 * scrolling panel) and there is more room above. Patches the library once, so each `new TomSelect(...)` in the app gets it.
 * Load right after tom-select.complete.min.js.
 */
(function () {
    if (!window.TomSelect || TomSelect.prototype._flipPatched) return;
    const proto = TomSelect.prototype;
    proto._flipPatched = true;

    const style = document.createElement('style');
    style.textContent = '.ts-wrapper.ts-dropup .ts-dropdown { top: auto; bottom: 100%; margin: 0 0 .25rem; }';
    document.head.appendChild(style);

    // the visible band the list can use: the window, narrowed by every parent that cuts off what overflows it
    function band(el) {
        let top = 0, bottom = window.innerHeight;
        for (let p = el.parentElement; p && p !== document.body && p !== document.documentElement; p = p.parentElement) {
            const cs = getComputedStyle(p);
            if (cs.overflowY !== 'visible' || cs.overflowX !== 'visible') {
                const r = p.getBoundingClientRect();
                top = Math.max(top, r.top);
                bottom = Math.min(bottom, r.bottom);
            }
        }
        return {top: top, bottom: bottom};
    }

    function place(ts) {
        const wrapper = ts.wrapper, dropdown = ts.dropdown;
        if (!ts.isOpen || !dropdown) return;
        const onBody = dropdown.parentElement !== wrapper;
        wrapper.classList.remove('ts-dropup');
        const box = ts.control.getBoundingClientRect();
        const room = band(onBody ? document.body : wrapper);
        const height = dropdown.offsetHeight;
        const below = room.bottom - box.bottom, above = box.top - room.top;
        const up = below < height + 8 && above > below;
        wrapper.classList.toggle('ts-dropup', up);
        if (onBody && up) dropdown.style.top = (box.top + window.scrollY - height - 4) + 'px';
    }

    const open = proto.open;
    proto.open = function () {
        const out = open.apply(this, arguments);
        place(this);
        return out;
    };
    // typing changes how tall the list is
    const refresh = proto.refreshOptions;
    proto.refreshOptions = function () {
        const out = refresh.apply(this, arguments);
        place(this);
        return out;
    };
    const positionDropdown = proto.positionDropdown;
    proto.positionDropdown = function () {
        const out = positionDropdown.apply(this, arguments);
        if (this.wrapper.classList.contains('ts-dropup') && this.dropdown.parentElement !== this.wrapper) place(this);
        return out;
    };
    const close = proto.close;
    proto.close = function () {
        const out = close.apply(this, arguments);
        this.wrapper.classList.remove('ts-dropup');
        return out;
    };
})();
