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
        openDrawer(enquiryId, enquiryNo) {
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
            }).fail(function () {
                $('#moduleOverview').html('<div class="alert alert-danger m-3">' + trans('Failed to load enquiry details.') + '</div>');
            });
        },
        // Next-step buttons in the drawer header — the same actions the row menu offers:
        // pending → Mark as Confirmed / Cancelled, confirmed → Convert to Quotation, and Print always.
        loadDrawerActions(id) {
            const defs = {
                row_confirmed: {cls: 'btn-primary', icon: 'bi-check-circle', label: trans('Mark as Confirmed'), msg: 'Are you sure you want to mark this enquiry as Confirmed?'},
                row_quotation: {cls: 'btn-primary', icon: 'bi-arrow-repeat', label: trans('Convert to Quotation')},
                row_rejected: {cls: 'btn-outline-danger', icon: 'bi-x-circle', label: trans('Mark as Cancelled'), msg: 'Are you sure you want to cancel this enquiry?'},
            };
            const $box = $('#drawerActions').empty();
            $.get('/sales/enquiry/' + id + '/actions', function (items) {
                const flat = [];
                items.forEach(i => { if (i.items) i.items.forEach(s => flat.push(s)); else flat.push(i); });
                ['row_confirmed', 'row_quotation', 'row_rejected'].forEach(key => {
                    const a = flat.find(x => x.id === key);
                    if (!a) return;
                    const d = defs[key];
                    $box.append('<button type="button" class="btn btn-sm rounded-pill px-3 ' + d.cls + ' drawer-action" data-id="' + id + '" data-action="' + key + '" data-value="' + (a['data-value'] ?? '') + '"><i class="bi ' + d.icon + ' me-1"></i>' + d.label + '</button>');
                });
                $box.append('<button type="button" class="btn btn-sm rounded-pill px-3 btn-outline-secondary drawer-print" data-id="' + id + '"><i class="bi bi-printer me-1"></i>' + trans('Print') + '</button>');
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
                order: [[1, 'desc']],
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
                    {targets: [0], searchable: false},
                    {targets: [0], orderable: false},
                    /*{targets: [1], class: 'hide', visible: false},*/
                ],
                columns: [
                    /*{data: 'DT_RowIndex', class: 'text-center hide-tooltip fav-index'},*/
                    {
                        data: 'row_no', class: 'hide-tooltip fav-index',
                        render: function (data, type, row) {
                            let html = `<span class="fw-semibold text-primary enquiry-no-link" style="cursor:pointer;">${data ?? ''}</span>`;
                            const esc = v => $('<div>').text(v == null ? '' : v).html();
                            if (row.reference_no) {
                                html += `<small class="d-block text-muted lh-sm">${esc(row.reference_no)}</small>`;
                            }
                            if (row.linked_quotation_no) {
                                html += `<small class="d-block text-muted lh-sm">Quote: ${row.linked_quotation_no}</small>`;
                            }
                            return html;
                        }
                    },
                    {
                        data: 'name',
                        render: function (data, type, row) {
                            return row.name.name + '<br><small class="text-muted">' + row.name.row_no + '</small>';
                        }
                    },
                    {
                        data: 'contact',
                        render: function (data, type, row) {
                            // long emails are cut with "..." (full address on hover) so they never run into the next column
                            const esc = v => $('<div>').text(v == null ? '' : v).html();
                            return '<div class="text-truncate" style="max-width:210px" title="' + esc(row.contact.email).replace(/"/g, '&quot;') + '">' + esc(row.contact.email) + '</div>'
                                + '<small class="text-muted">' + esc(row.contact.phone) + '</small>';
                        }
                    },
                    {data: 'activity.name'},
                    {
                        // the port; when the email only named a place, that place (muted) with the commodity
                        data: 'pol', render: function (data, type, row) {
                            const esc = v => $('<div>').text(v == null ? '' : v).html();
                            return row.pol ? esc(row.pol) : (row.origin_city ? '<span class="text-muted">' + esc(row.origin_city) + '</span>' : '');
                        }
                    },
                    {
                        data: 'pod', render: function (data, type, row) {
                            const esc = v => $('<div>').text(v == null ? '' : v).html();
                            const main = row.pod ? esc(row.pod) : (row.destination_city ? '<span class="text-muted">' + esc(row.destination_city) + '</span>' : '');
                            return main + (row.commodity ? '<small class="d-block text-muted lh-sm">' + esc(row.commodity) + '</small>' : '');
                        }
                    },
                    /*{
                        data: 'origin_city',
                        render: function (data, type, row) {
                            let origin = (row.origin_city || row.origin_country)
                                ? `<div class="text-capitalize">${row.origin_city ?? ''}, ${row.origin_country ?? ''}</div>`
                                : '';
                            return origin;
                        }
                    },
                    {
                        data: 'destination_city',
                        render: function (data, type, row) {
                            let dest = (row.destination_city || row.destination_country)
                                ? `<div class="text-capitalize">${row.destination_city ?? ''}, ${row.destination_country ?? ''}</div>`
                                : '';
                            return dest;
                        }
                    },*/
                    {
                        data: 'pickup_date',
                        render: function (data, type, row) {
                            return row.pickup_date ? `<div>${row.pickup_date}</div>` : '';
                        }
                    },
                    /*{
                        data: 'weight',
                        render: function (data, type, row) {
                            let weight = row.weight ? `<div>Weight: ${row.weight} kg</div>` : '';
                            let volume = row.volume ? `<small class="text-muted"><span class="fw-semibold">Volume:</span> ${row.volume} m³</small>` : '';
                            return weight + volume;
                        }
                    },*/
                    {data: 'expiry_date'},
                    {data: 'created_at'},
                    // Actions column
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
                    const openId = new URLSearchParams(window.location.search).get('open');
                    if (openId && /^\d+$/.test(openId)) {
                        history.replaceState(null, '', window.location.pathname);
                        ENQUIRY.list.openDrawer(openId, '');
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
                $('#row_email').off().on('click', function () {
                    let drawer = new bootstrap.Offcanvas(document.getElementById('sendEmailDrawer'));
                    drawer.show();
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
}
