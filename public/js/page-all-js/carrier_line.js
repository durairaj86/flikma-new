// Shipping Lines and Airlines (Masters › Transport Directory): one script, the URL base comes from the table.
CARRIER_LINE = {
    baseUrl: $('#dataTable').data('base-url'),
    actionUrl: $('#dataTable').data('base-url'),
    load() {
        CARRIER_LINE.form.open();
    },
    list: {
        load() {
            CARRIER_LINE.list.dataTable();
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
                    url: '/' + CARRIER_LINE.baseUrl + '/data',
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
                    {targets: [0, 3, 4], searchable: false},
                    {targets: [0, 3], orderable: false},
                ],
                columns: [
                    {data: 'DT_RowIndex', class: 'text-center hide-tooltip fav-index'},
                    {data: 'name'},
                    {data: 'code', defaultContent: ''},
                    {data: 'owner'},
                    {data: 'is_active'},
                    GLOBAL_FN.dataTable.optionButton()
                ],
                language: {
                    search: ""
                },
                deferLoading: 0,

                initComplete: function () {
                    CARRIER_LINE.form.open();
                    webDataTable.actions.menu();
                }
            });
            $('#customSearch').on('keyup input', window.debounceSearch(function () {
                table.search(this.value).draw();
            }));
            webDataTable.loader(table);
            webDataTable.search(table);
        }
    },
    form: {
        open() {
            $('#new').off().on('click', function () {
                webModal.openGlobalModal({
                    title: $('#dataTable').data('add-title'),
                    url: GLOBAL_FN.buildUrl(CARRIER_LINE.baseUrl + '/create'),
                    content: null,
                    size: 'compact',
                    minHeight: 'min-height:0;',
                    callBack: null
                });
            })
        },
    },
}
