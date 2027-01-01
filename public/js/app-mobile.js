/*
 * App-style mobile site (layouts/app-mobile.blade.php).
 *
 * fkMobileList: the card list of mobile/list.blade.php. Reads the module's MobileListController route
 * (?q, ?status, ?page -> { rows, next, chips, summary }), loads the next page when the end of the list scrolls
 * into view, and reloads after a form or drawer closes (a save, approve or delete inside it changes the list).
 * A tap opens the module's own overview drawer (window[MODULE].list.openDrawer) or a detail page.
 *
 * ?new=1 on a list page opens the module's create form (its #new button, bound by the module script);
 * ?scan=1 also brings the form's scan button into view and makes it pulse (supplier invoice: Scan Bill). It is not
 * clicked for the user: a phone opens the camera / file picker only from a real tap. The quick create sheet links to these.
 */
(function () {
    'use strict';

    var t = function (s) { return window.trans ? window.trans(s) : s; };

    window.fkMobileList = function (cfg) {
        return {
            rows: [], chips: [], summary: null,
            q: '', status: 'all', page: 1, next: null, loading: false, seq: 0,

            init: function () {
                var self = this;
                this.load(true);
                if ('IntersectionObserver' in window && this.$refs.more) {
                    new IntersectionObserver(function (entries) {
                        if (entries[0].isIntersecting) self.more();
                    }, {rootMargin: '200px'}).observe(this.$refs.more);
                }
                // a save / approve / delete in a form or drawer changes the list
                ['hidden.bs.modal', 'hidden.bs.offcanvas'].forEach(function (ev) {
                    document.addEventListener(ev, function () { self.load(true); });
                });
            },

            load: function (reset) {
                var self = this, seq = ++this.seq;
                if (reset) this.page = 1;
                this.loading = true;
                var params = new URLSearchParams({q: this.q, status: this.status, page: this.page});
                fetch(cfg.url + '?' + params.toString(), {
                    headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
                    credentials: 'same-origin'
                }).then(function (r) {
                    return r.ok ? r.json() : r.json().then(function (j) { throw j; }, function () { throw {}; });
                }).then(function (d) {
                    if (seq !== self.seq) return; // an older request answered after a newer one
                    self.rows = reset ? d.rows : self.rows.concat(d.rows);
                    self.next = d.next;
                    self.chips = d.chips || [];
                    self.summary = d.summary || null;
                }).catch(function (e) {
                    if (seq === self.seq && window.toastr) toastr.error((e && e.message) || t('Could not load the list.'));
                }).finally(function () {
                    if (seq === self.seq) self.loading = false;
                });
            },

            // ⋮ on a card: the web's own row menu (items, rights and handlers of webDataTable.actions in startup.js)
            menu: function (event) {
                window.fkMobileOpen = cfg.open;
                var card = window.jQuery(event.currentTarget).closest('.fk-mob-row');
                if (window.webDataTable) webDataTable.actions.menuCallBack(card);
            },

            more: function () {
                if (this.next && !this.loading) {
                    this.page = this.next;
                    this.load(false);
                }
            },

            open: function (row) {
                if (cfg.open && typeof cfg.open === 'object') {
                    openParty(cfg.open, row);
                    return;
                }
                if (cfg.open && cfg.open !== 'drawer') {
                    window.location.href = cfg.open + row.id;
                    return;
                }
                var mod = window[window.MODULE || ''] || window[(document.body.dataset.module || '').toUpperCase()];
                if (mod && mod.list && typeof mod.list.openDrawer === 'function') {
                    mod.list.openDrawer(row.id, row.no);
                } else if (window.toastr) {
                    toastr.error(t('Could not open this record.'));
                }
            }
        };
    };

    /*
     * Customer / supplier: the list page's own drawer (#customerDrawer / #supplierDrawer) with the overview the desktop drawer
     * shows (/customer/{id}/overview), under a row of actions: Edit (the module's edit form, as the desktop row menu opens it)
     * and Delete (deleteRecord, as the desktop row menu). No statement / detail page: those have no mobile design.
     */
    function openParty(p, row) {
        var drawer = document.getElementById(p.drawer);
        if (!drawer || !window.jQuery) { window.location.href = p.full + row.id; return; }
        var $ = window.jQuery;
        $('#customerDrawerLabel').text(row.title);
        var body = $(drawer).find('#customerOverview');
        var actions = '<div class="fk-party-actions">'
            + (p.edit ? '<button type="button" class="btn btn-sm btn-outline-primary" data-fk-edit><i class="bi bi-pencil"></i> ' + t('Edit') + '</button>' : '')
            + (p.edit ? '<button type="button" class="btn btn-sm btn-outline-danger" data-fk-delete><i class="bi bi-trash"></i> ' + t('Delete') + '</button>' : '')
            + '</div>';
        body.html(actions + '<p class="text-muted">' + t('Loading...') + '</p>');
        bootstrap.Offcanvas.getOrCreateInstance(drawer).show();
        $.get(p.overview + row.id + '/overview').done(function (html) {
            body.html(actions + html);
        }).fail(function () {
            body.html(actions + '<p class="text-danger">' + t('Could not open this record.') + '</p>');
        });
        // the desktop row menu's delete: same confirm (what will happen), same route, the server checks the right and any linked documents
        body.off('click.fkDelete').on('click.fkDelete', '[data-fk-delete]', function () {
            deleteRecord(GLOBAL_FN.buildUrl(p.edit + row.id), function () {
                bootstrap.Offcanvas.getOrCreateInstance(drawer).hide();
            }, {name: row.title});
        });
        body.off('click.fkEdit').on('click.fkEdit', '[data-fk-edit]', function () {
            bootstrap.Offcanvas.getOrCreateInstance(drawer).hide();
            webModal.openGlobalModal({
                title: t('Edit') + ' ' + row.title,
                url: GLOBAL_FN.buildUrl(p.edit + row.id + '/create'),
                content: null, size: 'xl', scroll: true, callBack: null
            });
        });
    }

    /*
     * Only the mobile pages are reachable: the lists of the modules the user chose (and Home, Profile), printing / downloading
     * a document, the language switch and the deliberate "Full website" link. Any other link in a page, drawer or form (a
     * customer statement, a report, a detail page ...) would open the desktop design, so it is taken away: a button-like link
     * is hidden, a link inside text becomes plain text. Drawers load their content later, so new content is checked too.
     */
    var MOBILE_PAGES = /^(dashboard|customers|suppliers|sales\/enquiries|sales\/quotations|operation\/jobs|invoice\/customer|invoice\/supplier|finance\/expense|transaction\/collections|transaction\/payments|settings\/account)$/;
    var ALWAYS_OK = /(^locale\/|^logout$|^storage\/|\/(print|pdf|download|preview|attachment|file)(\/|$))/;

    function mobileLinkAllowed(a) {
        var href = a.getAttribute('href');
        if (!href || href.charAt(0) === '#' || /^(javascript|mailto|tel|data|blob):/i.test(href)) return true;
        if (a.target === '_blank' && /\.(pdf|png|jpe?g|webp)(\?|$)/i.test(href)) return true;
        var url;
        try { url = new URL(href, window.location.href); } catch (e) { return true; }
        if (url.host !== window.location.host) return true;
        if (url.searchParams.get('device') === 'desktop') return true;
        var path = url.pathname.replace(/^\/+|\/+$/g, '');
        return MOBILE_PAGES.test(path) || ALWAYS_OK.test(path);
    }

    function pruneLinks(root) {
        (root || document).querySelectorAll('a[href]').forEach(function (a) {
            if (a.dataset.fkChecked || mobileLinkAllowed(a)) { a.dataset.fkChecked = '1'; return; }
            // a button-like link, an icon-only link or an action ("Open Customs Clearance", "View all") goes; a name in text stays as text
            if (a.matches('.btn, .dropdown-item, .nav-link, .list-group-item, .drawer-link, .quick-item, .fk-mob-tile') || !a.textContent.trim()
                || /^\s*(open|view|go to|see|show|manage)\b/i.test(a.textContent)) {
                var li = a.closest('li');
                (li && li.children.length === 1 ? li : a).classList.add('d-none');
            } else {
                a.removeAttribute('href');
                a.classList.add('fk-nolink');
            }
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        pruneLinks(document);
        var timer = null;
        new MutationObserver(function () {
            clearTimeout(timer);
            timer = setTimeout(function () { pruneLinks(document); }, 60);
        }).observe(document.body, {childList: true, subtree: true});
    });
    // a link the pruner has not reached yet (or one a script opens) still never leaves the mobile site
    document.addEventListener('click', function (e) {
        var a = e.target.closest && e.target.closest('a[href]');
        if (a && !mobileLinkAllowed(a)) {
            e.preventDefault();
            e.stopImmediatePropagation();
            if (window.toastr) toastr.info(t('This page is available on the full website.'));
        }
    }, true);

    /*
     * Chat window: --fk-vv-top / --fk-vv-h follow the visible part of the screen (visualViewport), which shrinks while the
     * on-screen keyboard is up, so the full-screen chat (css/app-mobile-flikma.css) keeps its message box and Send button in
     * sight. While the chat is open the page behind it is locked.
     */
    (function () {
        var root = document.documentElement, vv = window.visualViewport;
        function fit() {
            root.style.setProperty('--fk-vv-top', (vv ? vv.offsetTop : 0) + 'px');
            root.style.setProperty('--fk-vv-h', (vv ? vv.height : window.innerHeight) + 'px');
        }
        fit();
        (vv || window).addEventListener('resize', fit);
        if (vv) vv.addEventListener('scroll', fit);
        document.addEventListener('DOMContentLoaded', function () {
            var panel = document.querySelector('.tc-panel');
            if (!panel) return;
            var sync = function () { document.body.classList.toggle('fk-chat-open', !panel.hidden); fit(); };
            new MutationObserver(sync).observe(panel, {attributes: true, attributeFilter: ['hidden', 'class']});
            sync();
        });
    })();

    // The pages' drawers and modals live inside main.ff-mob-content, which makes its own stacking context: they could not rise
    // above the app bars. Move them to <body> (the module scripts find them by id, so nothing else changes).
    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.ff-mob-content .offcanvas, .ff-mob-content .modal').forEach(function (el) {
            document.body.appendChild(el);
        });
    });

    /*
     * The row menu on a phone. After the web builds the items and binds their handlers (webDataTable.actions.default),
     * the items that open a desktop-only page go (Statement, Invoices list of the party), and a customer's / supplier's
     * View opens the in-app drawer instead of the desktop detail page. A submenu (Move to, Actions, Invoice) opens with a
     * tap inside the sheet; any other item closes the sheet after it runs.
     */
    var HIDE_ON_MOBILE = ['row_statement', 'row_search'];
    document.addEventListener('DOMContentLoaded', function () {
        if (!window.webDataTable || !window.jQuery) return;
        var $ = window.jQuery;
        var original = webDataTable.actions.default;
        webDataTable.actions.default = function (row) {
            original.apply(this, arguments);
            var menu = row.find('ul.dropdown-menu');
            HIDE_ON_MOBILE.forEach(function (id) { menu.find('#' + id).closest('li').remove(); });
            menu.find('li.separator').each(function () {
                var next = $(this).next();
                if (!next.length || next.hasClass('separator') || !$(this).prev().length) $(this).remove();
            });
            var party = window.fkMobileOpen;
            if (party && typeof party === 'object') {
                $('#row_view').off().on('click', function () {
                    openParty(party, {id: row.attr('data-id'), title: row.attr('data-name')});
                });
            }
        };

        $(document).on('click', '.fk-row-menu .dropdown-submenu > .dropdown-toggle', function (e) {
            e.preventDefault();
            e.stopPropagation();
            $(this).parent().toggleClass('fk-open').siblings('.dropdown-submenu').removeClass('fk-open');
        });
        $(document).on('click', '.fk-row-menu .dropdown-item:not(.dropdown-toggle):not(.disabled)', function () {
            var toggle = $(this).closest('.fk-row-menu').find('[data-bs-toggle="dropdown"]')[0];
            setTimeout(function () { bootstrap.Dropdown.getOrCreateInstance(toggle).hide(); }, 0);
        });
        // only one sheet at a time, and a dimmed page behind it
        $(document).on('show.bs.dropdown', '.fk-row-menu', function () { document.body.classList.add('fk-sheet-open'); });
        $(document).on('hidden.bs.dropdown', '.fk-row-menu', function () {
            $(this).find('.dropdown-submenu').removeClass('fk-open');
            if (!document.querySelector('.fk-row-menu .dropdown-menu.show')) document.body.classList.remove('fk-sheet-open');
        });
    });

    // ?new=1 / ?scan=1: open the create form once the module script has bound #new
    document.addEventListener('DOMContentLoaded', function () {
        var params = new URLSearchParams(window.location.search);
        if (!params.has('new') && !params.has('scan')) return;
        var tries = 0;
        var timer = setInterval(function () {
            var btn = window.jQuery && jQuery('#new');
            var bound = btn && btn.length && jQuery._data && (jQuery._data(btn[0], 'events') || {}).click;
            if (bound || ++tries > 40) {
                clearInterval(timer);
                if (!btn || !btn.length || btn.hasClass('no-access')) return;
                btn.trigger('click');
                if (params.has('scan')) pressScan(0);
                history.replaceState(null, '', window.location.pathname);
            }
        }, 150);
    });

    function pressScan(tries) {
        var scan = Array.prototype.find.call(document.querySelectorAll('#globalModal button, #globalModal label'), function (b) {
            return /scan/i.test(b.textContent || '') && b.offsetParent !== null;
        });
        if (scan) {
            scan.scrollIntoView({block: 'center'});
            scan.classList.add('fk-pulse');
            scan.addEventListener('click', function () { scan.classList.remove('fk-pulse'); }, {once: true});
            return;
        }
        if (tries < 40) setTimeout(function () { pressScan(tries + 1); }, 200);
    }
})();
