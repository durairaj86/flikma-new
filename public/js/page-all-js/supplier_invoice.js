SUPPLIER_INVOICE = {
    title: trans('Supplier Invoice'),
    baseUrl: 'invoice/supplier',
    actionUrl: 'invoice/supplier',
    load() {
        SUPPLIER_INVOICE.form.load();
        SUPPLIER_INVOICE.filter.load();
        datepicker();
    },
    filter: {
        load: function () {
            SUPPLIER_INVOICE.filter.filterBox();
            SUPPLIER_INVOICE.filter.searchBox();
        },
        filterBox: function () {
            $('#apply-filter').off().on({
                click: function () {
                    SUPPLIER_INVOICE.list.dataTable();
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
                        SUPPLIER_INVOICE.list.dataTable();
                        return;
                    }
                    clearTimeout(searchTimeout);
                    searchTimeout = setTimeout(function () {
                        SUPPLIER_INVOICE.list.dataTable();
                    }, 500);
                }
            });
        },
        default: function (status = 0) {
            let data = {}, tab = status ?? $("#listTabs").find('li button.active').attr('id');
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
        iframe.src = '/' + SUPPLIER_INVOICE.baseUrl + '/' + printId + '/print';
    },
    downloadPDF(printId) {
        printDocPDF('/invoice/supplier/' + printId + '/print', 'supplier-invoice', printId);
    },
    list: {
        load(activeTab) {
            SUPPLIER_INVOICE.list.dataTable(activeTab);
        },
        dataTable(activeTab = null) {
            GLOBAL_FN.destroyDataTable();
            activeTab = (activeTab && (typeof activeTab !== 'object')) ? activeTab : $("#listTabs").find('li button.active').attr('id');
            let templates = SUPPLIER_INVOICE.list.templates;
            let table = $('#dataTable').DataTable({
                processing: false,
                serverSide: true,
                orderable: false,
                autoWidth: false,
                lengthChange: false,
                pageLength: 25,
                dom: 'rt<"row mt-2"<"col-sm-12 col-md-5"i><"col-sm-12 col-md-7 d-flex justify-content-end"p>>',
                /*order: [[1, 'desc']],*/
                ajax: {
                    url: GLOBAL_FN.buildUrl('invoice/supplier/data/' + $('#new').attr('data-loader-id')),
                    type: 'POST',
                    data: function (d) {
                        // Add tab parameter
                        d.tab = activeTab;
                        d.filterData = SUPPLIER_INVOICE.filter.default();
                    },
                    dataSrc: function (json) {
                        $('#dataTable tbody').find('.loading-row').remove();
                        GLOBAL_FN.setStatusCounts(json.statusCounts);
                        SUPPLIER_INVOICE.list.cardSummary(json.salesSummary, json.statusCounts);
                        return json.data;
                    }
                },
                columnDefs: [
                    {targets: [0], searchable: false},
                    {targets: [0, 1, 2, 3, 4, 5, 6, 7], orderable: false},
                ],
                columns: [
                    {
                        data: 'row_no', render: (data, type, row) => templates.invoiceNumber(row)
                    },
                    {
                        data: 'job_no', render: (data, type, row) => templates.job(row)
                    },
                    {
                        data: 'supplier.name_en', render: (data, type, row) => templates.supplier(row)
                    },
                    {
                        // the invoice total, with what it is made of (like the customer invoice list); a foreign invoice also shows the company-currency total
                        data: 'grand_total', class: 'text-end', render: (data, type, row) => templates.amount(row)
                    },
                    {
                        data: 'balance', class: 'text-end', render: (data, type, row) => templates.balance(row)
                    },
                    {
                        data: 'invoice_date', class: 'text-end', render: (data, type, row) => templates.invoice(row)
                    },
                    {
                        data: 'due_at', class: 'text-end', render: (data, type, row) => templates.aging(row)
                    },
                    GLOBAL_FN.dataTable.optionButton()

                ],
                language: {
                    search: ""
                },
                deferLoading: 0,

                initComplete: function () {
                    SUPPLIER_INVOICE.form.open();
                    webDataTable.actions.menu();
                }
            });
            $('#customSearch').on('keyup input', window.debounceSearch(function () {
                table.search(this.value).draw();
            }));
            $('#dataTable').attr('data-empty-custom', '1');
            // Empty list: say who/what was searched instead of a bare "No data available in table".
            $('#dataTable').off('draw.dt.empty').on('draw.dt.empty', function () {
                const cell = $(this).find('td.dataTables_empty');
                if (!cell.length || cell.find('.ci-empty').length) return;
                const names = $('#suppliers option:selected').map(function () { return $.trim($(this).text()); }).get().filter(n => n && n !== '--Select--');
                const from = $('#filter-from-date').val(), to = $('#filter-to-date').val();
                const esc = t => $('<span>').text(t).html();
                const period = (from && to) ? ' <span class="ci-empty-period">(' + esc(from) + ' &ndash; ' + esc(to) + ')</span>' : '';
                const title = names.length
                    ? '<b>' + esc(names.join(', ')) + '</b> ' + trans('has no invoices for the selected period')
                    : trans('No invoices found for the selected period');
                cell.html('<div class="ci-empty">' +
                    '<span class="ci-empty-icon"><i class="bi bi-receipt-cutoff"></i></span>' +
                    '<h6>' + title + period + '</h6>' +
                    '<p>' + trans('Try a different period or supplier, or create a new invoice.') + '</p>' +
                    window.emptyTabHints() +
                    '<div class="d-flex justify-content-center gap-2 flex-wrap">' +
                    '<button type="button" class="btn btn-outline-secondary rounded-pill px-3 ci-empty-filter"><i class="bi bi-funnel me-1"></i>' + trans('Change filters') + '</button>' +
                    '<button type="button" class="btn btn-primary rounded-pill px-3 ci-empty-new"><i class="bi bi-plus-lg me-1"></i>' + trans('Create Invoice') + '</button>' +
                    '</div></div>');
            });
            $(document).off('click.ciEmpty').on('click.ciEmpty', '.ci-empty-new', function () { $('#new').trigger('click'); })
                .on('click.ciEmpty', '.ci-empty-filter', function () { $('#filter-box').trigger('click'); });
            $('#dataTable_filter').closest('div.row').remove();
            webDataTable.loader(table);
            webDataTable.search(table);

            $('#dataTable tbody').off('click', '.supplier-invoice-no-link').on('click', '.supplier-invoice-no-link', function (e) {
                e.preventDefault();
                e.stopPropagation();
                let $row = $(this).closest('tr');
                SUPPLIER_INVOICE.list.openDrawer($row.attr('data-id'), $row.attr('data-name'));
            });
        },
        openDrawer(supplierInvoiceId, invoiceNo) {
            $('#drawerSubtitle').text(invoiceNo || '');

            let drawer = bootstrap.Offcanvas.getOrCreateInstance(document.getElementById('moduleDrawer'));
            drawer.show();

            $('#moduleOverview').html('<div class="text-center py-5 text-muted"><div class="spinner-border spinner-border-sm me-2" role="status"></div> ' + trans('Loading...') + '</div>');
            $.get('/invoice/supplier/' + supplierInvoiceId + '/overview-drawer', function (data) {
                $('#moduleOverview').html(data);
            }).fail(function () {
                $('#moduleOverview').html('<div class="alert alert-danger m-3">' + trans('Failed to load invoice details.') + '</div>');
            });
        },
        cardSummary(data, counts) {
            if (data) {
                $('#total_draft_grand').text(amountFormat(data.total_draft_grand));
                $('#total_draft_sub').text(amountFormat(data.total_draft_sub));
                $('#total_draft_tax').text(amountFormat(data.total_draft_tax));
                $('#total_approved_grand').text(amountFormat(data.total_approved_grand));
                $('#total_approved_sub').text(amountFormat(data.total_approved_sub));
                $('#total_approved_tax').text(amountFormat(data.total_approved_tax));
            }
            if (counts) {
                $('#cardAllCount').text(counts.all ?? Object.values(counts).reduce((a, b) => a + (parseInt(b) || 0), 0));
                $('#cardApprovedCount').text(counts.APPROVED ?? 0);
                $('#cardDraftCount').text(counts.DRAFT ?? 0);
                // the split bar of the Summary card: approved vs draft share
                const ap = Number(counts.APPROVED ?? 0), dr = Number(counts.DRAFT ?? 0), sum = ap + dr;
                $('#cardApprovedBar').css('width', sum ? (ap / sum * 100) + '%' : '0');
                $('#cardDraftBar').css('width', sum ? (dr / sum * 100) + '%' : '0');
            }
        },
        templates: {
            // Every cell below follows the same 2-line convention: a bold
            // primary line, and one small muted caption underneath.
            statusBadge: {
                1: '<span class="badge bg-secondary-subtle text-secondary-emphasis">' + trans('Draft') + '</span>',
                2: '<span class="badge bg-info-subtle text-info-emphasis">' + trans('Sent') + '</span>',
                3: '<span class="badge bg-success-subtle text-success-emphasis">' + trans('Approved') + '</span>',
                4: '<span class="badge bg-danger-subtle text-danger-emphasis">' + trans('Rejected') + '</span>',
                5: '<span class="badge bg-danger-subtle text-danger-emphasis">' + trans('Cancelled') + '</span>',
                6: '<span class="badge bg-primary-subtle text-primary-emphasis">' + trans('Converted') + '</span>',
            },
            invoiceNumber: (row) => `<div class="cell-primary fw-bold text-primary supplier-invoice-no-link" style="cursor:pointer;">${row.row_no ?? ''}</div><div class="mt-1">${SUPPLIER_INVOICE.list.templates.statusBadge[row.status] ?? ''}</div>`,

            // a general invoice (no job) says so instead of an empty job
            job: (row) => !row.job_id
                ? '<span class="badge bg-info-subtle text-info-emphasis"><i class="bi bi-receipt me-1"></i>' + trans('General') + '</span>'
                : `<div class="cell-primary">${row.job_no ?? '—'}</div><div class="cell-secondary">${row.job_activity ?? ''}</div>`,

            supplier: (row) => `<div class="cell-primary">${row.supplier?.name_en ?? ''}</div><div class="cell-secondary">${row.supplier?.row_no ?? ''}</div>`,

            // due_status isn't provided by this endpoint, so paid/unpaid is
            // computed here from the real totals (same as customer invoice).
            // The Paid/Unpaid tag only makes sense once an invoice is
            // Approved — a Draft/Cancelled invoice isn't payable yet.
            // An invoice in a currency other than the company's: its own currency is named, with the company-currency amount (at the booking rate) beside it.
            isForeign: (row) => !!row.currency && !!row.base_currency && row.currency !== row.base_currency,
            // foreign invoice: "EUR 1,581.25"; the company's own currency keeps the plain amount
            money: (row, amount) => (SUPPLIER_INVOICE.list.templates.isForeign(row) ? `<span class="text-muted fw-normal" style="font-size:.8em">${row.currency}</span> ` : '') + amountFormat(amount),
            // grey line under it: the company-currency amount for a foreign invoice, the currency name otherwise
            baseNote: (row, base) => SUPPLIER_INVOICE.list.templates.isForeign(row)
                ? `<span title="${trans('Company currency')}">${row.base_currency} ${amountFormat(base)}</span>` : row.currency,

            // Amount: total (any status, so a draft shows its amount too) and "Excl. VAT + VAT" under it
            amount: (row) => `<div class="cell-primary">${row.grand_total} <span class="cell-secondary">${row.currency ?? ''}</span></div>
                <div class="cell-secondary">${trans('Excl. VAT')} ${amountFormat(row.sub_total)} + ${trans('VAT')} ${amountFormat(row.tax_total)}</div>`
                + (SUPPLIER_INVOICE.list.templates.isForeign(row) ? `<div class="cell-secondary" title="${trans('Company currency')}">${row.base_currency} ${row.base_total}</div>` : ''),

            balance: (row) => {
                const grand = parseFloat(String(row.grand_total).replace(/,/g, '')) || 0;
                const paid = parseFloat(row.paid_amount) || 0;
                // the balance stays in the invoice's currency (that is what is still owed), with its code in front when it isn't the company's
                if (row.status !== 3) {
                    return `<div class="cell-primary">${SUPPLIER_INVOICE.list.templates.money(row, grand - paid)}</div>`;
                }
                const isPaid = grand > 0 && paid >= grand;
                const isPart = paid > 0 && !isPaid;
                const label = isPaid ? trans('Paid') : (isPart ? trans('Part paid') : trans('Unpaid'));
                const color = isPaid ? 'text-success' : (isPart ? 'text-warning-emphasis' : 'text-danger');
                const icon = isPart ? '<i class="bi bi-clock-history me-1"></i>' : '';
                // payments still in draft: the Payment form already takes them off, so say why its amount is lower
                const draft = row.draft_paid ? `<div class="cell-secondary text-warning-emphasis" title="${trans('Draft payments are taken off in the Payment form')}"><i class="bi bi-hourglass-split me-1"></i>${row.draft_paid} ${trans('in draft payment')}</div>` : '';
                return `<div class="cell-primary">${SUPPLIER_INVOICE.list.templates.money(row, grand - paid)}</div><div class="cell-secondary ${color}">${icon}${label}</div>${draft}`;
            },

            invoice: (row) => `<div class="cell-primary">${row.invoice_date ?? ''}</div><div class="cell-secondary">${trans('Due')} ${row.due_at ?? ''}</div>`,

            // Settlement rate only makes sense for approved invoices — draft/cancelled
            // invoices have no meaningful payment progress to show.
            settlementRate: (row) => {
                const grand = parseFloat(String(row.grand_total).replace(/,/g, '')) || 0;
                const paid = parseFloat(row.paid_amount) || 0;
                const rate = grand > 0 ? Math.min(100, (paid / grand) * 100) : 0;
                const color = rate >= 100 ? '#16a34a' : rate > 0 ? '#f59e0b' : '#dc2626';
                return `<div class="d-flex align-items-center gap-2">
                            <div class="progress" style="height:5px;width:50px;">
                                <div class="progress-bar" role="progressbar" style="width:${rate.toFixed(0)}%;background:${color};"></div>
                            </div>
                            <small class="fw-semibold" style="min-width:30px;color:${color};font-size:0.65rem;">${rate.toFixed(0)}%</small>
                        </div>`;
            },

            aging: (row) => {
                // Aging (overdue/due-days) only applies once an invoice is
                // Approved — a Draft/Cancelled invoice isn't payable yet.
                if (row.status !== 3) {
                    return '<span class="text-muted">—</span>';
                }
                const grand = parseFloat(String(row.grand_total).replace(/,/g, '')) || 0;
                const paid = parseFloat(row.paid_amount) || 0;
                // Overdue/due-days aging is meaningless once an invoice is fully
                // settled — show a plain "Paid" indicator instead.
                if (grand > 0 && paid >= grand) {
                    return `<div class="badge bg-success-subtle text-success border border-opacity-10 px-3 py-2" style="font-size: 0.65rem;">${trans('PAID')}</div>`;
                }
                // Prefer server-provided aging (parity with customer list)
                if (row.due_days && row.due_days.label) {
                    const cls = row.due_days.class || 'bg-secondary-subtle text-muted';
                    const label = row.due_days.label;
                    const badge = `<div class="badge ${cls} border border-opacity-10 px-3 py-2" style="font-size: 0.65rem;">${label}</div>`;
                    if (row.status !== 3) return badge;
                    return badge + '<div class="mt-1 d-flex justify-content-end">' + SUPPLIER_INVOICE.list.templates.settlementRate(row) + '</div>';
                }
                // Fallback to client-side computation
                const rawDue = row.due_at;
                if (!rawDue) {
                    return `<div class="badge bg-secondary-subtle border border-opacity-10 px-3 py-2" style="font-size: 0.65rem;">${trans('No due date')}</div>`;
                }
                const parseDate = (str) => {
                    if (!str) return null;
                    // Try DD-MM-YYYY
                    const parts = str.split('-');
                    if (parts.length === 3) {
                        if (parts[0].length === 2 && parts[2].length === 4) {
                            return new Date(parseInt(parts[2], 10), parseInt(parts[1], 10) - 1, parseInt(parts[0], 10));
                        }
                        if (parts[0].length === 4) {
                            return new Date(str);
                        }
                    }
                    const d = new Date(str);
                    return isNaN(d.getTime()) ? null : d;
                };
                const dueDate = parseDate(rawDue);
                if (!dueDate) {
                    return `<div class=\"badge bg-secondary-subtle border border-opacity-10 px-3 py-2\" style=\"font-size: 0.65rem;\">${trans('Invalid date')}</div>`;
                }
                const today = new Date();
                // Reset times to midnight for diff
                dueDate.setHours(0,0,0,0);
                today.setHours(0,0,0,0);
                const diffDays = Math.round((dueDate - today) / (1000 * 60 * 60 * 24));
                let cls = 'bg-success-subtle text-success';
                let label = 'On time';
                if (diffDays < 0) {
                    cls = 'bg-danger-subtle text-danger';
                    label = `${Math.abs(diffDays)} day${Math.abs(diffDays) === 1 ? '' : 's'} overdue`;
                } else if (diffDays === 0) {
                    cls = 'bg-warning-subtle text-warning';
                    label = 'Due today';
                } else if (diffDays <= 7) {
                    cls = 'bg-warning-subtle text-warning';
                    label = `Due in ${diffDays} day${diffDays === 1 ? '' : 's'}`;
                }
                return `<div class=\"badge ${cls} border border-opacity-10 px-3 py-2\" style=\"font-size: 0.65rem;\">${label}</div>`;
            }
        },
        extraActions(row) {
            SUPPLIER_INVOICE.list.actions.statusChange(row);
            SUPPLIER_INVOICE.list.actions.view(row);
            SUPPLIER_INVOICE.list.actions.email(row);
        },
        actions: {
            statusChange(row) {
                $('#row_pending,#row_approved,#row_rejected').off().on('click', function () {
                    let fd = new FormData();
                    changeCustomerStatus(GLOBAL_FN.buildUrl('invoice/supplier/' + row.attr('data-id') + '/status/' + $(this).attr('data-value')), {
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
                    SUPPLIER_INVOICE.list.openDrawer(row.attr('data-id'), row.attr('data-name'));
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
            SUPPLIER_INVOICE.form.open();
        },
        open() {
            $('#new').off().on('click', function () {
                webModal.openGlobalModal({
                    title: trans('New Supplier Invoice'),
                    url: GLOBAL_FN.buildUrl('invoice/supplier/create'),
                    content: {
                        jobId: $(this).attr('data-loader-id')
                    },
                    size: 'xl',
                    // the whole modal scrolls (not just the item rows) so a list opened on a low row is never cut off
                    minHeight: '',
                    maxHeight: '',
                    callBack: () => $('#moduleForm').css({overflow: 'visible'}),
                });
            })
        },
        openCallback() {
            SUPPLIER_INVOICE.form.addRow();
            SUPPLIER_INVOICE.form.removeRow();
            CALCULATION.load();
            SUPPLIER_INVOICE.form.rowCurrency();
            SUPPLIER_INVOICE.form.recalcRows();
        },
        recalcRows() {
            $('#' + MODULE + '-tbody tr').each(function () { CALCULATION.rowTotal($(this)); });
            CALCULATION.finalTotals();
        },
        // A supplier with "Allow other currencies": the invoice is in the company currency and every line carries its own
        // currency and rate (the amount is converted per line). Other suppliers keep the single currency of the invoice.
        rowCurrency() {
            const $table = $('#supplierItemsTable');
            const $tbody = $('#' + MODULE + '-tbody');
            const flagged = () => {
                const o = $('#supplier')[0] && $('#supplier')[0].selectedOptions[0];
                return !!(o && o.dataset.multiCurrency === '1');
            };
            const $toggle = $('#rowCurToggle');
            const $wrap = $('#rowCurWrap');
            // an invoice saved with a foreign line currency opens with the switch on
            if ($tbody.find('.row-cur').toArray().some((el) => el.value && el.value !== baseCurrency)) $toggle.prop('checked', true);
            const sync = (partyChanged) => {
                const hdr = $('#currency-code')[0];
                const headerBase = !hdr || hdr.value === baseCurrency;
                const allowed = flagged();
                $wrap.toggleClass('d-none', !allowed);
                if (!allowed) $toggle.prop('checked', false);
                const on = allowed && $toggle.is(':checked') && (partyChanged || headerBase);
                if (on && hdr && hdr.tomselect) {
                    if (hdr.value !== baseCurrency) hdr.tomselect.setValue(baseCurrency);
                    $('#currency-rate').val(1);
                    hdr.tomselect.lock();
                } else if (allowed && hdr && hdr.tomselect) {
                    hdr.tomselect.unlock();
                }
                if (!on) {
                    // lines go back to the invoice currency; the fields are disabled so they are not sent
                    $tbody.find('.row-cur').each(function () { if (this.tomselect) this.tomselect.setValue(baseCurrency, true); });
                    $tbody.find('.row-rate').val(1).prop('readonly', true);
                    $tbody.find('tr').each(function () { rateUi($(this)); });
                }
                $table.find('.rc-col :input').prop('disabled', !on);
                // a Tom Select keeps its own disabled state: the native property alone leaves its box greyed out
                $table.find('.rc-col select').each(function () {
                    if (this.tomselect) { on ? this.tomselect.enable() : this.tomselect.disable(); }
                });
                $table.attr('data-row-currency', on ? '1' : '0');
                $table.find('.rc-col').toggleClass('d-none', !on);
                SUPPLIER_INVOICE.form.recalcRows();
            };
            $toggle.off('change.rowCur').on('change.rowCur', () => sync(true));
            // after the shared handler that sets / unlocks the header currency
            $(document).off('change.rowCur', '#supplier').on('change.rowCur', '#supplier', () => setTimeout(() => sync(true), 350));
            // the rate fills in by itself: only a line in another currency offers "Edit rate"
            const rateUi = ($row) => {
                const foreign = ($row.find('.row-cur').val() || baseCurrency) !== baseCurrency;
                $row.find('.row-rate-edit').toggleClass('d-none', !foreign);
                if (!foreign) $row.find('.row-rate-box').addClass('d-none');
            };
            $tbody.off('click.rowCur', '.row-rate-edit').on('click.rowCur', '.row-rate-edit', function (e) {
                e.preventDefault();
                const $box = $(this).closest('td').find('.row-rate-box').toggleClass('d-none');
                if (!$box.hasClass('d-none')) $box.find('.row-rate').trigger('focus');
            });
            $tbody.off('change.rowCur', '.row-cur').on('change.rowCur', '.row-cur', function () {
                const $row = $(this).closest('tr');
                const code = $(this).val() || baseCurrency;
                const $rate = $row.find('.row-rate');
                rateUi($row);
                if (code === baseCurrency) {
                    $rate.val(1).prop('readonly', true);
                    SUPPLIER_INVOICE.form.recalcRows();
                    return;
                }
                $rate.prop('readonly', false).val('');
                $.get('/currency/rate/' + code + '/' + baseCurrency)
                    .done((r) => $rate.val(r.conversion_rate))
                    .fail(() => alert(trans('Failed to fetch exchange rate')))
                    .always(() => SUPPLIER_INVOICE.form.recalcRows());
            });
            $tbody.off('input.rowCur', '.row-rate').on('input.rowCur', '.row-rate', () => SUPPLIER_INVOICE.form.recalcRows());
            $tbody.find('.row-cur').each(function () {
                $(this).closest('tr').find('.row-rate').prop('readonly', ($(this).val() || baseCurrency) === baseCurrency);
                rateUi($(this).closest('tr'));
            });
            sync(false);
        },
        addRow() {
            // Add Package Row
            $('#' + MODULE + '-tbody').off('click', '.add-row').on('click', '.add-row', function () {
                let $tbody = $(this).closest('tbody');
                let $newRow = $tbody.find('tr:first').clone();

                // Clear values in cloned row
                $newRow.find('input, select, textarea').val('');
                $newRow.find('select').removeClass('tomselected').removeClass('ts-hidden-accessible');
                $newRow.find('div.ts-wrapper').remove();
                initTomSelectForm($newRow);

                $newRow.find('.row-rate').val(1).prop('readonly', true);
                $newRow.find('.row-rate-box').addClass('d-none');
                $newRow.find('.row-rate-edit').addClass('d-none');
                $newRow.find('.row-fcy').text('');
                $tbody.append($newRow);
                $newRow.find('select.row-cur').each(function () { if (this.tomselect) this.tomselect.setValue(baseCurrency, true); });
                //PROFORMA_INVOICE.form.removeRow();
            });
        },
        removeRow() {
            $('#' + MODULE + '-tbody').off('click', '.remove-row').on('click', '.remove-row', function () {
                let $tbody = $(this).closest('tbody');
                const $tr = $(this).closest('tr');
                if ($tbody.find('tr').length > 1) {
                    $tr.remove();
                } else {
                    // If only one row left, just clear it
                    // $(this).closest('tr').find('input, select').val('');
                    $tr.find('input,textarea').val('');
                    $tr.find('select').each(function () {
                        $(this).val('');
                        if ($(this).hasClass('selectpicker')) {
                            $(this).selectpicker('destroy').addClass('selectpicker');
                            console.log($(this).attr('id'));
                            selectPicker('#' + $(this).closest('table').attr('id'));
                        }
                    });
                }
                CALCULATION.finalTotals();
            })
        }
    },
}
