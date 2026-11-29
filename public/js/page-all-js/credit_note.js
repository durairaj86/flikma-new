CREDIT_NOTE = {
    title: trans('Credit Note'),
    baseUrl: 'adjustment/credit-note',
    actionUrl: 'adjustment/credit-note',
    load() {
        CREDIT_NOTE.form.load();
        datepicker();
        CREDIT_NOTE.filter.load();
        CREDIT_NOTE.list.load('all');
        FILTER.filteredColumn();
    },
    filter: {
        load: function () {
            CREDIT_NOTE.filter.filterBox();
            CREDIT_NOTE.filter.searchBox();
            CREDIT_NOTE.filter.tabClick();
        },
        filterBox: function () {
            $('#apply-filter').off().on({
                click: function () {
                    CREDIT_NOTE.list.dataTable();
                    FILTER.filteredColumn();
                }
            });
        },
        searchBox: function () {
            let searchTimeout;
            $('#customSearch').off().on({
                keyup: function (e) {
                    if (e.key === 'Enter') {
                        clearTimeout(searchTimeout);
                        CREDIT_NOTE.list.dataTable();
                        return;
                    }
                    clearTimeout(searchTimeout);
                    searchTimeout = setTimeout(function() {
                        CREDIT_NOTE.list.dataTable();
                    }, 500);
                }
            });
        },
        tabClick: function () {
            $('#listTabs .status-btn').off().on('click', function () {
                CREDIT_NOTE.list.dataTable();
            });
        },
        default: function () {
            let data = {}, tab = $("#listTabs").find('li button.active').attr('id');
            let params = new URLSearchParams($('#list-filter').serialize());
            params.forEach((value, key) => {
                if (data[key]) {
                    data[key] = [].concat(data[key], value);
                } else {
                    data[key] = value;
                }
            });
            data['tab'] = tab;
            data['limit'] = 25;
            data['customSearch'] = $('#customSearch').val();
            return data;
        }
    },
    printPreview(printId) {
        const iframe = document.getElementById('print-frame');
        iframe.onload = function () {
            try {
                iframe.contentWindow.focus();
                iframe.contentWindow.print();
                const doc = iframe.contentDocument || iframe.contentWindow.document;
                iframe.style.height = doc.body.scrollHeight + 'px';
            } catch (e) {
                console.error('Cannot print iframe content. Cross-origin issue?', e);
            }
        };
        iframe.src = '/' + CREDIT_NOTE.baseUrl + '/' + printId + '/print';
    },
    list: {
        load(activeTab) {
            CREDIT_NOTE.list.dataTable(activeTab);
        },
        dataTable(activeTab = null) {
            GLOBAL_FN.destroyDataTable();
            activeTab = (activeTab && (typeof activeTab !== 'object')) ? activeTab : $("#listTabs").find('li button.active').attr('id');
            let templates = CREDIT_NOTE.list.templates;
            let table = $('#dataTable').DataTable({
                processing: false,
                serverSide: true,
                orderable: false,
                autoWidth: false,
                lengthChange: false,
                pageLength: 25,
                dom: 'rt<"row mt-2"<"col-sm-12 col-md-5"i><"col-sm-12 col-md-7 d-flex justify-content-end"p>>',
                ajax: {
                    url: GLOBAL_FN.buildUrl('adjustment/credit-note/data'),
                    type: 'POST',
                    data: function(d) {
                        d.tab = activeTab;
                        d.filterData = CREDIT_NOTE.filter.default();
                    },
                    dataSrc: function (json) {
                        $('#dataTable tbody').find('.loading-row').remove();
                        // Updates the KPI cards (#draftCount/#approvedCount/#cancelledCount/#allCount) —
                        // left untouched, do not repoint these ids to the tabs.
                        GLOBAL_FN.setStatusCounts(json.statusCounts);

                        // Update KPI summary
                        if (json.salesSummary) {
                            var s = json.salesSummary;
                            $('#overall_sales').text(CREDIT_NOTE.list.formatNumber(s.overall_sales || 0));
                            $('#draftTotal').text(CREDIT_NOTE.list.formatNumber(s.total_draft_grand || 0));
                            $('#approvedTotal').text(CREDIT_NOTE.list.formatNumber(s.total_approved_grand || 0));
                        }

                        // Update the tab counts — distinct ids from the KPI
                        // cards above (tabXCount vs XCount) so the two don't collide.
                        if (json.statusCounts) {
                            var c = json.statusCounts;
                            $('#tabDraftCount').text(c.DRAFT || 0);
                            $('#tabApprovedCount').text(c.APPROVED || 0);
                            $('#tabCancelledCount').text(c.CANCELLED || 0);
                            $('#tabAllCount').text(c.all ?? ((c.DRAFT || 0) + (c.APPROVED || 0) + (c.CANCELLED || 0)));
                        }

                        return json.data;
                    }
                },
                columnDefs: [
                    {targets: [0, 1, 2, 3, 4, 5, 6, 7, 8], orderable: false},
                ],
                columns: [
                    {
                        data: 'row_no', render: (data, type, row) => templates.creditNoteNumber(row)
                    },
                    {
                        data: 'customer', render: (data, type, row) => templates.customer(row)
                    },
                    {
                        data: 'job_no', render: (data, type, row) => templates.job(row)
                    },
                    {
                        data: 'invoice_no', render: function (data, type, row) {
                            return '<div class="cell-primary">' + (row.invoice_no ?? '—') + '</div>';
                        }
                    },
                    {
                        // sub_total/tax_total/grand_total are already
                        // number_format()-ed server-side via editColumn, so
                        // they must not be re-formatted client-side — the
                        // old formatNumber() ran parseFloat() on an already
                        // comma-formatted string like "10,434.78", which
                        // JS truncates at the first comma (silently wrong
                        // amounts on any row ≥ 1,000, not just "NaN").
                        data: 'sub_total', class: 'text-end', render: function (data, type, row) {
                            return '<div class="cell-primary">' + (row.sub_total ?? '0.00') + '</div><div class="cell-secondary">' + (row.currency ?? '') + '</div>';
                        }
                    },
                    {
                        data: 'tax_total', class: 'text-end', render: function (data, type, row) {
                            return '<div class="cell-primary">' + (row.tax_total ?? '0.00') + '</div>';
                        }
                    },
                    {
                        data: 'grand_total', class: 'text-end', render: function (data, type, row) {
                            return '<div class="cell-primary fw-semibold">' + (row.grand_total ?? '0.00') + '</div>';
                        }
                    },
                    {
                        data: 'posted_at', render: function (data, type, row) {
                            return '<div class="cell-primary">' + (row.posted_at ?? '') + '</div>';
                        }
                    },
                    GLOBAL_FN.dataTable.optionButton()
                ],
                language: {
                    search: ""
                },
                initComplete: function () {
                    CREDIT_NOTE.form.open();
                    webDataTable.actions.menu();
                }
            });
            $('#dataTable_filter').closest('div.row').remove();
            webDataTable.loader(table);
            webDataTable.search(table);
        },
        formatNumber(num) {
            return parseFloat(num || 0).toFixed(2).replace(/\d(?=(\d{3})+\.)/g, '$&,');
        },
        templates: {
            // Every cell below follows the same 2-line convention used on
            // the customer/supplier/proforma invoice lists: a bold primary
            // line, and one small muted caption underneath.
            statusBadge: {
                1: '<span class="badge bg-secondary-subtle text-secondary-emphasis">' + trans('Draft') + '</span>',
                2: '<span class="badge bg-success-subtle text-success-emphasis">' + trans('Approved') + '</span>',
                3: '<span class="badge bg-danger-subtle text-danger-emphasis">' + trans('Cancelled') + '</span>',
            },
            creditNoteNumber: (row) => `<div class="cell-primary fw-bold text-primary credit-note-no-link" style="cursor:pointer;" title="${trans('View details')}">${row.row_no ?? ''}</div><div class="mt-1">${CREDIT_NOTE.list.templates.statusBadge[row.status] ?? ''}</div>`,

            customer: (row) => `<div class="cell-primary">${row.customer?.name_en ?? '—'}</div><div class="cell-secondary">${row.customer?.row_no ?? ''}</div>`,

            job: (row) => `<div class="cell-primary">${row.job_no ?? '—'}</div><div class="cell-secondary">${row.job?.shipment_mode ?? ''}</div>`,
        },
        extraActions(row) {
            CREDIT_NOTE.list.actions.statusChange(row);
            CREDIT_NOTE.list.actions.view(row);
            CREDIT_NOTE.list.actions.email(row);
        },
        actions: {
            statusChange(row) {
                $('#row_pending,#row_approved,#row_rejected').off().on('click', function () {
                    let fd = new FormData();
                    changeCustomerStatus(GLOBAL_FN.buildUrl('adjustment/credit-note/' + row.attr('data-id') + '/status/' + $(this).attr('data-value')), {
                        method: 'POST',
                        data: fd,
                        callBack: 'datatable'
                    }, $(this).attr('data-value'));
                })
                $('#row_converted').off().on('click', function () {
                    alert(trans('convert to invoice'));
                })
            },
            view(row) {
                $('#row_view').off().on('click', function () {
                    CREDIT_NOTE.list.actions.openDrawer(row.attr('data-id'), row.attr('data-name'));
                });
            },
            /** The details drawer (same one the row menu's View opens). */
            openDrawer(recordId, recordName) {
                $('#drawerSubtitle').text(recordName || 'Credit Note');
                bootstrap.Offcanvas.getOrCreateInstance(document.getElementById('moduleDrawer')).show();
                $('#moduleOverview').html('<div class="text-center py-5 text-muted"><div class="spinner-border spinner-border-sm me-2" role="status"></div> ' + trans('Loading...') + '</div>');
                $.get('/adjustment/credit-note/' + recordId + '/overview', function (data) {
                    $('#moduleOverview').html(data);
                }).fail(function () {
                    $('#moduleOverview').html('<div class="alert alert-danger m-3">' + trans('Failed to load credit note details.') + '</div>');
                });
            },
            email(row) {
                $('#row_email').off().on('click', function () {
                    let drawer = new bootstrap.Offcanvas(document.getElementById('sendEmailDrawer'));
                    drawer.show();
                });
            }
        }
    },
    form: {
        load() {
            CREDIT_NOTE.form.open();
        },
        open() {
            $('#new').off().on('click', function () {
                webModal.openGlobalModal({
                    title: trans('New Credit Note'),
                    url: GLOBAL_FN.buildUrl('adjustment/credit-note/create'),
                    content: null,
                    size: 'xl',
                    scroll: false,
                });
            })
        },
        openCallback() {
            CREDIT_NOTE.form.addRow();
            CREDIT_NOTE.form.removeRow();
            CREDIT_NOTE.form.invoiceChange();
            // The invoice list shows "IN/26/0009" with Customer / Job / Amount underneath; once picked, the field itself
            // reads "IN/26/0009 · Customer · Job".
            setTimeout(function () {
                const el = document.querySelector('select[name=invoice_id]');
                if (!el || !el.tomselect || el.dataset.itemRendered) return;
                el.dataset.itemRendered = '1';
                if (el.tomselect.dropdown) el.tomselect.dropdown.classList.add('invoice-dropdown');
                // Dropdown rows: invoice number with its amount beside it, then the customer, then the job.
                el.tomselect.settings.render.option = function (data, escape) {
                    if (!data.value) return '<div class="option ts-option-item ts-light-divider" data-value="">' + escape(data.text) + '</div>';
                    return '<div class="option ts-option-item ts-light-divider cn-inv-opt" data-value="' + escape(data.value) + '">' +
                        '<div class="cn-inv-top"><b>' + escape(data.text) + '</b><span class="cn-inv-amount">' + escape(data.amount || '') + '</span></div>' +
                        (data.job ? '<div class="cn-inv-line"><span>' + escape(trans('Job')) + ':</span> ' + escape(data.job) + '</div>' : '') +
                        (data.customer ? '<div class="cn-inv-line"><span>' + escape(trans('Customer')) + ':</span> ' + escape(data.customer) + '</div>' : '') +
                        '</div>';
                };
                el.tomselect.settings.render.item = function (data, escape) {
                    return '<div class="item">' + escape(data.text) + '</div>';
                };
                // Customer, job and amount of the chosen invoice, in full, under the field (too long to fit inside it).
                const showInfo = function () {
                    $('#cn-inv-info').remove();
                    const d = el.tomselect.options[el.value];
                    if (!el.value || !d) return;
                    const row = (k, v) => v ? '<div><span class="text-muted">' + escape_(trans(k)) + ':</span> ' + escape_(v) + '</div>' : '';
                    $(el).closest('div[class*=col-]').first().append('<div id="cn-inv-info" class="small mt-1">' +
                        row('Customer', d.customer) + row('Job', d.job) + row('Invoice Amount', d.amount) + '</div>');
                };
                const escape_ = (t) => $('<div>').text(t == null ? '' : t).html();
                el.tomselect.on('change', showInfo);
                showInfo();
                el.tomselect.refreshItems();
            }, 150);
            // Against an invoice, customer and job come from the invoice and are saved in the background.
            const toggleParty = () => $('#cn-customer-col, #cn-job-col').toggleClass('d-none', ($('#creditType').val() || 'invoice') === 'invoice');
            $('#creditType').off('change.cnParty').on('change.cnParty', toggleParty);
            toggleParty();
            // opened for a given invoice (from the invoice's detail drawer): fill customer, job and lines straight away
            setTimeout(function () {
                const $inv = $('select[name=invoice_id]');
                if ($inv.val() && $inv.data('prefill')) $inv.trigger('change.creditInvoice');
            }, 80);
            CALCULATION.load();
            CALCULATION.finalTotals();
        },
        // Currency is the invoice's and cannot be changed; only the exchange rate (today's, fetched on change) may be edited.
        lockCurrency(code) {
            const el = document.getElementById('currency-code');
            if (!el || !el.tomselect || !code) return;
            if (el.value !== code) el.tomselect.setValue(code);   // fires the usual change → today's rate is fetched
            el.tomselect.lock();
            const base = (typeof baseCurrency !== 'undefined' ? baseCurrency : 'SAR');
            const same = String(code).toUpperCase() === String(base).toUpperCase();
            const rate = document.getElementById('currency-rate');
            if (rate) { if (same) rate.value = 1; rate.readOnly = same; }
        },
        // Choosing the invoice being credited copies its customer, job and every line into the form.
        invoiceChange() {
            $('select[name=invoice_id]').off('change.creditInvoice').on('change.creditInvoice', function () {
                const id = $(this).val();
                if (!id) return;
                $.get(GLOBAL_FN.buildUrl('adjustment/credit-note/invoice/' + id + '/lines'), function (inv) {
                    const setTs = ($scope, name, val) => {
                        const el = $scope.find('select[name="' + name + '"]')[0];
                        if (el && el.tomselect && val !== null && val !== undefined && val !== '') el.tomselect.setValue(String(val));
                    };
                    const $form = $('select[name=invoice_id]').closest('form');
                    setTs($form, 'customer', inv.customer_code || inv.customer_id);
                    setTs($form, 'job_id', inv.job_id);
                    // a general invoice (no job): the credit note has no job either
                    $form.find('select[name="job_id"]').prop('required', !!inv.job_id);
                    CREDIT_NOTE.form.lockCurrency(inv.currency);

                    const $tbody = $('#CREDIT_NOTE-tbody');
                    const $first = $tbody.find('tr:first');
                    // keep one clean template row, drop the rest, then clone it per invoice line
                    const $tpl = $first.clone();
                    $tpl.find('input, textarea').val('');
                    $tpl.find('select').val('').removeClass('tomselected').removeClass('ts-hidden-accessible');
                    $tpl.find('div.ts-wrapper').remove();
                    $tbody.find('tr').remove();
                    (inv.lines.length ? inv.lines : [null]).forEach(function (line) {
                        const $row = $tpl.clone();
                        $tbody.append($row);
                        initTomSelectForm($row);
                        if (!line) return;
                        setTs($row, 'description_id[]', line.description_id);
                        setTs($row, 'account[]', line.account_id);
                        setTs($row, 'unit_id[]', line.unit_id);
                        setTs($row, 'tax[]', line.tax_code);
                        $row.find('textarea[name="comment[]"]').val(line.comment || '');
                        // the invoice line's discount, per unit (it follows the quantity typed)
                        $row.find('.line-discount').attr('data-per-unit', line.discount_per_unit || 0);
                        $row.find('.quantity').val(line.quantity).trigger('input');
                        $row.find('.unit_price').val(line.unit_price).trigger('input');
                    });
                    CALCULATION.finalTotals();
                    // Say how much of this invoice is still creditable when earlier credit notes already took part of it.
                    $('#cn-credit-hint').remove();
                    if (inv.already_credited > 0) {
                        const fmt = n => Number(n).toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
                        const msg = trans('Already credited') + ': <b>' + fmt(inv.already_credited) + '</b> &middot; ' + trans('Still creditable') + ': <b>' + fmt(inv.creditable) + '</b>' +
                            (inv.lines.length ? '' : ' &mdash; ' + trans('this invoice is fully credited.'));
                        $('select[name=invoice_id]').closest('.form-group, .mb-3, div[class*=col-]').first().append('<div id="cn-credit-hint" class="small text-warning-emphasis mt-1">' + msg + '</div>');
                    }
                });
            });
        },
        addRow() {
            $('#CREDIT_NOTE-tbody').off('click', '.add-row').on('click', '.add-row', function () {
                let $tbody = $(this).closest('tbody');
                let $newRow = $tbody.find('tr:first').clone();
                $newRow.find('input, select, textarea').val('');
                $newRow.find('.line-discount').attr('data-per-unit', 0).val(0);   // a new line has no discount
                $newRow.find('.line-discount-note').addClass('d-none');
                $newRow.find('select').removeClass('tomselected').removeClass('ts-hidden-accessible');
                $newRow.find('div.ts-wrapper').remove();
                initTomSelectForm($newRow);
                $tbody.append($newRow);
            });
        },
        removeRow() {
            $('#CREDIT_NOTE-tbody').off('click', '.remove-row').on('click', '.remove-row', function () {
                let $tbody = $(this).closest('tbody');
                const $tr = $(this).closest('tr');
                if ($tbody.find('tr').length > 1) {
                    $tr.remove();
                } else {
                    $tr.find('input,textarea').val('');
                    $tr.find('select').each(function () {
                        $(this).val('');
                        if ($(this).hasClass('selectpicker')) {
                            $(this).selectpicker('destroy').addClass('selectpicker');
                            selectPicker('#' + $(this).closest('table').attr('id'));
                        }
                    });
                }
                CALCULATION.finalTotals();
            })
        },
    },
}

// the number in the list opens the details drawer
$(document).off('click.credit_note').on('click.credit_note', '.credit-note-no-link', function (e) {
    e.preventDefault();
    e.stopPropagation();
    const $row = $(this).closest('tr');
    CREDIT_NOTE.list.actions.openDrawer($row.attr('data-id'), $row.attr('data-name'));
});
