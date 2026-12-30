ENQUIRY = {
    title: trans('Enquiry'),
    baseUrl: 'sales/enquiry',
    actionUrl: 'sales/enquiry',
    load() {
        ENQUIRY.form.open();
        ENQUIRY.filter.load();
        datepicker();
    },
    filter: {
        load: function () {
            ENQUIRY.filter.filterBox();
            ENQUIRY.filter.shipmentMode();
            ENQUIRY.filter.polPodLoad();
        },
        filterBox: function () {
            $('#apply-filter').off().on({
                click: function () {
                    ENQUIRY.list.dataTable();
                    FILTER.filteredColumn();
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
        },
        shipmentMode() {
            $('input[name=shipment_mode]').off().on('change', function () {

                let shipmentSelect = $('.pol-pod-select');
                if ($(this).hasClass('sync-sea')) {
                    shipmentSelect.find('.sync-sea').prop('checked', true);
                    shipmentSelect.find('.sync-air').prop('checked', false);
                } else if ($(this).hasClass('sync-air')) {
                    shipmentSelect.find('.sync-sea').prop('checked', false);
                    shipmentSelect.find('.sync-air').prop('checked', true);
                }

                let filterPol = document.querySelector('#filter-pol');
                let filterPod = document.querySelector('#filter-pod');

                filterPol.tomselect.destroy();
                filterPod.tomselect.destroy();

                ENQUIRY.filter.polPodLoad();
            })
        },
        polPodLoad(preLoad = null) {
            initTomSelectSearch('#filter-pol', 'sea', 100, preLoad);
            initTomSelectSearch('#filter-pod', 'sea', 100, preLoad);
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
        iframe.src = '/' + ENQUIRY.baseUrl + '/' + printId + '/print';
    },
    downloadPDF(printId) {
        fetch('/' + ENQUIRY.baseUrl + '/' + printId + '/print')
            .then(res => res.text())
            .then(html => {
                const container = document.createElement('div');
                //container.style.display = 'none';
                container.id = 'html-pdf';
                container.className = 'px-4';
                container.innerHTML = html;
                console.log(container);
                //document.body.appendChild(container);
                const opt = {
                    margin: 0.2,
                    filename: `enquiry-${printId}.pdf`,
                };
                html2pdf().set(opt).from(container).save().finally(() => {
                    //document.body.removeChild(container);
                });
            });
    },
    list: {
        load(activeTab) {
            ENQUIRY.list.dataTable(activeTab);
        },
        openDrawer(enquiryId, enquiryNo, tab) {
            // Update drawer subtitle
            $('#drawerSubtitle').text(enquiryNo || '');

            // Show drawer
            let drawer = bootstrap.Offcanvas.getOrCreateInstance(document.getElementById('moduleDrawer'));
            drawer.show();
            bootstrap.Tab.getOrCreateInstance(document.getElementById('enquiry-general-tab')).show();
            ENQUIRY.list.loadDrawerActions(enquiryId);

            // Load content
            $('#moduleOverview').html('<div class="text-center py-5 text-muted"><div class="spinner-border spinner-border-sm me-2" role="status"></div> ' + trans('Loading...') + '</div>');
            $.get('/sales/enquiry/' + enquiryId + '/overview-drawer', function (data) {
                $('#moduleOverview').html(data);
                if (tab === 'rates') bootstrap.Tab.getOrCreateInstance(document.getElementById('enquiry-rates-tab')).show();
                if (tab === 'emails') bootstrap.Tab.getOrCreateInstance(document.getElementById('enquiry-emails-tab')).show();
            }).fail(function () {
                $('#moduleOverview').html('<div class="alert alert-danger m-3">' + trans('Failed to load enquiry details.') + '</div>');
            });
        },
        // Next-step buttons in the drawer header — the same actions the row menu offers:
        // pending → Mark as Confirmed / Cancelled, confirmed → Convert to Quotation, and Print always.
        loadDrawerActions(id) {
            const defs = {
                // one dark main action (the next step), a quiet Cancel, a Print icon; each has a hover hint saying what it does
                row_confirmed: {cls: 'enq-da-main', icon: 'bi-check-circle', label: trans('Confirm Enquiry'), hint: trans('Accept this enquiry. Then you can convert it to a quotation.'), msg: 'Are you sure you want to mark this enquiry as Confirmed?'},
                row_quotation: {cls: 'enq-da-main', icon: 'bi-arrow-repeat', label: trans('Convert to Quotation'), hint: trans('Create a quotation from this enquiry.')},
                row_rejected: {cls: 'enq-da-quiet', icon: 'bi-x-circle', label: trans('Cancel Enquiry'), hint: trans('Reject and close this enquiry.'), msg: 'Are you sure you want to cancel this enquiry?'},
            };
            const $box = $('#drawerActions').empty();
            $.get('/sales/enquiry/' + id + '/actions', function (items) {
                const flat = [];
                items.forEach(i => { if (i.items) i.items.forEach(s => flat.push(s)); else flat.push(i); });
                ['row_confirmed', 'row_quotation', 'row_rejected'].forEach(key => {
                    const a = flat.find(x => x.id === key);
                    if (!a) return;
                    const d = defs[key];
                    $box.append('<button type="button" class="enq-da ' + d.cls + ' drawer-action" title="' + d.hint + '" data-id="' + id + '" data-action="' + key + '" data-value="' + (a['data-value'] ?? '') + '"><i class="bi ' + d.icon + ' me-1"></i>' + d.label + '</button>');
                });
                $box.append('<button type="button" class="enq-da enq-da-icon drawer-print" title="' + trans('Print this enquiry') + '" aria-label="' + trans('Print') + '" data-id="' + id + '"><i class="bi bi-printer"></i></button>');
            });
            $('#moduleDrawer').off('click.enqActions')
                .on('click.enqActions', '.drawer-print', function () { ENQUIRY.printPreview($(this).data('id')); })
                .on('click.enqActions', '.drawer-action', function () {
                    const id = $(this).data('id'), action = $(this).data('action');
                    if (action === 'row_quotation') { ENQUIRY.convertToQuotation(id); return; }
                    if (action === 'row_rejected') { ENQUIRY.list.cancel(id, $(this).data('value'), true); return; }
                    ENQUIRY.list.changeStatus(id, $(this).data('value'), defs[action].msg, true);
                });
        },
        /** Cancelling an enquiry is a lost deal: ask why (CRM lost reason). */
        cancel(id, value, fromDrawer = false) {
            CRM.lost({
                url: GLOBAL_FN.buildUrl('sales/enquiry/' + id + '/status/' + value),
                title: trans('Cancel enquiry'),
                button: trans('Cancel enquiry'),
                onDone: function () {
                    $('#dataTable').DataTable().ajax.reload(null, false);
                    const dr = fromDrawer ? bootstrap.Offcanvas.getInstance(document.getElementById('moduleDrawer')) : null;
                    if (dr) dr.hide();
                }
            });
        },
        changeStatus(id, value, message, fromDrawer = false) {
            changeCustomerStatus(GLOBAL_FN.buildUrl('sales/enquiry/' + id + '/status/' + value), {
                method: 'POST',
                data: new FormData(),
                confirmMessage: message ? trans(message) : undefined,
                callBack: fromDrawer ? function () {
                    $('#dataTable').DataTable().ajax.reload(null, false);
                    const dr = bootstrap.Offcanvas.getInstance(document.getElementById('moduleDrawer'));
                    if (dr) dr.hide();
                } : 'datatable'
            }, String(value));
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
                order: [],   // newest first, as the server sorts
                ajax: {
                    url: GLOBAL_FN.buildUrl('sales/enquiry/data'),
                    type: 'POST',
                    data: function (d) {
                        // Add tab parameter
                        d.tab = activeTab;
                        d.filterData = ENQUIRY.filter.default();
                    },
                    dataSrc: function (json) {
                        // Remove loader rows when data arrives
                        $('#dataTable tbody').find('.loading-row').remove();
                        GLOBAL_FN.setStatusCounts(json.statusCounts);
                        return json.data;
                    }
                },
                columnDefs: [
                    {targets: '_all', orderable: false},
                    {targets: [1, 2, 3, 4, 5, 6, 7, 8], searchable: false},
                ],
                columns: [
                    {
                        // number, customer reference, linked quotation and how it travels
                        data: 'row_no', class: 'ps-3 hide-tooltip fav-index',
                        render: function (data, type, row) {
                            const esc = v => $('<div>').text(v == null ? '' : v).html();
                            let html = `<span class="fw-semibold text-primary enquiry-no-link" style="cursor:pointer;">${esc(data)}</span>`;
                            // made by Auto Mail Detect from an email, not typed in
                            if (Number(row.is_auto) === 1) html += ` <span class="enq-auto" title="${esc(trans('Created automatically from an email'))}"><i class="bi bi-robot me-1"></i>${esc(trans('Auto'))}</span>`;
                            if (row.reference_no) html += `<div class="enq-sub">${esc(trans('Ref'))}: ${esc(row.reference_no)}</div>`;
                            if (row.linked_quotation_no) html += `<div class="enq-sub">${esc(trans('Quote'))}: ${esc(row.linked_quotation_no)}</div>`;
                            // agent rates read from emails and not confirmed yet: the row is highlighted, the badge opens the Carrier rates tab
                            if (Number(row.pending_rates) > 0) html += `<div class="mt-1"><span class="enq-newrate" role="button" tabindex="0" title="${esc(trans('Review the agent rates'))}"><i class="bi bi-envelope-paper me-1"></i>${esc(row.pending_rates)} ${esc(trans(Number(row.pending_rates) === 1 ? 'new agent rate' : 'new agent rates'))}</span></div>`;
                            const mode = String(row.shipment_mode || '').toLowerCase();
                            const modeTone = mode === 'air' ? 'bg-info-subtle text-info-emphasis' : 'bg-primary-subtle text-primary';
                            html += '<div class="mt-1">' + (mode ? `<span class="enq-mode ${modeTone}">${esc(mode.toUpperCase())}</span> ` : '')
                                + (row.shipment_category ? `<span class="enq-mode bg-light border text-secondary">${esc(String(row.shipment_category).toUpperCase())}</span>` : '') + '</div>';
                            return html;
                        }
                    },
                    {
                        // customer or prospect: name, code and which one it is
                        data: 'name', render: function (data, type, row) {
                            const esc = v => $('<div>').text(v == null ? '' : v).html();
                            const kind = row.name.type === 'prospect'
                                ? '<span class="enq-badge bg-light text-secondary border">' + esc(trans('Prospect')) + '</span>'
                                : '<span class="enq-badge bg-info-subtle text-info-emphasis">' + esc(trans('Customer')) + '</span>';
                            return '<div class="fw-semibold">' + esc(row.name.name) + '</div><div class="enq-sub">' + esc(row.name.row_no) + ' ' + kind + '</div>';
                        }
                    },
                    {
                        data: 'contact', render: function (data, type, row) {
                            const esc = v => $('<div>').text(v == null ? '' : v).html();
                            const c = row.contact || {};
                            return (c.person ? '<div>' + esc(c.person) + '</div>' : '')
                                + '<div class="enq-sub text-truncate" style="max-width:210px" title="' + esc(c.email).replace(/"/g, '&quot;') + '">' + esc(c.email || '—') + '</div>'
                                + '<div class="enq-sub">' + esc(c.phone || '—') + '</div>';
                        }
                    },
                    {
                        // origin to destination (city when the email only named a place), ports and incoterm
                        data: 'pol', class: 'enq-hl', render: function (data, type, row) {
                            const esc = v => $('<div>').text(v == null ? '' : v).html();
                            const nice = p => String(p || '').replace(/^[A-Z0-9]{5}\s*-\s*/, '');
                            const code = p => { const m = String(p || '').match(/^([A-Z0-9]{5})\b/); return m ? m[1] : ''; };
                            const from = row.pol ? esc(nice(row.pol)) : (row.origin_city ? '<span class="text-muted fw-normal">' + esc(row.origin_city) + '</span>' : '<span class="text-muted fw-normal">—</span>');
                            const to = row.pod ? esc(nice(row.pod)) : (row.destination_city ? '<span class="text-muted fw-normal">' + esc(row.destination_city) + '</span>' : '<span class="text-muted fw-normal">—</span>');
                            const codes = [code(row.pol), code(row.pod)];
                            return '<div class="enq-route">' + from + '<span class="enq-arrow">&rarr;</span>' + to + '</div>'
                                + (codes[0] || codes[1] ? '<div class="enq-sub">' + esc(codes[0] || '?') + ' &rarr; ' + esc(codes[1] || '?') + '</div>' : '')
                                + (row.incoterm ? '<div class="enq-sub">' + esc(trans('Incoterm')) + ' ' + esc(row.incoterm) + '</div>' : '');
                        }
                    },
                    {
                        // what is moved: weight, volume, commodity, department
                        data: 'weight', class: 'enq-hl', render: function (data, type, row) {
                            const esc = v => $('<div>').text(v == null ? '' : v).html();
                            const parts = [];
                            if (row.weight) parts.push(esc(trans('Weight')) + ' ' + esc(row.weight) + ' kg');
                            if (row.volume) parts.push(esc(trans('Volume')) + ' ' + esc(row.volume) + ' m³');
                            const dept = row.activity && row.activity.name ? '<div>' + esc(row.activity.name) + '</div>' : '';
                            if (!parts.length && !row.commodity && !dept) return '<span class="text-muted">—</span>';
                            return dept + (parts.length ? '<div class="enq-sub">' + parts.join(' · ') + '</div>' : '')
                                + (row.commodity ? '<div class="enq-sub">' + esc(row.commodity) + '</div>' : '');
                        }
                    },
                    {
                        // pickup and expiry, with how long is left
                        data: 'pickup_fmt', class: 'enq-hl', render: function (data, type, row) {
                            const esc = v => $('<div>').text(v == null ? '' : v).html();
                            if (!row.pickup_fmt && !row.expiry_fmt) return '<span class="text-muted">' + esc(trans('Not set')) + '</span>';
                            let badge = '';
                            if (row.expiry_in !== null && row.expiry_in !== undefined && [1, 2, 3].includes(row.status_code)) {
                                const n = +row.expiry_in;
                                badge = n < 0 ? '<span class="enq-badge bg-danger text-white">' + esc(trans('Expired')) + '</span>'
                                    : (n <= 3 ? '<span class="enq-badge bg-danger-subtle text-danger">' + esc(trans('Expires in :n days').replace(':n', n)) + '</span>'
                                        : '<span class="enq-badge bg-success-subtle text-success">' + esc(trans(':n days left').replace(':n', n)) + '</span>');
                            }
                            return (row.pickup_fmt ? '<div>' + esc(trans('Pickup')) + ' ' + esc(row.pickup_fmt) + '</div>' : '')
                                + (row.expiry_fmt ? '<div class="enq-sub">' + esc(trans('Expires')) + ' ' + esc(row.expiry_fmt) + '</div>' : '') + badge;
                        }
                    },
                    {
                        // where it stands and what is next
                        data: 'status', render: function (data, type, row) {
                            const esc = v => $('<div>').text(v == null ? '' : v).html();
                            const tone = {1: 'bg-warning-subtle text-warning-emphasis', 2: 'bg-success-subtle text-success', 3: 'bg-info-subtle text-info-emphasis', 4: 'bg-danger-subtle text-danger', 5: 'bg-primary-subtle text-primary'}[row.status_code] || 'bg-light text-secondary border';
                            const label = {1: 'Waiting', 2: 'Confirmed', 3: 'For Quotation', 4: 'Cancelled', 5: 'Quoted'}[row.status_code] || 'Unknown';
                            let note = '';
                            if (row.linked_quotation_no) note = esc(row.linked_quotation_no) + ' ' + esc(trans('sent'));
                            else if ([1, 2, 3].includes(row.status_code)) note = esc(trans('No quotation yet'));
                            const gaps = (row.missing || []);
                            return '<span class="enq-badge ' + tone + '">' + esc(trans(label)) + '</span>'
                                + (note ? '<div class="enq-sub mt-1">' + note + '</div>' : '')
                                + (gaps.length && [1, 2, 3].includes(row.status_code) ? '<div class="enq-sub">' + esc(trans('Missing')) + ': ' + esc(gaps.join(', ')) + '</div>' : '')
                                + (row.follow_up_overdue ? '<div class="enq-sub text-danger">' + esc(trans('Follow-up overdue')) + '</div>' : '');
                        }
                    },
                    {
                        data: 'salesperson_name', render: function (data, type, row) {
                            const esc = v => $('<div>').text(v == null ? '' : v).html();
                            const days = parseInt(row.age_days) || 0;
                            return '<div>' + (data ? esc(data) : '<span class="text-muted">—</span>') + '</div>'
                                + '<div class="enq-sub">' + esc(row.created_at) + ' · ' + esc(days === 0 ? trans('Today') : trans(':n days ago').replace(':n', days)) + '</div>';
                        }
                    },
                    // the row menu (View, status changes, email ...)
                    GLOBAL_FN.dataTable.optionButton()
                ],
                language: {
                    search: "" // removes "Search:" label
                },
                deferLoading: 0,

                initComplete: function () {
                    ENQUIRY.form.open();
                    webDataTable.actions.menu();
                    // a link from the CRM pipeline / follow-ups (?open=<id>) opens that record's drawer once
                    const params = new URLSearchParams(window.location.search);
                    const openId = params.get('open');
                    if (openId && /^\d+$/.test(openId)) {
                        history.replaceState(null, '', window.location.pathname);
                        ENQUIRY.list.openDrawer(openId, '', params.get('tab'));
                    }
                    // "New Enquiry" on a pipeline lead (?new_for=<prospect no>): the new enquiry form with that prospect picked
                    const newFor = params.get('new_for');
                    if (newFor) {
                        history.replaceState(null, '', window.location.pathname);
                        webModal.openGlobalModal({
                            title: trans('Add Enquiry'), url: GLOBAL_FN.buildUrl('sales/enquiry/create'), content: null, size: 'md', scroll: false,
                            callBack: function () {
                                setTimeout(function () {
                                    const sel = document.getElementById('prospect');
                                    const opt = sel && [...sel.options].find(o => o.dataset.subtext === newFor);
                                    if (opt && sel.tomselect) sel.tomselect.setValue(opt.value);
                                    else if (opt) $(sel).val(opt.value).trigger('change');
                                }, 300);
                            }
                        });
                    }
                }
            });
            $('#customSearch').on('keyup input', window.debounceSearch(function () {
                table.search(this.value).draw();
            }));
            $('#dataTable_filter').closest('div.row').remove();
            webDataTable.loader(table);
            webDataTable.search(table);
            //webDataTable.actions.menu();

            // Clicking the enquiry number itself also opens the details drawer,
            // same as the "View" row action.
            $('#dataTable tbody').off('click.newrate keydown.newrate', '.enq-newrate').on('click.newrate keydown.newrate', '.enq-newrate', function (e) {
                if (e.type === 'keydown' && e.key !== 'Enter' && e.key !== ' ') return;
                e.preventDefault(); e.stopPropagation();
                const $row = $(this).closest('tr');
                ENQUIRY.list.openDrawer($row.attr('data-id'), $row.attr('data-name'), 'rates');
            });
            $('#dataTable tbody').off('click', '.enquiry-no-link').on('click', '.enquiry-no-link', function (e) {
                e.preventDefault();
                e.stopPropagation();
                let $row = $(this).closest('tr');
                ENQUIRY.list.openDrawer($row.attr('data-id'), $row.attr('data-name'));
            });
        },
        extraActions(row) {
            ENQUIRY.list.actions.statusChange(row);
            ENQUIRY.list.actions.view(row);
            ENQUIRY.list.actions.email(row);
        },
        actions: {
            statusChange(row) {
                $('#row_rejected').off().on('click', function () {
                    ENQUIRY.list.cancel(row.attr('data-id'), $(this).attr('data-value'));
                });
                $('#row_log_activity').off().on('click', function () {
                    CRM.logActivity('enquiry', row.attr('data-id'));
                });
                $('#row_pending,#row_confirmed').off().on('click', function () {
                    //GLOBAL_FN.ajaxData.sendData(GLOBAL_FN.buildUrl('ENQUIRY/' + row.attr('data-id') + '/status/' + $(this).attr('data-value')),'datatable',{})
                    const msgs = {
                        row_confirmed: 'Are you sure you want to mark this enquiry as Confirmed?',
                        row_rejected: 'Are you sure you want to cancel this enquiry?',
                        row_pending: 'Are you sure you want to move this enquiry back to Pending?'
                    };
                    ENQUIRY.list.changeStatus(row.attr('data-id'), $(this).attr('data-value'), msgs[this.id]);
                })
            },
            view(row) {
                $('#row_view').off().on('click', function () {
                    ENQUIRY.list.openDrawer(row.attr('data-id'), row.attr('data-name'));
                });
            },
            email(row) {
                // asks the agents for their rates: the agents of Sales > Agents come first in the To list
                $('#row_email').off().on('click', function () {
                    const id = row.attr('data-id');
                    $.get(GLOBAL_FN.buildUrl('sales/enquiry/' + id + '/email-data'), function (d) {
                        const drawerEl = document.getElementById('sendEmailDrawer');
                        $('#emailSubject').val(d.subject);
                        $('#emailBody').val(d.body);
                        $('#emailCc').val('');
                        $('#emailAttachment').val('');
                        if (window.emailToSelect) {
                            window.emailToSelect.clear(true);
                        }
                        $('#emailToManual').val('');
                        bootstrap.Offcanvas.getOrCreateInstance(drawerEl).show();
                        $(drawerEl).off('shown.bs.offcanvas.enqmail').one('shown.bs.offcanvas.enqmail', function () {
                            if (window.emailToSelect) window.emailToSelect.focus();
                        });

                        $('#sendEmailForm').off('submit').on('submit', function (e) {
                            e.preventDefault();
                            const form = this;
                            if (window.emailToSelect && !window.emailToSelect.items.length && !$.trim($('#emailToManual').val())) {
                                toastr.error(trans('Select at least one agent or type an email address.'));
                                window.emailToSelect.focus();
                                return;
                            }
                            const btn = $(form).find('button[type="submit"]');
                            const original = btn.html();
                            btn.html('<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> ' + trans('Sending...')).prop('disabled', true);
                            $.ajax({
                                url: GLOBAL_FN.buildUrl('sales/enquiry/' + id + '/send-email'),
                                type: 'POST',
                                data: new FormData(form),
                                processData: false,
                                contentType: false,
                                success: function (response) {
                                    bootstrap.Offcanvas.getOrCreateInstance(drawerEl).hide();
                                    toastr.success(response.message);
                                    // show where each email stands: the enquiry drawer opens on its Emails tab
                                    drawerEl.addEventListener('hidden.bs.offcanvas', () => ENQUIRY.list.openDrawer(id, row.attr('data-name') || '', 'emails'), {once: true});
                                    form.reset();
                                    if (window.emailToSelect) window.emailToSelect.clear(true);
                                },
                                error: function (xhr) {
                                    toastr.error((xhr.responseJSON && xhr.responseJSON.message) || trans('An error occurred while sending the email.'));
                                },
                                complete: function () {
                                    btn.html(original).prop('disabled', false);
                                }
                            });
                        });
                    }).fail(function () {
                        toastr.error(trans('An error occurred while sending the email.'));
                    });
                });
            }
        }
    },
    convertToQuotation(enquiryId) {
        // Redirect to the create quotation from enquiry route
        localStorage.setItem('convert-enquiry', enquiryId);
        window.location.href = GLOBAL_FN.buildUrl(`sales/quotations`);
    },

    form: {
        open() {
            $('#new').off().on('click', function () {
                webModal.openGlobalModal({
                    title: trans('Add Enquiry'),
                    url: GLOBAL_FN.buildUrl('sales/enquiry/create'),
                    content: null,
                    size: 'md',
                    scroll: false,
                    // No fixed minimum height: the modal fits its content, like the New Quotation modal.
                });
            })
        },
        openCallback() {
            ENQUIRY.form.shipmentMode();
            ENQUIRY.form.shipmentCategory();
            //ENQUIRY.form.addItem();
            //ENQUIRY.form.initRemoveRow();
            ENQUIRY.form.polPodLoad();
            setTimeout(function () {
                ENQUIRY.form.customerProspectToggle();
            })

            GLOBAL_FN.activity.activityChange();
            //CUSTOMER.form.quick.load();
        },

        customerProspectToggle() {
            // Handle customer select change
            $('#customer').on('change', function () {
                const customerValue = $(this).val();
                const prospectSelect = document.querySelector('#prospect');

                if (customerValue && customerValue !== '') {
                    // Disable prospect select when customer is selected
                    if (prospectSelect && prospectSelect.tomselect) {
                        prospectSelect.tomselect.disable();
                    }
                } else {
                    // Enable prospect select when customer is cleared
                    if (prospectSelect && prospectSelect.tomselect) {
                        prospectSelect.tomselect.enable();
                    }
                }
            });

            // Handle prospect select change
            $('#prospect').on('change', function () {
                const prospectValue = $(this).val();
                const customerSelect = document.querySelector('#customer');

                if (prospectValue && prospectValue !== '') {
                    // Disable customer select when prospect is selected
                    if (customerSelect && customerSelect.tomselect) {
                        customerSelect.tomselect.disable();
                    }
                } else {
                    // Enable customer select when prospect is cleared
                    if (customerSelect && customerSelect.tomselect) {
                        customerSelect.tomselect.enable();
                    }
                }
            });

            // Initial check on page load
            const customerValue = $('#customer').val();
            const prospectValue = $('#prospect').val();
            const customerSelect = document.querySelector('#customer');
            const prospectSelect = document.querySelector('#prospect');

            // Check if we're in edit mode with a prospect
            const isEditMode = $('#data-id').val() && $('#prospect').length > 0;
            const hasProspectId = $('#prospect').data('has-prospect') === true || $('[name="prospect"]').find('option:selected').val() !== '';

            if (customerValue && customerValue !== '') {
                // Disable prospect select if customer is already selected
                if (prospectSelect && prospectSelect.tomselect) {
                    prospectSelect.tomselect.disable();
                }
            } else if (prospectValue && prospectValue !== '' || (isEditMode && hasProspectId)) {
                // Disable customer select if prospect is already selected or we're editing a prospect
                if (customerSelect && customerSelect.tomselect) {
                    customerSelect.tomselect.disable();
                }
            }
        },
        shipmentMode(destroy = null) {
            if (destroy) {
                let enquiryPol = document.querySelector('#pol');
                let enquiryPod = document.querySelector('#pod');

                // If already initialized, destroy first
                enquiryPol.tomselect.destroy();
                enquiryPod.tomselect.destroy();
                ENQUIRY.form.polPodLoad(true);
            }
        },
        shipmentCategory() {
            $('#shipment_category').on('change', function () {
                const category = $(this).val();
                if (category === 'container') {
                    $('.container-fields').removeClass('d-none');
                    $('.package-fields').addClass('d-none');
                } else if (category === 'package') {
                    $('.package-fields').removeClass('d-none');
                    $('.container-fields').addClass('d-none');
                }
            });
        },
        polPodLoad(preLoad = null) {
            let port = $('#activity-id-hidden').val();
            initTomSelectSearch('#pol', port, 50, preLoad);
            initTomSelectSearch('#pod', port, 50, preLoad);
        },
        addItem() {
            $('#addItem').off().on('click', function () {
                const category = $('#shipment_category').val();
                if (!category) return alert(trans('Select Shipment Category first!'));

                // Find the first visible template row for the category
                const $template = $('#enquiry-row tr.' + category + '-fields:visible:first');

                // Clone the row (without events)
                const $row = $template.clone(false, false);
                $row.removeClass('d-none');

                // Reset input values
                $row.find('input').val('');
        $row.find('.cr-desc').val('');
                $row.find('select').val('');
                $row.find('select').removeClass('tomselected').removeClass('ts-hidden-accessible');
                $row.find('div.ts-wrapper').remove();
                // Reset select values and assign unique ids for TomSelect
                /*let i = 1000;
                $row.find('select').each(function () {
                    const t = $(this);
                    t.closest('tr').find('div.tom-select').remove();
                    if (t.hasClass('tom-select')) {
                        const newId = t.attr('id') + '_' + Math.floor(Math.random() * i++);
                        t.attr('id', newId);
                    }
                });*/

                // Initialize TomSelect on the cloned row
                initTomSelectForm($row);

                // Append the row
                $('#enquiry-row').append($row);
            });

        },
        initRemoveRow() {
            $('#enquiry-row').off('click', '.remove-row').on('click', '.remove-row', function () {
                const $tbody = $(this).closest('#enquiry-row');
                const $tr = $(this).closest('tr');

                if ($tbody.find('tr').length > 1) {
                    $tr.remove();
                } else {
                    $tr.find('input').val('');
                    $tr.find('select').each(function () {
                        $(this).val('');
                        if ($(this).hasClass('selectpicker')) {
                            $(this).selectpicker('destroy').addClass('selectpicker');
                            selectPicker('#enquiry-row');
                        }
                    });

                }
            });
        }

    },
};

/* Emails tab of the enquiry drawer: the rate-request emails, one per recipient, with their status. While any is still waiting
   to be sent (or retrying) the list reloads every 5 seconds, only while the tab is open. */
(function () {
    const $doc = $(document);
    let timer = null;
    const pane = () => $('#enquiryEmailsTab');
    function stop() { if (timer) { clearTimeout(timer); timer = null; } }
    function load() {
        stop();
        const id = pane().data('enquiry');
        if (!id) return;
        $.get('/sales/enquiry/' + id + '/emails', html => {
            pane().html(html);
            setView(savedView());
            if (Number($('#enqEmails').data('open')) > 0 && pane().hasClass('active')) timer = setTimeout(load, 5000);
        });
    }
    $doc.off('shown.bs.tab.em', '#enquiry-emails-tab').on('shown.bs.tab.em', '#enquiry-emails-tab', function () {
        pane().html('<div class="text-center py-5 text-muted"><div class="spinner-border spinner-border-sm"></div></div>');
        load();
    });
    $doc.off('hidden.bs.tab.em', '#enquiry-emails-tab').on('hidden.bs.tab.em', '#enquiry-emails-tab', stop);
    $doc.off('hidden.bs.offcanvas.em', '#moduleDrawer').on('hidden.bs.offcanvas.em', '#moduleDrawer', stop);
    $doc.off('click.em', '#enqEmailsRefresh').on('click.em', '#enqEmailsRefresh', load);
    // List or By sender: remembered on this device
    const VIEW_KEY = 'flikma-enquiry-emails-view';
    function savedView() { try { return localStorage.getItem(VIEW_KEY) === 'list' ? 'list' : 'group'; } catch (e) { return 'group'; } }
    function setView(v) {
        $('#enqEmails').attr('data-view', v);
        $('#enqEmails .em-view').each(function () { $(this).toggleClass('active', this.dataset.view === v).attr('aria-pressed', this.dataset.view === v); });
    }
    $doc.off('click.em', '#enqEmails .em-view').on('click.em', '#enqEmails .em-view', function () {
        setView(this.dataset.view);
        try { localStorage.setItem(VIEW_KEY, this.dataset.view); } catch (e) {}
    });
    // keyboard: Enter / Space on a row opens that email in the side drawer (the row is an .open-linked link)
    $doc.off('keydown.em', '#enqEmails .em-row').on('keydown.em', '#enqEmails .em-row', function (e) {
        if ((e.key === 'Enter' || e.key === ' ') && e.target === this) { e.preventDefault(); this.click(); }
    });
    $doc.off('click.em', '.enq-email-retry').on('click.em', '.enq-email-retry', function () {
        const $b = $(this).prop('disabled', true);
        $.post('/sales/enquiry/' + pane().data('enquiry') + '/emails/' + $b.data('id') + '/retry', r => { toastr.success(r.message); load(); })
            .fail(xhr => { toastr.error((xhr.responseJSON && xhr.responseJSON.message) || trans('Something went wrong!')); $b.prop('disabled', false); });
    });
})();

/* Carrier rates tab of the enquiry drawer: load the list, add / edit in a modal, pick the carrier the quotation uses, delete.
   The texts come from the rendered partial (data-msg-*), so they are translated on the server. */
(function () {
    const $doc = $(document);
    const pane = () => $('#enquiryRatesTab');
    const enquiryId = () => pane().data('enquiry');
    const ajaxMsg = xhr => (xhr.responseJSON && (xhr.responseJSON.message || Object.values(xhr.responseJSON.errors || {})[0])) || 'Error';

    function load() {
        if (!enquiryId()) return;
        pane().html('<div class="text-center py-5 text-muted"><div class="spinner-border spinner-border-sm"></div></div>');
        $.get('/sales/enquiry/' + enquiryId() + '/carrier-rates', html => pane().html(html));
    }

    function modal() {
        let el = document.getElementById('crModal');
        if (!el) {
            el = $('<div class="modal fade" id="crModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content"></div></div></div>').appendTo('body')[0];
        }
        return el;
    }

    // The form is a modal; the drawer would cover it, so the drawer closes first and comes back (with the fresh list) when the modal closes.
    function openForm(rateId) {
        const el = modal();
        const drawerEl = document.getElementById('moduleDrawer');
        const drawer = drawerEl ? bootstrap.Offcanvas.getInstance(drawerEl) : null;
        $.get('/sales/enquiry/' + enquiryId() + '/carrier-rates/form' + (rateId ? '/' + rateId : ''), html => {
            $(el).find('.modal-content').html(html);
            initTomSelectForm($(el));
            if (window.flatpickr) flatpickr('#crValid', {dateFormat: 'd-m-Y', allowInput: true, disableMobile: true});
            recalc();
            $(el).find('#crLines .cr-line').each(function () { fillRate($(this)); });
            const show = () => {
                bootstrap.Modal.getOrCreateInstance(el).show();
                setTimeout(() => $(el).find('[name=carrier]').trigger('focus'), 300);
                $(el).one('hidden.bs.modal', () => { if (drawer) drawer.show(); load(); });
            };
            if (drawer && drawerEl.classList.contains('show')) {
                drawerEl.addEventListener('hidden.bs.offcanvas', show, {once: true});
                drawer.hide();
            } else {
                show();
            }
        });
    }

    const num = v => parseFloat(String(v).replace(/,/g, '')) || 0;
    // a foreign-currency line with no real exchange rate (1) gets the current rate filled in; the person can still change it
    function fillRate($r) {
        const base = $('#crForm').data('base'), cur = $r.find('.cr-cur').val();
        // only an empty rate or exactly 1 is "not set": below 1 is real (1 SEK = 0.357 SAR)
        const unset = v => num(v) <= 0 || num(v) === 1;
        if (!cur || cur === base || !unset($r.find('.cr-ex').val())) return;
        $.get('/currency/rate/' + cur + '/' + base, r => {
            const x = parseFloat(r && r.conversion_rate);
            if (x > 0 && $r.find('.cr-cur').val() === cur && unset($r.find('.cr-ex').val())) { $r.find('.cr-ex').val(x); recalc(); }
        }).fail(xhr => toastr.warning((xhr.responseJSON && xhr.responseJSON.message) || trans('Failed to fetch exchange rate')));
    }
    const money = v => (+v).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    function recalc() {
        const base = $('#crForm').data('base');
        let total = 0, fxMissing = false;
        const received = {};
        $('#crLines .cr-line').each(function () {
            const $r = $(this);
            if ($r.find('.cr-cur').val() === base) $r.find('.cr-ex').val(1).prop('readonly', true).removeClass('is-invalid');
            else {
                $r.find('.cr-ex').prop('readonly', false);
                const bad = num($r.find('.cr-ex').val()) === 1 || num($r.find('.cr-ex').val()) <= 0;
                $r.find('.cr-ex').toggleClass('is-invalid', bad);
                fxMissing = fxMissing || bad;
            }
            const cur = $r.find('.cr-cur').val();
            const orig = num($r.find('.cr-rate').val()) * (num($r.find('.cr-qty').val()) || 1);
            const amt = orig * (num($r.find('.cr-ex').val()) || 1);
            // main = what the carrier quoted, the company currency below it when that is another currency
            $r.find('.cr-amt').html(cur === base ? money(amt) : '<b>' + cur + ' ' + money(orig) + '</b><small class="d-block text-muted">' + base + ' ' + money(amt) + '</small>');
            received[cur] = (received[cur] || 0) + orig;
            total += amt;
        });
        const main = Object.keys(received).map(c => c + ' ' + money(received[c]));
        $('#crTotal').html(Object.keys(received).some(c => c !== base) ? '<b>' + main.join(' + ') + '</b><small class="d-block text-muted">' + base + ' ' + money(total) + '</small>' : base + ' ' + money(total));
        $('#crFxHint').toggle(fxMissing);
    }

    $doc.off('shown.bs.tab.cr', '#enquiry-rates-tab').on('shown.bs.tab.cr', '#enquiry-rates-tab', load);
    // Best rate drawer: "Use this rate" selects it for the quotation, then the drawer closes and the rates list reloads
    $doc.off('click.bruse', '.br-use').on('click.bruse', '.br-use', function () {
        const $b = $(this).prop('disabled', true);
        const id = $b.data('id');
        // a rate read from email is confirmed first (only a confirmed rate can be selected)
        const confirmFirst = Number($b.data('pending')) === 1 ? $.post('/sales/enquiry/carrier-rate/' + id + '/confirm') : $.Deferred().resolve().promise();
        confirmFirst.then(() => $.post('/sales/enquiry/carrier-rate/' + id + '/select')).then(r => {
            toastr.success(r.message);
            const sub = document.getElementById('linkedDrawer');
            if (sub) bootstrap.Offcanvas.getInstance(sub)?.hide();
            load();
        }, xhr => { toastr.error(ajaxMsg(xhr)); $b.prop('disabled', false); });
    });
    // picking an agent names the carrier after it when the carrier is still empty
    $doc.off('change.cragent', '#crAgent').on('change.cragent', '#crAgent', function () {
        const name = $(this).find('option:selected').data('name');
        const $c = $('#crForm [name=carrier]');
        if (name && !$c.val()) $c.val(name);
    });
    $doc.off('click.cr', '#crAdd').on('click.cr', '#crAdd', () => openForm());
    $doc.on('click.cr', '.cr-edit', function () { openForm($(this).data('id')); });
    $doc.on('click.cr', '#crModes [data-mode]', function () {
        const m = String($(this).data('mode'));
        $('#crModes button').removeClass('active'); $(this).addClass('active');
        $('#crTable tbody tr[data-mode]').each(function () { $(this).toggle(!m || String($(this).data('mode')) === m); });
    });
    $doc.on('change.cr', '.cr-pick', function () {
        $.post('/sales/enquiry/carrier-rate/' + this.value + '/select', () => load()).fail(xhr => { toastr.error(ajaxMsg(xhr)); load(); });
    });
    $doc.on('click.cr', '.cr-confirm', function () {
        $(this).prop('disabled', true);
        $.post('/sales/enquiry/carrier-rate/' + $(this).data('id') + '/confirm', r => { toastr.success(r.message); load(); })
            .fail(xhr => { toastr.error(ajaxMsg(xhr)); load(); });
    });
    // Read again: the AI reads the agent's email once more and adds the offers that are missing (asks first: it uses AI tokens)
    $doc.on('click.cr', '.cr-reread', function () {
        const $b = $(this), url = '/sales/enquiry/carrier-rate/' + $b.data('id') + '/reread';
        confirmEffects(url, 'POST', () => {
            $b.prop('disabled', true).find('i').attr('class', 'spinner-border spinner-border-sm');
            $.post(url, r => { toastr.success(r.message); load(); })
                .fail(xhr => { toastr.error(ajaxMsg(xhr)); $b.prop('disabled', false).find('i').attr('class', 'bi bi-arrow-repeat'); });
        });
    });
    $doc.on('click.cr', '.cr-del', function () {
        const id = $(this).data('id'), box = $('#crBox');
        $.confirm({
            title: box.data('msg-confirm'), content: box.data('msg-delete'),
            buttons: {
                cancel: {text: box.data('msg-no'), btnClass: 'btn-secondary'},
                confirm: {text: box.data('msg-yes'), btnClass: 'btn-danger', action: () => {
                    $.ajax({url: '/sales/enquiry/carrier-rate/' + id, type: 'DELETE', success: r => { toastr.success(r.message); load(); }, error: xhr => toastr.error(ajaxMsg(xhr))});
                }},
            },
        });
    });

    // modal form
    $doc.on('input.cr change.cr', '#crLines input, #crLines select', recalc);
    $doc.on('change.crfx', '#crLines .cr-cur', function () { $(this).closest('.cr-line').find('.cr-ex').val(1); fillRate($(this).closest('.cr-line')); });
    // picking a name from the master replaces the name read from the email
    $doc.on('change.cr', '#crLines .cr-desc', function () { if (this.value) $(this).closest('td').find('.cr-orig, .cr-orig-note').remove(); });
    $doc.on('click.cr', '#crAddLine', function () {
        const $row = $('#crLineTpl .cr-line').clone();
        $row.find('select').addClass('tom-select');
        $('#crLines tbody').append($row);
        initTomSelectForm($row);
        $row.find('.cr-desc')[0].tomselect.focus();
        recalc();
    });
    $doc.on('click.cr keydown.cr', '.cr-rm', function (e) {
        if (e.type === 'keydown' && e.key !== 'Enter' && e.key !== ' ') return;
        if ($('#crLines .cr-line').length > 1) { $(this).closest('tr').remove(); recalc(); }
    });
    $doc.on('submit.cr', '#crForm', function (e) {
        e.preventDefault();
        recalc();
        const $bad = $('#crLines .cr-ex.is-invalid');
        if ($bad.length) { $('#crError').text($('#crFxHint').text()); $bad.first().trigger('focus'); return; }
        const $f = $(this), data = $f.serializeArray().filter(x => x.name);
        $('#crLines .cr-line').each(function (i) {
            const $r = $(this);
            data.push({name: 'lines[' + i + '][description]', value: $r.find('.cr-desc').val() || $r.find('.cr-orig').val() || ''}, {name: 'lines[' + i + '][currency]', value: $r.find('.cr-cur').val()},
                {name: 'lines[' + i + '][ex_rate]', value: $r.find('.cr-ex').val()}, {name: 'lines[' + i + '][rate]', value: $r.find('.cr-rate').val()},
                {name: 'lines[' + i + '][qty]', value: $r.find('.cr-qty').val()});
        });
        $('#crError').text('');
        $('#crSave').prop('disabled', true);
        $.ajax({url: $f.data('url'), type: 'POST', data: $.param(data), headers: {'X-CSRF-TOKEN': $('meta[name=csrf-token]').attr('content')}})
            .done(r => { toastr.success(r.message); bootstrap.Modal.getInstance(document.getElementById('crModal')).hide(); })
            .fail(xhr => $('#crError').text(ajaxMsg(xhr)))
            .always(() => $('#crSave').prop('disabled', false));
    });
})();
