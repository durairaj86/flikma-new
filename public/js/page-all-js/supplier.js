// A tile amount: the full figure up to 999,999.99; from one million it is shortened (523.80M) so the tile stays calm, and the full figure shows on hover.
function tileAmount(sel, v) {
    const n = Number(v) || 0, a = Math.abs(n);
    const short = a >= 1e9 ? (n / 1e9).toFixed(2) + 'B' : (a >= 1e6 ? (n / 1e6).toFixed(2) + 'M' : null);
    $(sel).text(short || amountFormat(n)).attr('title', short ? amountFormat(n) : '');
}
SUPPLIER = {
    title: trans('Supplier'),
    baseUrl: 'supplier',
    actionUrl: 'supplier',
    load() {
        SUPPLIER.form.open();
    },
    list: {
        load(activeTab) {
            SUPPLIER.list.dataTable(activeTab);
        },
        filters() {
            return {
                joined_from: $('#filter-joined-from').val() || '',
                joined_to: $('#filter-joined-to').val() || ''
            };
        },
        resetFilterInputs() {
            $('#filter-joined-from, #filter-joined-to').each(function () {
                if (this._flatpickr) this._flatpickr.clear(); else $(this).val('');
            });
        },
        chips() {
            const f = SUPPLIER.list.filters();
            let html = '';
            if (f.joined_from || f.joined_to) {
                html = '<div class="d-inline-flex align-items-center bg-light border rounded-pill px-2 py-1 me-2 mb-2 small" style="font-size:0.8rem;">' +
                    '<span class="me-2">Joined :&nbsp;<b>' + (f.joined_from || '…') + ' / ' + (f.joined_to || '…') + '</b></span>' +
                    '<button type="button" class="btn btn-sm btn-light p-0 border-0 d-flex align-items-center justify-content-center supplier-chip-remove" style="width:16px;height:16px;line-height:1;" aria-label="Close">&times;</button></div>';
            }
            $('#supplierFilterChips').html(html);
            $('.supplier-chip-remove').off().on('click', function () {
                SUPPLIER.list.resetFilterInputs();
                $('#supplier-filter-apply').trigger('click');
            });
        },
        bindFilter() {
            const panel = $('#supplierFilterForm');
            if (!panel.data('ready')) {
                panel.data('ready', true);
                datepicker();
                // The calendar renders outside the menu; don't let clicks on it close the menu.
                document.getElementById('supplierFilterBtn').addEventListener('hide.bs.dropdown', function (e) {
                    const t = e.clickEvent && e.clickEvent.target;
                    if (t && $(t).closest('.flatpickr-calendar').length) e.preventDefault();
                });
            }
            const refresh = () => {
                const n = Object.values(SUPPLIER.list.filters()).filter(v => v).length;
                $('#supplierFilterBadge').text(n).toggleClass('d-none', n === 0);
                SUPPLIER.list.chips();
                SUPPLIER.list.load();
            };
            $('#supplier-filter-apply').off().on('click', function () {
                refresh();
                bootstrap.Dropdown.getOrCreateInstance(document.getElementById('supplierFilterBtn')).hide();
            });
            $('#supplier-filter-clear').off().on('click', function () {
                SUPPLIER.list.resetFilterInputs();
                refresh();
            });
        },
        esc(v) { return $('<div>').text(v == null ? '' : v).html(); },
        // Tiles above the list: totals come with every data response
        setSummary(json) {
            const sm = json.summary || {};
            $('#sumActive').text((json.statusCounts && json.statusCounts.CONFIRMED) || 0);
            tileAmount('#sumPayable', sm.payable);
            tileAmount('#sumOverdue', sm.overdue);
            $('#sumOverdueN').text(sm.overdue_suppliers || '');
            tileAmount('#sumAdvance', sm.advance);
            $('#supplierSummary .sum-cur').text(sm.currency || '');
        },
        // Side drawer for the Due amount of the list: the unpaid bills behind it
        sideDrawer(title, subtitle, html) {
            $('#customerDrawerLabel').html(title + (subtitle ? '<div class="small text-muted fw-normal">' + subtitle + '</div>' : ''));
            $('#customerOverview').html(html);
            bootstrap.Offcanvas.getOrCreateInstance(document.getElementById('supplierDrawer')).show();
        },
        showDue(id) {
            const L = SUPPLIER.list, money = (n, cur) => amountFormat(n) + (cur ? ' <small class="text-muted">' + L.esc(cur) + '</small>' : '');
            // in the table the currency sits under the amount, so the columns stay narrow
            const cell = (n, cur) => amountFormat(n) + (cur ? '<div class="small text-muted fw-normal">' + L.esc(cur) + '</div>' : '');
            L.sideDrawer(trans('Due Amount'), '', '<div class="text-center py-5 text-muted"><div class="spinner-border spinner-border-sm me-2"></div> ' + trans('Loading...') + '</div>');
            $.get(GLOBAL_FN.buildUrl('supplier/' + id + '/due-detail'), function (d) {
                const rows = d.invoices.map(function (i) {
                    const late = i.overdue_days > 0
                        ? '<span class="badge bg-danger-subtle text-danger-emphasis">' + i.overdue_days + ' ' + trans('days overdue') + '</span>'
                        : '<span class="badge bg-success-subtle text-success-emphasis">' + trans('On time') + '</span>';
                    return '<tr><td class="fw-semibold">' + L.esc(i.row_no) + '<div class="small text-muted">' + L.esc(i.job_no || '') + '</div></td>'
                        + '<td>' + L.esc(i.invoice_date) + '</td><td>' + L.esc(i.due_at) + '<div>' + late + '</div></td>'
                        + '<td class="text-end text-nowrap">' + cell(i.total, i.currency) + '</td><td class="text-end text-success text-nowrap">' + cell(i.paid, i.currency) + '</td>'
                        + '<td class="text-end fw-bold text-danger text-nowrap">' + cell(i.balance, i.currency) + '</td></tr>';
                }).join('') || '<tr><td colspan="6" class="text-center text-muted py-4">' + trans('Nothing is due.') + '</td></tr>';
                const html = '<div class="row g-2 text-center mb-3">'
                    + '<div class="col-6"><div class="small text-muted text-uppercase">' + trans('Total due') + '</div><div class="fw-bold fs-4 text-danger lh-sm">' + ((d.totals && d.totals.length) ? d.totals.map(function (t) { return '<div>' + money(t.balance, t.currency) + '</div>'; }).join('') : amountFormat(d.total_due)) + '</div></div>'
                    + '<div class="col-6"><div class="small text-muted text-uppercase">' + trans('Overdue invoices') + '</div><div class="fw-bold fs-4">' + d.overdue + '</div></div></div>'
                    + '<div class="table-responsive"><table class="table table-sm table-bordered align-middle"><thead class="table-light"><tr>'
                    + '<th>' + trans('Invoice') + '</th><th>' + trans('Date') + '</th><th>' + trans('Due date') + '</th><th class="text-end">' + trans('Total') + '</th><th class="text-end">' + trans('Paid') + '</th><th class="text-end">' + trans('Balance') + '</th></tr></thead><tbody>' + rows + '</tbody></table></div>';
                L.sideDrawer(trans('Due Amount'), L.esc(d.supplier) + ' · ' + L.esc(d.code), html);
            }).fail(function () { $('#customerOverview').html('<div class="alert alert-danger">' + trans('Failed to load.') + '</div>'); });
        },
        showAdvance(id) {
            const L = SUPPLIER.list;
            L.sideDrawer(trans('Advance'), '', '<div class="text-center py-5 text-muted"><div class="spinner-border spinner-border-sm me-2"></div> ' + trans('Loading...') + '</div>');
            $.get(GLOBAL_FN.buildUrl('supplier/' + id + '/advance-detail'), function (d) {
                const rows = d.payments.map(function (p) {
                    return '<tr><td class="fw-semibold">' + L.esc(p.row_no) + '<div class="small text-muted">' + L.esc(p.currency) + '</div></td><td>' + L.esc(p.date) + '</td>'
                        + '<td class="text-end">' + amountFormat(p.advance) + '</td><td class="text-end">' + amountFormat(p.used) + '</td>'
                        + '<td class="text-end fw-bold text-success">' + amountFormat(p.balance) + '</td></tr>';
                }).join('') || '<tr><td colspan="5" class="text-center text-muted py-4">' + trans('No advance paid.') + '</td></tr>';
                const html = '<div class="row g-2 text-center mb-3">'
                    + '<div class="col-4"><div class="small text-muted text-uppercase">' + trans('Paid in advance') + '</div><div class="fw-bold fs-4">' + amountFormat(d.paid) + '</div></div>'
                    + '<div class="col-4"><div class="small text-muted text-uppercase">' + trans('Used') + '</div><div class="fw-bold fs-4">' + amountFormat(d.used) + '</div></div>'
                    + '<div class="col-4"><div class="small text-muted text-uppercase">' + trans('Advance left') + '</div><div class="fw-bold fs-4 text-success">' + amountFormat(d.balance) + '</div></div></div>'
                    + '<div class="table-responsive"><table class="table table-sm table-bordered align-middle"><thead class="table-light"><tr>'
                    + '<th>' + trans('Payment') + '</th><th>' + trans('Date') + '</th><th class="text-end">' + trans('Advance') + '</th><th class="text-end">' + trans('Used') + '</th><th class="text-end">' + trans('Balance') + '</th></tr></thead><tbody>' + rows + '</tbody></table></div>';
                L.sideDrawer(trans('Advance'), L.esc(d.supplier) + ' · ' + L.esc(d.code), html);
            }).fail(function () { $('#customerOverview').html('<div class="alert alert-danger">' + trans('Failed to load.') + '</div>'); });
        },
        dataTable(activeTab = null) {
            GLOBAL_FN.destroyDataTable();
            activeTab = (activeTab && (typeof activeTab !== 'object')) ? activeTab : $("#listTabs").find('li button.active').attr('id');
            let table = $('#dataTable').DataTable({
                processing: false,
                serverSide: true,
                autoWidth: false,
                lengthChange: false,
                pageLength: 25,
                dom: 'rt<"row mt-2"<"col-sm-12 col-md-5"i><"col-sm-12 col-md-7 d-flex justify-content-end"p>>',
                order: [[0, 'asc']],
                ajax: {
                    url: GLOBAL_FN.buildUrl(SUPPLIER.baseUrl + '/data'),
                    type: 'POST',
                    data: {
                        'tab': activeTab
                    },
                    beforeSend: function (xhr, settings) {
                        settings.data += '&' + $.param(SUPPLIER.list.filters());
                    },
                    dataSrc: function (json) {
                        // Remove loader rows when data arrives
                        $('#dataTable tbody').find('.loading-row').remove();
                        GLOBAL_FN.setStatusCounts(json.statusCounts);
                        SUPPLIER.list.setSummary(json);
                        return json.data;
                    }
                },
                columnDefs: [
                    {targets: [4, 5, 6, 7, 8], searchable: false},
                    {targets: [1, 2, 3, 5, 6, 7, 8], orderable: false},
                ],
                columns: [
                    {
                        // name (English + Arabic), code and avatar
                        data: 'name_en', class: 'ps-3', render: function (data, type, row) {
                            const esc = SUPPLIER.list.esc;
                            const initials = (row.name_en || '?').trim().split(/\s+/).slice(0, 2).map(w => w.charAt(0)).join('').toUpperCase();
                            const tones = ['bg-primary-subtle text-primary', 'bg-success-subtle text-success', 'bg-warning-subtle text-warning-emphasis', 'bg-info-subtle text-info-emphasis', 'bg-danger-subtle text-danger'];
                            const tone = tones[(parseInt(row.id) || 0) % tones.length];
                            return '<div class="d-flex gap-2 align-items-center"><div class="cl-av ' + tone + '">' + esc(initials) + '</div><div>'
                                + '<a href="' + GLOBAL_FN.buildUrl('suppliers/' + row.id) + '" class="fw-bold text-dark text-decoration-none d-block">' + esc(row.name_en) + '</a>'
                                + '<div class="cl-sub">' + (row.name_ar && row.name_ar !== row.name_en ? '<span dir="rtl">' + esc(row.name_ar) + '</span>' : '') + '<span class="cl-code">' + esc(row.row_no) + '</span></div></div></div>';
                        }
                    },
                    {
                        // contact person, phone, email
                        data: 'contact_person', render: function (data, type, row) {
                            const esc = SUPPLIER.list.esc;
                            return '<div class="fw-medium">' + (data ? esc(data) : '<span class="text-muted">—</span>') + '</div>'
                                + (row.phone ? '<div class="cl-sub"><i class="bi bi-telephone me-1"></i>' + esc(row.phone) + '</div>' : '')
                                + (row.email ? '<div class="cl-sub"><i class="bi bi-envelope me-1"></i>' + esc(row.email) + '</div>' : '');
                        }
                    },
                    {
                        // location and currency share one column
                        data: 'country', render: function (data, type, row) {
                            const esc = SUPPLIER.list.esc;
                            return '<div>' + esc((row.city_en ? (row.city_en + ', ') : '') + (row.country ?? '')) + '</div>'
                                + (row.currency ? '<span class="cl-badge bg-light text-secondary border">' + esc(row.currency) + '</span>' : '');
                        }
                    },
                    {
                        // registered badge and VAT number
                        data: 'vat_number', render: function (data, type, row) {
                            return (row.is_registered
                                ? '<span class="cl-badge bg-success-subtle text-success">' + trans('Registered') + '</span>'
                                : '<span class="cl-badge bg-light text-secondary border">' + trans('Un-registered') + '</span>')
                                + '<div class="cl-sub mt-1 font-monospace">' + (row.vat_number ? SUPPLIER.list.esc(row.vat_number) : '—') + '</div>';
                        }
                    },
                    {
                        // credit limit, how much of it the open balance uses, and the credit days
                        data: 'credit_limit', class: 'cl-hl', render: function (data, type, row) {
                            const limit = parseFloat(row.credit_limit) || 0;
                            const due = parseFloat(row.due_amount) || 0;
                            const days = row.credit_days ? '<div class="cl-sub">' + row.credit_days + ' ' + trans('Days') + '</div>' : '';
                            if (limit <= 0) {
                                return '<div class="text-muted">' + trans('No limit') + '</div>' + days;
                            }
                            const pct = Math.round(due / limit * 100);
                            const tone = pct > 100 ? 'bg-danger' : (pct >= 80 ? 'bg-warning' : 'bg-primary');
                            return '<div class="d-flex justify-content-between gap-3"><span class="fw-semibold">' + amountFormat(limit) + '</span><span class="cl-sub' + (pct > 100 ? ' text-danger' : '') + '">' + pct + '%</span></div>'
                                + '<div class="cl-bar"><i class="' + tone + '" style="width:' + Math.min(pct, 100) + '%"></i></div>' + days;
                        }
                    },
                    {
                        data: 'due_amount', class: 'cl-hl text-end', render: function (data, type, row) {
                            const due = parseFloat(row.due_amount) || 0;
                            const limit = parseFloat(row.credit_limit) || 0;
                            const overdueCount = parseInt(row.overdue_count) || 0;
                            if (due <= 0) {
                                return '<div class="text-muted">0.00</div>';
                            }
                            let badges = overdueCount > 0
                                ? '<span class="cl-badge bg-danger-subtle text-danger">' + overdueCount + ' ' + trans('Overdue') + '</span>'
                                : '<div class="cl-sub">' + trans('On Time') + '</div>';
                            if (limit > 0 && due > limit) {
                                badges += ' <span class="cl-badge bg-danger text-white">' + trans('Over limit') + '</span>';
                            }
                            // click the amount: the unpaid bills behind it open in the side drawer
                            return '<div><a href="#" class="cl-money text-decoration-none sup-due-link ' + (overdueCount > 0 ? 'text-danger' : 'text-dark') + '" data-id="' + row.id + '" title="' + trans('Show the unpaid bills') + '">' + amountFormat(due) + '</a></div><div class="mt-1">' + badges + '</div>';
                        }
                    },
                    {
                        // advance paid to the supplier and not yet used on bills or refunded
                        data: 'advance_held', class: 'cl-hl text-end', render: function (data, type, row) {
                            const v = parseFloat(row.advance_held) || 0;
                            // click the amount: the payments it came from open in the side drawer
                            return v > 0.004 ? '<a href="#" class="cl-money text-success text-decoration-none sup-advance-link" data-id="' + row.id + '" title="' + trans('Show the detail') + '">' + amountFormat(v) + '</a>' : '<div class="text-muted">—</div>';
                        }
                    },
                    {data: 'created_at', name: 'created_at', class: 'cl-sub'},
                    // Actions column
                    GLOBAL_FN.dataTable.optionButton()
                ],
                language: {
                    search: "" // removes "Search:" label
                },
                deferLoading: 0, // don't load immediately
                /*preDrawCallback: function (settings) {
                    let api = this.api();
                    let cols = api.columns().nodes().length;
                    let pageLen = api.page.len(); // rows per page

                    // clear old rows & insert loader rows
                    let loaderRows = '';
                    for (let i = 0; i < pageLen; i++) {
                        loaderRows += '<tr class="loading-row">';
                        for (let j = 0; j < cols; j++) {
                            loaderRows += `<td><div class="loader-td"></div></td>`;
                        }
                        loaderRows += '</tr>';
                    }
                    $('#dataTable tbody').html(loaderRows);
                }*/

                initComplete: function () {
                    SUPPLIER.form.open();
                    webDataTable.actions.menu();
                    SUPPLIER.list.bindFilter();
                }
            });
            $('#customSearch').on('keyup input', window.debounceSearch(function () {
                table.search(this.value).draw();
            }));
            $('#dataTable_filter').closest('div.row').remove();
            webDataTable.loader(table);
            webDataTable.search(table);
            //webDataTable.actions.menu();
        },
        extraActions(row) {
            SUPPLIER.list.actions.statusChange(row);
            SUPPLIER.list.actions.view(row);
            $('#row_delete').off().on('click', function () {
                deleteRecord(GLOBAL_FN.buildUrl('supplier/' + row.attr('data-id')), function () { SUPPLIER.list.load(); });
            });
            $('#row_statement').off().on('click', function () {
                window.location.href = GLOBAL_FN.buildUrl('reports/supplier-statement', {supplier: row.attr('data-id')});
            });
            $('#row_search').off().on('click', function () {
                window.location.href = GLOBAL_FN.buildUrl('invoice/supplier', {supplier: row.attr('data-id')});
            });
        },
        actions: {
            statusChange(row) {
                $('#row_confirm,#row_blocked').off().on('click', function () {
                    //GLOBAL_FN.ajaxData.sendData(GLOBAL_FN.buildUrl('customer/' + row.attr('data-id') + '/status/' + $(this).attr('data-value')),'datatable',{})
                    let fd = new FormData();
                    changeCustomerStatus(GLOBAL_FN.buildUrl('supplier/' + row.attr('data-id') + '/status/' + $(this).attr('data-value')), {
                        method: 'POST',
                        data: fd,
                        callBack: 'datatable'
                    }, $(this).attr('data-value'));
                })
            },
            view(row) {
                $('#row_view').off().on('click', function () {
                    window.location.href = GLOBAL_FN.buildUrl('suppliers/' + row.attr('data-id'));
                });
            },
        }
    },
    form: {
        open() {
            $('#new').off().on('click', function () {
                webModal.openGlobalModal({
                    title: trans('Add Supplier'),
                    url: GLOBAL_FN.buildUrl('supplier/create'),
                    content: null,
                    size: 'md',
                    callBack: null,
                    minHeight: 'min-height:51vh;',
                });
            })
        },
    },
}

// amounts on the supplier list: click Due or Advance to see what is behind them
$(document).off('click.supAmounts').on('click.supAmounts', '.sup-due-link, .sup-advance-link', function (e) {
    e.preventDefault();
    e.stopPropagation();
    if ($(this).hasClass('sup-due-link')) SUPPLIER.list.showDue($(this).data('id')); else SUPPLIER.list.showAdvance($(this).data('id'));
});
