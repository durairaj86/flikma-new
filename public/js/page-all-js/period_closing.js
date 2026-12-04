PERIOD_CLOSING = {
    title: trans('Period Closing'),
    baseUrl: 'masters/period-closing',
    actionUrl: 'masters/period-closing',
    load() {
        PERIOD_CLOSING.auto.load();   // first: a problem in the list code must not leave this card half built
        PERIOD_CLOSING.form.open();
    },
    list: {
        load() {
            PERIOD_CLOSING.list.dataTable();
        },
        dataTable() {
            let table = $('#dataTable').DataTable({
                processing: false,
                serverSide: true,
                autoWidth: false,
                lengthChange: false,
                pageLength: 25,
                dom: 'rt<"row mt-2"<"col-sm-12 col-md-5"i><"col-sm-12 col-md-7 d-flex justify-content-end"p>>',
                order: [[1, 'desc']],
                ajax: {
                    url: '/masters/period-closing/data',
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
                    {data: 'year', render: (data, type, row) => row.year},
                    {data: 'closing_date', render: (data, type, row) => row.closing_date},
                    {data: 'notes', render: (data, type, row) => row.notes || '—'},
                    {data: 'is_closed', render: (data, type, row) => row.is_closed},
                    GLOBAL_FN.dataTable.optionButton()
                ],
                language: {
                    search: ""
                },
                deferLoading: 0,
                initComplete: function () {
                    PERIOD_CLOSING.form.open();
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
            PERIOD_CLOSING.list.actions.delete(row);
            PERIOD_CLOSING.list.actions.close(row);
            PERIOD_CLOSING.list.actions.reopen(row);
            PERIOD_CLOSING.list.actions.history(row);
        },
        actions: {
            delete(row) {
                $('#row_delete').off().on('click', function () {
                    $.confirm({
                        title: trans('Confirm Delete'),
                        content: trans('Are you sure you want to delete this period?'),
                        type: 'red',
                        buttons: {
                            cancel: function () {
                            },
                            delete: {
                                text: trans('Delete'),
                                btnClass: 'btn-red',
                                action: function () {
                                    $.ajax({
                                        url: GLOBAL_FN.buildUrl('masters/period-closing/' + row.attr('data-id')),
                                        type: 'DELETE',
                                        dataType: 'json',
                                        headers: {
                                            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                                        },
                                        success: function (res) {
                                            toastr.success(res.message);
                                            $('#dataTable').DataTable().ajax.reload(null, false);
                                        },
                                        error: function (xhr) {
                                            $.alert(xhr.responseJSON?.message || trans('Failed to delete this period.'));
                                        }
                                    });
                                }
                            }
                        }
                    });
                });
            },
            close(row) {
                $('#row_close').off().on('click', function () {
                    $.confirm({
                        title: trans('Close Period'),
                        content: trans('Closing this period LOCKS every transaction dated on or before its closing date. This cannot be undone by regular users. Continue?'),
                        type: 'orange',
                        buttons: {
                            cancel: function () {
                            },
                            close: {
                                text: trans('Close Period'),
                                btnClass: 'btn-warning',
                                action: function () {
                                    $.ajax({
                                        url: GLOBAL_FN.buildUrl('masters/period-closing/' + row.attr('data-id') + '/close'),
                                        type: 'POST',
                                        dataType: 'json',
                                        headers: {
                                            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                                        },
                                        success: function (res) {
                                            toastr.success(res.message);
                                            $('#dataTable').DataTable().ajax.reload(null, false);
                                        },
                                        error: function (xhr) {
                                            $.alert(xhr.responseJSON?.message || trans('Failed to close this period.'));
                                        }
                                    });
                                }
                            }
                        }
                    });
                });
            },
            reopen(row) {
                $('#row_reopen').off().on('click', function () {
                    $.confirm({
                        title: trans('Reopen Period'),
                        content: trans('Reopening this period unlocks every transaction dated on or before its closing date for editing again. Continue?'),
                        type: 'orange',
                        buttons: {
                            cancel: function () {
                            },
                            reopen: {
                                text: trans('Reopen Period'),
                                btnClass: 'btn-warning',
                                action: function () {
                                    $.ajax({
                                        url: GLOBAL_FN.buildUrl('masters/period-closing/' + row.attr('data-id') + '/reopen'),
                                        type: 'POST',
                                        dataType: 'json',
                                        headers: {
                                            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                                        },
                                        success: function (res) {
                                            toastr.success(res.message);
                                            $('#dataTable').DataTable().ajax.reload(null, false);
                                        },
                                        error: function (xhr) {
                                            $.alert(xhr.responseJSON?.message || trans('Failed to reopen this period.'));
                                        }
                                    });
                                }
                            }
                        }
                    });
                });
            },
            history(row) {
                $('#row_history').off().on('click', function () {
                    PERIOD_CLOSING.history(row.attr('data-id'));
                });
            }
        }
    },
    // created / edited / closed / reopened / deleted, with who and when: one period's, or every period's (deleted ones too)
    history(id) {
        webModal.openGlobalModal({
            title: trans('History'),
            url: GLOBAL_FN.buildUrl('masters/period-closing/' + (id ? id + '/' : '') + 'history'),
            content: null,
            size: 'l',
            callBack: null
        });
    },
    form: {
        open() {
            $('#new').off().on('click', function () {
                webModal.openGlobalModal({
                    title: trans('New Period'),
                    url: GLOBAL_FN.buildUrl('masters/period-closing/create'),
                    content: null,
                    size: 'compact',
                    callBack: null
                });
            })
            $('#period-history').off().on('click', function () {
                PERIOD_CLOSING.history(null);
            });
        },
    },
    // Automatic closing card: set once, the scheduler closes the period by itself (App\Services\Finance\PeriodAutoClose)
    auto: {
        load() {
            const $card = $('#auto-close-card');
            if (!$card.length) return;
            if (typeof initTomSelectForm === 'function') initTomSelectForm(null, false, '#auto-unit');
            const sync = () => {
                const on = $('#auto-on').is(':checked');
                $('#auto-fields').toggleClass('opacity-50', !on);
                if (!on) { $('#auto-preview').text(''); return; }
                const after = Math.min(24, parseInt($('#auto-after').val(), 10) || 0);
                $.get(GLOBAL_FN.buildUrl('masters/period-closing/auto'), {unit: $('#auto-unit').val(), after: after}, function (r) {
                    let t = trans('Today this locks everything up to') + ' ' + r.locked_until + '.';
                    if (r.next_on) t += ' ' + trans('On') + ' ' + r.next_on + ' ' + trans('it moves up to') + ' ' + r.next_to + '.';
                    $('#auto-preview').text(t);
                });
            };
            $('#auto-on, #auto-unit').off('change.auto').on('change.auto', sync);
            $('#auto-after').off('input.auto').on('input.auto', window.debounceSearch ? window.debounceSearch(sync) : sync);
            sync();
            $('#auto-save').off('click').on('click', function () {
                const on = $('#auto-on').is(':checked');
                const after = parseInt($('#auto-after').val(), 10);
                if (isNaN(after) || after < 0 || after > 24) { toastr.error(trans('Enter the months to keep open, from 0 to 24.')); return; }
                const save = () => $.ajax({
                    url: GLOBAL_FN.buildUrl('masters/period-closing/auto'),
                    type: 'POST',
                    dataType: 'json',
                    headers: {'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')},
                    data: {period_auto: on ? 'on' : 'off', period_auto_unit: $('#auto-unit').val(), period_auto_after: after},
                    success: function (res) {
                        toastr.success(res.message);
                        $('#dataTable').DataTable().ajax.reload(null, false);
                        sync();
                    },
                    error: function (xhr) {
                        $.alert(xhr.responseJSON?.message || trans('Failed to save.'));
                    }
                });
                if (!on) { save(); return; }
                $.confirm({
                    title: $card.data('confirm-title'),
                    content: $card.data('confirm-text') + '<br><b>' + $('#auto-preview').text() + '</b>',
                    type: 'orange',
                    buttons: {
                        cancel: {text: $card.data('confirm-no')},
                        confirm: {text: $card.data('confirm-yes'), btnClass: 'btn-warning', action: save}
                    }
                });
            });
        },
    },
}
