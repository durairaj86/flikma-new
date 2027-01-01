const appIsLocal = document.querySelector('meta[name="app-js"]').getAttribute('content') === 'local';
// Get the current module from meta tag (uppercase) or empty string
var MODULE = $("body").attr("data-module");
MODULE = MODULE ? MODULE.toUpperCase() : "";
// DOM elements
const listNavTabs = $('#listTabs');
// App version
const VERSION = document.querySelector('meta[name="app-version"]').getAttribute('content');
// Reference to global window object
const WINDOW = window;
const baseCurrency = 'SAR';

const hostName = window.location.origin;

let dataTableId = $('#dataTable');

/*document.addEventListener("turbo:load", () => {
    console.log("Turbo page loaded:", window.location.pathname);
    window[MODULE].load();
    // run page-specific initializations here
    // e.g. re-bind DataTables, tooltips, etc.
});*/
$.ajaxSetup({
    headers: {
        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
    }
});
/*$(document).on("keydown", function (e) {
    if (e.key === "F1" || e.key === "F3") {
        e.preventDefault();
    } else if (e.altKey && e.key === 'n') {
        e.preventDefault();
        $('#new').click();
    } else if (e.ctrlKey && e.key === '/') {
        e.preventDefault();
        $('#shortcutPanel').toggleClass('d-none');
    }
});*/

/*document.addEventListener("DOMContentLoaded", function () {
    const tabs = document.querySelectorAll("#modalTabs .nav-link, #listTabs .nav-link");
    const indicator = document.querySelector(".tab-indicator");

    function updateIndicator(el) {
        const tabRect = el.getBoundingClientRect();
        const parentRect = el.parentElement.parentElement.getBoundingClientRect();

        indicator.style.width = tabRect.width + "px";
        indicator.style.left = (tabRect.left - parentRect.left) + "px";
    }

    // Init on load
    const activeTab = document.querySelector("#modalTabs .nav-link.active,#listTabs .nav-link.active");
    if (activeTab) updateIndicator(activeTab);

    // Update on click
    tabs.forEach(tab => {
        tab.addEventListener("shown.bs.tab", function (e) {
            updateIndicator(e.target);
        });
    });
});*/
// Fires when a Turbo page loads or is revisited
//commented
/*document.addEventListener("turbo:load", () => {
    // 1. Re-detect Module (Important as the body attributes change)
    MODULE = $("body").attr("data-module");
    MODULE = MODULE ? MODULE.toUpperCase() : "";

    // 2. Safely initialize page functions
    try {
        PAGE.init(); // Assuming PAGE.init() is safe

        // Use a timeout to ensure all external scripts (like DataTables)
        // have a moment to finish loading and defining their functions.
        setTimeout(function () {
            // Call GLOBAL_FN.load() which triggers DataTables and other setup
            GLOBAL_FN.load();

            // Execute module-specific load function safely
            if (MODULE && window[MODULE] && typeof window[MODULE].load === 'function') {
                // ⚠️ CRUCIAL: try...catch wrapper for module-specific code
                try {
                    window[MODULE].load();
                } catch (e) {
                    console.error(`⚠️ Module Load Error (${MODULE}):`, e);
                    // Allow script to continue to avoid breaking Turbo navigation.
                }
            }
        }, 100);

    } catch (e) {
        console.error("❌ Page Initialization Error:", e);
    }
    window.turboHasError = false;
});*/

// Listener for Turbo before page cache/removal
//commented
/*document.addEventListener('turbo:before-cache', function () {
    // ⚠️ CRUCIAL: Wrap the destruction call in a try...catch
    try {
        GLOBAL_FN.destroyDataTable();
    } catch (e) {
        console.error("⚠️ DataTables Destruction Error (Cache):", e);
        // Continue, do not stop Turbo.
    }
});*/
// Fires when only a <turbo-frame> loads
/*document.addEventListener("turbo:load", () => {
    //console.log(MODULE);

    // Call global functions
    /!*if (typeof GLOBAL_FN !== 'undefined') {
        GLOBAL_FN.load();
    }*!/

    // Call the current page/module load
    /!*if (MODULE && window[MODULE] && typeof window[MODULE].load === 'function') {
        window[MODULE].load();
    }*!/

    MODULE = $("body").attr("data-module");
    MODULE = MODULE ? MODULE.toUpperCase() : "";
    PAGE.init();

    setTimeout(function () {
        loadJs();
        GLOBAL_FN.load();


    }, 100)
    //window.turboHasError = false;
});*/
//document.addEventListener('turbo:before-cache', GLOBAL_FN.destroyDataTable);
/*document.addEventListener('turbo:before-cache', function() {
    // Check if the DataTable exists and destroy it
    if ($.fn.DataTable) {
        // Get the DataTables API instance for the table
        const tableApi = $('#dataTable').DataTable();

        // Check if the API found any settings (meaning the table is initialized)
        if (tableApi.settings().length > 0) {
            // Destroy the instance to prevent conflicts on next Turbo load
            tableApi.destroy();
        }
    }
});*/
//commented
/*window.addEventListener("error", function (event) {
    console.error("⚠️ Error Detected:", event.message);
    window.turboHasError = true;
}, true);

document.addEventListener("turbo:click", (event) => {
    if (window.turboHasError) {
        console.warn("🔁 Reloading due to previous error...");
        event.preventDefault();
        window.location.href = event.target.closest("a").href;
    }
});*/

/*

window.addEventListener("popstate", (event) => {
    if (window.turboHasError) {
        console.warn("🔁 Reloading due to previous Turbo error on back/forward...");
        window.location.reload();
    }
});*/

function hostUrl() {
    return hostName + '/';
}

function fullUrl() {
    return window.location.href;
}


let GLOBAL_FN = {
    /*buildUrl(url, parameter = {}, returnURL = true, target = '_blank') {
        let objectParameter = Object.keys(parameter), newParameter = '', newURL, key;
        for (let p = 0; p < objectParameter.length; p++) {
            key = objectParameter[p];
            newParameter += newParameter ? '&' : '';
            newParameter += key + '=' + parameter[key];
        }
        newURL = hostUrl() + url.replace(hostUrl(), '');
        if (newParameter) {
            newURL = newURL + '?' + newParameter;
        }
        if (returnURL) {
            return newURL;
        }
        window.open(newURL, target);//for same window use _self
    }*/
    load() {
        GLOBAL_FN.dataTable.load();
        GLOBAL_FN.turboBreadCrumbLoad();
        //GLOBAL_FN.turboMasterNavLoad();
        GLOBAL_FN.listNavTabs();
        GLOBAL_FN.activityFeed();
        FILTER.load();
        initTomSelectForm($('#content-wrapper,#list-filter'));
    },
    activityFeed() {
        $('#activity-feed').off('click.notif').on('click.notif', function (e) {
            e.preventDefault();
            let drawer = bootstrap.Offcanvas.getOrCreateInstance(document.getElementById('moduleFeedViewDrawer'));
            drawer.show();

            // Notifications first; the activity timeline loads as before
            GLOBAL_FN.loadNotifications();
            $('#feedOverview').html('<p>' + trans('Loading...') + '</p>');
            $.get('/log/activities/feed', function (data) {
                $('#feedOverview').html(data);
            });
        });
        if (!GLOBAL_FN._notifBound) {
            GLOBAL_FN._notifBound = true;
            const csrf = () => ({'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')});
            $(document).on('click', '.notif-item', function (e) {
                const $a = $(this);
                $.ajax({url: '/notifications/' + $a.data('notif-id') + '/read', method: 'POST', headers: csrf()}).always(() => GLOBAL_FN.notificationBadge());
                $a.removeClass('bg-primary-subtle').find('.fw-semibold').removeClass('fw-semibold');
                if ($a.is('[data-notif-nourl]')) e.preventDefault();
            });
            $(document).on('click', '#notifReadAll', function () {
                $.ajax({url: '/notifications/read-all', method: 'POST', headers: csrf()}).done(() => {
                    GLOBAL_FN.loadNotifications();
                    GLOBAL_FN.notificationBadge();
                });
            });
            // the count behind the bell: now, every minute while the tab is visible, and when the tab comes back
            GLOBAL_FN.notificationBadge();
            setInterval(() => { if (!document.hidden) GLOBAL_FN.notificationBadge(); }, 60000);
            document.addEventListener('visibilitychange', () => { if (!document.hidden) GLOBAL_FN.notificationBadge(); });
        }
    },
    loadNotifications() {
        $.get('/notifications', data => $('#notifList').html(data));
    },
    notificationBadge() {
        $.get('/notifications/count', res => {
            const n = parseInt(res.count, 10) || 0;
            $('[data-notif-badge]').text(n > 99 ? '99+' : n).toggleClass('d-none', n === 0);
        });
    },
    listNavTabs() {
        $('#listTabs').find('li button').off().on({
            click() {
                let activeTab = $(this).attr('id');
                loadJs('list.dataTable', activeTab);
            },
        });
        /*$(document).on('click', '#listTabs li button', function () {
            // Destroy if already initialized
            if ($.fn.DataTable.isDataTable("#dataTable")) {
                $("#dataTable").DataTable().destroy();
                $("#dataTable tbody").empty();
            }
            let activeTab = $(this).attr('id');
            loadJs('list.dataTable', activeTab);
        });*/
    },
    // reload the list after a status change / delete, staying on the same page (the status counts come with the data)
    refreshDataTable() {
        if ($.fn.DataTable && $.fn.DataTable.isDataTable("#dataTable")) {
            $('#dataTable').DataTable().ajax.reload(null, false);
        }
    },
    destroyDataTable() {
        if ($.fn.DataTable.isDataTable("#dataTable")) {
            $('#dataTable').DataTable().destroy();
            $("#dataTable tbody").empty();
        }
        /*const tableElement = $('#dataTable');

        // ⚠️ Check if the core DataTables plugin is loaded AND the element exists
        if (tableElement.length && $.fn.DataTable) {
            const tableApi = tableElement.DataTable();

            // Check if the API found any settings (initialized)
            if (tableApi.settings().length > 0) {
                // Safely destroy the initialized instance
                tableApi.destroy();
            }
        }*/
    },
    dataTable: {
        load() {
            loadJs('list.dataTable', '', {}, MODULE);
        },
        optionButton(show = true, alwaysShow = false) {

            return {
                data: null,
                orderable: false,
                searchable: false,
                className: 'text-center',
                render: function (data, type, row) {
                    if (alwaysShow || (row.company_id && show)) {
                        return `<div class="dropdown">
        <a class="btn btn-outline-secondary btn-sm rounded-circle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
            <i class="bi bi-three-dots-vertical"></i>
        </a>
        <ul class="dropdown-menu dropdown-menu-end"></ul></div>`;
                    } else {
                        return '';
                    }
                }
            }
        },
    },
    setStatusCounts(counts = null) {
        for (const [status, count] of Object.entries(counts)) {
            // Example: update badge in each tab
            $('#' + status.toLowerCase() + 'Count').text(count);
        }
    },
    buildUrl(path, params = {}, returnURL = true, target = '_blank') {
        const base = hostUrl();
        const cleanPath = path.replace(base, ''); // remove duplicate host if present
        const query = new URLSearchParams(params).toString();
        const newURL = base + cleanPath + (query ? `?${query}` : '');

        if (returnURL) {
            return newURL;
        }

        window.open(newURL, target);
    },
    turboBreadCrumbLoad() {
        $('ol.breadcrumb li.breadcrumb-item').off().on('click', function (e) {
            //e.preventDefault(); // stop default behavior

            let breadcrumbUrl = $(this).data('url');
            if (breadcrumbUrl) {
                // Navigate using Turbo
                location.reload(breadcrumbUrl);
                //Turbo.visit(breadcrumbUrl);
            }
        });
    },
    turboMasterNavLoad() {
        $('#master-navigation li').off().on('click', function (e) {
            e.preventDefault(); // stop default behavior

            let masterNavUrl = $(this).data('url');
            if (masterNavUrl) {
                // Navigate using Turbo
                Turbo.visit(masterNavUrl);
            }
        });
    },
    ajaxData: {
        sendData(url, callBack = null, options = {}) {
            let defaults = {
                method: 'POST',
                data: {},
                processData: true,
                contentType: 'application/x-www-form-urlencoded; charset=UTF-8',
            };
            let settings = $.extend({}, defaults, options); // merge options
            $.ajax({
                url: url,
                type: settings.method,
                data: settings.data,
                processData: settings.processData,
                contentType: settings.contentType,
                success: function (response) {
                    if (response.status === 'success') {
                        toastr.success(response.message);
                        if (callBack) {
                            if (callBack === 'datatable') {
                                window[MODULE].list.dataTable();
                            } else {
                                callBack(response);
                            }
                        }
                        ;
                    }
                },
                error: function (xhr) {
                    let errors = xhr.responseJSON.errors;
                    if (errors) {
                        $.each(errors, function (key, value) {
                            toastr.error(value[0]);
                        });
                    } else {
                        toastr.error(trans("Something went wrong!"));
                    }
                },
            });
        }
    },
    activity: {
        activityChange() {
            $('#activity-id').on('change', function () {
                const shipmentType = this.selectedOptions[0].dataset.shipmentType;
                let prevValue = $('#activity-id-hidden').val();
                if (prevValue != shipmentType) {
                    $('#activity-id-hidden').val(shipmentType);
                    loadJs('form.shipmentMode', true);
                }
            });
        }
    }
}

CALCULATION = {
    exchangeRate: parseFloat($('#sarRate').text()) || 3.75, // default fallback
    // The line-item body of the form: the page module's own (#CUSTOMER_INVOICE-tbody ...), or, when another module's
    // form is open in the modal (a credit note opened from the invoice page), the one inside the modal.
    body() {
        const own = $('#' + MODULE + '-tbody');
        return own.length ? own : $('#globalModal [id$="-tbody"], #linkedDrawer [id$="-tbody"]').first();
    },
    load() {
        CALCULATION.start();
    },
    start() {
        CALCULATION.body().on('input change', '.quantity, .unit_price, .tax', function () {
            let $row = $(this).closest('tr');
            CALCULATION.rowTotal($row);
            CALCULATION.finalTotals();
        });

        // Currency changes affect whether the base-currency equivalent line
        // under Grand Total should show at all, and #currency-rate changes
        // (typed manually, or filled in by CURRENCY.currencyRate()'s AJAX
        // lookup) affect its value — both need finalTotals() re-run.
        // #currency-rate has no listener of its own reacting to .val() being
        // set programmatically, so CURRENCY.currencyRate() below explicitly
        // triggers 'input' after filling it in.
        $(document).off('change.calcCurrency', '#currency-code')
            .on('change.calcCurrency', '#currency-code', () => CALCULATION.finalTotals());
        $(document).off('input.calcCurrency', '#currency-rate')
            .on('input.calcCurrency', '#currency-rate', () => CALCULATION.finalTotals());
    },
    lineDecimals($row) {
        return parseInt($row.find('.unit_price').attr('data-decimal'), 10) === 4 ? 4 : 2;
    },
    round(v, d) {
        const f = Math.pow(10, d);
        return Math.round((v + Number.EPSILON) * f) / f;
    },
    rowTotal($row) {
        let qty = parseNum($row.find('.quantity').val()) || 0;
        let price = parseNum($row.find('.unit_price').val()) || 0;
        let tax = parseNum($row.find('.tax').val()) || 0;

        // an invoice line may hold up to 4 decimals (price box has data-decimal="4"); other forms keep 2
        const lp = CALCULATION.lineDecimals($row);
        // a line may carry a discount taken off before VAT (a credit note line copied from a discounted invoice line):
        // it is per unit, so it follows the quantity
        const $disc = $row.find('.line-discount');
        let disc = 0;
        if ($disc.length) {
            const perUnit = parseFloat($disc.attr('data-per-unit')) || 0;
            disc = CALCULATION.round(perUnit * qty, 4);
            $disc.val(disc ? disc.toFixed(4) : 0);
            $row.find('.line-discount-note').toggleClass('d-none', !disc).find('b').text(disc.toFixed(2));
        }
        let baseAmount = CALCULATION.round(Math.max(0, qty * price - disc), lp);
        // a line in its own currency (supplier with "Allow other currencies"): the row total is its amount in the company currency
        if ($row.closest('table').attr('data-row-currency') === '1') {
            const code = $row.find('.row-cur').val() || baseCurrency;
            const rate = code === baseCurrency ? 1 : (parseNum($row.find('.row-rate').val()) || 0);
            const fcy = baseAmount;
            baseAmount = CALCULATION.round(fcy * rate, lp);
            $row.find('.row-fcy').text(code !== baseCurrency ? code + ' ' + fcy.toFixed(2) + ' = ' + baseCurrency + ' ' + baseAmount.toFixed(2) : '');
        }
        $row.find('.row-total').val(baseAmount.toFixed(lp));
    },
    finalTotals() {
        let subtotal = 0;
        let totalTax = 0;
        let grandTotal = 0;

        CALCULATION.body().find('tr').each(function () {
            const $row = $(this);
            let amount = $row.find('.row-total').val() || 0;

            amount = noComma(amount);
            const selectedOption = $row.find('.tax').find('option:selected');
            const taxPercent = parseFloat(selectedOption.data('percent')) || 0;

            const lp = CALCULATION.lineDecimals($row);
            let taxAmt = (amount * taxPercent) / 100;
            if (lp === 4) taxAmt = CALCULATION.round(taxAmt, 4);   // line VAT to 4 decimals, only the summary below is rounded to 2
            subtotal += amount;
            totalTax += taxAmt;
            grandTotal += amount + taxAmt;
        });

        // the summary is always 2 decimals, and the grand total is the sum of the two shown figures
        subtotal = CALCULATION.round(subtotal, 2);
        totalTax = CALCULATION.round(totalTax, 2);
        grandTotal = CALCULATION.round(subtotal + totalTax, 2);
        $('#subTotal').text(subtotal.toFixed(2));
        $('#totalTax').text(totalTax.toFixed(2));
        $('#grandNet').text(grandTotal.toFixed(2));

        // Base-currency equivalent line under Grand Total — only relevant
        // once a currency other than the company's own is picked. Reads
        // #currency-rate live rather than trusting the cached exchangeRate
        // (set once at page load), so it stays correct as the user changes
        // currency mid-form and CURRENCY.currencyRate()'s AJAX lookup fills
        // in the new rate.
        if ($('#sarRate').length) {
            let selectedCurrency = $('#currency-code').val();
            let isForeign = selectedCurrency && selectedCurrency !== baseCurrency;
            let rate = parseNum($('#currency-rate').val()) || this.exchangeRate;

            $('#sarRate, #sarEquivalent').closest('.grand-total-fx').toggleClass('d-none', !isForeign);

            if (isForeign) {
                $('#sarRate').text(rate.toFixed(6));   // exchange rate: 6 decimals
                $('#sarEquivalent').text((grandTotal * rate).toFixed(2));
                $('#fxCurrencyCode').text(selectedCurrency);
            }
        }
    }
}

/* What an action does, from window.ACTION_EFFECTS (App\Support\ActionEffects), found by the action's path and method. */
window.actionEffects = function (url, method) {
    const list = window.ACTION_EFFECTS || [];
    if (!list.length || !url) return null;
    let path = String(url);
    try { path = new URL(path, window.location.origin).pathname; } catch (e) { /* keep as given */ }
    path = path.replace(/^\/+/, '');
    method = (method || 'POST').toUpperCase();
    return list.find(function (e) {
        // anchored at the start of the path: "customer/9/status/3" must not match "invoice/customer/9/status/3"
        try { return (e.m || 'POST').toUpperCase() === method && new RegExp(e.p.charAt(0) === '^' ? e.p : '^' + e.p).test(path); } catch (err) { return false; }
    }) || null;
};

/* The points and the undo line of an action, as safe HTML for a dialog. */
window.actionEffectsHtml = function (eff) {
    if (!eff) return '';
    const esc = function (t) { return $('<div>').text(t == null ? '' : String(t)).html(); };
    let html = '<div class="text-start small"><div class="fw-semibold mb-1">' + esc(trans('What will happen:')) + '</div><ul class="mb-2 ps-3">';
    (eff.points || []).forEach(function (p) { html += '<li class="mb-1">' + esc(p) + '</li>'; });
    html += '</ul>';
    if (eff.undo) html += '<div class="text-muted mb-1"><i class="bi bi-arrow-counterclockwise me-1"></i>' + esc(eff.undo) + '</div>';
    return html + '</div>';
};

/* Ask before an action that had no question at all (collections, payments, vouchers): with its points when known. */
window.confirmEffects = function (url, method, onConfirm) {
    const eff = actionEffects(url, method);
    if (!eff) { onConfirm(); return; }
    const tone = eff.tone || 'primary';
    appConfirm({
        title: eff.title, message: '', list: eff.points || [], hint: eff.undo || '',
        button: eff.button || trans('Confirm'), btnClass: 'btn-' + (tone === 'warning' ? 'warning' : tone), tone: tone,
        icon: tone === 'danger' ? 'bi-exclamation-octagon' : (tone === 'warning' ? 'bi-exclamation-triangle' : 'bi-check2-circle'),
        onConfirm: onConfirm
    });
};

function changeCustomerStatus(url, settings, newStatus, clickElement = null) {
    let message = trans("Are you sure you want to change status?");
    let requireReason = false;
    // what this action does, said before it is done (App\Support\ActionEffects); it knows the module from the path, so it
    // comes before the status-number guesses below (those were written for customers only)
    const effects = actionEffects(url, (settings && settings.method) || 'POST');

    // This function is shared across modules whose status codes are
    // completely unrelated to each other (e.g. Quotation's CONVERTED = 5
    // collides with Customer's REJECTED = 5) — a caller with its own
    // wording for this specific action should pass it explicitly via
    // settings.confirmMessage rather than relying on the newStatus
    // guesses below, which only actually apply to Customer status changes.
    if (settings && settings.confirmMessage) {
        message = settings.confirmMessage;
        requireReason = !!settings.requireReason;
    } else if (effects) {
        requireReason = !!effects.reason;
        message = requireReason ? trans('Reason (it is saved):') : trans('Do you want to continue?');
    } else if (newStatus === '2') {
        message = trans("Are you sure you want to convert this customer to Confirmed?");
    } else if (newStatus === '5') {
        message = trans("Why do you want to reject this customer?");
        requireReason = true;
    } else if (newStatus === '4') {
        message = trans("Why do you want to block this customer?");
        requireReason = true;
    }
    let input, inputType, oldValue, row;
    if (clickElement) {
        input = clickElement;
        inputType = input.attr('type');
        row = input.closest('tr');
        oldValue = input.attr('data-old-value');
    }

    $.confirm({
        title: effects ? effects.title : trans('Confirm!'),
        content: actionEffectsHtml(effects) + (requireReason
            ? '<div class="form-group">' +
            '<label>' + message + '</label>' +
            '<textarea id="reasonInput" class="form-control mt-2" placeholder="' + trans("Enter reason...") + '"></textarea>' +
            '</div>'
            : message),
        // a dialog with points needs room to read them
        columnClass: (settings && settings.columnClass) || (effects ? 'col-md-6 col-md-offset-3' : undefined),
        /*type: requireReason ? 'red' : 'blue',*/
        // optional caller hooks: columnClass (wider dialog), onContentReady (focus / keys inside the dialog), beforeSend(this.$content) false = keep it open
        onContentReady: function () {
            if (settings && settings.onContentReady) settings.onContentReady.call(this);
        },
        buttons: {
            cancel: {
                text: trans('No'),
                btnClass: 'btn-secondary',
                action: function () {
                    // Revert based on input type
                    if (inputType === 'checkbox') {
                        input.prop('checked', oldValue);
                    } else if (inputType === 'radio') {
                        $('input[name="' + input.attr('name') + '"][value="' + oldValue + '"]').prop('checked', true);
                    }
                }
            },
            confirm: {
                text: (effects && effects.button) || trans('Yes'),
                btnClass: effects && effects.tone === 'danger' ? 'btn-danger' : (effects && effects.tone === 'warning' ? 'btn-warning' : 'btn-primary'),
                action: function () {
                    if (settings && settings.beforeSend && settings.beforeSend(this.$content) === false) {
                        return false;
                    }
                    let reason = null;
                    if (requireReason) {
                        reason = this.$content.find('#reasonInput').val();
                        if (!reason) {
                            $.alert(trans('Please provide a reason before proceeding.'));
                            return false; // prevent closing
                        }
                        settings.data.append('reason', reason);
                    }

                    // Perform AJAX
                    $.ajax({
                        url: url,
                        type: settings.method,
                        data: settings.data,
                        processData: false,
                        contentType: false,
                        success: function (response) {
                            if (response.status === 'success') {
                                toastr.success(response.message);
                                // done, with something to know (credit limit / overdue invoices when Settings › Finance says Warn)
                                if (response.warning) toastr.warning(response.warning, '', {timeOut: 12000});
                                if (settings.callBack) {
                                    if (settings.callBack === 'datatable') {
                                        //window[MODULE].list.dataTable();
                                        loadJs('list.dataTable');
                                    } else {
                                        settings.callBack(response);
                                    }
                                }
                            }
                        },
                        error: function (xhr) {
                            let errors = (xhr.responseJSON || {}).errors;
                            if (errors) {
                                $.each(errors, function (key, value) {
                                    toastr.error(value[0]);
                                    // Revert on AJAX error
                                    if (inputType === 'checkbox') {
                                        input.prop('checked', oldValue);
                                    } else if (inputType === 'radio') {
                                        $('input[name="' + input.attr('name') + '"][value="' + oldValue + '"]').prop('checked', true);
                                    }
                                });
                            } else {
                                // a refusal with its reason (closed period, settled invoice ...) shows that reason
                                toastr.error((xhr.responseJSON && xhr.responseJSON.message) || trans("Something went wrong!"));
                                // Revert on AJAX error
                                if (inputType === 'checkbox') {
                                    input.prop('checked', oldValue);
                                } else if (inputType === 'radio') {
                                    $('input[name="' + input.attr('name') + '"][value="' + oldValue + '"]').prop('checked', true);
                                }
                            }
                        }
                    });
                }
            }
        }
    });
}

function deleteFn(url, settings) {
    let message = trans("Are you sure you want to delete?");

    $.confirm({
        title: trans('Confirm!'),
        buttons: {
            cancel: {
                text: trans('No'),
                btnClass: 'btn-secondary'
            },
            confirm: {
                text: trans('Yes'),
                btnClass: 'btn-primary',
                action: function () {
                    $.ajax({
                        url: url,
                        type: settings.method,
                        data: settings.data,
                        processData: false,
                        contentType: false,
                        success: function (response) {
                            if (response.status === 'success') {
                                toastr.success(response.message);
                                if (settings.callBack) {
                                    if (settings.callBack === 'datatable') {
                                        window[MODULE].list.dataTable();
                                    } else {
                                        settings.callBack(response);
                                    }
                                }
                            }
                        },
                        error: function (xhr) {
                            let errors = xhr.responseJSON.errors;
                            if (errors) {
                                $.each(errors, function (key, value) {
                                    toastr.error(value[0]);
                                });
                            } else {
                                toastr.error(trans("Something went wrong!"));
                            }
                        }
                    });
                }
            }
        }
    });
}


// Handle AJAX form submit
let webModal = {
    openGlobalModal(options) {
        let defaults = {
            title: trans('Modal'),
            content: null,
            size: 'xl',
            scroll: true,
            callBack: null,
            maxHeight: 'max-height:75vh;',
            minHeight: 'min-height:75vh;',
            heightPct: null,   // e.g. 90: the whole modal (header, form, footer) is 90% of the page height
            pageCallback: true, // false for a form that belongs to another module (CRM activity): the page's own form.openCallback is not run on it
        };
        let settings = $.extend({}, defaults, options); // merge options

        const $modalEl = $('#globalModal');
        const $modalDialog = $('#globalModalDialog');

        // Remove existing ESC handler
        $modalEl.off('keydown');

        // Remove previous size & scrollable classes
        $modalDialog.removeClass('modal-sm modal-mdl modal-compact modal-mid modal-md modal-lg modal-xl modal-xxl modal-fullscreen modal-full-wrapper modal-dialog-scrollable');

        // Add size class
        switch (settings.size) {
            case 'sm':
                $modalDialog.addClass('modal-sm');
                break;
            // Standard size scale (wide screen): sm 300 < smd 600 < md 992 < mdl 1100 < l 1200 < xl 1320 < xxl 1400.
            // (mid / lg are the older names for smd / l and keep working; compact (460) is a legacy in-between size.)
            case 'compact':
                $modalDialog.addClass('modal-compact');
                break;
            case 'smd':
            case 'mid':
                $modalDialog.addClass('modal-mid');
                break;
            case 'mdl':
                $modalDialog.addClass('modal-mdl');
                break;
            case 'l':
                $modalDialog.addClass('modal-lg');
                break;
            case 'md':
                $modalDialog.addClass('modal-md');
                break;
            case 'lg':
                $modalDialog.addClass('modal-lg');
                break;
            case 'xl':
                $modalDialog.addClass('modal-xl');
                break;
            case 'xxl':
                $modalDialog.addClass('modal-xxl');
                break;
            case '3xl':
                $modalDialog.addClass('modal-3xl');
                break;
            case '4xl':
                $modalDialog.addClass('modal-4xl');
                break;
            case 'fullscreen':
                $modalDialog.addClass('modal-fullscreen');
                break;
            case 'full-wrapper':
                $('#globalModal').attr("style", "position:absolute");
                $modalDialog.addClass('modal-full-wrapper');
                break;
            default:
                $modalDialog.addClass('modal-md');
        }

        // Add scrollable body
        if (settings.scroll) $modalDialog.addClass('modal-dialog-scrollable');

        // Set title
        $('#globalModalTitle').text(settings.title);

        // Show initial loader
        $('#globalModalBody').html(`
        <div class="text-center p-4">
            <div class="spinner-border text-primary" role="status"></div>
            <div class="mt-2">${trans('Loading...')}</div>
        </div>
    `);

        // Init Bootstrap modal
        // One instance for the one shared modal: a new instance on every opening leaves the previous one's backdrop behind
        // when the modal is closed and opened again while it is still fading out.
        const modal = bootstrap.Modal.getInstance($modalEl[0]) || new bootstrap.Modal($modalEl[0], {
            keyboard: false,   // Disable ESC
            backdrop: 'static', // Optional: disable click outside
            //backdrop: false,
            focus: true
        });

        modal.show();

        // Load content via AJAX or inline
        if (settings.url) {
            $.ajax({
                url: settings.url,
                type: 'GET', // or 'POST' if needed
                dataType: 'html', // expect HTML by default
                data: settings.content,
                success: function (data, textStatus, xhr) {
                    // Check if response is JSON (logout scenario)
                    const contentType = xhr.getResponseHeader('Content-Type') || '';
                    if (contentType.includes('application/json')) {
                        let jsonData;
                        try {
                            jsonData = typeof data === 'string' ? JSON.parse(data) : data;
                            if (jsonData.status === 'logout' && jsonData.redirect) {
                                window.location.href = jsonData.redirect;
                                return;
                            }
                        } catch (e) {
                            // Not valid JSON, continue
                        }
                    }

                    // Insert content into modal
                    $('#globalModalBody').html(data);
                    webModal.buttons('globalModal');
                    // a page callback that fails must not leave the form without its dropdowns and date pickers
                    if (settings.pageCallback) {
                        try { loadJs('form.openCallback'); } catch (e) { console.error(e); }
                    }
                    //selectPicker('#moduleForm');
                    initTomSelectForm();
                    datepicker();
                    timepicker();
                    CURRENCY.currencyRate();
                    INPUT.load();

                    let minH = (settings.minHeight && typeof settings.minHeight === 'string') ? settings.minHeight : '';
                    let maxH = (settings.maxHeight && typeof settings.maxHeight === 'string') ? settings.maxHeight : '';
                    $('#moduleForm').attr('style', minH + maxH + 'overflow-y: auto; overflow-x: hidden');
                    // a fixed share of the page height: what is left for the form after the header and footer of the modal.
                    // It can only be measured once the modal is on screen.
                    if (settings.heightPct) {
                        const fitHeight = function () {
                            const $form = $('#moduleForm');
                            if (!$form.length) return;
                            // collapse the form to read what the rest of the modal (header, footer, paddings) takes
                            $form.attr('style', 'height:0;min-height:0;max-height:0;overflow:hidden;');
                            const others = $('#globalModal .modal-content').outerHeight() - $form.outerHeight();   // the form's own padding stays inside its height
                            const h = Math.max(320, Math.floor(window.innerHeight * settings.heightPct / 100 - others));
                            $form.attr('style', 'min-height:' + h + 'px;max-height:' + h + 'px;overflow-y: auto; overflow-x: hidden');
                        };
                        if ($modalEl.hasClass('show') && $modalEl.css('display') !== 'none') fitHeight();
                        else $modalEl.one('shown.bs.modal', fitHeight);
                    }

                    // Run callback if provided
                    if (typeof settings.callBack === 'function') {
                        settings.callBack(data);
                    }
                },
                error: function (xhr, status, error) {
                    console.error('Modal load failed:', error);
                }
            });
        } else if (settings.content) {
            $('#globalModalBody').html(settings.content);
            webModal.buttons('globalModal');
        }

// Setup ESC confirm handler
        webModal.modelHandler($modalEl[0], '#globalModal', trans("Close main modal?"));
        webModal.openChildModal.load();
        this.submitForm(modal);
    },
    submitForm(modal) {
        $('#globalModal').off('submit', 'form').on('submit', 'form', function (e) {
            e.preventDefault();
            const form = $(this);
            const action = form.attr('action');
            const method = form.attr('method') || 'POST';
            // Reset validation
            /*form.removeClass("was-validated");

            if (!form[0].checkValidity()) {
                e.stopPropagation();
                form.addClass("was-validated");
                return;
            }*/
            if ($(this).valid()) {

                // A module's before.submit hook may cancel the save by returning false; pages without a
                // module (e.g. the basic quotation list) simply have no hook, so they must still submit.
                if (loadJs('before.submit') !== false) {

                    const formElement = this;
                    const disabledElements = formElement.querySelectorAll(':disabled');

                    disabledElements.forEach(element => {
                        element.removeAttribute('disabled');
                    });
                    const formData = new FormData(formElement);
                    disabledElements.forEach(element => {
                        element.setAttribute('disabled', 'disabled');
                    });

                    const submitBtn = form.find('button[type="submit"]');
                    submitBtn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm"></span> Submitting');

                    $.ajax({
                        url: action,
                        type: method,
                        data: formData,
                        context: modal,
                        processData: false,
                        contentType: false,
                        success: function (response) {
                            if (response.status === 'success') {
                                const pendingApprove = webModal._pendingApprove;
                                webModal._pendingApprove = false;

                                const finish = function () {
                                    toastr.success(response.message);

                                    // Reload the list: a page can provide its own reload hook, otherwise #dataTable
                                    if (typeof window.afterModalSave === 'function') {
                                        window.afterModalSave(response);
                                    } else if ($.fn.DataTable.isDataTable('#dataTable')) {
                                        $('#dataTable').DataTable().ajax.reload(null, false);
                                    }

                                    // Close modal
                                    modal.hide();

                                    // Reset form
                                    const legacyForm = $('#customerForm')[0];
                                    if (legacyForm) legacyForm.reset();
                                    // optional post-save hook (the old code referenced an undefined `callback` here and threw)
                                    if (typeof modal.afterSave === 'function') modal.afterSave(response);
                                };

                                // "Save and Approve": chain a second call to the
                                // module's own status-update endpoint (data-driven
                                // via data-approve-url/data-approve-id-key on
                                // #modal-buttons) — no module-specific JS needed.
                                const buttonsCfg = $('#modal-buttons');
                                const approveUrlTemplate = buttonsCfg.data('approve-url');
                                const approveIdKey = buttonsCfg.data('approve-id-key') || 'id';

                                if (pendingApprove && approveUrlTemplate && response[approveIdKey]) {
                                    $.ajax({
                                        url: String(approveUrlTemplate).replace('{id}', response[approveIdKey]),
                                        method: 'POST',
                                        headers: {
                                            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                                        },
                                        success: finish,
                                        error: function () {
                                            toastr.warning(trans('Saved, but approving it failed — it is still saved as a draft.'));
                                            finish();
                                        }
                                    });
                                } else {
                                    finish();
                                }
                            } else {
                                if (response.status === 'error') {
                                    toastr.error(response.message);
                                } else if (response.status === 'confirm') {
                                    // the server wants an explicit yes (e.g. a duplicate or too-large credit note): ask, then send again
                                    if (window.confirm(response.message + '\n\n' + trans('Continue?'))) {
                                        $('<input type="hidden">').attr('name', response.confirm_field).val('1').appendTo(form);
                                        setTimeout(function () { form.trigger('submit'); }, 0);
                                    }
                                }
                            }
                        },
                        error: function (xhr) {
                            let error = xhr.responseJSON ? xhr.responseJSON.message : null;
                            if (!error && xhr.responseJSON && xhr.responseJSON.errors) {
                                error = Object.values(xhr.responseJSON.errors).flat().join(' | ');
                            }
                            if (error) {
                                toastr.error(error);
                                /*$.each(errors, function (key, value) {
                                    toastr.error(value[0]);
                                });*/
                            } else {
                                toastr.error(trans("Something went wrong!"));
                            }
                        },
                        /*error: function(xhr){
                            $('#globalModalBody').html(xhr.responseText);
                            setupModalFooter(); // Re-add footer buttons after validation errors
                        },*/
                        complete: function () {
                            submitBtn.prop('disabled', false).html(trans('Submit'));
                        }
                    });
                }
            } else {
                // Count / name only what the user can see (a hidden field that is filled in from another one, such as the
                // customer on a credit note, is not something they can fix).
                const visibleBad = form.find('input.is-invalid:visible, textarea.is-invalid:visible, .ts-wrapper.is-invalid:visible');
                const fieldCount = visibleBad.length || form.find('input.is-invalid, textarea.is-invalid, select.is-invalid').length || 1;
                const firstBad = visibleBad.length ? visibleBad.first() : form.find('.is-invalid').first();
                const label = (firstBad.closest("[class*='col-'], .form-group, td").find('label').first().text() || '').replace(/\*/g, '').trim();

                let consolidatedMessage = trans('Validation Failed')
                    + ': ' + (fieldCount > 1 ? trans(':n fields need to be fixed.') : trans(':n field needs to be fixed.')).replace(':n', fieldCount);
                if (label) consolidatedMessage += ` (${trans('First')}: ${label})`;

                toastr.error(consolidatedMessage, '', {positionClass: 'toast-bottom-center'});
            }
        });
    },
    buttons(modalId) {
        const modalEl = $(`#${modalId}`);
        const form = modalEl.find('form');
        //const footer = modalEl.find('.modal-footer');
        const showButtons = modalEl.find('#show-buttons');
        const buttons = $('#modal-buttons');
        const buttonsConfig = buttons.data('buttons')?.split(',') || [];

        let html = '<div class="d-flex justify-content-end gap-2">';
        if (buttonsConfig.includes('cancel')) {
            html += `
            <button type="button" class="btn btn-outline-secondary" id="btn-cancel">
                <i class="bi bi-x-circle me-1"></i> ${trans('Cancel')}
            </button>`;
        }
        if (buttonsConfig.includes('saveNew')) {
            html += `
            <button type="button" class="btn btn-outline-secondary" id="modalSaveNewBtn">
                <i class="bi bi-plus-circle me-1"></i> ${trans('Save & New')}
            </button>`;
        }
        if (buttonsConfig.includes('saveDraft') && form.length) {
            html += `
            <button type="button" class="btn btn-outline-secondary" form="${form.attr('id')}" id="modalSaveAsDraftBtn">
                <i class="bi bi-file-earmark me-1"></i> ${buttons.data('button-draft') ?? trans('Save as Draft')}
            </button>`;
        }
        if (buttonsConfig.includes('saveApprove') && form.length) {
            html += `
            <button type="button" class="btn btn-success" form="${form.attr('id')}" id="modalSaveApproveBtn">
                <i class="bi bi-check2-circle me-1"></i> ${buttons.data('button-approve') ?? trans('Save and Approve')}
            </button>`;
        }
        if (buttonsConfig.includes('save') && form.length) {
            html += `
            <button type="submit" class="btn btn-primary" form="${form.attr('id')}" id="modalSaveBtn">
                <i class="bi bi-save me-1"></i> ${buttons.data('button-save') ?? 'Save'}
            </button>`;
        }


        html += '</div>';
        //footer.html(html).show();
        showButtons.html(html).show();

        // "Save as Draft" / "Save and Approve" are plain buttons (not
        // type="submit") so a chained approve call can run after the normal
        // save succeeds. Both just submit the same form as the regular Save
        // button would; "Save and Approve" additionally flags the pending
        // approve call, consumed once in submitForm()'s success handler.
        modalEl.off('click', '#modalSaveAsDraftBtn').on('click', '#modalSaveAsDraftBtn', function () {
            webModal._pendingApprove = false;
            form.trigger('submit');
        });
        modalEl.off('click', '#modalSaveApproveBtn').on('click', '#modalSaveApproveBtn', function () {
            webModal._pendingApprove = true;
            form.trigger('submit');
        });
    },
    quickModal: {
        open(options) {
            let defaults = {
                title: trans('Modal'),
                content: null,
                size: 'xl',
                scroll: true,
                callBack: null,
            };
            let settings = $.extend({}, defaults, options); // merge options

            const $modalEl = $('#quickModal');
            const $modalDialog = $('#quickModalDialog');


            $('#globalModal').css({'opacity': 0});
            $('#globalModal .modal-dialog')
                .removeClass('global-modal-normal')
                .addClass('global-modal-shrink');

            const quickEl = document.getElementById('quickModal');

            const quick = new bootstrap.Modal(quickEl, {
                backdrop: false,
                keyboard: false
            });

            // Add slide animation
            $(quickEl).find('.modal-dialog').addClass('quick-slide-in');

            quick.show();


            $.ajax({
                url: settings.url,
                type: 'GET', // or 'POST' if needed
                dataType: 'html', // expect HTML by default
                success: function (data, textStatus, xhr) {
                    // Check if response is JSON (logout scenario)
                    const contentType = xhr.getResponseHeader('Content-Type') || '';
                    if (contentType.includes('application/json')) {
                        let jsonData;
                        try {
                            jsonData = typeof data === 'string' ? JSON.parse(data) : data;
                            if (jsonData.status === 'logout' && jsonData.redirect) {
                                window.location.href = jsonData.redirect;
                                return;
                            }
                        } catch (e) {
                            // Not valid JSON, continue
                        }
                    }

                    // Insert content into modal
                    $('#quickModalBody').html(data);
                    webModal.buttons('globalModal');

                    // Run callback if provided
                    if (typeof settings.callBack === 'function') {
                        settings.callBack(data);
                    }
                },
                error: function (xhr, status, error) {
                    console.error('Modal load failed:', error);
                }
            });


            webModal.quickModal.close(quickEl);
            webModal.quickModal.submit(quick, settings.module);
        },
        close(quickEl) {
            $('#quickModal').one('hidden.bs.modal', function () {
                $('#globalModal').css({'opacity': 1});
                // Remove slide animation
                $(quickEl).find('.modal-dialog').removeClass('quick-slide-in');

                // Restore the main modal layout
                $('#globalModal .modal-dialog')
                    .removeClass('global-modal-shrink')
                    .addClass('global-modal-normal');

                // Restore focus trap for bootstrap
                /*$(document).on(
                    'focusin.bs.modal',
                    bootstrap.Modal.prototype._handleFocusin.bind()
                );*/
            });
            /*$('#quickModal').on('hidden.bs.modal', function () {
                $('#customer').val('');
                $('#customer').selectpicker('destroy').addClass('selectpicker');
                $('#globalModal').css('z-index', '');
                selectPicker('#customer-select');
            });*/
        },
        submit(modal, module) {
            $('#quickModal').off('submit', 'form').on('submit', 'form', function (e) {
                e.preventDefault();
                const form = $(this);
                const action = form.attr('action');
                const method = form.attr('method') || 'POST';
                // Reset validation
                /*form.removeClass("was-validated");

                if (!form[0].checkValidity()) {
                    e.stopPropagation();
                    form.addClass("was-validated");
                    return;
                }*/
                if ($(this).valid()) {

                    // Build form data
                    const formData = new FormData(this);
                    // const formData = new FormData(this);

                    const submitBtn = form.find('button[type="submit"]');
                    submitBtn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm"></span> Submitting');

                    $.ajax({
                        url: action,
                        type: method,
                        data: formData,
                        context: modal,
                        processData: false,
                        contentType: false,
                        success: function (response) {
                            console.log(response);
                            if (response.status === 'success') {
                                toastr.success(response.message);

                                // Reload DataTable
                                //$('#dataTable').DataTable().ajax.reload(null, false);

                                // Close modal
                                modal.hide();

                                // Reset form
                                /*$('#customerForm')[0].reset();*/
                                if (module) loadJs('form.quick.after.save', response, '', module);
                            } else {
                                if (response.status === 'error') {
                                    toastr.error(response.message);
                                }
                            }
                        },
                        error: function (xhr) {
                            let errors = xhr.responseJSON.errors;
                            if (errors) {
                                $.each(errors, function (key, value) {
                                    toastr.error(value[0]);
                                });
                            } else {
                                toastr.error(trans("Something went wrong!"));
                            }
                        },
                        /*error: function(xhr){
                            $('#globalModalBody').html(xhr.responseText);
                            setupModalFooter(); // Re-add footer buttons after validation errors
                        },*/
                        complete: function () {
                            submitBtn.prop('disabled', false).html(trans('Submit'));
                        }
                    });
                }
            });
        },
    },
    buttons222() {//set button dynamically
        const form = $('#globalModalBody').find('form');
        if (form.length) {
            const formId = form.attr('id');
            $('#globalModalFooter').html(`
                <div class="d-flex justify-content-end gap-2 mt-3">
  <button
    type="button"
    class="btn btn-outline-secondary"
    id="modalSaveNewBtn"
    aria-label="${trans('Save and open new form')}"
  >
    <i class="bi bi-x-circle me-1"></i> ${trans('Save & New')}
  </button>

  <button
    type="submit"
    class="btn btn-primary"
    form="${formId}"
    aria-label="${trans('Submit the form')}"
  >
    <i class="bi bi-check-circle me-1"></i> ${trans('Save')}
  </button>
</div>

            `).show();

            $('#modalClearBtn').off('click').on('click', function () {
                form[0].reset();
            });
        } else {
            $('#globalModalFooter').hide();
        }
    },
    /*shortCut: {
        closeSubModal(modalID) {
            const modalCl = document.getElementById(modalID);
            const modalInstance = bootstrap.Modal.getInstance(modalCl)
                || new bootstrap.Modal(modalCl);
            modalInstance.hide();
        }
    },*/
    modelHandler(modalEl, modalSelector, message = null) {
        message = message || trans("Are you sure you want to close the modal?");
        // This runs on every opening of the shared modal: drop the listeners of the previous opening first, or they pile up
        // and one Esc opens one "are you sure?" box per form opened since the page loaded.
        (modalEl.__modelHandlerListeners || []).forEach(([type, fn, capture]) => modalEl.removeEventListener(type, fn, capture));
        modalEl.__modelHandlerListeners = [];
        const on = (type, fn, capture) => {
            modalEl.addEventListener(type, fn, capture);
            modalEl.__modelHandlerListeners.push([type, fn, !!capture]);
        };
        /*$('#globalModal a.btn-close').off().on('click', function () {
            $('.modal-backdrop').remove();
        });*/

        let lastFocusedInput = null;
        //const focusableSelector = 'input:not([type="hidden"]), textarea, select, button, a[href]';
        const focusableSelector = 'input:not([type="hidden"]),textarea,select,button:not(.nav-link),a[href]:not(.nav-link),[tabindex]:not([tabindex="-1"]):not(.nav-link)'
        let firstEl = null;
        let lastEl = null;

        // Track last focused input
        on('focusin', function (e) {
            if (e.target.matches(focusableSelector)) {
                lastFocusedInput = e.target;
            }
        });

        // Focus first or last focused input when modal opens
        on('shown.bs.modal', function () {
            const focusable = modalEl.querySelectorAll(focusableSelector);
            const focusableArr = Array.from(focusable).filter(el => !el.disabled && el.offsetParent !== null);

            if (focusableArr.length) {
                firstEl = focusableArr[0];
                lastEl = focusableArr[focusableArr.length - 1];
                // never auto-focus a dropdown (it would pop open) or a date box (its calendar would open)
                const autoFocus = (el) => {
                    if (!el || el.tagName === 'SELECT' || el.closest('.ts-wrapper, .ts-dropdown') || el.classList.contains('flatpickr-input') || el._flatpickr) return;
                    el.focus();
                };
                if (lastFocusedInput) {
                    autoFocus(lastFocusedInput);
                } else {
                    autoFocus(firstEl);
                }
            }
        });

        // Only ask "are you sure?" when the user actually changed something. Values the form fills in by itself while it
        // loads (defaults, dropdown set-up, calculations) are not user changes: those events are not "trusted", and the
        // number of fields is compared with what the form had once it had settled (rows added / removed count as a change).
        let formDirty = false;
        let baseFieldCount = null;
        const fieldCount = () => modalEl.querySelectorAll('input, select, textarea').length;
        const trustedChange = function (e) {
            if (e.isTrusted && e.target && e.target.closest && e.target.closest('form')) formDirty = true;
        };
        on('input', trustedChange, true);
        on('change', trustedChange, true);
        on('click', function (e) {
            // picking an option in a Tom-Select list or a calendar day is a user change too
            if (e.isTrusted && e.target && e.target.closest && e.target.closest('.ts-dropdown .option, .flatpickr-day')) formDirty = true;
        }, true);
        let settleTimer = null;
        on('shown.bs.modal', function () {
            formDirty = false;
            baseFieldCount = null;
            // the form comes from the server and may arrive seconds after the modal shows: count its fields once it is
            // there and settled, not a fixed time after opening (a slow server made an untouched form look changed)
            clearTimeout(settleTimer);
            const started = Date.now();
            const waitForForm = function () {
                if (modalEl.querySelector('form') || Date.now() - started > 30000) {
                    settleTimer = setTimeout(function () { baseFieldCount = fieldCount(); }, 1500);
                } else {
                    settleTimer = setTimeout(waitForForm, 200);
                }
            };
            waitForForm();
        });
        const hasUnsavedChanges = () => formDirty || (baseFieldCount !== null && fieldCount() !== baseFieldCount);

        // Safety net: closing through the "are you sure?" box while a save error / request was still on screen could leave the grey
        // backdrop behind with nothing in front of it. Once the modal is really hidden, drop any backdrop that no open modal owns.
        on('hidden.bs.modal', function (e) {
            if (e.target !== modalEl) return;
            setTimeout(function () {
                if (document.querySelector('.modal.show')) return;
                document.querySelectorAll('.modal-backdrop').forEach(function (b) { b.remove(); });
                document.body.classList.remove('modal-open');
                document.body.style.removeProperty('overflow');
                document.body.style.removeProperty('padding-right');
            }, 400);
        });

        // Cancel and X arrive with the form, after the server answers: a timer bound them only when the form came back
        // within 800 ms, so on a slow server Cancel did nothing. Listening on the modal itself catches them whenever they appear.
        on('click', function (e) {
            const btn = e.target && e.target.closest && e.target.closest('.btn-close, #btn-cancel');
            if (!btn || !modalEl.contains(btn)) return;
            e.preventDefault(); // stop main modal from closing
            if (!hasUnsavedChanges()) {
                const pm = bootstrap.Modal.getInstance(modalEl);
                if (pm) pm.hide();
                modalEl.removeEventListener('keydown', handler);
                return;
            }
            confirmDialog();
        });

        function confirmDialog() {
            if (document.querySelector('.jconfirm')) return;   // one "are you sure?" box at a time
            const parentModal = bootstrap.Modal.getInstance(modalEl);
            // The form modal keeps keyboard focus inside itself: it pulled focus back from the box to its Cancel button,
            // so Enter pressed Cancel and opened another box. The box is outside the modal: let focus go while it is open.
            const trap = parentModal && parentModal._focustrap;
            if (trap) trap.deactivate();
            const restoreTrap = () => { if (trap && modalEl.classList.contains('show')) trap.activate(); };

            $.confirm({
                title: trans('Are you sure you want to exit?'),
                content: trans('Some information has been modified. Please save your changes or continue without saving.'),
                autoClose: false,
                backgroundDismiss: false,
                escapeKey: false,
                buttons: {
                    cancel: {
                        text: trans('Exit'),
                        btnClass: '',
                        action: function () {
                            if (lastFocusedInput) {
                                lastFocusedInput.focus();
                            } else if (firstEl) {
                                firstEl.focus();
                            }
                        }
                    },
                    confirm: {
                        text: trans('Confirm'),
                        btnClass: 'btn-primary',
                        id: 'confirmYes',
                        action: function () {
                            if (parentModal) parentModal.hide();
                            modalEl.removeEventListener('keydown', handler);
                        }
                    }
                },
                onDestroy: function () {
                    restoreTrap();
                    setTimeout(function () {
                        if (lastFocusedInput) lastFocusedInput.focus();
                    }, 450);
                },
                onClose: function () {
                    if (lastFocusedInput) lastFocusedInput.focus();
                },

                onOpen: function () { // regular function, NOT arrow
                    // Use jQuery to get the buttons directly from the modal element
                    const $modal = $(this.$el); // $el is the modal container in jQuery Confirm
                    const buttons = $modal.find('.jconfirm-buttons button');
                    // Esc does not close the box; Tab and the arrow keys move between Exit and Confirm (keyboard-only staff)
                    $modal.on('keydown.preventESC', function (e) {
                        if (e.key === 'Escape') {
                            e.preventDefault();
                            e.stopPropagation();
                            return;
                        }
                        if (['Tab', 'ArrowRight', 'ArrowLeft'].includes(e.key) && buttons.length >= 2) {
                            e.preventDefault();
                            e.stopPropagation();
                            const back = e.key === 'ArrowLeft' || (e.key === 'Tab' && e.shiftKey);
                            const i = buttons.index(document.activeElement);
                            buttons.eq(back ? Math.max(0, i - 1) : Math.min(buttons.length - 1, i + 1)).focus();
                        }
                    });


                    if (buttons.length >= 2) {
                        buttons.eq(0).attr('id', 'confirmCancel');
                        buttons.eq(1).attr('id', 'confirmYes');

                        // Focus first button
                        buttons.eq(0).focus();
                    }

                    /*if (buttons.length >= 2) {
                        $(buttons[0]).attr('id', 'confirmCancel').removeClass('btn-default').addClass('btn-danger');  // first button
                        $(buttons[1]).attr('id', 'confirmYes').removeClass('btn-default').addClass('btn-primary'); // second button
                    }

                    // Focus first button initially
                    $(buttons[0]).focus();*/

                    // Arrow key navigation
                    let index = 0;
                    /*const keyHandler = function (e) {
                        if (e.key === 'ArrowRight') {
                            e.preventDefault();
                            index = (index + 1) % buttons.length;
                            $(buttons[index]).focus();
                        } else if (e.key === 'ArrowLeft') {
                            e.preventDefault();
                            index = (index - 1 + buttons.length) % buttons.length;
                            $(buttons[index]).focus();
                        }
                    };*/

                    //$(document).on('keydown.jconfirm', keyHandler);

                    // Remove handler on close
                    /*$modal.on('hidden.bs.modal', () => {
                        $(document).off('keydown.jconfirm', keyHandler);
                    });*/
                },
            });
        }

        // Keydown handler
        const handler = function (e) {
            if (['Tab', 'ArrowRight', 'ArrowLeft'].includes(e.key)) {
                //const focusableSelector = 'input:not([type="hidden"]),textarea,select,button:not(.nav-link),a[href]:not(.nav-link),[tabindex]:not([tabindex="-1"]):not(.nav-link)';

                const focusable = Array.from(modalEl.querySelectorAll(focusableSelector))
                    .filter(el => !el.disabled && el.offsetParent !== null); // only visible & enabled
                const firstEl = focusable[0];
                const lastEl = focusable[focusable.length - 1];
                const currentIndex = focusable.indexOf(document.activeElement);

                /*if (e.key === 'ArrowRight') {
                    e.preventDefault();
                    if (currentIndex === -1 || currentIndex === focusable.length - 1) {
                        firstEl.focus(); // wrap to first
                    } else {
                        focusable[currentIndex + 1].focus();
                    }
                } else if (e.key === 'ArrowLeft') {
                    e.preventDefault();
                    if (currentIndex <= 0) {
                        lastEl.focus(); // wrap to last
                    } else {
                        focusable[currentIndex - 1].focus();
                    }
                } else*/ if (e.key === 'Tab') {
                    if (e.shiftKey) { // Shift+Tab
                        if (document.activeElement === firstEl) {
                            e.preventDefault();
                            lastEl.focus();
                        }
                    } else { // Tab
                        if (document.activeElement === lastEl) {
                            e.preventDefault();
                            firstEl.focus();
                        }
                    }
                }
            } else if (e.key === 'Escape') {
                e.preventDefault();
                e.stopPropagation();
                if (document.querySelector('.jconfirm')) return;
                // nothing changed: close straight away, the same as the close button
                if (!hasUnsavedChanges()) {
                    const pm = bootstrap.Modal.getInstance(modalEl);
                    if (pm) pm.hide();
                    return;
                }
                confirmDialog();

            } else if (e.key === 'Enter') {
                let target = $(e.target);

                if (target.is('button, button[type="submit"], input[type="submit"],textarea')) {
                    return true; // allow submit
                } else if (target.is('input[type="radio"]')) {
                    e.preventDefault(); // stop form submission
                    target.prop('checked', true).trigger('change'); // toggle radio
                    return false;
                } else {
                    e.preventDefault();
                    return false;
                }
            } else if (e.altKey && e.key.toLowerCase() === 's') {
                e.preventDefault();
                let saveBtn = $('#globalModal').find('button[type="submit"]');
                saveBtn.focus();
                if (saveBtn.length) {
                    saveBtn.click();
                }
            } else if (e.key === "F3") {
                console.log("F3 pressed")

                let $tabs = $('#globalModal .nav-link');
                let $active = $tabs.filter('.active');

                let currentIndex = $tabs.index($active);
                let nextIndex = (currentIndex + 1) % $tabs.length; // loop back to first

                $tabs.eq(nextIndex).tab('show');
                $tabs.eq(nextIndex).focus(); // optional: move keyboard focus
            }
        };

        // Attach keydown (make sure no duplicates)

        on('keydown', handler);

        // Cleanup when modal closes
        /*on('hidden.bs.modal', function () {
            modalEl.removeEventListener('keydown', handler);
        });*/
    },
    modelHandler2222(modalEl, modalSelector, message = null) {
        message = message || trans("Are you sure you want to close the modal?");
        $('#globalModal a.btn-close, #globalModal #btn-cancel').off().on('click', function () {
            $('.modal-backdrop').remove();
        });


        const confirmModalEl = document.getElementById('confirmModal');
        const confirmModal = new bootstrap.Modal(confirmModalEl, {
            backdrop: 'static',
            keyboard: false
        });

        const yesBtn = document.getElementById('confirmYes');
        const cancelBtn = document.getElementById('confirmCancel');

        let lastFocusedInput = null;
        const focusableSelector = 'input:not([type="hidden"]), textarea, select, button, a[href]';
        let firstEl = null;
        let lastEl = null;

        modalEl.addEventListener('focusin', function (e) {
            if (e.target.matches(focusableSelector)) {
                lastFocusedInput = e.target;
            }
        });

        modalEl.addEventListener('shown.bs.modal', function () {
            const focusable = modalEl.querySelectorAll(focusableSelector);
            const focusableArr = Array.from(focusable).filter(el => !el.disabled && el.offsetParent !== null);

            if (focusableArr.length) {
                firstEl = focusableArr[0];
                lastEl = focusableArr[focusableArr.length - 1];
                // never auto-focus a dropdown (it would pop open) or a date box (its calendar would open)
                const autoFocus = (el) => {
                    if (!el || el.tagName === 'SELECT' || el.closest('.ts-wrapper, .ts-dropdown') || el.classList.contains('flatpickr-input') || el._flatpickr) return;
                    el.focus();
                };
                if (lastFocusedInput) {
                    autoFocus(lastFocusedInput);
                } else {
                    autoFocus(firstEl);
                }
            }
        });

        const cancelHandler = function (e) {
            if (['ArrowRight', 'ArrowLeft'].includes(e.key)) {
                console.log(e.key);
                if (e.key === 'ArrowRight') {
                    e.preventDefault();
                    $('#confirmYes').focus();
                } else if (e.key === 'ArrowLeft') {
                    e.preventDefault();
                    $('#confirmCancel').focus();
                }
            }
        };

        confirmModalEl.addEventListener('keydown', cancelHandler);

        const handler = function (e) {
            if ([/*'Tab', */'ArrowRight', 'ArrowLeft'].includes(e.key)) {

                const focusableSelector = 'input, select, textarea, button, a[href], [tabindex]:not([tabindex="-1"])';
                const focusable = Array.from(document.querySelectorAll(focusableSelector))
                    .filter(el => !el.disabled && el.offsetParent !== null); // only visible & enabled

                const index = focusable.indexOf(document.activeElement);

                /*if (e.shiftKey && document.activeElement === firstEl) {
                    e.preventDefault();
                    lastEl.focus();
                } else if (!e.shiftKey && document.activeElement === lastEl) {
                    e.preventDefault();
                    firstEl.focus();
                } else */
                if (e.key === 'ArrowRight') {
                    e.preventDefault(); // stop default cursor move
                    if (index > -1 && index < focusable.length - 1) {
                        focusable[index + 1].focus(); // same as Tab
                    }
                } else if (e.key === 'ArrowLeft') {
                    e.preventDefault();
                    if (index > 0) {
                        focusable[index - 1].focus(); // same as Shift+Tab
                    }
                }
            } else if (e.key === 'Escape') {
                e.preventDefault();
                e.stopPropagation();

                document.getElementById('confirmMessage').textContent = message;

                const parentModal = bootstrap.Modal.getInstance(modalEl);
                if (parentModal) parentModal.hide();

                confirmModal.show();
                webModal.ensureBackdrop();

                yesBtn.addEventListener('click', function yesHandler() {
                    confirmModal.hide();
                    $('.modal-backdrop').remove();
                    confirmModalEl.removeEventListener('keydown', cancelHandler);
                    modalEl.removeEventListener('keydown', handler);
                }, {once: true});

                cancelBtn.addEventListener('click', function cancelHandler() {
                    confirmModal.hide();
                    if (parentModal) parentModal.show();
                    webModal.ensureBackdrop();
                }, {once: true});
            } else if (e.key === 'Enter') {
                let target = $(e.target);

                // Only allow submit if focus is on a submit button
                if (target.is('button[type="submit"], input[type="submit"]')) {
                    // Let it submit naturally
                    return true;
                } else {
                    // Block Enter everywhere else
                    e.preventDefault();
                    return false;
                }
            } else if (e.altKey && e.key.toLowerCase() === 's') {
                e.preventDefault(); // prevent browser default (like focus on menu)

                // Find your save button (adjust selector as needed)
                let saveBtn = $('#globalModal').find('button[type="submit"], .btn-save').first();

                if (saveBtn.length) {
                    saveBtn.trigger('click');
                }
            }
        };

        modalEl.addEventListener('keydown', handler);
    },
    ensureBackdrop() {
        $('.modal-backdrop').remove();
        $('body').append('<div class="modal-backdrop fade show"></div>');
        console.log('added');
    },
    openChildModal: {
        load() {
            $("#globalModal").on("click keydown", function (e) {
                const target = e.target; // the element clicked or typed in

                if ($(target).hasClass('modal-option')) { // check the actual element
                    if (e.type === "click" || e.type === "keydown" && e.key === 'Enter') {
                        e.preventDefault();
                        let currentInputId = $(target).attr('data-open-modal');
                        webModal.openChildModal.open(currentInputId);
                    }
                }

            });
        },
        open(fieldPrefix) {
            let currentIndex = -1,
                parentField = fieldPrefix + "-field",
                childModal = fieldPrefix + "Modal",
                childSearch = fieldPrefix + "-search",
                childList = fieldPrefix + "List";

            const childModalObj = $("#" + childModal);
            const childSearchObj = $("#" + childSearch);
            const parentFieldObj = $("#" + parentField);

            // Show modal and reset
            childModalObj.modal("show");
            childSearchObj.val("").focus();
            currentIndex = -1;
            $("#" + childList + " .list-group-item").removeClass("active");

            // Filter list on input
            childSearchObj.on("input", function () {
                const value = $(this).val().toLowerCase();
                $("#" + childList + " li").filter(function () {
                    $(this).toggle($(this).text().toLowerCase().indexOf(value) > -1);
                });
                currentIndex = -1;
            });

            // Keyboard navigation in search input
            childSearchObj.on("keydown", function (e) {
                const items = $("#" + childList + " .list-group-item:visible");
                if (e.key === "ArrowDown") {
                    e.preventDefault();
                    currentIndex++;
                    highlightItem(items);
                } else if (e.key === "ArrowUp") {
                    e.preventDefault();
                    currentIndex--;
                    highlightItem(items);
                } else if (e.key === "Enter") {
                    e.preventDefault();
                    if (currentIndex >= 0) {
                        selectChildModalValue(items.eq(currentIndex));
                    }
                }
            });

            // Click select
            $("#" + childList).on("click", ".list-group-item", function () {
                selectChildModalValue($(this));
            });

            // Restore focus to parent field after modal closes
            childModalObj.on("hidden.bs.modal", function () {
                parentFieldObj.focus();
            });

            // Handle F1/F2 shortcuts on modal and search input
            childModalObj.add(childSearchObj).on("keydown", function (e) {
                if (e.key === "F1") {
                    console.log("F1 pressed → close modal");
                    webModal.openChildModal.close(childModal); // your custom close function
                }
                /*if (e.key === "F2") {
                    e.preventDefault();
                    console.log("F2 pressed → do something else");
                }*/
            });

            // Highlight function
            function highlightItem(items) {
                if (items.length === 0) return;
                if (currentIndex < 0) currentIndex = 0;
                if (currentIndex >= items.length) currentIndex = items.length - 1;
                items.removeClass("active");
                items.eq(currentIndex).addClass("active").focus();
            }

            // Select item function
            function selectChildModalValue(el) {
                const code = el.data("code");
                parentFieldObj.val(code);
                childModalObj.modal("hide");
            }
        },
        close(modalID) {
            const modalCl = document.getElementById(modalID);
            const modalInstance = bootstrap.Modal.getInstance(modalCl)
                || new bootstrap.Modal(modalCl);
            modalInstance.hide();
        }
    },
}

webDataTable = {
    search(table) {
        $('#dataTable_filter input').off();
        $('#dataTable_filter input').addClass('my-custom-search');
        $('#dataTable_filter input').attr('placeholder', 'Type to search...');
        // Add custom debounce search
        let searchTimeout;
        $('#dataTable_filter input').on('keyup', function () {
            clearTimeout(searchTimeout);
            let value = this.value;

            searchTimeout = setTimeout(() => {
                table.search(value).draw();
            }, 600); // wait 600ms after last keyup
        });
    },
    loader(table) {
        // 1️⃣ show loader on first load
        showTableLoader(table, '#dataTable');

        // 2️⃣ show loader again on every new request
        /*$('#dataTable').on('preXhr.dt', function () {
            showTableLoader(table, '#dataTable');
        });*/

        // 3️⃣ trigger initial AJAX after 1s
        setTimeout(() => {
            table.ajax.reload();
        }, 100);
    },
    /*actions(table) {
        this.edit(table);
    },*/
    actions: {
        menu() {
            $('#dataTable').off('click', ".dropdown a.btn").on('click', ".dropdown a.btn", function (e) {
                e.preventDefault();
                e.stopPropagation(); // prevent bubbling
                //$(".dropdown .dropdown-menu").removeClass('show').removeAttr('style');
                //$('ul.dropdown-menu').removeClass('show');
                let row = $(this).closest('tr');
                let dropdownDiv = row.find("ul.dropdown-menu");
                // 🔹 Close other dropdowns completely
                $('#dataTable').find(".dropdown .dropdown-menu").not(dropdownDiv).removeClass("show").empty();

                webDataTable.actions.menuCallBack(row);
            })

        },
        menuCallBack(row) {
            let dropdownDiv = row.find('ul.dropdown-menu');
            let rowId = row.data("id");
            // Remove existing menus (close others)
            dropdownDiv.find('li').remove();

            // Add loader item
            dropdownDiv.append(`
        <li class="loader-item text-center p-2 pt-5 pb-5">
            <div class="spinner-border spinner-border-sm text-primary" role="status">
                <span class="visually-hidden">${trans('Loading...')}</span>
            </div>
        </li>
    `);

            $.ajax({
                url: GLOBAL_FN.buildUrl(window[MODULE].actionUrl + '/' + rowId + '/actions'),
                type: "GET",
                context: row,
                success: function (actions) {
                    // Remove loader
                    dropdownDiv.find(".loader-item").remove();

                    let menu = '';
                    actions.forEach(item => {
                        if (item.type === 'item') {
                            // simple menu item
                            if (item.separator === 'before') {
                                menu += `<li class="separator"></li>`;
                            }
                            // no right for it (CheckModulePermission marks it): shown muted, without its class / onclick so nothing runs it
                            if (item.disabled) {
                                menu += `<li title="${trans('You do not have access to this')}">
            <a class="dropdown-item disabled no-access" aria-disabled="true" tabindex="-1"><i class="${webDataTable.actions.icons(item.icon)}"></i>
               ${item.label}
            </a>
        </li>`;
                                if (item.separator === 'after') {
                                    menu += `<li class="separator"></li>`;
                                }
                                return;
                            }
                            menu += `<li>
            <a class="dropdown-item ${item.class ?? ''}"
               id="${item.id}" ${item.onclick ? 'onclick="' + String(item.onclick).replace(/&/g, '&amp;').replace(/"/g, '&quot;') + '"' : ""}
               data-id="${item['data-id']}" ${item['data-value'] ? "data-value=" + item['data-value'] : ""}><i class="${webDataTable.actions.icons(item.icon)}"></i>
               ${item.label}
            </a>
        </li>`;
                            if (item.separator === 'after') {
                                menu += `<li class="separator"></li>`;
                            }
                        } else if (item.type === 'submenu') {
                            // submenu
                            menu += `<li class="dropdown-submenu">
            <a class="dropdown-item dropdown-toggle J-N-JX BS ${item.disabled ? 'no-access' : ''}"><i class="${webDataTable.actions.icons(item.icon)}"></i> ${item.label}</a>
            <ul class="dropdown-menu">`;

                            item.items.forEach(sub => {
                                if (sub.disabled) {
                                    menu += `<li title="${trans('You do not have access to this')}">
                <a class="dropdown-item disabled no-access" aria-disabled="true" tabindex="-1"><i class="${webDataTable.actions.icons(sub.icon)}"></i>
                   ${sub.label}
                </a>
            </li>`;
                                    return;
                                }
                                menu += `<li>
                <a class="dropdown-item ${sub.class ?? ''}"
                   id="${sub.id}"
                   data-id="${sub['data-id']}" data-value="${sub['data-value']}"><i class="${webDataTable.actions.icons(sub.icon)}"></i>
                   ${sub.label}
                </a>
            </li>`;
                            });

                            menu += `</ul></li>`;
                            if (item.separator === 'after') {
                                menu += `<li class="separator"></li>`;
                            }
                        }
                    });

                    dropdownDiv.append(menu);
                    webDataTable.actions.default(this);
                },
                error: function () {
                    // Remove loader
                    dropdownDiv.find(".loader-item").remove();
                    toastr.error(trans("Failed to load actions"));
                }
            });
        },
        icons(key) {
            const map = {
                view: "bi bi-eye",           // 👁 outline eye
                edit: "bi bi-pencil",        // ✏️ outline pencil
                delete: "bi bi-trash",       // 🗑 outline trash
                confirmed: "bi bi-check-circle", // ✅ outlined circle check
                rejected: "bi bi-x-circle",      // ❌ outlined circle X
                blocked: "bi bi-slash-circle",   // 🚫 outlined circle slash
                unblocked: "bi bi-unlock",       // 🔓 outlined unlock
                pending: "bi bi-hourglass",      // ⏳ outline hourglass
                verified: "bi bi-shield-check",  // 🛡 outline shield check
                add: "fa fa-plus-circle",
                save: "fa fa-save",
                cancel: "fa fa-times",
                refresh: "fa fa-sync",
                download: "fa fa-download",
                upload: "fa fa-upload",
                search: "fa fa-search",
                move_to: "bi bi-arrow-right-circle", // ⬅️➡️ Move To
                email: "bi bi-envelope",
                statement: 'bi bi-file-text', // <-- your statement icon
                action: 'bi bi-gear', // <-- your statement icon
                quotation: 'bi bi-file-earmark-text',
                print: 'bi bi-printer',
                comments: 'bi bi-chat-dots',
                convert: 'bi bi-arrow-repeat',
                proforma_invoice: 'bi bi-clipboard-check',
                supplier_invoice: 'bi bi-file-earmark-ruled',
                customer_invoice: 'bi bi-clipboard-data',
                payment: 'bi bi-cash-coin',
                history: 'bi bi-clock-history',
            };
            return map[key] || "fa fa-question-circle"; // fallback icon
        },
        default(row) {
            let actions = webDataTable.actions;
            actions.edit(row);
            loadJs('list.extraActions', row)
        },
        edit(row) {
            $('#row_edit').off().on({
                click() {
                    /*let defaults = {
                        size: 'large',
                        id: row.attr('data-id'),
                        rowNo: row.find('span.rowNo').text(),
                        append_url: '/edit',
                        callBack: window[MODULE].model.load,
                        // callback: DEFAULT.list.view.callBack,
                        data: '',
                        buttons: true,
                        beforeEdit: true
                    }, rowNoAppend;*/
                    //options = loadJs('before.edit', row);
                    let partyName, id = row.attr('data-id');
                    // the mobile card list has no table: it carries the same data-title / data-model-size on [data-list-meta]
                    let dataTableData = $('#dataTable').length ? $('#dataTable') : $('[data-list-meta]').first();
                    let title = dataTableData.data('title');
                    let modalSize = dataTableData.data('model-size');
                    let minHeight = dataTableData.data('min-height');
                    let heightPct = dataTableData.data('modal-height') || null;
                    webModal.openGlobalModal({
                        title: trans('Edit') + ' ' + title,
                        heightPct: heightPct,
                        url: GLOBAL_FN.buildUrl(window[MODULE].baseUrl + '/' + id + '/create'),
                        content: null,
                        size: modalSize || 'xl',
                        scroll: true,
                        callBack: null,
                        // `|| null` used to turn a genuinely-missing
                        // data-min-height attribute (undefined) into an
                        // explicit null. openGlobalModal() merges options
                        // over its defaults with $.extend, which only
                        // skips keys whose value is undefined — an
                        // explicit null was overwriting the default
                        // `min-height:75vh` with nothing, so every
                        // module's Edit modal (unlike New, which never
                        // coerced the missing attribute) lost its minimum
                        // height and just shrank to fit whichever tab's
                        // content was shortest.
                        minHeight: minHeight
                    });


                    /*jQuery.extend(defaults, options);
                    if (defaults.beforeEdit) {
                        rowNoAppend = defaults.rowNo ? ' - ' + defaults.rowNo : '';
                        MODEL.options({
                            type: 'modal',
                            url: DEFAULT.initUrl(window[MODULE].baseUrl + row.attr('data-id') + '/edit'),
                            callBack: defaults.callBack,
                            options: {
                                buttons: defaults.buttons,
                                size: defaults.size,
                                data: defaults.data
                            },
                            title: window[MODULE].title + rowNoAppend
                        });

                    }*/
                }
            });
        },
    },

    edit2(table, data) {
        table.on('click', '.edit-btn', function (e) {
            e.preventDefault();

            let id = $(this).data('id');
            webModal.openGlobalModal(
                data.title,
                data.url,
                data.content ? data.content : null,
                data.size ? data.size : 'xl',
                data.scroll ? data.scroll : false,
                data.callback ? data.callback : '');
        });
    }
}


function loadJs(methodName = null, payload = '', config = {}, parentModuleName = null) {
    if ((MODULE && typeof MODULE !== 'undefined') || parentModuleName) {
        let loadModule = parentModuleName ?? MODULE;

        const moduleRoot = window[loadModule];
        // a page can name a module that has no script of its own
        if (!moduleRoot || typeof moduleRoot !== 'object') return true;
        const resolvedMethod = methodName ?? loadModule + '.load';
        const methodParts = resolvedMethod.split('.');

        let currentContext;
        let parentContext;

        for (let i = 0; i < methodParts.length; i++) {
            parentContext = currentContext ?? moduleRoot;
            if (!parentContext) return true;

            if (parentContext[methodParts[i]] && typeof parentContext[methodParts[i]] === 'object') {
                currentContext = parentContext[methodParts[i]];
            } else if (
                typeof moduleRoot === 'object' &&
                typeof parentContext[methodParts[i]] === 'function'
            ) {
                return parentContext[methodParts[i]](payload, config);
            }
        }

        return true;
    }
}

const PAGE = {
    init() {
        if (appIsLocal) {
            this.addScripts();
        }
        window.addEventListener('load', () => {
            loadJs();
            GLOBAL_FN.load();
        });
    },

    addScripts() {
        const appendContainer = document.getElementById('dynamic-scripts');

        // Load main module JS
        if (MODULE) {
            appendContainer.appendChild(this.createScript(MODULE));
        }

        // Load extra JS files
        const extraJsValue = document.getElementById('extra-js')?.value;
        if (extraJsValue) {
            extraJsValue.split(',').forEach(jsFile => {
                appendContainer.appendChild(this.createScript(jsFile));
            });
        }
    },

    createScript(fileName) {
        const script = document.createElement('script');
        script.src = hostUrl() + 'js/page-all-js/' + fileName.toLowerCase() + '.js?v=' + VERSION;
        return script;
    },
};

// Initialize
PAGE.init();

function showTableLoader(table, tableSelector) {
    let cols = $(`${tableSelector} thead th`).length;
    let pageLen = 10;
    let loaderRows = '';

    for (let i = 0; i < pageLen; i++) {
        loaderRows += '<tr class="loading-row">';
        for (let j = 0; j < cols; j++) {
            loaderRows += `<td><div class="loader-td"></div></td>`;
        }
        loaderRows += '</tr>';
    }

    $(`${tableSelector} tbody`).html(loaderRows);
}

function selectPicker(form, destroy) {
    let selectpicker = $(form).find("select.selectpicker").not('.with-ajax'), g, cls;
    if (destroy) {
        selectpicker.selectpicker('destroy');
    }
    if (selectpicker.length > 0) {
        /*selectpicker.not('[multiple],[required]').each(function () {
            if ($(this).find('option:first').text() !== 'Select') {
                $(this).prepend('<option value="">Select</option>');
            }
        });*/
        //$.fn.selectpicker.Constructor.BootstrapVersion = '5';
        if ($.fn.selectpicker) {
            selectpicker.selectpicker({
                size: 10,
                showSubtext: true,
            });
        } else {
            console.warn('⚠️ bootstrap-select is not loaded!');
        }

        selectpicker.each(function () {
            const maxWidth = $(this).data('max-width') || 400;
            $(this).parent('.bootstrap-select').find('.dropdown-menu').css('max-width', maxWidth + 'px');
        });

        selectpicker.on('changed.bs.select', function () {
            if ($(this).val() !== '') {
                g = $(this).closest('.form-group');
                g.find('label.is-invalid').remove();
                g.removeClass('has-danger');
                g.removeClass('is-invalid').addClass('validate');
            }
        });
        selectpicker.on('hide.bs.select', function () {
            $(this).trigger("focusout");
        });
        /*selectpicker.on('show.bs.select', function () {
            g = $(this).closest('.form-group');
            cls = g.attr('class');
            g.addClass('filter-error');
        });*/
        $('.bootstrap-select').find('button').on('keydown', function (e) {
            if (e.which === 13) {
                $(this).click();
            }
        });
    }
}

function datepicker() {
    $("input.datepicker").each(function () {
        let defaultDateAttr = $(this).data("default-date"); // read attribute
        let inputValue = $(this).val();
        // a value rendered as Y-m-d would be misread by the d-m-Y format (2026-11-24 became 20-06-2026)
        let iso = /^(\d{4})-(\d{2})-(\d{2})/.exec(inputValue || '');
        if (iso) {
            inputValue = iso[3] + '-' + iso[2] + '-' + iso[1];
            $(this).val(inputValue);
        }
        //let _this = this;
        let defaultDate = inputValue ?? null; // default: no date
        $(this).attr("placeholder", "dd-mm-yyyy");
        if (!inputValue && defaultDateAttr) {
            defaultDate = new Date();
        }

        flatpickr(this, {
            dateFormat: "d-m-Y",
            // data-min-date / data-max-date (d-m-Y) override the default window for fields that need a wider one.
            minDate: $(this).data("min-date") || "01-01-2025",
            maxDate: $(this).data("max-date") || "31-12-2027",
            altInput: true,
            allowInput: true,
            altFormat: "d-m-Y",
            defaultDate: defaultDate, // null keeps it empty
            disableMobile: true,
            onChange: function (selectedDates, dateStr, instance) {
                // This manually triggers the Livewire update
                //_this.dispatchEvent(new Event('input'));
            },
        });
    });

}

function timepicker() {
    flatpickr(".timepicker", {
        enableTime: true,
        noCalendar: true,
        dateFormat: "H:i",
        minuteIncrement: 1,
        time_24hr: false,
        allowInput: true
    });
}

function initTomSelectForm2222(form = null, destroy = false, individualId = null) {
    if (individualId) {
        form = $(individualId);
    } else {
        form = form ? form.find('select.tom-select') : $('#moduleForm').find('select.tom-select');
    }

    form.each(function () {

        let el = this;
        if (!el) return;

        // destroy safely
        if (el.tomselect && typeof el.tomselect.destroy === "function") {
            el.tomselect.destroy();
        }

        const $el = $(el);
        const placeholder = $el.data('placeholder') ?? $el.attr('placeholder') ?? '';
        const isMultiple = $el.prop('multiple');
        const liveSearch = $el.data('live-search') === true || $el.data('live-search') === 'true';
        const create = $el.data('create') === true || $el.data('create') === 'true';
        const maxItemsAttr = parseInt($el.data('max-items'), 10);

        const ts = new TomSelect(el, {
            //create: create,
            openOnFocus: true,
            allowEmptyOption: true,
            maxItems: isMultiple ? null : 1,
            placeholder: placeholder,
            searchField: liveSearch ? ['text', 'subtext'] : [],
            hideSelected: false,

            plugins: [
                'dropdown_input',
                isMultiple ? 'remove_button' : null
            ].filter(Boolean),
            /*dropdownParent: 'body',*/
            onInitialize() {
                // Handle is-invalid class for validation
                if ($el.hasClass('is-invalid')) {
                    this.wrapper.classList.add('is-invalid');
                }

                // Watch for changes to the is-invalid class on the original select
                const observer = new MutationObserver((mutations) => {
                    mutations.forEach((mutation) => {
                        if (mutation.attributeName === 'class') {
                            if ($el.hasClass('is-invalid')) {
                                this.wrapper.classList.add('is-invalid');
                            } else {
                                this.wrapper.classList.remove('is-invalid');
                            }
                        }
                    });
                });
                observer.observe(el, {attributes: true});

                // Hide search input when required
                if (!liveSearch && !isMultiple && this.control_input) {
                    this.control_input.classList.add('d-none');
                }

                if (isMultiple && this.items.length > 0 && this.control_input) {
                    this.control_input.setAttribute('placeholder', '');
                }

                const maxWidth = parseInt($el.data('max-width'), 10);
                const maxDropdownWidth = parseInt($el.data('dropdown-width'), 10);

                if (!isNaN(maxWidth)) {
                    this.wrapper.style.width = maxWidth + 'px';
                    this.control.style.width = maxWidth + 'px';
                    this.dropdown.style.width = (maxDropdownWidth ?? maxWidth) + 'px';
                }

                // --- Toggle-on-click behaviour for multiple select ---
                if (isMultiple) {
                    const dropdownContent = this.dropdown_content;

                    dropdownContent.addEventListener('click', (e) => {
                        const opt = e.target.closest('[data-value]');
                        if (!opt) return;

                        const val = opt.getAttribute('data-value');
                        if (!val) return;

                        // Already selected → remove
                        if (this.items.indexOf(val) !== -1) {

                            this.removeItem(val);

                            // 🔥 FIX: update UI instantly
                            opt.classList.remove('selected');

                            // re-run option refresh
                            this.refreshOptions(false);

                            e.stopPropagation();
                            e.preventDefault();
                            return;
                        }

                        // Adding new → let TomSelect handle
                        setTimeout(() => {
                            this.refreshOptions(false);  // update UI after select
                        }, 10);
                    }, {passive: false});
                }
            },

            render: {
                option: function (data, escape) {

                    if (data.divider === true || data.value === '__divider__') {
                        return '<div class="ts-divider">──────────</div>';
                    }

                    const subtext = data.subtext
                        ? `<div class="ts-subtext">${escape(data.subtext)}</div>`
                        : '';

                    // IMPORTANT: MUST INCLUDE class="option"
                    return `
                        <div class="option ts-option-item ts-light-divider" data-value="${escape(data.value)}">
                            ${escape(data.text)}${subtext}
                        </div>
                    `;
                },

                item: function (data, escape) {
                    return `<div class="item">${escape(data.text)}</div>`;
                }
            },

            onItemAdd(value, data) {
                if (value === "__new__") {
                    const self = this;
                    const option = self.input.querySelector(`option[value="${value}"]`);
                    const module = option ? option.getAttribute('data-module') : null;

                    setTimeout(() => {
                        self.clear(true);

                        if (module) {
                            loadJs('form.quick.open', '', '', module);
                        } else {
                            console.error('Module not found!');
                        }
                    }, 10);
                }
            },
            create: create ? function (input, callback) {
                $.ajax({
                    url: "/items/store",
                    type: "POST",
                    data: {
                        name: input,
                        _token: $('meta[name="csrf-token"]').attr("content")
                    },
                    success: function (response) {

                        let newItem = {
                            id: response.id,
                            name: response.name,
                            subtext: response.subtext
                        };

                        // send item back to TS internal process
                        callback({
                            value: newItem.id,
                            text: newItem.name,
                            subtext: newItem.subtext
                        });

                        // ADD item to dropdown list
                        this.addOption({
                            value: newItem.id,
                            text: newItem.name
                        });

                        // SELECT new item
                        this.addItem(newItem.id);

                        // CLOSE dropdown
                        this.close();
                    }.bind(this), // 🔥 IMPORTANT - bind TomSelect instance

                    error: function () {
                        callback();
                    }
                });
            } : false

        });

    });
}

function initTomSelectForm(form = null, destroy = false, individualId = null) {

    if (individualId) {
        form = $(individualId);
    } else {
        form = form ? form.find('select.tom-select') : $('#moduleForm').find('select.tom-select,select.tom-select-search');
    }

    form.each(function () {

        let el = this;
        if (!el) return;

        // a box already built by initTomSelectSearch() (POL / POD with live search) must not be rebuilt without its search
        if (!destroy && el.tomselect && el.tomselect.settings && typeof el.tomselect.settings.load === 'function') return;

        // destroy safely
        if (el.tomselect && typeof el.tomselect.destroy === "function") {
            el.tomselect.destroy();
        }

        // a switched-off unit (data-off) is listed only for the line that already uses it: a new or copied line does not offer it
        $(el).find('option[data-off]').filter(function () { return !this.selected; }).remove();

        const $el = $(el);
        const placeholder = $el.data('placeholder') ?? $el.attr('placeholder') ?? '';
        const isMultiple = $el.prop('multiple');
        const liveSearch = $el.data('live-search') === true || $el.data('live-search') === 'true';
        const create = $el.data('create') === true || $el.data('create') === 'true';
        const summaryLabel = $el.data('summary-label') ?? 'customers';
        const callBack = $el.data('call-back') ?? false;
        const callBackDisabled = $el.data('call-back-disabled') ?? false;
        const SUMMARY_LIMIT = 3;

        const ts = new TomSelect(el, {
            openOnFocus: true,
            allowEmptyOption: true,
            maxItems: isMultiple ? null : 1,
            placeholder: placeholder,
            searchField: liveSearch ? ['text', 'subtext'] : [],
            hideSelected: false,
            // data-dropdown-parent="body": open the list outside a scrolling box (e.g. a .table-responsive) so it isn't clipped
            dropdownParent: $el.data('dropdown-parent') || null,

            plugins: [
                'dropdown_input',
                isMultiple ? 'remove_button' : null
            ].filter(Boolean),

            onInitialize() {
                /* ---------- validation sync ---------- */
                if ($el.hasClass('is-invalid')) {
                    this.wrapper.classList.add('is-invalid');
                }

                const observer = new MutationObserver(() => {
                    this.wrapper.classList.toggle('is-invalid', $el.hasClass('is-invalid'));
                });
                observer.observe(el, {attributes: true});

                /* ---------- a list opened on <body> from inside a modal ---------- */
                // Bootstrap's modal keeps focus inside itself: it pulled focus back from the list's search box (on <body>), so the
                // list closed as soon as it opened. While this box has focus the modal lets focus go; it takes it back on blur.
                const hostModal = $el.data('dropdown-parent') === 'body' ? el.closest('.modal') : null;
                if (hostModal) {
                    const trap = () => { const m = window.bootstrap && bootstrap.Modal.getInstance(hostModal); return m && m._focustrap; };
                    this.on('focus', () => { const t = trap(); if (t) t.deactivate(); });
                    this.on('blur', () => setTimeout(() => {
                        const t = trap();
                        if (t && hostModal.classList.contains('show') && !(document.activeElement && document.activeElement.closest('body > .ts-dropdown'))) t.activate();
                    }, 0));
                }

                /* ---------- hide search ---------- */
                if (!liveSearch && !isMultiple && this.control_input) {
                    this.control_input.classList.add('d-none');
                }

                /* ---------- MULTI SUMMARY LOGIC ---------- */
                if (isMultiple) {

                    this.updateSelectionSummary = () => {

                        const count = this.items.length;

                        // remove old summary
                        const old = this.control.querySelector('.ts-summary');
                        if (old) old.remove();

                        // show all items back
                        this.control.querySelectorAll('.item').forEach(i => {
                            i.style.display = '';
                        });

                        if (count < SUMMARY_LIMIT) return;

                        // hide individual items
                        this.control.querySelectorAll('.item').forEach(i => {
                            i.style.display = 'none';
                        });

                        // create summary
                        const summary = document.createElement('div');
                        summary.className = 'item ts-summary';
                        summary.textContent = `${count} ${summaryLabel} selected`;

                        this.control.appendChild(summary);
                    };
                }

                const maxWidth = parseInt($el.data('max-width'), 10);
                const maxDropdownWidth = parseInt($el.data('dropdown-width'), 10);

                if (!isNaN(maxWidth)) {
                    this.wrapper.style.width = maxWidth + 'px';
                    this.control.style.width = maxWidth + 'px';
                }
                // the list can be wider than the box (data-dropdown-width), e.g. long account names in a narrow table cell
                const listWidth = !isNaN(maxDropdownWidth) ? maxDropdownWidth : maxWidth;
                if (!isNaN(listWidth)) {
                    this.dropdown.style.width = listWidth + 'px';
                    // a list opened on <body> (data-dropdown-parent="body") is re-sized to the box on every open: keep the wider width
                    const place = this.positionDropdown.bind(this);
                    this.positionDropdown = () => { place(); this.dropdown.style.width = listWidth + 'px'; };
                }

                /* ---------- toggle-on-click (your logic) ---------- */
                if (isMultiple) {
                    const dropdownContent = this.dropdown_content;

                    dropdownContent.addEventListener('click', (e) => {
                        const opt = e.target.closest('[data-value]');
                        if (!opt) return;

                        const val = opt.getAttribute('data-value');
                        if (!val) return;

                        if (this.items.includes(val)) {
                            this.removeItem(val);
                            opt.classList.remove('selected');
                            this.refreshOptions(false);
                            e.preventDefault();
                            e.stopPropagation();
                        }
                    }, {passive: false});
                }
            },

            render: {
                option(data, escape) {
                    if (data.divider === true || data.value === '__divider__') {
                        return '<div class="ts-divider">──────────</div>';
                    }

                    const sub = data.subtext
                        ? `<div class="ts-subtext">${escape(data.subtext)}</div>`
                        : '';

                    return `
                        <div class="option ts-option-item" data-value="${escape(data.value)}">
                            ${escape(data.text)}${sub}
                        </div>
                    `;
                },

                item(data, escape) {
                    return `<div class="item">${escape(data.text)}</div>`;
                }
            },

            /*onItemAdd() {
                if (isMultiple && this.updateSelectionSummary) {
                    this.updateSelectionSummary();
                }
            },*/

            /*onItemRemove() {
                if (isMultiple && this.updateSelectionSummary) {
                    this.updateSelectionSummary();
                }
            },*/

            onItemAdd(value) {
                if (value === "__new__") {
                    const option = this.input.querySelector(`option[value="${value}"]`);
                    const module = option?.getAttribute('data-module');

                    setTimeout(() => {
                        this.clear(true);
                        if (module) {
                            loadJs('form.quick.open', '', '', module);
                        }
                    }, 10);
                } else if (callBack) {
                    const option = this.input.querySelector(`option[value="${value}"]`);
                    const callBackValue = option?.getAttribute('data-call-value');
                    if (callBack === 'customerList') {
                        //callCustomerListLoadTomSelect(callBackValue);
                        callCustomerSelectTomSelect(callBackValue, callBackDisabled);
                    }
                }

                if (isMultiple && this.updateSelectionSummary) {
                    this.updateSelectionSummary();
                }
            },

            onItemRemove() {
                if (isMultiple && this.updateSelectionSummary) {
                    this.updateSelectionSummary();
                }
            },

            create: create ? function (input, callback) {
                $.ajax({
                    url: "/items/store",
                    type: "POST",
                    data: {
                        name: input,
                        _token: $('meta[name="csrf-token"]').attr("content")
                    },
                    success: function (response) {

                        callback({
                            value: response.id,
                            text: response.name,
                            subtext: response.subtext
                        });

                        this.addOption({
                            value: response.id,
                            text: response.name
                        });

                        this.addItem(response.id);
                        this.close();
                    }.bind(this),
                    error() {
                        callback();
                    }
                });
            } : false

        });

    });
}


function initTomSelectSearch(selector, dbName = 'sea', maxLength = 100, preLoad = null) {
    const $selector = $(selector);
    const placeholder = $selector.data('placeholder') ?? $selector.attr('placeholder') ?? '';
    const isMultiple = $selector.prop('multiple');
    // the form's generic Tom Select setup may already have wrapped this box (without live search): replace it
    $selector.each(function () { if (this.tomselect) this.tomselect.destroy(); });
    new TomSelect(selector, {
        // ... (existing configuration) ...
        valueField: 'combined_value', // Using 'name' for the value
        labelField: 'name',
        create: false,
        placeholder: placeholder,
        maxOptions: 100,
        openOnFocus: true, // Keep this for when the user clicks the control manually
        maxItems: 1,
        allowEmptyOption: true,
        preload: preLoad ? 'focus' : false,
        hideSelected: false,
        searchField: ['code', 'name'],
        // keep the server's order: the ports this company uses most come first (port_ranks), not the closest text match
        sortField: [{field: 'rank_pos'}, {field: '$order'}, {field: '$score'}],

        plugins: [
            'dropdown_input',
            isMultiple ? 'remove_button' : null
        ].filter(Boolean),

        onInitialize() {
            // the form's own options sort after anything a search returns (see load), in the order they came
            Object.values(this.options).forEach((o, n) => { if (o.rank_pos === undefined) o.rank_pos = 100000 + n; });
            // Same is-invalid sync as initTomSelectForm() — without this,
            // form-validation.js correctly marks the hidden native <select>
            // as invalid, but that never reaches the visible TomSelect
            // control, so required pol/pod fields never show a red border.
            const el = this.input;
            const $el = $(el);

            if ($el.hasClass('is-invalid')) {
                this.wrapper.classList.add('is-invalid');
            }

            const observer = new MutationObserver(() => {
                this.wrapper.classList.toggle('is-invalid', $el.hasClass('is-invalid'));
            });
            observer.observe(el, {attributes: true});
        },

        onType: function (str) {
            if (str.length > maxLength) {
                this.clear();
            }
        },
        load: function (query, callback) {
            // ... (load function remains the same) ...
            let finalQuery = query;

            if (preLoad) {
                if (!query || query.length === 0) {
                    finalQuery = '';
                }
            }

            if (!finalQuery.length && !preLoad) return callback();

            fetch(`/dropdown/search?query=${encodeURIComponent(finalQuery)}&db=${dbName}`)
                .then(res => res.json())
                .then(json => {
                    const data = json
                        .filter(item => item.id !== null && item.id !== undefined)
                        .map(item => ({
                            id: String(item.id),
                            name: item.name,
                            code: item.code,
                            uses: item.uses || 0,
                            // a directory without codes (shipping lines, airlines) has just its name as the value
                            combined_value: item.code ? `${item.code} - ${item.name}` : item.name
                        }));
                    // sort by this answer's order (most used first): options the box already had (the form's own list) get their
                    // place and use count from it, or go after it; nothing is removed, so the highlighted item and typing survive
                    const pos = {};
                    data.forEach((d, i) => { d.rank_pos = i; pos[d.combined_value] = d; });
                    let after = 100000;
                    Object.keys(this.options).forEach(v => {
                        const o = this.options[v];
                        if (pos[v]) { o.rank_pos = pos[v].rank_pos; o.uses = pos[v].uses; } else { o.rank_pos = after++; }
                    });
                    this.clearCache();
                    callback(data);
                })
                .catch(() => callback());
        },
        render: {
            option: function (data, escape) {
                if (data.divider === true || data.value === '__divider__') {
                    return '<div class="ts-divider">──────────</div>';
                }

                const subtext = data.code
                    ? `<div class="ts-subtext">${escape(data.code)}</div>`
                    : '';

                // IMPORTANT: The data-value is correctly set to 'id' here,
                // but the selected VALUE of the component will be 'name'
                // due to valueField: 'name'. This might be intentional.
                return `
        <div class="option" data-selectable data-value="${escape(data.id)}">
            ${escape(data.name)}
            ${subtext}
        </div>
    `;
            },
            // The 'item' render function is highly recommended if 'option' is customized
            item: function (data, escape) {
                let dataValue = data.code ? data.code + ' - ' + data.name : data.name;
                return `<div class="item">${escape(dataValue)}</div>`;
            }
        },
        /*onDropdownClose() {
            if (this.control_input && this.control) {
                this.control.appendChild(this.control_input);
            }
            this.close();
        },*/
    });
}

function callCustomerSelectTomSelect(customerId, callBackDisabled) {
    const control = document.getElementById('customer').tomselect;

    // 1. Handle Selection Logic
    if (customerId) {
        control.setValue(customerId);
    } else {
        control.clear();
    }

    // 2. Handle Disabled State
    /*if (callBackDisabled === true) {
        control.disable();
    } else {
        control.enable();
    }*/
}

function callCustomerListLoadTomSelect(id) {
    const loader = $('#customer-loader');

    // Initialize or get the Tom Select instance
    // Note: 'select#customer' should match your HTML
    let customerSelect = document.getElementById('customer').tomselect;

    $.ajax({
        url: '/load/customer',
        type: 'GET',
        data: {id: id},
        beforeSend: function () {
            loader.removeClass('d-none');
        },
        success: function (response) {
            // 1. Clear current options
            customerSelect.clear();
            customerSelect.clearOptions();

            // 2. Map your response to the format Tom Select needs (value and text)
            const options = response.map(item => ({
                value: item.id,
                text: `${item.row_no} - ${item.name_en}` // Customizing the display label
            }));

            // 3. Add and refresh
            customerSelect.addOptions(options);
            customerSelect.refreshOptions(false);
        },
        error: function () {
            alert(trans('Failed to fetch customer list'));
        },
        complete: function () {
            loader.addClass('d-none');
        }
    });
}

CURRENCY = {
    currencyRate() {
        $('#currency-code').on('change', function () {
            const currency = $(this).val();
            const loader = $('#rate-loader');

            // Show loader
            loader.removeClass('d-none');
            $('#currency-rate').val('');
            $.ajax({
                url: '/currency/rate/' + currency + '/' + baseCurrency,
                type: 'GET',
                data: {currency: currency},
                success: function (response) {
                    $('#currency-rate').val(response.conversion_rate).trigger('input');
                },
                error: function () {
                    alert(trans('Failed to fetch exchange rate'));
                },
                complete: function () {
                    loader.addClass('d-none');
                }
            });
        })
    }
}

FILTER = {
    load() {
        // CSS for filter styles is now in manual.css
        FILTER.open();
        FILTER.filteredColumn();
        //FILTER.handleCheckboxFilters();
    },
    open() {
        $('#filter-box').on('click', function () {
            const $panel = $('#filterPanel');

            $(this).toggleClass('filter-active');

            if ($panel.is(':visible')) {
                $panel.slideUp(250, function () {
                    $panel.addClass('d-none');
                });
            } else {
                $panel
                    .removeClass('d-none')
                    .hide()
                    .slideDown(250, function () {
                        // Add arrow only once
                        if (!$panel.find('.filter-arrow').length) {
                            $panel.prepend('<div class="filter-arrow"></div>');
                        }
                    });
            }
        });


        $('#presetDateRange').on('change', function () {
            FILTER.setPresetDateRange();
        });

        // Reset filters button
        $('#resetFilters').on('click', function () {
            // Reset date range
            $('#presetDateRange').val('');
            $('#fromDate').val('');
            $('#toDate').val('');

            // Reset other inputs
            $('#carrier').val('');

            // Reset tom-select dropdowns
            if (typeof $.fn.tomSelect !== 'undefined') {
                if ($('#pol')[0].tomSelect) {
                    $('#pol')[0].tomSelect.clear();
                }
                if ($('#pod')[0].tomSelect) {
                    $('#pod')[0].tomSelect.clear();
                }
            }

            // Reset checkboxes
            $('#showCompleted, #showPending, #showCancelled, #showInvoiced').prop('checked', false);

            // Clear any active DataTable filters
            if ($.fn.DataTable.isDataTable('#dataTable')) {
                const table = $('#dataTable').DataTable();
                table.search('').columns().search('').draw();

                // Clear custom search functions
                $.fn.dataTable.ext.search.pop();
                table.draw();
            }
        });

        // Apply filters button
        /*$('#applyFilters').on('click', function() {
            // Apply filters to DataTable
            if ($.fn.DataTable.isDataTable('#dataTable')) {
                const table = $('#dataTable').DataTable();
                table.draw();
            }

            // Close filter panel
            //$('#filterPanel').addClass('d-none');
            //$('#filter-box').removeClass('filter-active');
        })*/
    },
    filteredColumn() {
        let formFilter = $('#list-filter'),
            defaultFilter = formFilter.find('[type=date].default-filter,[type=text].default-filter,[type=checkbox].default-filter,[type=radio]:checked.default-filter,select.default-filter').not('.avoid-filter'),
            manualFilter = formFilter.find('input:not([type=hidden],[type=radio]:not(:checked)),select:not([id=periods])').not('.avoid-filter,.default-filter'),
            filteredLabel = '', labelText = '',
            filters = $('#filters'),
            singleVal, e, eType, e2, multipleVal, removeIcon, filterInputArray, filterInputs;
        filterInputArray = [defaultFilter, manualFilter];
        let filteredData = $('#filtered-data');
        for (let m = 0; m <= 1; m++) {
            filterInputs = filterInputArray[m];
            for (let i = 0; i < filterInputs.length; i++) {
                multipleVal = false;
                removeIcon = '';
                e2 = '';
                e = filterInputs.eq(i);
                id = e.attr('id');
                eType = e.prop('nodeName');
                singleVal = e.val();
                labelText = 'first';
                if (singleVal && singleVal.length > 0) {
                    if (eType === 'SELECT') {
                        if ((singleVal.toString().split(',')).length > 1) {
                            multipleVal = '<b>' + singleVal.length + '</b>' + '&nbsp;' + e.closest('.form-filter').find('label').text();
                        } else {
                            singleVal = e.find(":selected").text();
                        }
                    } else if (e.attr('type') === 'checkbox') {
                        singleVal = e.is(':checked') ? 'Yes' : 'No';
                    } else if (e.attr('type') === 'radio') {
                        singleVal = e.data('label');
                        labelText = 'last';
                    }
                    if (!e.hasClass('default-filter')) {
                        removeIcon = '<button type="button" class="btn btn-sm btn-light p-0 border-0 d-flex align-items-center justify-content-center remove-label" style="width: 16px; height: 16px; line-height: 1;" data-id="' + id + '" aria-label="Close">&times;</button>';
                    }
                    if (singleVal && e.parent().is('.input-group-filter, .filter-date-range')) {
                        i++;
                        e2 = filterInputs.eq(i);
                        if (e2.val() !== undefined) {
                            singleVal = singleVal + ' / ' + e2.val();
                        }

                    }
                    //filteredLabel += '<small class="badge filter-items badge-pill m-1 d-flex align-items-center">' + (multipleVal ? multipleVal : (e.closest('.form-group').find('label:' + labelText).text() + ' :&nbsp;<b>' + singleVal + '</b>')) + removeIcon + '</small>';
                    filteredLabel += '<div class="filter-items d-inline-flex align-items-center bg-light border rounded-pill px-2 py-1 me-2 mb-2 small" style="font-size: 0.8rem;"><span class="me-2">' + (multipleVal ? multipleVal : (e.closest('.form-filter').find('label:' + labelText).text() + ' :&nbsp;<b>' + singleVal + '</b>')) + '</span>' + removeIcon + '</div>';
                }
            }
        }
        if (filteredLabel) {
            (filteredData) ? filteredData.html(filteredLabel) : filters.html('<div class="d-flex flex-wrap align-items-center" id="filtered-data">' + filteredLabel + '</div>');
        }
        this.removeFilter();
    },
    removeFilter() {
        $('.remove-label').off().on({
            click() {
                let removeId = $('#' + $(this).attr('data-id'));
                // Clear normal input/select
                removeId.val('');

                // Clear TomSelect properly
                if (removeId[0] && removeId[0].tomselect) {
                    removeId[0].tomselect.clear();          // clears selected value
                    //removeId[0].tomselect.clearOptions();   // optional: clears loaded options
                    removeId[0].tomselect.refreshOptions(false);
                }
                // drop just this chip (keep the container so later filters can still show their chips)
                $(this).closest('.filter-items').remove();
                $('#apply-filter').click();
            }
        })
    },
    setPresetDateRange() {
        const select = document.getElementById('presetDateRange');
        const from = document.getElementById('fromDate');
        const to = document.getElementById('toDate');
        const today = new Date();

        let start, end;

        switch (select.value) {
            case 'today':
                start = end = today;
                break;
            case 'yesterday':
                const yesterday = new Date(today);
                yesterday.setDate(today.getDate() - 1);
                start = end = yesterday;
                break;
            case 'thisMonth':
                start = new Date(today.getFullYear(), today.getMonth(), 1);
                end = new Date(today.getFullYear(), today.getMonth() + 1, 0);
                break;
            case 'lastMonth':
                start = new Date(today.getFullYear(), today.getMonth() - 1, 1);
                end = new Date(today.getFullYear(), today.getMonth(), 0);
                break;
            case 'thisQuarter':
                const currentQuarter = Math.floor(today.getMonth() / 3);
                start = new Date(today.getFullYear(), currentQuarter * 3, 1);
                end = new Date(today.getFullYear(), currentQuarter * 3 + 3, 0);
                break;
            case 'lastQuarter':
                const lastQuarter = Math.floor(today.getMonth() / 3) - 1;
                start = new Date(today.getFullYear(), lastQuarter * 3, 1);
                end = new Date(today.getFullYear(), lastQuarter * 3 + 3, 0);
                break;
            case 'thisYear':
                start = new Date(today.getFullYear(), 0, 1);
                end = new Date(today.getFullYear(), 11, 31);
                break;
            case 'lastYear':
                start = new Date(today.getFullYear() - 1, 0, 1);
                end = new Date(today.getFullYear() - 1, 11, 31);
                break;
            default:
                from.value = '';
                to.value = '';
                return;
        }

        // Format dates as yyyy-mm-dd
        const formatDate = (d) => d.toISOString().split('T')[0];
        from.value = formatDate(start);
        to.value = formatDate(end);
    },

    // Handle checkbox filters
    handleCheckboxFilters() {
        // Initialize checkbox event handlers
        $('#showCompleted, #showPending, #showCancelled, #showInvoiced').on('change', function () {
            // You can add custom filtering logic here
            // For example, update the DataTable based on checkbox states

            // Get checkbox states
            const showCompleted = $('#showCompleted').is(':checked');
            const showPending = $('#showPending').is(':checked');
            const showCancelled = $('#showCancelled').is(':checked');
            const showInvoiced = $('#showInvoiced').is(':checked');

            // Apply filters to DataTable
            if ($.fn.DataTable.isDataTable('#dataTable')) {
                const table = $('#dataTable').DataTable();

                // Custom filtering function
                $.fn.dataTable.ext.search.push(function (settings, data, dataIndex) {
                    // Get status from the row data (adjust column index as needed)
                    const status = data[2]; // Assuming status is in the 3rd column

                    // Filter based on checkbox states
                    if (showCompleted && status.includes('Completed')) return true;
                    if (showPending && status.includes('Pending')) return true;
                    if (showCancelled && status.includes('Cancelled')) return true;
                    if (showInvoiced && status.includes('Invoiced')) return true;

                    // If no checkboxes are checked, show all rows
                    return !showCompleted && !showPending && !showCancelled && !showInvoiced;
                });

                // Redraw the table
                table.draw();
            }
        });
    }
}

const INPUT = {
    decimalDigits: 2,
    load() {
        // Initialize defaults immediately when the page loads
        INPUT.setDefaultZeros();
        // Also handle dynamically added inputs (like in tables)
        const observer = new MutationObserver(() => INPUT.setDefaultZeros());
        observer.observe(document.body, {childList: true, subtree: true});

        document.addEventListener('keydown', function (e) {
            const el = e.target;
            if (!(el.classList.contains('integer') || el.classList.contains('float'))) return;

            const key = e.key;
            const value = el.value;
            const allowNegative = el.classList.contains('negative');
            INPUT.decimalDigits = el.dataset.decimal ?? INPUT.decimalDigits;

            // editing / navigation keys and shortcuts (Ctrl+A/C/V/X...) must always work
            if (["Backspace", "Delete", "ArrowLeft", "ArrowRight", "ArrowUp", "ArrowDown", "Tab", "Home", "End", "Enter", "Escape", "F5"].includes(key)) return;
            if (e.ctrlKey || e.metaKey || e.altKey) return;

            if (allowNegative && key === '-' && el.selectionStart === 0 && !value.includes('-')) return;

            if (el.classList.contains('integer') && !/^\d$/.test(key)) e.preventDefault();

            if (el.classList.contains('float')) {
                if (key === '.' && !value.includes('.')) return;
                if (/^\d$/.test(key)) {
                    const dotIndex = value.indexOf('.');
                    if (dotIndex !== -1 && el.selectionStart > dotIndex) {
                        const decimals = value.split('.')[1] || '';
                        if (decimals.length >= INPUT.decimalDigits) e.preventDefault();
                    }
                    return;
                }
                e.preventDefault();
            }
        });

        // Input & paste: sanitize
        document.addEventListener('input', function (e) {
            const el = e.target;
            if (el.classList.contains('integer') || el.classList.contains('float')) {
                INPUT.sanitizeValue(el);
            }
        });

        // The comma is display only: forms and FormData(form) send the plain number (123,456.00 → 123456.00),
        // otherwise "numeric" validation refuses it (e.g. quotation gross weight).
        document.addEventListener('formdata', function (e) {
            const form = e.target;
            if (!form || !form.querySelectorAll) return;
            const names = new Set([...form.querySelectorAll('input.float[name], input.integer[name]')].filter(el => !el.disabled).map(el => el.name));
            names.forEach(name => {
                const values = e.formData.getAll(name);
                if (!values.some(v => typeof v === 'string' && v.includes(','))) return;
                e.formData.delete(name);
                values.forEach(v => e.formData.append(name, typeof v === 'string' ? v.replace(/,/g, '') : v));
            });
        });

        // Blur: format the value + set zero default
        document.addEventListener('blur', function (e) {
            const el = e.target;
            if (el.classList.contains('integer') || el.classList.contains('float')) {
                INPUT.ensureDefaultZero(el);
                INPUT.formatValue(el);
            }
        }, true);

        // Focus: select all
        document.addEventListener('focus', function (e) {
            const el = e.target;
            if (el.classList.contains('integer') || el.classList.contains('float')) {
                el.select();
            }
        }, true);
    },

    // Set all inputs with class integer/float to default values if empty
    setDefaultZeros() {
        document.querySelectorAll('input.integer, input.float').forEach(el => {
            if (!el.value.trim()) {
                if (el.classList.contains('float')) {
                    el.value = '0.' + '0'.repeat(INPUT.decimalDigits);
                } else {
                    el.value = '0';
                }
            }
        });
    },

    sanitizeValue(el) {
        let val = el.value;
        const isInteger = el.classList.contains('integer');
        const isFloat = el.classList.contains('float');
        const allowNegative = el.classList.contains('negative');

        // Use el.dataset.decimal (native) instead of el.attr
        const decimalDigits = el.dataset.decimal ?? 2; // Default to 2 if not set

        let negative = '';
        if (allowNegative && val.startsWith('-')) {
            negative = '-';
            val = val.slice(1);
        }

        if (isInteger) {
            val = val.replace(/\D/g, ''); // Remove everything except digits
        }

        if (isFloat) {
            // 1. Remove everything except numbers and dots
            // 2. Remove any dots after the first one
            val = val
                .replace(/[^0-9.]/g, '')
                .replace(/(\..*)\./g, '$1');

            // 3. Dynamic Regex for decimal limit
            // We use double backslashes \\d and \\. because it is a string
            const pattern = `^(\\d+)(\\.\\d{0,${decimalDigits}})?.*$`;
            const match = val.match(new RegExp(pattern));

            if (match) {
                val = match[1] + (match[2] || '');
            }
        }

        el.value = negative + val;
    },

    ensureDefaultZero(el) {
        let val = el.value.trim();
        if (!val || val === '-' || val === '.' || val === '-.') {
            // default based on type
            if (el.classList.contains('float')) {
                el.value = '0.' + '0'.repeat(el.dataset.decimal ?? INPUT.decimalDigits);
            } else {
                el.value = '0';
            }
        }
    },
    formatValue(el) {
        let val = el.value;
        if (!val) return;

        let negative = '';
        if (val.startsWith('-')) {
            negative = '-';
            val = val.slice(1);
        }

        val = val.replace(/,/g, ''); // remove commas

        if (el.classList.contains('float')) {
            INPUT.decimalDigits = el.dataset.decimal ?? INPUT.decimalDigits;
            if (!val.includes('.')) val += '.00';
            let [intPart, decPart = ''] = val.split('.');
            intPart = intPart.replace(/\B(?=(\d{3})+(?!\d))/g, ",");
            decPart = decPart.padEnd(INPUT.decimalDigits, '0').slice(0, INPUT.decimalDigits);
            el.value = negative + intPart + '.' + decPart;
        } else if (el.classList.contains('integer')) {
            let intPart = val.replace(/\B(?=(\d{3})+(?!\d))/g, ",");
            el.value = negative + intPart;
        }
    }
};

function amountFormat(number) {
    // Assuming the currency is SAR and you want 2 decimal places
    return new Intl.NumberFormat('en-SA', {
        style: 'decimal',
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    }).format(number);
}

// parseFloat that understands the thousands commas the number boxes show after blur ("2,000.00" -> 2000, not 2)
function parseNum(v) {
    return parseFloat(String(v ?? '').replace(/,/g, ''));
}

function noComma(inputString) {
    const safeString = String(inputString);
    const cleanedString = safeString.replace(/,/g, '');
    return parseFloat(cleanedString, 10);
}

// Generic PDF export for report pages: clones a hidden bank-statement-style
// print block (see includes/report-print-css.blade.php, class .stmt-print)
// and feeds it to html2pdf. Every report's "PDF Document" link should call
// this instead of hand-rolling its own clone/html2pdf boilerplate.
//
// Usage: onclick="reportExportPdf(event, 'my-print-block-id')"
// Optional third arg overrides html2pdf options, e.g. { orientation: 'landscape' }.
function reportExportPdf(e, printElementId, opts) {
    if (e && e.preventDefault) e.preventDefault();
    opts = opts || {};

    var area = document.getElementById(printElementId);
    if (!area) {
        if (typeof toastr !== 'undefined') {
            toastr.error(trans('Nothing to export yet — apply filters to load the report first.'));
        } else {
            alert(trans('Nothing to export yet — apply filters to load the report first.'));
        }
        return;
    }

    var clone = area.cloneNode(true);
    clone.classList.remove('d-none');
    clone.style.padding = opts.padding ?? '10px';
    clone.style.background = '#ffffff';

    // a report wider than the page (e.g. Activity Summary with every action) is scaled down to the page width, never cut off
    var margin = opts.margin ?? 0.4;
    var pageWidth = Math.floor((((opts.orientation || 'portrait') === 'landscape' ? 11.69 : 8.27) - 2 * margin) * 96);
    var source = reportFitToWidth(clone, pageWidth);

    var opt = {
        margin: margin,
        filename: opts.filename || area.dataset.pdfFilename || 'Report.pdf',
        html2canvas: {scale: 2, useCORS: true, backgroundColor: '#ffffff'},
        jsPDF: {unit: 'in', format: 'a4', orientation: opts.orientation || 'portrait'},
        pagebreak: {mode: ['avoid-all', 'css']}
    };

    html2pdf().set(opt).from(source).save();
}

/**
 * Width and height of a report block laid out at a given width (headers wrap first), measured off screen. A table that cannot
 * get that narrow overflows: scrollWidth is then the narrowest it can be.
 */
function reportNaturalSize(el, width) {
    var probe = el.cloneNode(true);
    probe.classList.remove('d-none');
    probe.style.position = 'absolute';
    probe.style.left = '-99999px';
    probe.style.top = '0';
    probe.style.display = 'block';
    probe.style.width = width ? width + 'px' : 'max-content';
    document.body.appendChild(probe);
    var size = {width: probe.scrollWidth, height: probe.scrollHeight};
    probe.remove();
    return size;
}

/**
 * The element as it should go to the PDF: as it is when it fits the page width, else scaled down inside a page-wide box.
 */
function reportFitToWidth(el, pageWidth) {
    var natural = reportNaturalSize(el, pageWidth).width;
    if (natural <= pageWidth) return el;
    var scale = pageWidth / natural;
    var height = reportNaturalSize(el, natural).height;
    el.style.width = natural + 'px';
    el.style.transform = 'scale(' + scale + ')';
    el.style.transformOrigin = 'top left';
    var box = document.createElement('div');
    box.style.width = pageWidth + 'px';
    box.style.height = Math.ceil(height * scale) + 'px';
    box.style.overflow = 'hidden';
    box.style.background = '#ffffff';
    box.appendChild(el);
    return box;
}

/**
 * PDF of a document print page (modules/common/print-doc layout: quotation, supplier invoice, job). The page is fetched, its styles
 * and its .paper are copied, and the file is named <prefix>-<number from the page title>.pdf. A4 portrait.
 */
function printDocPDF(url, prefix, fallbackNo) {
    return fetch(url)
        .then(res => res.text())
        .then(html => {
            const doc = new DOMParser().parseFromString(html, 'text/html');
            const container = document.createElement('div');
            container.id = 'html-pdf';
            container.style.background = '#ffffff';
            doc.querySelectorAll('head style').forEach(st => container.appendChild(st.cloneNode(true)));
            const paper = doc.querySelector('.paper').cloneNode(true);
            // html2canvas draws Arabic word by word and drops the spaces between words: join each Arabic phrase with
            // non-breaking spaces so it is drawn as one run (the browser's own print / view is not changed)
            paper.querySelectorAll('.ar').forEach(el => {
                const walker = document.createTreeWalker(el, NodeFilter.SHOW_TEXT);
                let node;
                while ((node = walker.nextNode())) node.nodeValue = node.nodeValue.replace(/ /g, '\u00A0');
            });
            container.appendChild(paper);
            const margin = 0.3;
            const pageWidth = Math.floor((8.27 - 2 * margin) * 96);
            const no = ((doc.title.split('—')[1] || '').trim() || String(fallbackNo)).replace(/[^A-Za-z0-9_-]+/g, '-');
            return html2pdf().set({
                margin: margin,
                filename: prefix + '-' + no + '.pdf',
                html2canvas: {scale: 2, useCORS: true, backgroundColor: '#ffffff'},
                jsPDF: {unit: 'in', format: 'a4', orientation: 'portrait'},
            }).from(reportFitToWidth(container, pageWidth)).save();
        });
}

// Print: the same for window.print(). A print block wider than the page is zoomed out to the page width while printing.
// Page width = A4 minus the 12 mm margins of includes/report-print-css (data-orientation on the block, landscape by default).
window.addEventListener('beforeprint', function () {
    document.querySelectorAll('.stmt-print').forEach(function (el) {
        var mm = (el.dataset.orientation || 'landscape') === 'portrait' ? 186 : 273;
        var page = Math.floor(mm * 96 / 25.4);
        var natural = reportNaturalSize(el, page).width;
        el.style.zoom = natural > page ? (page / natural).toFixed(3) : '';
    });
});
window.addEventListener('afterprint', function () {
    document.querySelectorAll('.stmt-print').forEach(function (el) { el.style.zoom = ''; });
});


/* Empty tables: hide the "Showing 0 to 0 of 0 entries" line and the pagination when there is nothing to show.
   Delegated on document so it covers every DataTable on every page. */
$(document).on('draw.dt', function (e, settings) {
    try {
        const api = new $.fn.dataTable.Api(settings);
        const empty = api.page.info().recordsDisplay === 0;
        $(api.table().container()).find('.dataTables_info, .dataTables_paginate').toggleClass('d-none', empty);
    } catch (err) { /* never block a table draw */ }
});


/* Field help lines: the full-text bubble only makes sense when the line is actually cut with "...". */
$(document).on('mouseenter focusin', '.field-hint-wrap', function () {
    const line = this.querySelector('.field-hint');
    if (!line) return;
    const cut = line.scrollWidth > line.clientWidth + 1;
    $(this).toggleClass('is-truncated', cut);
    // Only the "..." opens the bubble: an invisible target sits over it (the text itself shows nothing).
    if (cut && !this.querySelector('.field-hint-more')) $(this).append('<span class="field-hint-more" aria-hidden="true"></span>');
    if (!cut) return;
    // The bubble opens from the "..." towards the start of the line. When there is not enough room before the modal/page
    // edge, it starts at the line's own start instead (still reaching the "...") and never runs past the edge.
    const box = (this.closest('.modal-content') || document.documentElement).getBoundingClientRect();
    const r = this.getBoundingClientRect();
    const rtl = getComputedStyle(this).direction === 'rtl';
    const towardsStart = rtl ? box.right - r.left : r.right - box.left;
    const towardsEnd = rtl ? r.right - box.left : box.right - r.left;
    const fromStart = towardsStart - 8 < 240;
    $(this).toggleClass('hint-start', fromStart);
    this.style.setProperty('--hint-max', Math.max(160, (fromStart ? towardsEnd : towardsStart) - 8) + 'px');
});


/* Table cells whose text is cut with "..." show the full text in a tooltip on hover (every DataTable). */
$(document).on('mouseover', 'table.dataTable tbody td', function (e) {
    if (!window.bootstrap) return;
    const td = this;
    let el = e.target;
    let cut = null;
    while (el) {
        if (el.scrollWidth > el.clientWidth + 1 && getComputedStyle(el).textOverflow === 'ellipsis') { cut = el; break; }
        if (el === td) break;
        el = el.parentElement;
    }
    if (!cut) return;
    const text = (cut.innerText || cut.textContent || '').replace(/\s+/g, ' ').trim();
    if (!text) return;
    let tip = bootstrap.Tooltip.getInstance(cut);
    if (!tip) {
        tip = new bootstrap.Tooltip(cut, { title: text, placement: 'top', container: 'body', trigger: 'hover', delay: { show: 100, hide: 0 } });
        tip.show();
    }
});


/* List search boxes: wait until the user stops typing before sending the ajax request. */
// Copy text to the clipboard. navigator.clipboard exists only on https / localhost, so on plain http (and when the browser refuses) it falls back to a
// hidden textarea + execCommand('copy'). Returns true / false (or a promise of it) so the caller shows "copied" only when it really was.
window.copyText = function (text) {
    const legacy = function () {
        const area = document.createElement('textarea');
        area.value = text;
        area.setAttribute('readonly', '');
        area.style.cssText = 'position:fixed;top:0;left:0;opacity:0;';
        document.body.appendChild(area);
        area.focus();
        area.select();
        area.setSelectionRange(0, text.length);
        let ok = false;
        try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
        document.body.removeChild(area);
        return ok;
    };
    if (window.isSecureContext && navigator.clipboard && navigator.clipboard.writeText) {
        return navigator.clipboard.writeText(text).then(() => true, () => legacy());
    }
    return Promise.resolve(legacy());
};

window.debounceSearch = function (fn, ms) {
    var timer = null;
    ms = ms || 600;
    return function () {
        var ctx = this, args = arguments;
        clearTimeout(timer);
        timer = setTimeout(function () { fn.apply(ctx, args); }, ms);
    };
};


/**
 * Container picker on the waybill / airway bill / seaway bill forms.
 * Loads the containers of the selected job (#job_id) into #bl-containers and keeps the saved selection ticked.
 */
window.BillContainers = {
    init() {
        $(document).off('change.blc', '#bl-containers-all').on('change.blc', '#bl-containers-all', function () {
            $('#bl-containers-body input.bl-container').prop('checked', this.checked);
            BillContainers.count();
        });
        $(document).off('change.blc2', '#bl-containers-body input.bl-container').on('change.blc2', '#bl-containers-body input.bl-container', function () {
            BillContainers.count();
        });
        BillContainers.load();
    },
    selected() {
        const box = document.getElementById('bl-containers');
        let ids = [];
        try { ids = JSON.parse(box.getAttribute('data-selected') || '[]'); } catch (e) {}
        // After the first render the live ticks are the source of truth.
        const live = $('#bl-containers-body input.bl-container:checked').map(function () { return parseInt(this.value); }).get();
        return $('#bl-containers-body input.bl-container').length ? live : ids.map(Number);
    },
    count() {
        const all = $('#bl-containers-body input.bl-container');
        const on = all.filter(':checked').length;
        $('#bl-containers-count').text(all.length ? on + ' / ' + all.length + ' ' + trans('selected') : '');
        $('#bl-containers-all').prop('checked', all.length > 0 && on === all.length);
    },
    load() {
        const box = document.getElementById('bl-containers');
        if (!box) return;
        const jobId = $('#job_id').val();
        const $body = $('#bl-containers-body');
        const keep = BillContainers.selected();
        if (!jobId) {
            $body.html('<tr><td colspan="6" class="text-center text-muted py-3">' + trans('Select a job to choose its containers.') + '</td></tr>');
            BillContainers.count();
            return;
        }
        $.get(GLOBAL_FN.buildUrl('bl/job-containers/' + jobId), function (rows) {
            if (!rows.length) {
                $body.html('<tr><td colspan="6" class="text-center text-muted py-3">' + trans('This job has no containers.') + '</td></tr>');
                BillContainers.count();
                return;
            }
            const esc = v => (v === null || v === undefined || v === '') ? '-' : $('<div>').text(v).html();
            $body.html(rows.map(r => '<tr><td><input type="checkbox" class="form-check-input bl-container" name="container_ids[]" value="' + r.id + '"' + (keep.indexOf(r.id) > -1 ? ' checked' : '') + '></td>'
                + '<td class="fw-semibold">' + esc(r.no) + '</td><td>' + esc(r.size) + '</td><td>' + esc(r.type) + '</td><td>' + esc(r.seal) + '</td>'
                + '<td class="text-end">' + esc(r.weight) + '</td></tr>').join(''));
            BillContainers.count();
        });
    },
};

/* Confirm dialogs (jquery-confirm) drop in from the top and rest at the top of the screen with some space above. */
$(function () {
    if (window.jconfirm) {
        window.jconfirm.defaults = $.extend(true, window.jconfirm.defaults || {}, {alignMiddle: false, offsetTop: 70, animation: 'top', closeAnimation: 'top', animationSpeed: 350, animationBounce: 1.05});
    }
});

/**
 * Confirm / info modal in the app's one look (same as FastFatoora): Bootstrap modal that drops in from the top,
 * round icon badge, bold title, muted message (or a list of reasons), Cancel + action buttons.
 * opts: {title, message, list[], hint, button, btnClass, icon, tone('danger'|'primary'|'warning'), onConfirm, infoOnly}
 */
window.appConfirm = function (opts) {
    opts = opts || {};
    let el = document.getElementById('appConfirmModal');
    if (!el) {
        el = document.createElement('div');
        el.id = 'appConfirmModal';
        el.className = 'modal fade';
        el.tabIndex = -1;
        el.setAttribute('aria-hidden', 'true');
        el.innerHTML = '<div class="modal-dialog modal-delete-top"><div class="modal-content border-0 shadow"><div class="modal-body text-center p-4">'
            + '<div class="mb-3"><span class="app-confirm-icon d-inline-flex align-items-center justify-content-center rounded-circle"><i class="bi"></i></span></div>'
            + '<h5 class="fw-bold mb-2 app-confirm-title"></h5>'
            + '<p class="text-muted mb-0 app-confirm-message"></p>'
            + '<ul class="app-confirm-list text-start text-muted small mt-3 mb-0"></ul>'
            + '<p class="app-confirm-hint small fw-semibold mt-3 mb-0"></p>'
            + '<div class="d-flex justify-content-center gap-2 mt-4">'
            + '<button type="button" class="btn btn-light border px-4 app-confirm-cancel" data-bs-dismiss="modal"></button>'
            + '<button type="button" class="btn px-4 app-confirm-ok"></button></div></div></div></div>';
        document.body.appendChild(el);
    }
    const tone = opts.tone || 'danger';
    const $ = window.jQuery;
    el.querySelector('.app-confirm-icon').className = 'app-confirm-icon d-inline-flex align-items-center justify-content-center rounded-circle bg-' + tone + '-subtle text-' + tone;
    el.querySelector('.app-confirm-icon i').className = 'bi ' + (opts.icon || 'bi-trash3');
    el.querySelector('.app-confirm-title').textContent = opts.title || '';
    const msg = el.querySelector('.app-confirm-message');
    msg.textContent = opts.message || '';
    msg.style.display = opts.message ? '' : 'none';
    const list = el.querySelector('.app-confirm-list');
    list.innerHTML = '';
    (opts.list || []).forEach(function (t) { const li = document.createElement('li'); li.textContent = t; list.appendChild(li); });
    list.style.display = (opts.list && opts.list.length) ? '' : 'none';
    const hint = el.querySelector('.app-confirm-hint');
    hint.textContent = opts.hint || '';
    hint.className = 'app-confirm-hint small fw-semibold mt-3 mb-0 text-body';
    hint.style.display = opts.hint ? '' : 'none';
    const cancel = el.querySelector('.app-confirm-cancel');
    cancel.textContent = opts.infoOnly ? trans('Close') : trans('Cancel');
    const ok = el.querySelector('.app-confirm-ok');
    ok.style.display = opts.infoOnly ? 'none' : '';
    ok.className = 'btn px-4 app-confirm-ok ' + (opts.btnClass || 'btn-danger');
    ok.textContent = opts.button || trans('Confirm');
    const modal = bootstrap.Modal.getOrCreateInstance(el);
    ok.onclick = function () {
        modal.hide();
        if (opts.onConfirm) opts.onConfirm();
    };
    // a harmless next step (not a delete) can take Enter straight away: opts.focusConfirm puts focus on its button
    // (a tick later: AdminLTE's document-level shown handler focuses the first button, Cancel, after ours)
    if (opts.focusConfirm && !opts.infoOnly) {
        el.addEventListener('shown.bs.modal', function () { setTimeout(function () { ok.focus(); }, 0); }, {once: true});
    }
    modal.show();
    // asked from inside a drawer (Delete in its header): the dialog and its backdrop must sit above the drawer, or its buttons can't be reached
    el.style.zIndex = 2100;
    setTimeout(function () {
        const backdrops = document.querySelectorAll('.modal-backdrop');
        if (backdrops.length) backdrops[backdrops.length - 1].style.zIndex = 2090;
    }, 0);
};

/* Confirm, then DELETE a record. When other records still point at it the server answers 422 with the reasons, shown in the same modal. */
window.deleteRecord = function (url, onSuccess, opts) {
    opts = opts || {};
    const name = opts.name ? String(opts.name).trim() : '';
    const effects = actionEffects(url, 'DELETE');   // what deleting this kind of record means (App\Support\ActionEffects)
    appConfirm({
        title: opts.title || (effects && effects.title) || trans('Delete record?'),
        list: effects ? effects.points : [],
        hint: effects && effects.undo ? effects.undo : '',
        message: name ? trans('Delete :name? This cannot be undone.').replace(':name', name) : trans('Are you sure you want to delete this record?') + ' ' + trans('This cannot be undone.'),
        button: trans('Delete'),
        btnClass: 'btn-danger',
        icon: 'bi-trash3',
        tone: 'danger',
        onConfirm: function () {
            $.ajax({
                url: url, type: 'DELETE', dataType: 'json',
                success: function (res) {
                    toastr.success((res && res.message) || trans('Deleted!'));
                    if (onSuccess) onSuccess();
                },
                error: function (xhr) {
                    const r = xhr.responseJSON || {};
                    if (xhr.status === 422 && r.reasons && r.reasons.length) {
                        appConfirm({
                            title: name ? trans('Cannot delete :name').replace(':name', name) : trans('Cannot delete'),
                            message: '',
                            list: r.reasons,
                            hint: r.hint || '',
                            tone: 'warning',
                            icon: 'bi-shield-exclamation',
                            infoOnly: true
                        });
                    } else {
                        toastr.error(r.message || trans('Server error'));
                    }
                }
            });
        }
    });
};

/* An unverified account can open the app but not use it: anything the page tries to load (a modal, a drawer, a list)
   comes back as 403 "email_unverified". Show one clear message instead of an empty or broken window. */
(function () {
    if (!window.jQuery) return;
    var lastShown = 0;
    jQuery(document).ajaxError(function (event, xhr) {
        if (!xhr || xhr.status !== 403) return;
        // responseJSON only exists for JSON requests; modals ask for HTML, so read the text.
        var d = xhr.responseJSON;
        if (!d) { try { d = JSON.parse(xhr.responseText); } catch (e) { d = null; } }
        if (!d || d.code !== 'email_unverified') return;
        // Close whatever was opening. A window that is still animating open ignores hide(), so try again a few times.
        var closeOpening = function () {
            try {
                document.querySelectorAll('.modal.show').forEach(function (m) { bootstrap.Modal.getInstance(m)?.hide(); });
                document.querySelectorAll('.offcanvas.show').forEach(function (o) { bootstrap.Offcanvas.getInstance(o)?.hide(); });
            } catch (e) { /* never block the message */ }
        };
        closeOpening();
        setTimeout(closeOpening, 350);
        setTimeout(closeOpening, 900);
        if (Date.now() - lastShown < 1500) return; // one message even if several requests fail together
        lastShown = Date.now();
        if (window.toastr) {
            toastr.warning(d.message, '', {timeOut: 6000, closeButton: true});
        } else {
            alert(d.message);
        }
    });
})();



/* On an empty tab, point at the tabs that do have records: "In other tabs: [Approved · 2]". Clicking one switches to it. */
window.emptyTabHints = function () {
    const items = [];
    $('#listTabs .status-btn, #basicListTabs .status-btn').not('.active').each(function () {
        const n = parseInt($(this).find('.status-count').first().text(), 10);
        if (!n) return;
        const label = $.trim($(this).clone().children('.status-count').remove().end().text()).replace(/\s*[-\u2013]\s*$/, '');
        items.push('<button type="button" class="btn btn-sm btn-light border rounded-pill px-3 ci-empty-tab" data-tab-id="' + $('<span>').text(this.id).html() + '" data-tab-key="' + $('<span>').text($(this).data('tab') || '').html() + '">' + $('<span>').text(label).html() + ' &middot; <b>' + n + '</b></button>');
    });
    return items.length ? '<div class="ci-empty-tabs">' + trans('In other tabs:') + ' ' + items.join(' ') + '</div>' : '';
};
$(document).on('click.ciEmptyTab', '.ci-empty-tab', function () {
    // a tab button with no id (the basic lists switch tabs by data-tab) is found by that key instead
    const id = $(this).data('tab-id'), key = $(this).data('tab-key');
    const btn = id ? document.getElementById(id) : $('#basicListTabs .status-btn').filter(function () { return String($(this).data('tab')) === String(key); })[0];
    btn?.click();
});

/* Friendly empty state for list tables that name their records with data-empty-noun="payments" (translated, plural):
   "No payments found for the selected period" / "<party> has no payments ...", with Change filters and New buttons.
   Lists with their own message set data-empty-custom, and the Masters pages draw their own. */
window.ciEmptyHtml = function (noun) {
    const esc = x => $('<span>').text(x).html();
    const names = $('#customers option:selected, #suppliers option:selected').map(function () { return $.trim($(this).text()); }).get().filter(n => n && n !== '--Select--');
    const from = $('#filter-from-date').val(), to = $('#filter-to-date').val();
    const period = (from && to) ? ' <span class="ci-empty-period">(' + esc(from) + ' &ndash; ' + esc(to) + ')</span>' : '';
    const title = names.length
        ? '<b>' + esc(names.join(', ')) + '</b> ' + trans('has no :items for the selected period').replace(':items', noun)
        : trans('No :items found for the selected period').replace(':items', noun);
    const newBtn = $('#new').first();
    return '<div class="ci-empty">' +
        '<span class="ci-empty-icon"><i class="bi bi-inbox"></i></span>' +
        '<h6>' + title + period + '</h6>' +
        '<p>' + trans('Try a different period or filter, or create a new one.') + '</p>' +
        window.emptyTabHints() +
        '<div class="d-flex justify-content-center gap-2 flex-wrap">' +
        ($('#filter-box').length ? '<button type="button" class="btn btn-outline-secondary rounded-pill px-3 ci-empty-filter"><i class="bi bi-funnel me-1"></i>' + trans('Change filters') + '</button>' : '') +
        (newBtn.length ? '<button type="button" class="btn btn-primary rounded-pill px-3 ci-empty-new"><i class="bi bi-plus-lg me-1"></i>' + esc($.trim(newBtn.text())) + '</button>' : '') +
        '</div></div>';
};
$(document).on('draw.dt.emptystate', '#dataTable, #basicQuotationTable', function () {
    const $t = $(this);
    const noun = $t.attr('data-empty-noun');
    if (!noun || $t.attr('data-empty-custom') || $('.master-title-block').length) return;
    const cell = $t.find('td.dataTables_empty');
    if (!cell.length || cell.find('.ci-empty').length) return;
    cell.html(window.ciEmptyHtml(noun));
});
$(document).on('click.ciEmptyGeneric', '.ci-empty-new', function () { $('#new').first().trigger('click'); })
    .on('click.ciEmptyGeneric', '.ci-empty-filter', function () { $('#filter-box').first().trigger('click'); });

/* Phones: tab strips scroll sideways (css/mobile.css), so bring the tab just picked fully into view */
$(document).on('shown.bs.tab.mobileTabs click.mobileTabs', '.nav-tabs .nav-link, .nav-pills .nav-link, ul.nav[id$="Tabs"] .nav-link', function () {
    if (!window.matchMedia('(max-width: 767.98px)').matches) return;
    this.scrollIntoView({block: 'nearest', inline: 'nearest'});
});


/* A modal opened from a button inside a side drawer (offcanvas) would open underneath it: close the drawer first, open the modal,
   and when the modal closes bring the drawer back (reopen(), e.g. reload it with fresh figures, or just show it again). */
window.openModalFromDrawer = function (btn, opts, reopen) {
    const drawer = btn && btn.closest('.offcanvas');
    const inst = drawer && window.bootstrap ? bootstrap.Offcanvas.getInstance(drawer) : null;
    if (!inst || !drawer.classList.contains('show')) return webModal.openGlobalModal(opts);
    drawer.addEventListener('hidden.bs.offcanvas', function () {
        webModal.openGlobalModal(opts);
        const gm = document.getElementById('globalModal');
        if (gm) gm.addEventListener('hidden.bs.modal', function () {
            if (typeof reopen === 'function' && reopen() !== null) return;
            inst.show();
        }, {once: true});
    }, {once: true});
    inst.hide();
};

/* View drawers (#moduleOverview inside an offcanvas): the document number, its status badge and the action buttons
   (Print ...) that open the overview are shown once, in the drawer header, instead of again as the first line of the body.
   Works for every overview that starts with <div class="d-flex ..."><div class="invoice-no-heading">#NO <badge></div> [actions]</div>.
   The header goes back to its plain title while the next record loads. */
(function () {
    function restore(header) {
        if (!header || header.dataset.headMoved !== '1') return;
        if (header.dataset.headPill === '1') {   // pill style header (title stays, record no. sits in the pill)
            header.querySelectorAll('.drawer-head-actions, .dh-status').forEach(function (n) { n.remove(); });
            delete header.dataset.headMoved; delete header.dataset.headPill;
            return;
        }
        const meta = header.firstElementChild;
        if (meta && header._headDefault !== undefined) meta.innerHTML = header._headDefault;
        if (meta) meta.classList.remove('flex-grow-1');
        header.querySelectorAll('.drawer-head-actions').forEach(function (n) { n.remove(); });
        delete header.dataset.headMoved;
    }

    function apply(ov) {
        const drawer = ov.closest('.offcanvas');
        const header = drawer && drawer.querySelector('.offcanvas-header');
        if (!header || !header.firstElementChild) return;

        const heading = ov.querySelector('.invoice-no-heading');
        if (!heading) { restore(header); return; }
        if (header.dataset.headMoved === '1') return;   // this record is already in the header

        const row = heading.parentElement;
        const pill = header.querySelector('.dh-sub');
        if (pill) {
            // title + record no. pill + status chip + restyled action buttons (same look as the quotation drawer)
            const badges = Array.prototype.slice.call(heading.querySelectorAll('.badge'));
            header.firstElementChild.classList.add('flex-grow-1');   // keeps the action buttons on the right
            // the record number: the heading's own (data-no for documents whose heading reads e.g. Draft), never the list's generic row name
            const clone = heading.cloneNode(true);
            clone.querySelectorAll('.badge').forEach(function (b) { b.remove(); });
            const no = (heading.dataset.no || clone.textContent).trim();
            if (no) pill.textContent = no;
            let anchor = pill;
            badges.forEach(function (b) { b.classList.remove('ms-2'); b.classList.add('dh-status'); anchor.after(b); anchor = b; });
            const holder = document.createElement('span');
            holder.className = 'drawer-head-actions d-flex align-items-center gap-2 ms-auto me-3';
            if (row && row !== ov && row.classList.contains('d-flex')) {
                // the Print icon goes last, after the text buttons
                Array.prototype.slice.call(row.querySelectorAll('button, a.btn')).sort(function (a, b) {
                    return (a.classList.contains('linked-print') ? 1 : 0) - (b.classList.contains('linked-print') ? 1 : 0);
                }).forEach(function (btn) {
                    if (btn.classList.contains('linked-print')) {
                        btn.title = btn.textContent.trim();
                        btn.setAttribute('aria-label', btn.title);
                        btn.className = 'da-icon linked-print';
                        btn.innerHTML = '<i class="bi bi-printer"></i>';
                    } else {
                        btn.className = 'da-btn ' + (btn.classList.contains('btn-success') ? 'da-accept' : (/btn-(outline-)?danger/.test(btn.className) ? 'da-cancel' : 'da-soft'));
                    }
                    holder.appendChild(btn);
                });
                row.remove();
            } else {
                heading.remove();
            }
            const closeBtn = header.querySelector('.btn-close');
            if (closeBtn) closeBtn.parentNode.insertBefore(holder, closeBtn); else header.appendChild(holder);
            header.dataset.headMoved = '1'; header.dataset.headPill = '1';
            if (ov._headObs) ov._headObs.takeRecords();
            return;
        }
        const meta = header.firstElementChild;
        header._headDefault = meta.innerHTML;
        meta.innerHTML = '';
        meta.classList.add('flex-grow-1');   // pushes the action buttons to the right, next to the close button
        heading.classList.add('mb-0');
        meta.appendChild(heading);

        const actions = [];
        if (row && row !== ov && row.classList.contains('d-flex')) {
            Array.prototype.slice.call(row.children).forEach(function (child) { actions.push(child); });
            const holder = document.createElement('span');
            holder.className = 'drawer-head-actions d-flex align-items-center gap-2 ms-auto me-3';
            actions.forEach(function (a) { holder.appendChild(a); });
            const closeBtn = header.querySelector('.btn-close');
            if (closeBtn) closeBtn.parentNode.insertBefore(holder, closeBtn); else header.appendChild(holder);
            row.remove();
        }
        header.dataset.headMoved = '1';
        // the removal of the row above is our own change, not new content: do not react to it
        if (ov._headObs) ov._headObs.takeRecords();
    }

    function watch(ov) {
        if (ov._headWatched) return;
        ov._headWatched = true;
        ov._headObs = new MutationObserver(function () { apply(ov); });
        ov._headObs.observe(ov, {childList: true});
        apply(ov);
    }

    function start() {
        const ov = document.getElementById('moduleOverview');
        if (ov) watch(ov);
    }
    if (document.readyState !== 'loading') start(); else document.addEventListener('DOMContentLoaded', start);
    // pages that inject the drawer later
    new MutationObserver(start).observe(document.documentElement, {childList: true, subtree: true});
})();


/* The currency of an invoice / collection / payment is the one set on its customer / supplier (Customer / Supplier module).
   Forms with a single customer or supplier box and a currency box (#currency-code): picking the party sets that currency and locks the box. */
(function () {
    // "Allow other currencies" on the party: its currency is only the starting one, the document may be in another currency
    function allowsOther(party) {
        const o = party.selectedOptions && party.selectedOptions[0];
        return !!(o && o.dataset.multiCurrency === '1');
    }
    function apply(partyChanged) {
        const sel = document.getElementById('currency-code');
        const party = document.getElementById('customer') || document.getElementById('supplier');
        if (!sel || !party || party.multiple || !sel.tomselect) return;
        const cur = party.selectedOptions[0] && party.selectedOptions[0].dataset.currency;
        const ts = sel.tomselect;
        if (allowsOther(party)) {
            // only a pick of the party (not a later redraw) sets the starting currency; the box stays open, or locked by an invoice ticked
            if (partyChanged === true) {
                ts.unlock();
                if (cur && ts.getValue() !== cur) ts.setValue(cur);
            }
            return;
        }
        if (cur) {
            if (ts.getValue() !== cur) ts.setValue(cur);
            ts.lock();
        } else {
            ts.unlock();
        }
    }
    window.lockPartyCurrency = apply;
    document.addEventListener('change', function (e) {
        if (e.target && (e.target.id === 'customer' || e.target.id === 'supplier')) apply(true);
    });
    // forms that open already holding a party (edit, "Collection" from an invoice, AI scan...)
    let timer = null;
    new MutationObserver(function () {
        clearTimeout(timer);
        timer = setTimeout(() => apply(), 250);
    }).observe(document.documentElement, {childList: true, subtree: true});
})();

/**
 * Approve selected (lists with data-bulk-approve="<url>" on #dataTable, rendered only for users with the Approve right):
 * on the Draft / Pending tab every row gets a tick box in its first cell and the header a select-all box; a bar at the
 * bottom approves the ticked documents in one request. The server approves each one through its normal Approve and
 * answers which were approved and why the others were not.
 */
window.BULK_APPROVE = {
    picked: new Set(),

    active($table) {
        const tab = $('#listTabs').find('button.active, .status-btn.active').first().attr('id');
        return !!$table.attr('data-bulk-approve') && (tab === 'draft' || tab === 'pending');
    },

    draw(table) {
        const $table = $(table);
        BULK_APPROVE.picked.clear();
        $table.find('.bulk-pick, .bulk-pick-all').remove();
        if (!BULK_APPROVE.active($table)) { BULK_APPROVE.bar(); return; }

        const rows = $table.find('tbody tr[data-id]');
        if (rows.length) {
            $table.find('thead th').first().prepend('<input type="checkbox" class="form-check-input bulk-pick-all me-2" aria-label="' + trans('Select all') + '">');
        }
        rows.each(function () {
            $(this).children('td').first().prepend('<input type="checkbox" class="form-check-input bulk-pick me-2" data-id="' + $(this).attr('data-id') + '" aria-label="' + trans('Select') + '">');
        });
        BULK_APPROVE.bar();
    },

    bar() {
        let $bar = $('#bulkApproveBar');
        const n = BULK_APPROVE.picked.size;
        if (!n) { $bar.remove(); return; }
        if (!$bar.length) {
            $bar = $('<div id="bulkApproveBar" class="shadow rounded-pill bg-dark text-white d-flex align-items-center gap-3 px-4 py-2" role="region" style="position:fixed;bottom:24px;left:50%;transform:translateX(-50%);z-index:1050;">'
                + '<span class="bulk-count small"></span>'
                + '<button type="button" class="btn btn-success btn-sm rounded-pill px-3 bulk-approve-go"><i class="bi bi-check2-all me-1"></i>' + trans('Approve selected') + '</button>'
                + '<button type="button" class="btn btn-link btn-sm text-white-50 text-decoration-none bulk-approve-clear">' + trans('Clear') + '</button></div>');
            $('body').append($bar);
        }
        $bar.find('.bulk-count').text(trans(':n selected').replace(':n', n));
    },

    afterDialog(fn) {
        const m = document.getElementById('appConfirmModal');
        if (m && (m.classList.contains('show') || m.classList.contains('fade') && m.style.display === 'block')) {
            $(m).one('hidden.bs.modal', () => setTimeout(fn, 0));
        } else {
            fn();
        }
    },

    run() {
        const $table = $('#dataTable');
        const ids = Array.from(BULK_APPROVE.picked);
        if (!ids.length) return;
        appConfirm({
            title: trans('Approve selected'),
            message: trans('Approve :n documents? Each one is checked and posted like a single Approve.').replace(':n', ids.length),
            button: trans('Approve'),
            btnClass: 'btn-success',
            icon: 'bi-check2-all',
            tone: 'success',
            onConfirm: function () {
                const $go = $('#bulkApproveBar .bulk-approve-go').prop('disabled', true);
                $.ajax({
                    url: GLOBAL_FN.buildUrl($table.attr('data-bulk-approve')), type: 'POST', dataType: 'json', data: {ids: ids},
                    complete: function (xhr) {
                        $go.prop('disabled', false);
                        const r = xhr.responseJSON || {};
                        if (r.approved && r.approved.length) toastr.success(r.message);
                        if (r.failed && r.failed.length) {
                            // the result reuses the confirm dialog, which may still be closing: Bootstrap ignores a show then
                            BULK_APPROVE.afterDialog(() => appConfirm({
                                title: trans('Not approved'),
                                message: r.message || '',
                                list: r.failed.map(f => f.number + ': ' + f.message),
                                tone: 'warning',
                                icon: 'bi-exclamation-triangle',
                                infoOnly: true
                            }));
                        } else if (!r.approved) {
                            toastr.error(r.message || trans('Server error'));
                        }
                        GLOBAL_FN.refreshDataTable();
                    }
                });
            }
        });
    }
};

$(document)
    .on('draw.dt', '#dataTable', function () { BULK_APPROVE.draw(this); })
    .on('click', '.bulk-pick, .bulk-pick-all', function (e) { e.stopPropagation(); })
    .on('change', '.bulk-pick', function () {
        const id = String($(this).data('id'));
        this.checked ? BULK_APPROVE.picked.add(id) : BULK_APPROVE.picked.delete(id);
        const all = $('#dataTable .bulk-pick');
        $('#dataTable .bulk-pick-all').prop('checked', all.length > 0 && all.filter(':checked').length === all.length);
        BULK_APPROVE.bar();
    })
    .on('change', '.bulk-pick-all', function () {
        $('#dataTable .bulk-pick').prop('checked', this.checked).trigger('change');
    })
    .on('click', '.bulk-approve-go', function () { BULK_APPROVE.run(); })
    .on('click', '.bulk-approve-clear', function () {
        $('#dataTable .bulk-pick, #dataTable .bulk-pick-all').prop('checked', false);
        BULK_APPROVE.picked.clear();
        BULK_APPROVE.bar();
    })
    .on('turbo:before-cache', function () { $('#bulkApproveBar').remove(); });


/* Safety net for the shared modal: whatever way it was closed, once it is hidden and no other modal is open, no grey backdrop
   or page lock may stay behind (it blocked the whole page until a refresh). */
(function () {
    document.addEventListener('hidden.bs.modal', function () {
        setTimeout(function () {
            if (document.querySelector('.modal.show')) return;
            document.querySelectorAll('.modal-backdrop').forEach(function (b) { b.remove(); });
            document.body.classList.remove('modal-open');
            document.body.style.removeProperty('overflow');
            document.body.style.removeProperty('padding-right');
        }, 450);
    });
})();

/* Row menus in lists (the ⋮ button in a table): positioned against the screen, not inside the table's scroll box, so a short
   list (one row) or the last rows never cut the menu off. The items load after the menu opens, so it is placed again then. */
(function () {
    if (!window.jQuery || !window.bootstrap) return;
    document.addEventListener('show.bs.dropdown', function (e) {
        const toggle = e.target;
        if (!toggle || !toggle.closest || !toggle.closest('table, .dataTables_wrapper')) return;
        const dd = bootstrap.Dropdown.getOrCreateInstance(toggle);
        dd._config.popperConfig = function (def) { return Object.assign({}, def, {strategy: 'fixed'}); };
        if (dd._popper) dd._popper.setOptions(function (o) { return Object.assign({}, o, {strategy: 'fixed'}); });
    });
    document.addEventListener('shown.bs.dropdown', function (e) {
        const toggle = e.target;
        if (!toggle || !toggle.closest || !toggle.closest('table, .dataTables_wrapper')) return;
        const dd = bootstrap.Dropdown.getInstance(toggle);
        [150, 450, 900].forEach(function (t) { setTimeout(function () { if (dd && dd._popper) dd.update(); }, t); });
    });
})();


/**
 * "Send Email" from a list row (customer, customer_invoice, credit_note, supplier_invoice, proforma, job): fills the shared drawer
 * with the customer's / supplier's email, a subject and a message from the server, then queues the email on send.
 */
function openDocumentEmail(type, id) {
    var url = GLOBAL_FN.buildUrl('document-email/' + type + '/' + id), form = $('#sendEmailForm');
    if (!form.length) return;
    $.get(url).done(function (d) {
        form[0].reset();
        $('#emailTo').val(d.to || '');
        $('#emailSubject').val(d.subject || '');
        $('#emailBody').val(d.body || '');
        var el = document.getElementById('sendEmailDrawer');
        bootstrap.Offcanvas.getOrCreateInstance(el).show();
        el.addEventListener('shown.bs.offcanvas', function () { $(d.to ? '#emailSubject' : '#emailTo').trigger('focus'); }, {once: true});
        if (!d.to && window.toastr) toastr.info(trans('This record has no email address. Type the address in To.'));
        form.off('submit').on('submit', function (e) {
            e.preventDefault();
            var btn = form.find('button[type="submit"]'), label = btn.html();
            btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm me-1"></span>' + trans('Sending...'));
            $.ajax({url: url, type: 'POST', data: new FormData(this), processData: false, contentType: false})
                .done(function (r) {
                    bootstrap.Offcanvas.getOrCreateInstance(el).hide();
                    toastr.success(r.message);
                    form[0].reset();
                })
                .fail(function (x) { toastr.error((x.responseJSON && x.responseJSON.message) || trans('The email could not be sent.')); })
                .always(function () { btn.prop('disabled', false).html(label); });
        });
    }).fail(function (x) { toastr.error((x.responseJSON && x.responseJSON.message) || trans('The email could not be sent.')); });
}

/* Mark amounts, dates, days and surcharges inside an email frame (enquiry Emails tab, enquiry-email-view.blade.php): only text nodes
   change, so links and layout stay as sent. The patterns come from RateEmailHighlighter::jsPatterns() in the frame's data-hl. */
window.mvMark = function (frame) {
    const pats = frame.dataset.hl ? JSON.parse(frame.dataset.hl) : null;
    const doc = frame.contentDocument;
    if (!pats || !doc || !doc.body || doc.body.dataset.marked) return;
    doc.body.dataset.marked = '1';
    const re = new RegExp(Object.entries(pats).map(([k, src]) => '(?<' + k + '>' + src + ')').join('|'), 'gi');
    const st = doc.createElement('style');
    st.textContent = 'mark{padding:0 2px;border-radius:3px;color:inherit}mark.hl-money{background:#dcfce7;font-weight:600}mark.hl-date{background:#dbeafe}mark.hl-time{background:#e0e7ff}mark.hl-warn{background:#fef3c7;font-weight:600}';
    doc.head.appendChild(st);
    const walker = doc.createTreeWalker(doc.body, NodeFilter.SHOW_TEXT, {acceptNode: n => n.nodeValue.trim() && !n.parentNode.closest('script,style,mark') ? NodeFilter.FILTER_ACCEPT : NodeFilter.FILTER_REJECT});
    const nodes = [];
    while (walker.nextNode()) nodes.push(walker.currentNode);
    nodes.forEach(function (node) {
        const text = node.nodeValue;
        re.lastIndex = 0;
        let m, last = 0, frag = null;
        while ((m = re.exec(text)) !== null) {
            if (!m[0]) { re.lastIndex++; continue; }
            frag = frag || doc.createDocumentFragment();
            frag.appendChild(doc.createTextNode(text.slice(last, m.index)));
            const mark = doc.createElement('mark');
            mark.className = 'hl-' + Object.keys(m.groups).find(k => m.groups[k] !== undefined);
            mark.textContent = m[0];
            frag.appendChild(mark);
            last = m.index + m[0].length;
        }
        if (frag) { frag.appendChild(doc.createTextNode(text.slice(last))); node.parentNode.replaceChild(frag, node); }
    });
};
