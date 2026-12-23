CRM_FOLLOW_UP = {
    title: trans('Activity'),
    baseUrl: 'sales/activity',
    actionUrl: 'sales/activity',
    load() {
        $('#new').off().on('click', () => CRM.logActivity(null, null));
        initTomSelectForm($('#fuFilters'));
        $('#fuOwner, #fuAction, #fuType').off().on('change', () => CRM_FOLLOW_UP.list.dataTable());
    },
    list: {
        load(activeTab) {
            CRM_FOLLOW_UP.list.dataTable(activeTab);
        },
        dataTable(activeTab = null) {
            GLOBAL_FN.destroyDataTable();
            activeTab = (activeTab && (typeof activeTab !== 'object')) ? activeTab : $('#listTabs').find('li button.active').attr('id');
            const e = v => $('<span>').text(v == null ? '' : String(v)).html();
            let table = $('#dataTable').DataTable({
                processing: false,
                serverSide: true,
                autoWidth: false,
                lengthChange: false,
                pageLength: 25,
                dom: 'rt<"row mt-2"<"col-sm-12 col-md-5"i><"col-sm-12 col-md-7 d-flex justify-content-end"p>>',
                order: [[0, activeTab === 'done' ? 'desc' : 'asc']],
                ajax: {
                    url: GLOBAL_FN.buildUrl('sales/follow-up/data'),
                    type: 'POST',
                    data: function (d) {
                        d.tab = activeTab;
                        d.owner = $('#fuOwner').val();
                        d.action = $('#fuAction').val();
                        d.type = $('#fuType').val();
                    },
                    dataSrc: function (json) {
                        $('#dataTable tbody').find('.loading-row').remove();
                        GLOBAL_FN.setStatusCounts(json.statusCounts);
                        CRM_FOLLOW_UP.list.setSummary(json.summary || {});
                        // first visit: nothing overdue → open the first tab that has work, once (a tab the user picks stays)
                        const c = json.statusCounts || {};
                        if (!CRM_FOLLOW_UP.autoTabDone) {
                            CRM_FOLLOW_UP.autoTabDone = true;
                            const next = activeTab === 'overdue' && !+c.overdue && ['today', 'upcoming'].find(k => +c[k] > 0);
                            if (next) setTimeout(() => $('#' + next).trigger('click'), 0);
                        }
                        return json.data;
                    }
                },
                columnDefs: [
                    {targets: [1, 2, 4, 5, 6], orderable: false},
                    {targets: [0, 1, 2, 4, 5, 6], searchable: false},
                ],
                columns: [
                    {
                        // when: date and time, and how far away (or late) it is
                        data: 'follow_up_at', class: 'ps-3 fu-hl', render: function (data, type, row) {
                            const n = +row.due_in;
                            let rel = '';
                            if (row.done) rel = '<span class="fu-badge bg-success-subtle text-success">' + trans('Done') + ' ' + e(row.follow_up_done_at) + '</span>';
                            else if (row.overdue_days > 0) rel = '<span class="fu-badge bg-danger-subtle text-danger">' + (row.overdue_days === 1 ? trans('1 day late') : trans(':n days late').replace(':n', row.overdue_days)) + '</span>';
                            else if (n === 0) rel = '<span class="fu-badge bg-warning-subtle text-warning-emphasis">' + trans('Today') + '</span>';
                            else rel = '<span class="fu-badge bg-primary-subtle text-primary">' + (n === 1 ? trans('Tomorrow') : trans('In :n days').replace(':n', n)) + '</span>';
                            return '<div class="fw-semibold ' + (!row.done && row.overdue_days > 0 ? 'fu-overdue' : '') + '">' + e(String(data || '').substring(0, 10)) + '</div>'
                                + '<div class="fu-sub">' + e(String(data || '').substring(11)) + '</div><div class="mt-1">' + rel + '</div>';
                        }
                    },
                    {
                        // who or what: kind, name, number, contact and one line of context
                        data: 'subject', render: function (s) {
                            const tone = {prospect: 'bg-info-subtle text-info-emphasis', customer: 'bg-primary-subtle text-primary', enquiry: 'bg-warning-subtle text-warning-emphasis', quotation: 'bg-success-subtle text-success'}[s.type] || 'bg-light text-secondary border';
                            return '<span class="fu-badge ' + tone + '">' + e(s.kind) + '</span> <span class="fu-sub">' + e(s.no) + '</span>'
                                + '<div class="fw-semibold">' + e(s.name) + '</div>'
                                + (s.meta ? '<div class="fu-sub">' + e(s.meta) + '</div>' : '')
                                + (s.phone ? '<div class="fu-sub"><i class="bi bi-telephone me-1"></i>' + e(s.phone) + '</div>' : '')
                                + (s.email ? '<div class="fu-sub"><i class="bi bi-envelope me-1"></i>' + e(s.email) + '</div>' : '');
                        }
                    },
                    {
                        data: 'action_name', render: function (data, type, row) {
                            return '<span class="badge rounded-pill" style="' + row.action_style + '">' + e(data) + '</span>'
                                + (row.activity_at ? '<div class="fu-sub mt-1">' + trans('Logged') + ' ' + e(String(row.activity_at).substring(0, 10)) + '</div>' : '');
                        }
                    },
                    {
                        data: 'notes', render: function (data) {
                            const text = String(data || '');
                            return text ? '<div style="max-width:360px">' + e(text) + '</div>' : '<span class="text-muted">—</span>';
                        }
                    },
                    {
                        data: 'assignee_name', render: function (data) {
                            if (!data) return '<span class="text-muted">—</span>';
                            const initials = String(data).trim().split(/\s+/).slice(0, 2).map(w => w.charAt(0)).join('').toUpperCase();
                            return '<div class="d-flex align-items-center gap-2"><span class="fu-av">' + e(initials) + '</span><span>' + e(data) + '</span></div>';
                        }
                    },
                    {
                        // one-click: tick it off (or take it back)
                        data: 'done', class: 'text-center', render: function (done) {
                            return done
                                ? '<button type="button" class="btn btn-sm btn-outline-secondary rounded-pill fu-undo-btn"><i class="bi bi-arrow-counterclockwise me-1"></i>' + trans('Reopen') + '</button>'
                                : '<button type="button" class="btn btn-sm btn-outline-success rounded-pill fu-done-btn"><i class="bi bi-check2 me-1"></i>' + trans('Done') + '</button>';
                        }
                    },
                    GLOBAL_FN.dataTable.optionButton(true, true)
                ],
                language: {search: ''},
                deferLoading: 0,
                initComplete: function () {
                    webDataTable.actions.menu();
                }
            });
            $('#customSearch').off('keyup input').on('keyup input', window.debounceSearch(function () {
                table.search(this.value).draw();
            }));
            webDataTable.loader(table);
            webDataTable.search(table);
        },
        setSummary(sm) {
            $('#sumOverdue').text(sm.overdue || 0);
            $('#sumOldest').html(sm.oldest_days ? trans('Oldest :n days late').replace(':n', sm.oldest_days) : trans('Nothing late'));
            $('#sumToday').text(sm.today || 0);
            $('#sumNext7').text(sm.next7 || 0);
            $('#sumUpcoming').html(sm.upcoming ? trans(':n planned in all').replace(':n', sm.upcoming) : '&nbsp;');
            // bars: how many fall due on each of the next 7 days
            const week = sm.week || [], max = Math.max(1, ...week.map(d => d.n));
            $('#sumWeek').html(week.map(d => '<span title="' + d.label + ': ' + d.n + '"><i style="height:' + Math.round(d.n / max * 30) + 'px"></i>' + d.label.substring(0, 2) + '</span>').join(''));
            $('#sumDone').text(sm.done30 || 0);
            const pct = sm.on_time_pct;
            $('#sumOnTime').html(pct === null || pct === undefined ? '&nbsp;' : pct + '% ' + trans('on time'));
            $('#sumRing').css('--p', (pct || 0) + '%').toggle(pct !== null && pct !== undefined);
            $('#sumRingText').text(pct === null || pct === undefined ? '' : pct + '%');
        },
        // done: tick it off, then offer to log what happened (keyboard: Enter on "Log outcome")
        complete($row) {
            const reload = () => $('#dataTable').DataTable().ajax.reload(null, false);
            CRM.markDone($row.attr('data-id'), function (res) {
                reload();
                appConfirm({
                    title: trans('Follow-up done'),
                    message: trans('Log what happened and set the next follow-up?'),
                    button: trans('Log outcome'),
                    btnClass: 'btn-primary',
                    tone: 'success',
                    icon: 'bi-journal-plus',
                    focusConfirm: true,
                    onConfirm: () => CRM.logActivity(res.subject_type, res.subject_id)
                });
            });
        },
        extraActions(row) {
            const reload = () => $('#dataTable').DataTable().ajax.reload(null, false);
            $('#row_done').off().on('click', function () {
                CRM_FOLLOW_UP.list.complete(row);
            });
            $('#row_undone').off().on('click', function () {
                CRM.markDone(row.attr('data-id'), reload, true);
            });
            $('#row_log_activity').off().on('click', function () {
                CRM.logActivity(row.attr('data-subject-type'), row.attr('data-subject-id'));
            });
            $('#row_open').off().on('click', function () {
                window.location.href = CRM.openUrl(row.attr('data-subject-type'), row.attr('data-subject-id'));
            });
            $('#row_delete').off().on('click', function () {
                deleteRecord(GLOBAL_FN.buildUrl('sales/activity/' + row.attr('data-id')), reload, {title: trans('Delete activity?')});
            });
        }
    },
    form: {
        openCallback() {
            // the edit form is opened by the shared row Edit action: wire its "With" picker once Tom Select is on
            setTimeout(CRM.bindActivityForm, 0);
        }
    }
}

// the one-click Done / Reopen buttons in the list
$(document).off('click.fuQuick').on('click.fuQuick', '.fu-done-btn, .fu-undo-btn', function (e) {
    e.preventDefault();
    e.stopPropagation();
    const $row = $(this).closest('tr');
    if ($(this).hasClass('fu-done-btn')) CRM_FOLLOW_UP.list.complete($row);
    else CRM.markDone($row.attr('data-id'), () => $('#dataTable').DataTable().ajax.reload(null, false), true);
});
