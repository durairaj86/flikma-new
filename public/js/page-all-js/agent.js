AGENT = {
    baseUrl: 'sales/agent',
    actionUrl: 'sales/agent',
    load() {
        AGENT.form.open();
    },
    list: {
        load() {
            AGENT.list.dataTable();
        },
        dataTable() {
            GLOBAL_FN.destroyDataTable();
            let table = $('#dataTable').DataTable({
                processing: false,
                serverSide: true,
                autoWidth: false,
                lengthChange: false,
                pageLength: 25,
                dom: 'rt<"row mt-2"<"col-sm-12 col-md-5"i><"col-sm-12 col-md-7 d-flex justify-content-end"p>>',
                order: [[1, 'asc']],
                ajax: {
                    url: '/sales/agent/data',
                    type: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                    },
                    data: function (d) {
                        d.tab = $('#listTabs .status-btn.active').attr('id') || 'all';
                    },
                    dataSrc: function (json) {
                        $('#dataTable tbody').find('.loading-row').remove();
                        $('#tabReviewCount').text(json.reviewCount || 0);
                        return json.data;
                    }
                },
                columnDefs: [
                    {targets: [0, 5, 6, 7, 8, 9], searchable: false},
                    {targets: [0, 9], orderable: false},
                ],
                columns: [
                    {data: 'DT_RowIndex', class: 'text-center hide-tooltip fav-index'},
                    {data: 'name', render: (data, type, row) => `<span class="fw-semibold">${AGENT.list.esc(data)}</span>`
                            + (row.source === 'email' ? `<div class="cell-secondary"><i class="bi bi-envelope me-1"></i>${trans('Created automatically from an email')}</div>` : '')},
                    {data: 'contact_person', render: (data, type, row) => AGENT.list.esc(data || '-') + (row.phone ? `<div class="cell-secondary">${AGENT.list.esc(row.phone)}</div>` : '')},
                    {data: 'email', render: (data) => AGENT.list.esc(data)},
                    {data: 'country', render: (data, type, row) => AGENT.list.esc([row.city, data].filter(Boolean).join(', ') || '-')},
                    {data: 'enquiries_sent', class: 'text-end', render: (data) => AGENT.list.count(data)},
                    {data: 'rates_received', class: 'text-end', render: (data, type, row) => {
                        // replied: on how many of the enquiries we sent them they answered with a rate
                        const sent = +row.enquiries_sent || 0, answered = Math.min(+row.enquiries_answered || 0, sent);
                        return AGENT.list.count(data) + (sent ? `<div class="cell-secondary">${trans(':pct% replied').replace(':pct', Math.round(answered * 100 / sent))}</div>` : '');
                    }},
                    {data: 'rates_confirmed', class: 'text-end', render: (data) => AGENT.list.count(data)},
                    {data: 'rates_chosen', class: 'text-end', render: (data) => AGENT.list.count(data)},
                    {data: 'status_label', render: (data, type, row) => row.needs_review
                            ? `<span class="badge bg-warning-subtle text-warning-emphasis">${AGENT.list.esc(data)}</span>`
                            : (row.is_active ? `<span class="badge bg-success-subtle text-success-emphasis">${AGENT.list.esc(data)}</span>`
                                : `<span class="badge bg-secondary-subtle text-secondary-emphasis">${AGENT.list.esc(data)}</span>`)},
                    GLOBAL_FN.dataTable.optionButton(true, true)
                ],
                language: {
                    search: ""
                },
                deferLoading: 0,
                initComplete: function () {
                    AGENT.form.open();
                    webDataTable.actions.menu();
                }
            });
            $('#listTabs .status-btn').off('click.agent').on('click.agent', function () {
                $('#listTabs .status-btn').removeClass('active');
                $(this).addClass('active');
                table.ajax.reload();
            });
            $('#customSearch').on('keyup input', window.debounceSearch(function () {
                table.search(this.value).draw();
            }));
            webDataTable.loader(table);
            webDataTable.search(table);
        },
        esc(v) {
            return $('<div>').text(v == null ? '' : String(v)).html();
        },
        // a count cell: 0 shows muted
        count(v) {
            const n = +v || 0;
            return n ? `<span class="fw-semibold">${n}</span>` : '<span class="text-muted">0</span>';
        },
        extraActions(row) {
            AGENT.list.actions.statusChange(row);
            AGENT.list.actions.review(row);
            AGENT.list.actions.delete(row);
        },
        actions: {
            // "Confirm agent": an agent created from an email becomes a normal agent (offered in the enquiry email's To list)
            review(row) {
                $('#row_review').off().on('click', function () {
                    $.post(GLOBAL_FN.buildUrl('sales/agent/' + row.attr('data-id') + '/review'), {_token: $('meta[name="csrf-token"]').attr('content')})
                        .done(function (res) {
                            toastr.success(res.message || trans('Agent confirmed'));
                            $('#dataTable').DataTable().ajax.reload(null, false);
                        })
                        .fail(function (xhr) {
                            toastr.error(xhr.responseJSON?.message || trans('Something went wrong'));
                        });
                })
            },
            delete(row) {
                $('#row_delete').off().on('click', function () {
                    deleteRecord(GLOBAL_FN.buildUrl('sales/agent/' + row.attr('data-id')), function () {
                        $('#dataTable').DataTable().ajax.reload(null, false);
                    }, {name: row.find('td').eq(1).text()});
                })
            },
            statusChange(row) {
                $('#row_active,#row_inactive').off().on('click', function () {
                    changeCustomerStatus(GLOBAL_FN.buildUrl('sales/agent/' + row.attr('data-id') + '/status/' + $(this).attr('data-value')), {
                        method: 'POST',
                        data: new FormData(),
                        callBack: 'datatable'
                    }, $(this).attr('data-value'));
                })
            },
        },
    },
    form: {
        open() {
            $('#new').off().on('click', function () {
                webModal.openGlobalModal({
                    title: trans('Add Agent'),
                    url: GLOBAL_FN.buildUrl('sales/agent/create'),
                    content: null,
                    size: 'md',
                    callBack: null
                });
            })
        },
    },
}
