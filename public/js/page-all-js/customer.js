CUSTOMER = {
    title: trans('Customer'),
    baseUrl: 'customer',
    actionUrl: 'customer',
    load() {
        CUSTOMER.form.open();
    },
    list: {
        load(activeTab) {
            CUSTOMER.list.dataTable(activeTab);
        },
        filters() {
            return {
                salesperson_id: $('#filter-salesman').val() || '',
                joined_from: $('#filter-joined-from').val() || '',
                joined_to: $('#filter-joined-to').val() || ''
            };
        },
        resetFilterInputs(only = null) {
            if (!only || only === 'salesman') {
                const el = document.getElementById('filter-salesman');
                if (el.tomselect) el.tomselect.clear(); else $(el).val('');
            }
            if (!only || only === 'joined') {
                $('#filter-joined-from, #filter-joined-to').each(function () {
                    if (this._flatpickr) this._flatpickr.clear(); else $(this).val('');
                });
            }
        },
        chips() {
            const f = CUSTOMER.list.filters();
            const items = [];
            const chip = (label, value, key) => '<div class="d-inline-flex align-items-center bg-light border rounded-pill px-2 py-1 me-2 mb-2 small" style="font-size:0.8rem;">' +
                '<span class="me-2">' + label + ' :&nbsp;<b>' + $('<span>').text(value).html() + '</b></span>' +
                '<button type="button" class="btn btn-sm btn-light p-0 border-0 d-flex align-items-center justify-content-center customer-chip-remove" style="width:16px;height:16px;line-height:1;" data-key="' + key + '" aria-label="Close">&times;</button></div>';
            if (f.salesperson_id) items.push(chip('Salesman', $('#filter-salesman option:selected').text(), 'salesman'));
            if (f.joined_from || f.joined_to) items.push(chip('Joined', (f.joined_from || '…') + ' / ' + (f.joined_to || '…'), 'joined'));
            $('#customerFilterChips').html(items.join(''));
            $('.customer-chip-remove').off().on('click', function () {
                CUSTOMER.list.resetFilterInputs($(this).data('key'));
                $('#customer-filter-apply').trigger('click');
            });
        },
        bindFilter() {
            const panel = $('#customerFilterForm');
            if (!panel.data('ready')) {
                panel.data('ready', true);
                initTomSelectForm(panel);
                datepicker();
                // Pickers/dropdowns render outside the menu; don't let clicks on them close it.
                document.getElementById('customerFilterBtn').addEventListener('hide.bs.dropdown', function (e) {
                    const t = e.clickEvent && e.clickEvent.target;
                    if (t && $(t).closest('.flatpickr-calendar, .ts-dropdown').length) e.preventDefault();
                });
            }
            const refresh = () => {
                const n = Object.values(CUSTOMER.list.filters()).filter(v => v).length;
                $('#customerFilterBadge').text(n).toggleClass('d-none', n === 0);
                CUSTOMER.list.chips();
                CUSTOMER.list.load();
            };
            $('#customer-filter-apply').off().on('click', function () {
                refresh();
                bootstrap.Dropdown.getOrCreateInstance(document.getElementById('customerFilterBtn')).hide();
            });
            $('#customer-filter-clear').off().on('click', function () {
                $('#filter-salesman').val('');
                CUSTOMER.list.resetFilterInputs();
                refresh();
            });
        },
        dataTable(activeTab = null) {
            // ⚠️ CRUCIAL: Destroy the old instance before creating a new one
            GLOBAL_FN.destroyDataTable();

            activeTab = (activeTab && (typeof activeTab !== 'object')) ? activeTab : $("#listTabs").find('li button.active').attr('id');

            // ⚠️ CRUCIAL: Wrap the DataTables creation in a try...catch
            // If the DataTables library failed to load, this prevents the script from crashing.
            try {
                let table = $('#dataTable').DataTable({
                    processing: false,
                    serverSide: true,
                    autoWidth: false,
                    lengthChange: false,
                    pageLength: 25,
                    dom: 'rt<"row mt-2"<"col-sm-12 col-md-5"i><"col-sm-12 col-md-7 d-flex justify-content-end"p>>',
                    order: [[0, 'asc']],
                    ajax: {
                        url: GLOBAL_FN.buildUrl(CUSTOMER.baseUrl + '/data'),
                        type: 'POST',
                        data: {
                            'tab': activeTab
                        },
                        beforeSend: function (xhr, settings) {
                            const f = CUSTOMER.list.filters();
                            settings.data += '&' + $.param(f);
                        },
                        dataSrc: function (json) {
                            // Remove loader rows when data arrives
                            $('#dataTable tbody').find('.loading-row').remove();
                            GLOBAL_FN.setStatusCounts(json.statusCounts);
                            CUSTOMER.list.setSummary(json);
                            return json.data;
                        }
                    },
                    columnDefs: [
                        {targets: [4, 5, 6, 8], searchable: false},
                        {targets: [1, 2, 3, 5, 6, 7, 8], orderable: false},
                    ],
                    columns: [
                        {
                            // name (English + Arabic), code and avatar
                            data: 'name_en', class: 'ps-3', render: function (data, type, row) {
                                const esc = CUSTOMER.list.esc;
                                const initials = (row.name_en || '?').trim().split(/\s+/).slice(0, 2).map(w => w.charAt(0)).join('').toUpperCase();
                                const tones = ['bg-primary-subtle text-primary', 'bg-success-subtle text-success', 'bg-warning-subtle text-warning-emphasis', 'bg-info-subtle text-info-emphasis', 'bg-danger-subtle text-danger'];
                                const tone = tones[(parseInt(row.id) || 0) % tones.length];
                                return '<div class="d-flex gap-2 align-items-center"><div class="cl-av ' + tone + '">' + esc(initials) + '</div><div>'
                                    + '<a href="' + GLOBAL_FN.buildUrl('customers/' + row.id) + '" class="fw-bold text-dark text-decoration-none d-block">' + esc(row.name_en) + '</a>'
                                    + '<div class="cl-sub">' + (row.name_ar && row.name_ar !== row.name_en ? '<span dir="rtl">' + esc(row.name_ar) + '</span>' : '') + '<span class="cl-code">' + esc(row.row_no) + '</span></div></div></div>';
                            }
                        },
                        {
                            // contact person, phone, email
                            data: 'contact_person', render: function (data, type, row) {
                                const esc = CUSTOMER.list.esc;
                                return '<div class="fw-medium">' + (data ? esc(data) : '<span class="text-muted">—</span>') + '</div>'
                                    + (row.phone ? '<div class="cl-sub"><i class="bi bi-telephone me-1"></i>' + esc(row.phone) + '</div>' : '')
                                    + (row.email ? '<div class="cl-sub"><i class="bi bi-envelope me-1"></i>' + esc(row.email) + '</div>' : '');
                            }
                        },
                        {
                            // location and currency share one column
                            data: 'country', render: function (data, type, row) {
                                const esc = CUSTOMER.list.esc;
                                return '<div>' + esc((row.city_en ? (row.city_en + ', ') : '') + (row.country ?? '')) + '</div>'
                                    + (row.currency ? '<span class="cl-badge bg-light text-secondary border">' + esc(row.currency) + '</span>' : '');
                            }
                        },
                        {
                            // registered badge and VAT number
                            data: 'vat_number', render: function (data, type, row) {
                                const esc = CUSTOMER.list.esc;
                                return (row.is_registered
                                    ? '<span class="cl-badge bg-success-subtle text-success">' + trans('Registered') + '</span>'
                                    : '<span class="cl-badge bg-light text-secondary border">' + trans('Un-registered') + '</span>')
                                    + '<div class="cl-sub mt-1 font-monospace">' + (row.vat_number ? esc(row.vat_number) : '—') + '</div>';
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
                                // click the amount: the unpaid invoices behind it open in the side drawer
                                return '<div><a href="#" class="cl-money text-decoration-none cust-due-link ' + (overdueCount > 0 ? 'text-danger' : 'text-dark') + '" data-id="' + row.id + '" title="' + trans('Show the unpaid invoices') + '">' + amountFormat(due) + '</a></div><div class="mt-1">' + badges + '</div>';
                            }
                        },
                        {
                            // Unused amount = advance + customer credit: what the customer is owed back / can use on other invoices
                            data: 'credit_amount', class: 'cl-hl text-end', render: function (data, type, row) {
                                const v = (parseFloat(row.advance_amount) || 0) + (parseFloat(row.credit_amount) || 0) + (parseFloat(row.advance_held) || 0);
                                return v > 0.004
                                    ? '<a href="#" class="cl-money text-success text-decoration-none cust-unused-link" data-id="' + row.id + '" title="' + trans('Show the detail') + '">' + amountFormat(v) + '</a>'
                                    : '<div class="text-muted">—</div>';
                            }
                        },
                        {
                            data: 'salesperson.name', defaultContent: '', render: function (data, type, row) {
                                return '<div>' + (data ? CUSTOMER.list.esc(data) : '<span class="text-muted">—</span>') + '</div><div class="cl-sub">' + (row.created_at ?? '') + '</div>';
                            }
                        },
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
                        CUSTOMER.form.open();
                        webDataTable.actions.menu();
                        CUSTOMER.list.bindFilter();
                    }
                });

                $('#customSearch').on('keyup input', window.debounceSearch(function () {
                    table.search(this.value).draw();
                }));
                // Assuming webDataTable object is defined elsewhere
                webDataTable.loader(table);
                webDataTable.search(table);
                //webDataTable.actions.menu();
            } catch (e) {
                console.error("DataTables Initialization Error:", e);
                // Gracefully degrade the table to a basic HTML table if the plugin fails.
            }
        },
        // Tiles above the list: totals come with every data response
        setSummary(json) {
            const sm = json.summary || {};
            // the currency goes in the label (a long amount then fits on one line of the small card)
            ['#sumReceivable', '#sumOverdue', '#sumUnused'].forEach(function (id) {
                const $l = $(id).closest('.cl-body').find('.cl-lbl');
                if (!$l.data('base')) $l.data('base', $l.text());
                const isOverdue = id === '#sumOverdue';
                // left: the title; right end: how many (overdue card) and the currency
                const left = $l.data('base') + (isOverdue ? ' ' + trans('customers') : '');
                const count = isOverdue && sm.overdue_customers ? ' <b class="cl-chip">' + sm.overdue_customers + '</b>' : '';
                // the count sits next to the word it counts; only the currency goes to the right end
                $l.html('<span>' + $('<span>').text(left).html() + count + '</span><span class="cl-r">' + (sm.currency ? '<span>' + $('<span>').text(sm.currency).html() + '</span>' : '') + '</span>');
            });
            $('#sumActive').text((json.statusCounts && json.statusCounts.CONFIRMED) || 0);
            $('#sumReceivable').text(amountFormat(sm.receivable || 0));
            $('#sumOverdue').text(amountFormat(sm.overdue || 0));
            $('#sumUnused').text(amountFormat(sm.unused || 0));
        },
        // Side drawer for the amounts of the list: Due (unpaid invoices) and Unused Amount (advance + customer credit)
        sideDrawer(title, subtitle, html) {
            $('#customerDrawerLabel').html(title + (subtitle ? '<div class="small text-muted fw-normal">' + subtitle + '</div>' : ''));
            $('#customerOverview').html(html);
            bootstrap.Offcanvas.getOrCreateInstance(document.getElementById('customerDrawer')).show();
        },
        loadingHtml() { return '<div class="text-center py-5 text-muted"><div class="spinner-border spinner-border-sm me-2"></div> ' + trans('Loading...') + '</div>'; },
        esc(v) { return $('<div>').text(v == null ? '' : v).html(); },
        showDue(id) {
            const L = CUSTOMER.list, money = (n, cur) => amountFormat(n) + (cur ? ' <small class="text-muted">' + L.esc(cur) + '</small>' : '');
            L.sideDrawer(trans('Due Amount'), '', L.loadingHtml());
            $.get(GLOBAL_FN.buildUrl('customer/' + id + '/due-detail'), function (d) {
                let rows = d.invoices.map(function (i) {
                    const late = i.overdue_days > 0
                        ? '<span class="badge bg-danger-subtle text-danger-emphasis">' + i.overdue_days + ' days overdue</span>'
                        : '<span class="badge bg-success-subtle text-success-emphasis">' + trans('On time') + '</span>';
                    return '<tr><td class="fw-semibold">' + L.esc(i.row_no) + '<div class="small text-muted">' + L.esc(i.job_no || '') + '</div></td>'
                        + '<td>' + L.esc(i.invoice_date) + '</td><td>' + L.esc(i.due_at) + '<div>' + late + '</div></td>'
                        + '<td class="text-end">' + amountFormat(i.total) + '</td><td class="text-end text-success">' + amountFormat(i.paid) + '</td>'
                        + '<td class="text-end fw-bold text-danger">' + amountFormat(i.balance) + '</td></tr>';
                }).join('') || '<tr><td colspan="6" class="text-center text-muted py-4">' + trans('Nothing is due.') + '</td></tr>';
                const html = '<div class="row g-2 text-center mb-3">'
                    + '<div class="col-6"><div class="small text-muted text-uppercase">' + trans('Total due') + '</div><div class="fw-bold fs-4 text-danger">' + amountFormat(d.total_due) + '</div></div>'
                    + '<div class="col-6"><div class="small text-muted text-uppercase">' + trans('Overdue invoices') + '</div><div class="fw-bold fs-4">' + d.overdue + '</div></div></div>'
                    + '<div class="table-responsive"><table class="table table-sm table-bordered align-middle"><thead class="table-light"><tr>'
                    + '<th>' + trans('Invoice') + '</th><th>' + trans('Date') + '</th><th>' + trans('Due date') + '</th><th class="text-end">' + trans('Total') + '</th><th class="text-end">' + trans('Paid') + '</th><th class="text-end">' + trans('Balance') + '</th></tr></thead><tbody>' + rows + '</tbody></table></div>';
                L.sideDrawer(trans('Due Amount'), L.esc(d.customer) + ' · ' + L.esc(d.code), html);
            }).fail(function () { $('#customerOverview').html('<div class="alert alert-danger">' + trans('Failed to load.') + '</div>'); });
        },
        showUnused(id) {
            const L = CUSTOMER.list;
            L.sideDrawer(trans('Unused Amount'), '', L.loadingHtml());
            $.get(GLOBAL_FN.buildUrl('customer/' + id + '/unused-detail'), function (d) {
                let rows = d.invoices.map(function (i) {
                    const notes = i.credit_notes.map(function (n) { return '<div class="small">' + L.esc(n.row_no) + ' · ' + amountFormat(n.amount) + (n.reason ? ' <span class="text-muted">(' + L.esc(n.reason) + ')</span>' : '') + '</div>'; }).join('');
                    return '<tr><td class="fw-semibold">' + L.esc(i.row_no) + '<div class="small text-muted">' + L.esc(i.currency) + '</div></td>'
                        + '<td class="text-end">' + amountFormat(i.total) + '</td><td class="text-end">' + amountFormat(i.settled) + '</td>'
                        + '<td>' + (notes || '<span class="text-muted small">' + trans('cash beyond the invoice') + '</span>') + '</td>'
                        + '<td class="text-end text-info">' + amountFormat(i.credit) + '</td><td class="text-end text-info">' + amountFormat(i.advance) + '</td>'
                        + '<td class="text-end fw-bold">' + amountFormat(i.unused) + '</td></tr>';
                }).join('') || '<tr><td colspan="7" class="text-center text-muted py-4">' + trans('No unused amount.') + '</td></tr>';
                const used = d.used.length ? '<h6 class="mt-4">' + trans('Already used on collections') + '</h6><div class="table-responsive"><table class="table table-sm table-bordered align-middle"><thead class="table-light"><tr>'
                    + '<th>' + trans('Collection') + '</th><th>' + trans('Taken from') + '</th><th>' + trans('Applied to') + '</th><th class="text-end">' + trans('Amount') + '</th></tr></thead><tbody>'
                    + d.used.map(function (u) { return '<tr><td>' + L.esc(u.collection_no) + '</td><td>' + L.esc(u.from) + '</td><td>' + L.esc(u.to) + '</td><td class="text-end">' + amountFormat(u.amount) + '</td></tr>'; }).join('')
                    + '<tr class="table-light"><td colspan="3" class="text-end"><strong>' + trans('Total used') + '</strong></td><td class="text-end fw-bold">' + amountFormat(d.used_total) + '</td></tr></tbody></table></div>' : '';
                const html = '<div class="row g-2 text-center mb-3">'
                    + '<div class="col-4"><div class="small text-muted text-uppercase">' + trans('Unused') + '</div><div class="fw-bold fs-4">' + amountFormat(d.total) + '</div></div>'
                    + '<div class="col-4"><div class="small text-muted text-uppercase">' + trans('Customer credit') + '</div><div class="fw-bold fs-4 text-info">' + amountFormat(d.credit) + '</div></div>'
                    + '<div class="col-4"><div class="small text-muted text-uppercase">' + trans('Advance') + '</div><div class="fw-bold fs-4 text-info">' + amountFormat(d.advance) + '</div></div></div>'
                    + '<div class="alert alert-info small py-2">' + trans('The customer paid / was credited more than these invoices were worth. Use it by choosing Credit Applied on another invoice when you record a collection, or refund it.') + '</div>'
                    + '<div class="table-responsive"><table class="table table-sm table-bordered align-middle"><thead class="table-light"><tr>'
                    + '<th>' + trans('Invoice') + '</th><th class="text-end">' + trans('Invoice total') + '</th><th class="text-end">' + trans('Settled') + '</th><th>' + trans('Credit notes') + '</th><th class="text-end">' + trans('Credit') + '</th><th class="text-end">' + trans('Advance') + '</th><th class="text-end">' + trans('Unused') + '</th></tr></thead><tbody>' + rows + '</tbody></table></div>' + used;
                L.sideDrawer(trans('Unused Amount'), L.esc(d.customer) + ' · ' + L.esc(d.code), html);
            }).fail(function () { $('#customerOverview').html('<div class="alert alert-danger">' + trans('Failed to load.') + '</div>'); });
        },
        extraActions(row) {
            CUSTOMER.list.actions.statusChange(row);
            CUSTOMER.list.actions.view(row);
            CUSTOMER.list.actions.email(row);
            CUSTOMER.list.actions.statement(row);
            CUSTOMER.list.actions.search(row);
            $('#row_delete').off().on('click', function () {
                deleteRecord(GLOBAL_FN.buildUrl('customer/' + row.attr('data-id')), function () { CUSTOMER.list.load(); });
            });
        },
        actions: {
            statusChange(row) {
                $('#row_pending,#row_confirm,#row_blocked,#row_rejected').off().on('click', function () {
                    //GLOBAL_FN.ajaxData.sendData(GLOBAL_FN.buildUrl('customer/' + row.attr('data-id') + '/status/' + $(this).attr('data-value')),'datatable',{})
                    let fd = new FormData();
                    changeCustomerStatus(GLOBAL_FN.buildUrl('customer/' + row.attr('data-id') + '/status/' + $(this).attr('data-value')), {
                        method: 'POST',
                        data: fd,
                        callBack: 'datatable'
                    }, $(this).attr('data-value'));
                })
            },
            view(row) {
                $('#row_view').off().on('click', function () {
                    window.location.href = GLOBAL_FN.buildUrl('customers/' + row.attr('data-id'));
                });
            },
            email(row) {
                $('#row_email').off().on('click', function () {
                    let drawer = new bootstrap.Offcanvas(document.getElementById('sendEmailDrawer'));
                    drawer.show();
                });
            },
            statement(row) {
                $('#row_statement').off().on('click', function () {
                    window.location.href = GLOBAL_FN.buildUrl('customer/statement', {customer: row.attr('data-id')});
                });
            },
            search(row) {
                $('#row_search').off().on('click', function () {
                    window.location.href = GLOBAL_FN.buildUrl('invoice/customer', {customer: row.attr('data-id')});
                });
            }
        }
    },
    form: {
        open() {
            $('#new').off().on('click', function () {
                let dataTableData = $('#dataTable');
                let modelSize = dataTableData.data('model-size');
                let minHeight = dataTableData.data('min-height');
                webModal.openGlobalModal({
                    title: trans('Add Customer'),
                    url: GLOBAL_FN.buildUrl('customer/create'),
                    content: null,
                    size: modelSize || 'xl',
                    scroll: false,
                    //callBack: CUSTOMER.form.openCallback,
                    minHeight: minHeight || null,
                });
            })
        },
        openCallback() {
            const mandatoryFields = [
                'cr_number',
                'vat_number',
                'address1_en',
                'city_en',
                'building_number',
                'plot_no',
                'postal_code'
            ];

            const toggleField = (fieldId, isRequired) => {
                const $field = $(`#${fieldId}`);

                // 1. Set/Remove the required attribute
                $field.prop('required', isRequired);
                if (isRequired) {
                    $field.closest('div.form-group').find('label').addClass('required');
                } else {
                    $field.closest('div.form-group').find('label').removeClass('required');
                }

                // 2. Set/Remove the disabled property
                $('#cr_number').prop('disabled', !isRequired);
                $('#vat_number').prop('disabled', !isRequired);

                // 3. Clear the value if the field is disabled (unregistered)
                // The number is kept in data-old-value so switching back to Registered brings it back.
                if (fieldId == 'cr_number' || fieldId == 'vat_number') {
                    if (!isRequired) {
                        if ($field.val()) $field.attr('data-old-value', $field.val());
                        $field.val('');
                    } else if (!$field.val() && $field.attr('data-old-value')) {
                        $field.val($field.attr('data-old-value'));
                    }
                }

                // 4. Optional: If you use the ARIA attribute for enhanced accessibility
                $field.attr('aria-required', isRequired);

                // 5. Update the label's class to show the required star (if your CSS relies on it)
                // This is optional if your required styling is tied to the input[required] attribute.
                const $label = $field.closest('.form-group').find('.is-invalid');
                const $errorTooltip = $field.closest('.form-group').find('.error-tooltip-top');
                if ($label.length) {
                    $label.removeClass('is-invalid', isRequired);
                    $errorTooltip.remove();
                }
            };

            // Set initial state and listen for changes
            $('input[name="business_type"]').on('change', function () {
                const isRegistered = ($(this).val() === 'registered');

                // Loop through all conditionally mandatory fields
                mandatoryFields.forEach(fieldId => {
                    toggleField(fieldId, isRegistered);
                });

            })/*.trigger('change')*/; // Trigger change on load to set the initial state

            const isRegisteredCheck = $('input[name="business_type"]:checked').val() === 'registered';
            //console.log(isRegisteredCheck);
            mandatoryFields.forEach(fieldId => {
                toggleField(fieldId, isRegisteredCheck);
            });

            CUSTOMER.form.documents.addRow();
            CUSTOMER.form.documents.checkSize();
            CUSTOMER.form.documents.removeRow();
            CUSTOMER.form.documents.removeExisting();
        },
        documents: {
            addRow() {
                $('#documentTable').off('click', '.add-document-row').on('click', '.add-document-row', function () {
                    let $tbody = $(this).closest('tbody');
                    let $newRow = $tbody.find('tr:first').clone();

                    // Clear values in cloned row (file inputs included)
                    $newRow.find('input').val('');

                    $tbody.append($newRow);
                });
            },
            // a file over 2 MB is refused by the server, so say so as soon as it is picked
            checkSize() {
                $('#documentTable').off('change', 'input[type=file]').on('change', 'input[type=file]', function () {
                    const f = this.files && this.files[0];
                    if (f && f.size > 2 * 1024 * 1024) {
                        this.value = '';
                        toastr.error(trans('Each attachment must be 2 MB or less.'));
                    }
                });
            },
            removeRow() {
                $('#documentTable').off('click', '.remove-row').on('click', '.remove-row', function () {
                    let $tbody = $(this).closest('tbody');
                    const $tr = $(this).closest('tr');
                    if ($tbody.find('tr').length > 1) {
                        $tr.remove();
                    } else {
                        $tr.find('input').val('');
                    }
                });
            },
            removeExisting() {
                $('#existingDocumentList').off('click', '.remove-existing-document').on('click', '.remove-existing-document', function () {
                    if (!confirm('Delete this document?')) {
                        return;
                    }

                    const $li = $(this).closest('li');
                    const documentId = $(this).attr('data-id');

                    $.ajax({
                        url: GLOBAL_FN.buildUrl('customer/document/' + documentId + '/delete'),
                        type: 'POST',
                        success: function () {
                            $li.remove();
                        },
                        error: function (xhr) {
                            let message = (xhr.responseJSON && xhr.responseJSON.message) || 'Could not delete this document.';
                            alert(message);
                        }
                    });
                });
            }
        },
        quick: {
            open() {
                let dataTableData = $('#dataTable');
                let modelSize = dataTableData.data('model-size');
                webModal.quickModal.open({
                    title: trans('Add Quick Customer'),
                    url: GLOBAL_FN.buildUrl('customer/create/quick'),
                    content: null,
                    size: modelSize,
                    callBack: null,
                    module: 'CUSTOMER'
                });
            },
            after: {
                save(data) {
                    let ts = document.querySelector('#customer').tomselect;

                    // If TomSelect already exists → add dynamically
                    if (ts) {
                        ts.addOption({
                            value: data.id,
                            text: data.name,
                            subtext: data.code
                        });
                        ts.addItem(data.id); // select it
                    } else {
                        // If not initialized yet
                        $('#customer').prepend(
                            `<option value="${data.id}" data-subtext="${data.code}" selected>${data.name}</option>`
                        );
                    }
                }
            }
        }
    },
}


// amounts on the customer list: click Due / Unused to see what is behind them
$(document).off('click.custAmounts').on('click.custAmounts', '.cust-due-link, .cust-unused-link', function (e) {
    e.preventDefault();
    e.stopPropagation();
    const id = $(this).data('id');
    if ($(this).hasClass('cust-due-link')) CUSTOMER.list.showDue(id); else CUSTOMER.list.showUnused(id);
});
