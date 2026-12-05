/* Customer Tracker: one line per customer / prospect (the sales workbook's CRM sheet). */
CRM_TRACKER = {
    load() {
        initTomSelectForm($('#trkFilters'));
        $('#trkShow, #trkSalesperson, #trkRank').off('change.trk').on('change.trk', () => $('#dataTable').DataTable().ajax.reload());
        // status tabs: All, then every status that has lines
        $('#trkStatusTabs').off('click.trk').on('click.trk', '.nav-link', function () {
            $('#trkStatus').val($(this).data('status') || '');
            $('#trkStatusTabs .nav-link').removeClass('active');
            $(this).addClass('active');
            $('#dataTable').DataTable().ajax.reload();
        });
        $('#trkExport').off().on('click', function () {
            window.location.href = GLOBAL_FN.buildUrl('sales/tracker/export') + '?' + $.param(CRM_TRACKER.filters());
        });
    },
    renderTabs(byStatus) {
        const e = v => $('<span>').text(v == null ? '' : String(v)).html();
        const current = $('#trkStatus').val() || '';
        const total = Object.values(byStatus).reduce((a, b) => a + b, 0);
        let html = '<li class="nav-item"><button type="button" class="nav-link ' + (current === '' ? 'active' : '') + '" data-status="">' + e(trans('All')) + ' <span class="n">' + total + '</span></button></li>';
        (window.TRACKER_STATUSES || []).forEach(function (s) {
            const n = byStatus[s.key] || 0;
            if (n || current === s.key) {
                html += '<li class="nav-item"><button type="button" class="nav-link ' + (current === s.key ? 'active' : '') + '" data-status="' + e(s.key) + '">' + e(s.label) + ' <span class="n">' + n + '</span></button></li>';
            }
        });
        $('#trkStatusTabs').html(html);
    },
    filters() {
        return {
            show: $('#trkShow').val(),
            salesperson_id: $('#trkSalesperson').val() || '',
            rank: $('#trkRank').val() || '',
            status: $('#trkStatus').val() || '',
            q: $('#customSearch').val() || '',
        };
    },
    list: {
        load() {
            CRM_TRACKER.list.dataTable();
        },
        dataTable() {
            GLOBAL_FN.destroyDataTable();
            const e = v => $('<span>').text(v == null ? '' : String(v)).html();
            const dash = '<span class="text-muted">—</span>';
            const table = $('#dataTable').DataTable({
                processing: false,
                serverSide: true,
                autoWidth: false,
                lengthChange: false,
                pageLength: 50,
                ordering: false,
                dom: 'rt<"row mt-2"<"col-sm-12 col-md-5"i><"col-sm-12 col-md-7 d-flex justify-content-end"p>>',
                ajax: {
                    url: GLOBAL_FN.buildUrl('sales/tracker/data'),
                    type: 'POST',
                    data: function (d) {
                        Object.assign(d, CRM_TRACKER.filters());
                    },
                    dataSrc: function (json) {
                        $('#dataTable tbody').find('.loading-row').remove();
                        const c = json.counts || {};
                        $('#kpiLines').text(c.lines || 0);
                        $('#kpiRankA').html(c.rank_a ? e(trans('Rank')) + ' A: ' + c.rank_a : '&nbsp;');
                        $('#kpiAttention').text(c.attention || 0);
                        const pct = c.lines ? Math.round((c.attention || 0) * 100 / c.lines) : 0;
                        $('#kpiRing').css('--p', pct + '%').toggle(!!c.lines);
                        $('#kpiRingText').text(pct + '%');
                        // lines by rank: a bar each
                        const ranks = c.ranks || {}, maxRank = Math.max(1, ...Object.values(ranks));
                        $('#kpiRanks').html(Object.keys(ranks).map(r => '<span title="' + e(trans('Rank')) + ' ' + e(r) + ': ' + ranks[r] + '"><i style="height:' + Math.round(ranks[r] / maxRank * 28) + 'px"></i>' + e(r) + '</span>').join(''));
                        $('#kpiStale').text(c.stale || 0);
                        $('#kpiNever').html(c.never ? e(trans('Never contacted')) + ': ' + c.never : '&nbsp;');
                        $('#kpiOverdue').text(c.overdue || 0);
                        $('#kpiAvg').html(c.avg_days !== null && c.avg_days !== undefined ? e(trans('Average')) + ' ' + c.avg_days + ' ' + e(trans('days since contact')) : '&nbsp;');
                        $('#kpiSelling').text(c.selling || '0.00');
                        $('#kpiMargin').html(c.margin ? e(trans('Margin')) + ' ' + e(c.margin) : '&nbsp;');
                        CRM_TRACKER.renderTabs(json.by_status || {});
                        return json.data;
                    }
                },
                columns: [
                    {
                        // name (links to the record), kind, number, place and contact
                        data: 'name', class: 'ps-3', render: function (data, type, r) {
                            const initials = String(data || '?').trim().split(/\s+/).slice(0, 2).map(w => w.charAt(0)).join('').toUpperCase();
                            const tones = ['bg-primary-subtle text-primary', 'bg-success-subtle text-success', 'bg-warning-subtle text-warning-emphasis', 'bg-info-subtle text-info-emphasis', 'bg-danger-subtle text-danger'];
                            const tone = tones[(parseInt(r.id) || 0) % tones.length];
                            return '<div class="d-flex gap-2 align-items-start"><div class="trk-av ' + tone + '">' + e(initials) + '</div><div>' +
                                '<a href="' + CRM.openUrl(r.type, r.id) + '" class="fw-semibold text-dark text-decoration-none">' + e(data) + '</a>' +
                                '<div class="trk-sub">' + e(r.kind) + (r.no ? ' · ' + e(r.no) : '') + (r.location ? ' · ' + e(r.location) : '') + '</div>' +
                                (r.contact ? '<div class="trk-sub"><i class="bi bi-person me-1"></i>' + e(r.contact) + '</div>' : '') +
                                (r.phone ? '<div class="trk-sub"><i class="bi bi-telephone me-1"></i>' + e(r.phone) + '</div>' : '') +
                                (r.email ? '<div class="trk-sub"><i class="bi bi-envelope me-1"></i>' + e(r.email) + '</div>' : '') + '</div></div>';
                        }
                    },
                    {
                        data: 'rank', render: function (data, type, r) {
                            const rank = data ? '<span class="trk-rank r-' + e(data) + '">' + e(data) + '</span>' : dash;
                            const hint = r.suggested_rank && r.suggested_rank !== data
                                ? '<div class="trk-sub" title="' + trans('Suggested from the score') + '">' + trans('Suggested') + ' ' + e(r.suggested_rank) + '</div>' : '';
                            return rank + hint;
                        }
                    },
                    {
                        data: 'status_label', render: function (data, type, r) {
                            return '<span class="badge rounded-pill" style="' + (window.TRACKER_STATUS_STYLE[r.status] || '') + '">' + e(data) + '</span>';
                        }
                    },
                    {
                        data: 'route', render: function (data, type, r) {
                            const extra = [r.service, r.volume, r.incoterm].filter(Boolean).map(e).join(' · ');
                            return (data ? e(data) : dash) + (extra ? '<div class="trk-sub">' + extra + '</div>' : '');
                        }
                    },
                    {data: 'handled_by', render: d => d ? e(d) : dash},
                    {
                        data: 'selling_fmt', class: 'text-end trk-hl', render: function (data, type, r) {
                            if (!data) return dash;
                            const m = r.margin_fmt ? '<div class="trk-sub ' + (r.margin < 0 ? 'text-danger' : 'text-success') + '">' + e(r.margin_fmt) +
                                (r.margin_pct !== null ? ' (' + e(r.margin_pct) + '%)' : '') + '</div>' : '';
                            return '<div class="fw-semibold">' + e(data) + '</div>' + m;
                        }
                    },
                    {
                        data: 'score', class: 'trk-hl', render: function (data, type, r) {
                            return '<span class="fw-bold">' + e(data) + '</span>' +
                                '<div class="trk-sub text-nowrap" title="' + trans('Touches') + ' · ' + trans('RFQs') + ' · ' + trans('Jobs') + '">' +
                                '<i class="bi bi-hand-index me-1"></i>' + e(r.touches) + ' · <i class="bi bi-file-earmark-text me-1"></i>' + e(r.rfqs) + ' · <i class="bi bi-box-seam me-1"></i>' + e(r.jobs) + '</div>';
                        }
                    },
                    {
                        data: 'last_action', class: 'trk-hl', render: function (data, type, r) {
                            if (!data) return '<span class="trk-chip ' + (r.stale ? 'bg-danger-subtle text-danger' : 'bg-light text-secondary border') + '">' + trans('No contact yet') + '</span>';
                            const days = r.days_since === 0 ? trans('today') : trans(':n days ago').replace(':n', r.days_since);
                            return '<span class="badge rounded-pill" style="' + r.last_style + '">' + e(data) + '</span>' +
                                '<div class="trk-sub ' + (r.stale ? 'trk-late' : '') + '">' + e(r.last_at) + ' · ' + e(days) + '</div>';
                        }
                    },
                    {
                        data: 'next_action', class: 'trk-hl', render: function (data, type, r) {
                            if (!data) return '<span class="text-muted">' + trans('Not set') + '</span>';
                            return '<div class="fw-medium">' + e(data) + '</div><div class="trk-sub ' + (r.next_overdue ? 'trk-late' : '') + '">' + e(r.next_at) + '</div>' +
                                (r.next_overdue ? '<span class="trk-chip bg-danger-subtle text-danger mt-1">' + trans('Overdue') + '</span>' : '');
                        }
                    },
                    {
                        data: null, class: 'text-end pe-3', render: function (data, type, r) {
                            return '<button type="button" class="btn btn-sm btn-outline-primary rounded-pill trk-log text-nowrap" data-type="' + e(r.type) + '" data-id="' + e(r.id) + '">' +
                                '<i class="bi bi-plus-lg me-1"></i>' + trans('Log') + '</button>';
                        }
                    },
                ],
                language: {search: ''},
            });
            $('#customSearch').off('keyup input').on('keyup input', window.debounceSearch(function () {
                table.ajax.reload();
            }));
            $('#dataTable').off('click.trk').on('click.trk', '.trk-log', function () {
                CRM.logActivity($(this).data('type'), $(this).data('id'), () => table.ajax.reload(null, false));
            });
            webDataTable.loader(table);
        },
    },
};
