DEBIT_NOTE = {
    title: trans('Debit Note'),
    baseUrl: 'adjustment/debit-note',
    actionUrl: 'adjustment/debit-note',
    load() {
        DEBIT_NOTE.form.load();
        datepicker();
        DEBIT_NOTE.filter.load();
        DEBIT_NOTE.list.load('all');
        FILTER.filteredColumn();
    },
    filter: {
        load: function () {
            DEBIT_NOTE.filter.filterBox();
            DEBIT_NOTE.filter.searchBox();
            DEBIT_NOTE.filter.tabClick();
        },
        filterBox: function () {
            $('#apply-filter').off().on({
                click: function () {
                    DEBIT_NOTE.list.dataTable();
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
                        DEBIT_NOTE.list.dataTable();
                        return;
                    }
                    clearTimeout(searchTimeout);
                    searchTimeout = setTimeout(function() {
                        DEBIT_NOTE.list.dataTable();
                    }, 500);
                }
            });
        },
        tabClick: function () {
            $('#listTabs .status-btn').off().on('click', function () {
                DEBIT_NOTE.list.dataTable();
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
        iframe.src = '/' + DEBIT_NOTE.baseUrl + '/' + printId + '/print';
    },
    list: {
        load(activeTab) {
            DEBIT_NOTE.list.dataTable(activeTab);
        },
        dataTable(activeTab = null) {
            GLOBAL_FN.destroyDataTable();
            activeTab = (activeTab && (typeof activeTab !== 'object')) ? activeTab : $("#listTabs").find('li button.active').attr('id');
            let templates = DEBIT_NOTE.list.templates;
            let table = $('#dataTable').DataTable({
                processing: false,
                serverSide: true,
                orderable: false,
                autoWidth: false,
                lengthChange: false,
                pageLength: 25,
                dom: 'rt<"row mt-2"<"col-sm-12 col-md-5"i><"col-sm-12 col-md-7 d-flex justify-content-end"p>>',
                ajax: {
                    url: GLOBAL_FN.buildUrl('adjustment/debit-note/data'),
                    type: 'POST',
                    data: function(d) {
                        d.tab = activeTab;
                        d.filterData = DEBIT_NOTE.filter.default();
                    },
                    dataSrc: function (json) {
                        $('#dataTable tbody').find('.loading-row').remove();
                        // Updates the KPI cards (#draftCount/#approvedCount/#cancelledCount/#allCount) —
                        // left untouched, do not repoint these ids to the tabs.
                        GLOBAL_FN.setStatusCounts(json.statusCounts);

                        // Update KPI summary
                        if (json.salesSummary) {
                            var s = json.salesSummary;
                            $('#overall_sales').text(DEBIT_NOTE.list.formatNumber(s.overall_sales || 0));
                            $('#draftTotal').text(DEBIT_NOTE.list.formatNumber(s.total_draft_grand || 0));
                            $('#approvedTotal').text(DEBIT_NOTE.list.formatNumber(s.total_approved_grand || 0));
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
                        data: 'row_no', render: (data, type, row) => templates.debitNoteNumber(row)
                    },
                    {
                        data: 'supplier', render: (data, type, row) => templates.supplier(row)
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
                    DEBIT_NOTE.form.open();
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
            debitNoteNumber: (row) => `<div class="cell-primary fw-bold text-primary debit-note-no-link" style="cursor:pointer;" title="${trans('View details')}">${row.row_no ?? ''}</div><div class="mt-1">${DEBIT_NOTE.list.templates.statusBadge[row.status] ?? ''}</div>`,

            supplier: (row) => `<div class="cell-primary">${row.supplier?.name_en ?? '—'}</div><div class="cell-secondary">${row.supplier?.row_no ?? ''}</div>`,

            job: (row) => `<div class="cell-primary">${row.job_no ?? '—'}</div><div class="cell-secondary">${row.job?.shipment_mode ?? ''}</div>`,
        },
        extraActions(row) {
            DEBIT_NOTE.list.actions.statusChange(row);
            DEBIT_NOTE.list.actions.view(row);
            $('#row_delete').off().on('click', function () {
                deleteRecord(GLOBAL_FN.buildUrl('adjustment/debit-note/' + row.attr('data-id')), function () { DEBIT_NOTE.list.dataTable(); }, {name: row.attr('data-name')});
            });
        },
        actions: {
            statusChange(row) {
                $('#row_pending,#row_approved,#row_rejected').off().on('click', function () {
                    let fd = new FormData();
                    changeCustomerStatus(GLOBAL_FN.buildUrl('adjustment/debit-note/' + row.attr('data-id') + '/status/' + $(this).attr('data-value')), {
                        method: 'POST',
                        data: fd,
                        callBack: 'datatable'
                    }, $(this).attr('data-value'));
                })
            },
            view(row) {
                $('#row_view').off().on('click', function () {
                    DEBIT_NOTE.list.actions.openDrawer(row.attr('data-id'), row.attr('data-name'));
                });
            },
            /** The details drawer (same one the row menu's View opens). */
            openDrawer(recordId, recordName) {
                $('#drawerSubtitle').text(recordName || 'Debit Note');
                bootstrap.Offcanvas.getOrCreateInstance(document.getElementById('moduleDrawer')).show();
                $('#moduleOverview').html('<div class="text-center py-5 text-muted"><div class="spinner-border spinner-border-sm me-2" role="status"></div> ' + trans('Loading...') + '</div>');
                $.get('/adjustment/debit-note/' + recordId + '/overview', function (data) {
                    $('#moduleOverview').html(data);
                }).fail(function () {
                    $('#moduleOverview').html('<div class="alert alert-danger m-3">' + trans('Failed to load debit note details.') + '</div>');
                });
            },
        }
    },
    form: {
        load() {
            DEBIT_NOTE.form.open();
        },
        open() {
            $('#new').off().on('click', function () {
                webModal.openGlobalModal({
                    title: trans('New Supplier Debit Note'),
                    url: GLOBAL_FN.buildUrl('adjustment/debit-note/create'),
                    content: null,
                    size: 'xl',
                    scroll: false,
                });
            })
        },
        openCallback() {
            DEBIT_NOTE.form.invoiceChange();
            DEBIT_NOTE.form.addRow();
            DEBIT_NOTE.form.removeRow();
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
        // Choosing the supplier invoice fills the supplier and the job for you.
        invoiceChange() {
            $('#dn-invoice').off('change').on('change', function () {
                const opt = $(this).find('option:selected');
                const supplier = document.getElementById('supplier');
                if (supplier && supplier.tomselect && opt.attr('data-supplier-id')) supplier.tomselect.setValue(opt.attr('data-supplier-id'));
                const job = document.querySelector('#moduleForm select[name="job_id"]');
                if (job && job.tomselect) job.tomselect.setValue(opt.attr('data-job-id') || '');
                DEBIT_NOTE.form.lockCurrency(opt.attr('data-currency'));
            });
        },
        addRow() {
            $('#' + MODULE + '-tbody').off('click', '.add-row').on('click', '.add-row', function () {
                let $tbody = $(this).closest('tbody');
                let $newRow = $tbody.find('tr:first').clone();
                $newRow.find('input, select, textarea').val('');
                $newRow.find('select').removeClass('tomselected').removeClass('ts-hidden-accessible');
                $newRow.find('div.ts-wrapper').remove();
                initTomSelectForm($newRow);
                $tbody.append($newRow);
            });
        },
        removeRow() {
            $('#' + MODULE + '-tbody').off('click', '.remove-row').on('click', '.remove-row', function () {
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
$(document).off('click.debit_note').on('click.debit_note', '.debit-note-no-link', function (e) {
    e.preventDefault();
    e.stopPropagation();
    const $row = $(this).closest('tr');
    DEBIT_NOTE.list.actions.openDrawer($row.attr('data-id'), $row.attr('data-name'));
});
