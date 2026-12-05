PROSPECT = {
    title: trans('Prospect'),
    baseUrl: 'prospect',
    actionUrl: 'prospect',
    load() {
        PROSPECT.form.open();
    },
    list: {
        load(activeTab) {
            PROSPECT.list.dataTable(activeTab);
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
            const f = PROSPECT.list.filters();
            const items = [];
            const chip = (label, value, key) => '<div class="d-inline-flex align-items-center bg-light border rounded-pill px-2 py-1 me-2 mb-2 small" style="font-size:0.8rem;">' +
                '<span class="me-2">' + label + ' :&nbsp;<b>' + $('<span>').text(value).html() + '</b></span>' +
                '<button type="button" class="btn btn-sm btn-light p-0 border-0 d-flex align-items-center justify-content-center prospect-chip-remove" style="width:16px;height:16px;line-height:1;" data-key="' + key + '" aria-label="Close">&times;</button></div>';
            if (f.salesperson_id) items.push(chip('Salesman', $('#filter-salesman option:selected').text(), 'salesman'));
            if (f.joined_from || f.joined_to) items.push(chip('Created', (f.joined_from || '…') + ' / ' + (f.joined_to || '…'), 'joined'));
            $('#prospectFilterChips').html(items.join(''));
            $('.prospect-chip-remove').off().on('click', function () {
                PROSPECT.list.resetFilterInputs($(this).data('key'));
                $('#prospect-filter-apply').trigger('click');
            });
        },
        bindFilter() {
            const panel = $('#prospectFilterForm');
            if (!panel.data('ready')) {
                panel.data('ready', true);
                initTomSelectForm(panel);
                datepicker();
                // Pickers/dropdowns render outside the menu; don't let clicks on them close it.
                document.getElementById('prospectFilterBtn').addEventListener('hide.bs.dropdown', function (e) {
                    const t = e.clickEvent && e.clickEvent.target;
                    if (t && $(t).closest('.flatpickr-calendar, .ts-dropdown').length) e.preventDefault();
                });
            }
            const refresh = () => {
                const n = Object.values(PROSPECT.list.filters()).filter(v => v).length;
                $('#prospectFilterBadge').text(n).toggleClass('d-none', n === 0);
                PROSPECT.list.chips();
                PROSPECT.list.load();
            };
            $('#prospect-filter-apply').off().on('click', function () {
                refresh();
                bootstrap.Dropdown.getOrCreateInstance(document.getElementById('prospectFilterBtn')).hide();
            });
            $('#prospect-filter-clear').off().on('click', function () {
                PROSPECT.list.resetFilterInputs();
                refresh();
            });
        },
        esc(v) { return $('<div>').text(v == null ? '' : v).html(); },
        cap(s) { s = String(s || ''); return s.charAt(0).toUpperCase() + s.slice(1); },
        // Tiles above the list: totals come with every data response
        setSummary(json) {
            const sm = json.summary || {};
            $('#sumTotal').text(sm.total || 0);
            $('#sumNew').text(sm.new_week || 0);
            $('#sumNewMail').html(sm.new_week_mail ? PROSPECT.list.esc(trans('from mail')) + ' ' + sm.new_week_mail : '&nbsp;');
            $('#sumDue').text(sm.follow_ups || 0);
            $('#sumOverdue').html(sm.overdue ? sm.overdue + ' ' + PROSPECT.list.esc(trans('overdue')) : '&nbsp;');
            $('#sumQuoted').text(sm.quoted || 0);
            $('#sumQuotedPct').html(sm.total ? Math.round((sm.quoted || 0) / sm.total * 100) + '% ' + PROSPECT.list.esc(trans('of prospects')) : '&nbsp;');
        },
        dataTable(activeTab = null) {
            GLOBAL_FN.destroyDataTable();
            activeTab = (activeTab && (typeof activeTab !== 'object')) ? activeTab : $("#listTabs").find('li button.active').attr('id');
            // the tab buttons are id="{status}Tab" (a plain id="new" would clash with the New Prospect button)
            activeTab = String(activeTab || 'all').replace(/Tab$/, '');
            let table = $('#dataTable').DataTable({
                processing: false,
                serverSide: true,
                autoWidth: false,
                lengthChange: false,
                pageLength: 25,
                dom: 'rt<"row mt-2"<"col-sm-12 col-md-5"i><"col-sm-12 col-md-7 d-flex justify-content-end"p>>',
                order: [],
                ajax: {
                    url: GLOBAL_FN.buildUrl(PROSPECT.baseUrl + '/data'),
                    type: 'POST',
                    data: {
                        'tab': activeTab
                    },
                    beforeSend: function (xhr, settings) {
                        settings.data += '&' + $.param(PROSPECT.list.filters());
                    },
                    dataSrc: function (json) {
                        // Remove loader rows when data arrives
                        $('#dataTable tbody').find('.loading-row').remove();
                        GLOBAL_FN.setStatusCounts(json.statusCounts);
                        PROSPECT.list.setSummary(json);
                        return json.data;
                    }
                },
                columnDefs: [
                    {targets: [2, 3, 4, 5, 6], searchable: false},
                    {targets: [1, 2, 3, 4, 5, 6], orderable: false},
                ],
                columns: [
                    {
                        // name, company and code with an avatar
                        data: 'name', class: 'ps-3', render: function (data, type, row) {
                            const esc = PROSPECT.list.esc;
                            const initials = (row.name || '?').trim().split(/\s+/).slice(0, 2).map(w => w.charAt(0)).join('').toUpperCase();
                            const tones = ['bg-primary-subtle text-primary', 'bg-success-subtle text-success', 'bg-warning-subtle text-warning-emphasis', 'bg-info-subtle text-info-emphasis', 'bg-danger-subtle text-danger'];
                            const tone = tones[(parseInt(row.id) || 0) % tones.length];
                            return '<div class="d-flex gap-2 align-items-center"><div class="pr-av ' + tone + '">' + esc(initials) + '</div><div>'
                                + '<div class="fw-bold text-dark">' + esc(row.name) + '</div>'
                                + '<div class="pr-sub">' + (row.company_name ? esc(row.company_name) : '') + (row.row_no ? '<span class="pr-code">' + esc(row.row_no) + '</span>' : '') + '</div></div></div>';
                        }
                    },
                    {
                        // contact person, phone, email
                        data: 'email', render: function (data, type, row) {
                            const esc = PROSPECT.list.esc;
                            return '<div class="fw-medium">' + (row.contact_person ? esc(row.contact_person) : '<span class="text-muted">—</span>') + '</div>'
                                + (row.phone ? '<div class="pr-sub"><i class="bi bi-telephone me-1"></i>' + esc(row.phone) + '</div>' : '')
                                + (row.email ? '<div class="pr-sub"><i class="bi bi-envelope me-1"></i>' + esc(row.email) + '</div>' : '');
                        }
                    },
                    {
                        // what the prospect wants: route, service, volume, incoterm, and where it came from
                        data: 'route', render: function (data, type, row) {
                            const esc = PROSPECT.list.esc;
                            const facts = [row.service_name, row.approx_volume, row.incoterm].filter(Boolean).map(esc).join(' · ');
                            const place = [row.city, row.country].filter(Boolean).join(', ');
                            if (!row.route && !facts && !place && !row.source) return '<span class="text-muted">—</span>';
                            return (row.route ? '<div>' + esc(row.route) + '</div>' : '')
                                + (facts ? '<div class="pr-sub">' + facts + '</div>' : '')
                                + (place ? '<div class="pr-sub"><i class="bi bi-geo-alt me-1"></i>' + esc(place) + '</div>' : '')
                                + (row.source ? '<span class="pr-badge bg-light text-secondary border mt-1">' + esc(row.source) + '</span>' : '');
                        }
                    },
                    {
                        // where it stands: lost / converted / quoted / enquiry, else the prospect's own status
                        data: 'status', class: 'pr-hl', render: function (data, type, row) {
                            const q = parseInt(row.quotations_count) || 0, e = parseInt(row.enquiries_count) || 0;
                            let tone = 'bg-light text-secondary border', label = trans(PROSPECT.list.cap(row.status));
                            if (row.status === 'lost') { tone = 'bg-danger-subtle text-danger'; label = trans('Lost'); }
                            else if (row.customer_id) { tone = 'bg-success-subtle text-success'; label = trans('Converted'); }
                            else if (q > 0) { tone = 'bg-success-subtle text-success'; label = trans('Quoted'); }
                            else if (e > 0) { tone = 'bg-warning-subtle text-warning-emphasis'; label = trans('Enquiry'); }
                            else if (row.status === 'qualified') { tone = 'bg-primary-subtle text-primary'; }
                            else if (row.status === 'contacted') { tone = 'bg-info-subtle text-info-emphasis'; }
                            return '<span class="pr-badge ' + tone + '">' + label + '</span>'
                                + '<div class="pr-sub mt-1">' + (e || q ? trans('Enquiries') + ': ' + e + ' · ' + trans('Quotations') + ': ' + q : trans('No enquiry yet')) + '</div>';
                        }
                    },
                    {
                        // next open follow-up (own, or on its enquiries and quotations)
                        data: 'next_follow_up', class: 'pr-hl', render: function (data, type, row) {
                            const esc = PROSPECT.list.esc;
                            if (!row.next_follow_up) return '<span class="text-muted">' + trans('Not set') + '</span>';
                            const tone = row.follow_up_state === 'overdue' ? 'text-danger' : (row.follow_up_state === 'today' ? 'text-warning' : 'text-dark');
                            return '<div class="fw-semibold ' + tone + '">' + esc(row.next_follow_up) + '</div>'
                                + (row.follow_up_note ? '<div class="pr-sub">' + esc(row.follow_up_note) + '</div>' : '')
                                + (row.follow_up_state === 'overdue' ? '<span class="pr-badge bg-danger-subtle text-danger mt-1">' + trans('Overdue') + '</span>'
                                    : (row.follow_up_state === 'today' ? '<span class="pr-badge bg-warning-subtle text-warning-emphasis mt-1">' + trans('Today') + '</span>' : ''));
                        }
                    },
                    {
                        data: 'salesperson.name', defaultContent: '', render: function (data, type, row) {
                            const days = parseInt(row.age_days) || 0;
                            return '<div>' + (data ? PROSPECT.list.esc(data) : '<span class="text-muted">—</span>') + '</div>'
                                + '<div class="pr-sub">' + (row.created_at ?? '') + ' · ' + (days === 0 ? trans('Today') : days + ' ' + trans('days ago')) + '</div>';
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
                    PROSPECT.form.open();
                    webDataTable.actions.menu();
                    PROSPECT.list.bindFilter();
                }
            });

            $('#customSearch').on('keyup input', window.debounceSearch(function () {
                table.search(this.value).draw();
            }));
            webDataTable.loader(table);
            webDataTable.search(table);
            //webDataTable.actions.menu();
        },
        extraActions(row) {
            PROSPECT.list.actions.delete(row);
            $('#row_log_activity').off().on('click', function () {
                CRM.logActivity('prospect', row.attr('data-id'));
            });
        },
        actions: {
            delete(row) {
                $('#row_delete').off().on('click', function () {

                    $.confirm({
                        title: trans('Confirm Delete'),
                        content: trans('Are you sure you want to delete this record?'),
                        type: 'red',
                        buttons: {
                            cancel: function () {
                            },

                            delete: {
                                text: trans('Delete'),
                                btnClass: 'btn-red',
                                action: function () {

                                    $.ajax({
                                        url: '/prospect/delete/' + row.attr('data-id'),
                                        type: 'DELETE',
                                        dataType: 'json',
                                        success: function (response) {

                                            if (response.status === 'success') {
                                                toastr.success(response.message);
                                                //row.remove(); // remove row if needed
                                                loadJs('list.load');
                                            } else if (response.status === 'warning') {
                                                toastr.warning(response.message);
                                            } else {
                                                toastr.error(trans('Error deleting record.'));
                                            }
                                        },
                                        error: function () {
                                            toastr.error(trans('Server error'));
                                        }
                                    });

                                }
                            }
                        }
                    });

                });

            }
        }
    },
    form: {
        open() {
            $('#new').off().on('click', function () {
                webModal.openGlobalModal({
                    title: trans('Add Prospect'),
                    url: GLOBAL_FN.buildUrl('prospect/create'),
                    content: null,
                    size: 'smd',
                    callBack: null,
                    minHeight: '300'
                });
            })
        },
        quick: {
            open() {
                webModal.quickModal.open({
                    title: trans('Add Quick Prospect'),
                    url: GLOBAL_FN.buildUrl('prospect/create/quick'),
                    content: null,
                    size: 'md',
                    callBack: null,
                    module: 'PROSPECT'
                });
            },
            after: {
                save(data) {
                    let ts = document.querySelector('#prospect').tomselect;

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
                        $('#prospect').prepend(
                            `<option value="${data.id}" data-subtext="${data.code}" selected>${data.name}</option>`
                        );
                    }
                }
            }
        }
    },
}
