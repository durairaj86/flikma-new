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
                    dataSrc: function (json) {
                        $('#dataTable tbody').find('.loading-row').remove();
                        return json.data;
                    }
                },
                columnDefs: [
                    {targets: [0], searchable: false},
                    {targets: [0], orderable: false},
                ],
                columns: [
                    {data: 'DT_RowIndex', class: 'text-center hide-tooltip fav-index'},
                    {data: 'name', render: (data) => `<span class="fw-semibold">${$('<div>').text(data || '').html()}</span>`},
                    {data: 'contact_person', render: (data) => $('<div>').text(data || '-').html()},
                    {data: 'email', render: (data) => $('<div>').text(data || '').html()},
                    {data: 'phone', render: (data) => $('<div>').text(data || '-').html()},
                    {data: 'country', render: (data, type, row) => $('<div>').text([row.city, data].filter(Boolean).join(', ') || '-').html()},
                    {data: 'is_active'},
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
            $('#customSearch').on('keyup input', window.debounceSearch(function () {
                table.search(this.value).draw();
            }));
            webDataTable.loader(table);
            webDataTable.search(table);
        },
        extraActions(row) {
            AGENT.list.actions.statusChange(row);
            AGENT.list.actions.delete(row);
        },
        actions: {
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
