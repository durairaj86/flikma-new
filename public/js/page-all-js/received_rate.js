/* Sales › Agent Rates: every rate received on every enquiry, for reference (read only). The enquiry link opens it on its Carrier rates tab. */
RECEIVED_RATE = {
    tab: 'all',
    load() {
        RECEIVED_RATE.list.dataTable();
    },
    list: {
        load() {
            RECEIVED_RATE.list.dataTable();
        },
        dataTable() {
            GLOBAL_FN.destroyDataTable();
            const esc = v => $('<div>').text(v == null ? '' : String(v)).html();
            const sub = v => v ? `<span class="rr-sub">${esc(v)}</span>` : '';
            const table = $('#dataTable').DataTable({
                processing: false,
                serverSide: true,
                autoWidth: false,
                lengthChange: false,
                pageLength: 25,
                dom: 'rt<"row mt-2"<"col-sm-12 col-md-5"i><"col-sm-12 col-md-7 d-flex justify-content-end"p>>',
                order: [[1, 'desc']],
                ajax: {
                    url: '/sales/received-rates/data',
                    type: 'POST',
                    headers: {'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')},
                    data: d => { d.tab = RECEIVED_RATE.tab; d.from = $('#rrFrom').val(); d.to = $('#rrTo').val(); },
                    dataSrc: json => { $('#dataTable tbody').find('.loading-row').remove(); return json.data; }
                },
                columns: [
                    {data: 'DT_RowIndex', class: 'text-center', orderable: false, searchable: false},
                    {data: 'created_at', render: (d, t, r) => esc(d) + sub(r.source_label)},
                    {data: 'carrier', render: (d, t, r) => `<b>${esc(d)}</b>` + sub(r.agent_name) + sub(r.contact)},
                    {data: 'enquiry_no', orderable: false, render: (d, t, r) => d
                        ? `<a href="/sales/enquiries?open=${encodeURIComponent(r.enquiry_id)}&tab=rates" class="fw-semibold text-decoration-none">${esc(d)}</a>` + sub(r.enquiry_ref) + sub(r.party)
                        : '—'},
                    {data: 'origin', render: (d, t, r) => (r.mode_label ? `<span class="rr-mode">${esc(r.mode_label)}</span>` : '') + esc(r.route) + sub(r.equipment)},
                    {data: 'cost_total', class: 'text-end', render: (d, t, r) => `<span class="rr-amt">${esc(r.quoted || '—')}</span>`
                        + (r.cost_base ? (r.cost_base !== r.quoted ? sub('= ' + r.cost_base) : '') : `<span class="rr-sub text-danger">${esc(trans('Exchange rate missing'))}</span>`)},
                    {data: 'transit_days', render: (d, t, r) => (d ? esc(d) + ' ' + esc(trans('days')) : '—') + sub(r.frequency)},
                    {data: 'valid_until', render: (d, t, r) => esc(d || '—') + (r.expired ? ` <span class="badge rounded-pill bg-danger-subtle text-danger-emphasis">${esc(trans('Expired'))}</span>` : '')},
                    {data: 'status', render: (d, t, r) => {
                        const st = r.state === 'deleted' ? `<span class="badge rounded-pill bg-secondary-subtle text-secondary-emphasis">${esc(trans('Deleted'))}</span>`
                            : r.state === 'pending' ? `<span class="badge rounded-pill bg-warning-subtle text-warning-emphasis"><i class="bi bi-envelope-paper me-1"></i>${esc(trans('Not confirmed'))}</span>`
                            : `<span class="badge rounded-pill bg-success-subtle text-success-emphasis">${esc(trans('Confirmed'))}</span>`;
                        const chosen = r.is_selected ? ` <span class="badge rounded-pill bg-primary-subtle text-primary-emphasis"><i class="bi bi-check2 me-1"></i>${esc(trans('Chosen'))}</span>` : '';
                        return st + chosen + sub(r.confirmed_info);
                    }},
                    {data: null, orderable: false, searchable: false, class: 'text-end', render: (d, t, r) => r.enquiry_no && r.state !== 'deleted'
                        ? `<a href="/sales/enquiries?open=${encodeURIComponent(r.enquiry_id)}&tab=rates" class="btn btn-sm btn-light" title="${esc(trans('Open enquiry'))}" aria-label="${esc(trans('Open enquiry'))}"><i class="bi bi-box-arrow-up-right"></i></a>` : ''},
                ],
                language: {search: ''},
            });
            $('#customSearch').off('.rr').on('keyup.rr input.rr', window.debounceSearch(function () { table.search(this.value).draw(); }));
            $('#rrFrom,#rrTo').off('.rr').on('change.rr', () => table.ajax.reload());
            $('#rrTabs').off('.rr').on('click.rr', '[data-tab]', function () {
                $('#rrTabs [data-tab]').removeClass('active');
                $(this).addClass('active');
                RECEIVED_RATE.tab = this.dataset.tab;
                table.ajax.reload();
            });
            webDataTable.loader(table);
        },
    },
};
