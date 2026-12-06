@section('page-title', __('Provisional Cost'))
@section('hide-topbar', true)
{{--
    Provisional costs: what a supplier is expected to bill for a job, before the invoice arrives. Not posted to the accounts. It counts in
    the job's estimated cost and profit until a supplier invoice from the same supplier is approved on the same job: then it shows
    "Replaced by ..." by itself. Self-contained page: its own table, form modal and handlers.
--}}
<x-app-layout>
    <style>
        .pc-tile { border: 1px solid #e9ecef; border-radius: 10px; padding: 9px 14px; background: #fff; height: 100%; }
        .pc-tile small { display: block; color: #6c757d; font-size: 11px; text-transform: uppercase; letter-spacing: .04em; font-weight: 600; }
        .pc-tile b { font-size: 19px; font-variant-numeric: tabular-nums; white-space: nowrap; }
        .pc-tile em { font-style: normal; font-size: 11px; color: #94a3b8; margin-left: 4px; }
        #dataTable td { vertical-align: top; }
        .pc-sub { display: block; font-size: 11.5px; color: #8a94a0; margin-top: 2px; }
        /* the tabs look like the other lists: inactive = soft grey with an amber icon, active = blue with a white icon */
        #listTabs .status-btn:not(.active) { background: #f1f3f5; color: #495057; }
        #listTabs .status-btn:not(.active) > span:first-child > i { color: var(--bs-warning) !important; }
        #listTabs .status-btn.active { background: rgb(13, 110, 253) !important; color: #fff !important; }
        #listTabs .status-btn.active > span:first-child > i { color: #fff !important; }
        .pc-title { display: none; } body:not(.has-top-header) .pc-title { display: block; }
    </style>
    <main class="gmail-content bg-white px-3">
        <div class="d-flex align-items-center justify-content-between gap-2 flex-wrap pt-2 pb-0">
            <div class="d-flex align-items-center gap-2 pc-title"><h4 class="fw-bold text-dark mb-0">@yield('page-title')</h4></div>
            <div class="d-flex align-items-center gap-2 ms-auto">
                @if(userCan('finances.provisional-costs', 'create'))
                    <button class="btn btn-primary rounded-pill px-4" id="new">{{ __('New Provisional Cost') }}</button>
                @endif
            </div>
        </div>
        <p class="text-muted small mt-2 mb-0">{{ __('The cost a supplier is expected to bill for a job, before the invoice arrives. It is not posted to the accounts; it is replaced by itself when the supplier\'s invoice is approved on the same job.') }}</p>

        <div id="filterPanel" class="card shadow-sm border-0 d-none filter-panel-card mt-3">
            <div class="card-header bg-white border-0 pt-3 pb-0">
                <div class="d-flex align-items-center gap-2">
                    <span class="filter-panel-icon"><i class="bi bi-funnel-fill"></i></span>
                    <h6 class="mb-0 fw-semibold">{{ __('Filters') }}</h6>
                </div>
            </div>
            <div class="card-body pt-3">
                <form id="list-filter" method="post" novalidate="novalidate">
                    @csrf
                    <div class="row g-4">
                        <div class="col-md-6 col-xl-4 form-filter">
                            <label class="form-label fw-medium filter-label-row">{{ __('Date') }}</label>
                            <div class="filter-date-range">
                                <input type="date" class="form-control datepicker from-date default-filter" id="filter-from-date" name="filter-from-date" data-min-date="01-01-2000" data-max-date="31-12-2099"
                                       value="{{ \Carbon\Carbon::today()->subYear()->startOfYear()->format('d-m-Y') }}">
                                <i class="bi bi-arrow-right filter-date-range-arrow"></i>
                                <input type="date" class="form-control datepicker to-date default-filter" id="filter-to-date" name="filter-to-date" data-min-date="01-01-2000" data-max-date="31-12-2099"
                                       value="{{ \Carbon\Carbon::today()->format('d-m-Y') }}">
                            </div>
                        </div>
                        <div class="col-md-6 col-xl-4 form-filter">
                            <label class="form-label fw-medium filter-label-row">{{ __('Supplier') }}</label>
                            <x-common.suppliers multiple="true"></x-common.suppliers>
                        </div>
                        <div class="col-md-6 col-xl-4 form-filter">
                            <label class="form-label fw-medium filter-label-row">{{ __('Job') }}</label>
                            <x-common.jobs name="filter-job" id="filter-job" :placeholder="__('All Jobs')" />
                        </div>
                    </div>
                    <div class="text-center mt-4 pt-2 border-top filter-panel-actions">
                        <button class="btn btn-primary btn-round px-4" type="button" id="apply-filter">
                            <i class="bi bi-search me-1"></i> {{ __('Search') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 py-3">
            <div class="align-items-center flex-shrink-0">
                <ul class="nav align-items-center" id="listTabs" role="tablist">
                    <li class="nav-item me-2"><button type="button" class="nav-link px-3 py-2 d-flex align-items-center justify-content-between status-btn active" id="waiting"><span><i class="bi bi-hourglass-split me-1"></i> {{ __('Waiting') }} -</span><span class="status-count ms-2" id="waitingCount">0</span></button></li>
                    <li class="nav-item me-2"><button type="button" class="nav-link px-3 py-2 d-flex align-items-center justify-content-between status-btn" id="replaced"><span><i class="bi bi-check-circle me-1"></i> {{ __('Replaced') }} -</span><span class="status-count ms-2" id="replacedCount">0</span></button></li>
                    <li class="nav-item"><button type="button" class="nav-link px-3 py-2 d-flex align-items-center justify-content-between status-btn" id="cancelled"><span><i class="bi bi-x-circle me-1"></i> {{ __('Cancelled') }} -</span><span class="status-count ms-2" id="cancelledCount">0</span></button></li>
                </ul>
            </div>
            <div class="d-flex align-items-center gap-2">
                <div class="search-box position-relative">
                    <i class="bi bi-search position-absolute top-50 start-0 translate-middle-y ms-3 text-muted"></i>
                    <input type="text" id="customSearch" class="form-control rounded-pill ps-5" placeholder="{{ __('Search...') }}" aria-label="{{ __('Search...') }}">
                </div>
                <button class="btn btn-icon-search rounded-circle" id="toggle-summary" type="button" title="{{ __('Hide Summary') }}" aria-label="{{ __('Hide Summary') }}"><i class="bi bi-eye-slash"></i></button>
                <button class="btn btn-icon-search rounded-circle" id="filter-box" type="button" title="{{ __('Filter') }}" aria-label="{{ __('Filter') }}"><i class="bi bi-funnel"></i></button>
            </div>
        </div>

        <div class="container-fluid pb-3 px-0" id="summary-cards"><div class="row g-3" id="pcSummary">
            <div class="col-6 col-lg-3"><div class="pc-tile"><small>{{ __('Waiting for invoice') }}</small><b class="text-warning" id="pcWaiting">0</b><em id="pcWaitingAmt"></em></div></div>
            <div class="col-6 col-lg-3"><div class="pc-tile"><small>{{ __('Oldest waiting') }}</small><b id="pcOldest">—</b><em id="pcOldestJob"></em></div></div>
            <div class="col-6 col-lg-3"><div class="pc-tile"><small>{{ __('Replaced this month') }}</small><b class="text-success" id="pcReplaced">0</b></div></div>
            <div class="col-6 col-lg-3"><div class="pc-tile"><small>{{ __('Total open amount') }}</small><b id="pcOpenAmt">0.00</b><em id="pcCur"></em></div></div>
        </div>
        </div>

        <div class="shadow bdr-r-10 py-3 flex-grow-1">
            <div class="d-flex justify-content-between px-3 flex-shrink-0"><div id="filtered-data"></div></div>
            <div>
                <table class="table align-middle dataTable list-head" id="dataTable" data-empty-noun="{{ __('provisional costs') }}">
                    <thead><tr>
                        <th>{{ __('Provisional No') }}</th><th>{{ __('Job') }}</th><th>{{ __('Supplier') }}</th><th>{{ __('Description') }}</th>
                        <th class="text-end">{{ __('Expected amount') }}</th><th>{{ __('Date') }}</th><th>{{ __('Status') }}</th><th></th>
                    </tr></thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </main>

    <div class="modal fade" id="pcModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered" style="max-width:640px;"><div class="modal-content"></div></div>
    </div>

    <script>
        $(function () {
            let tab = 'waiting', table = null;
            const T = {
                waiting: @json(__('Waiting')), day: @json(__('day')), days: @json(__('days')), replacedBy: @json(__('Replaced by')), cancelled: @json(__('Cancelled')),
                edit: @json(__('Edit')), history: @json(__('History')), cancel: @json(__('Cancel this provisional cost')), confirm: @json(__('Cancel this provisional cost?')), yes: @json(__('Yes')), no: @json(__('No')), title: @json(__('Confirm')),
            };
            const canEdit = @json(userCan('finances.provisional-costs', 'edit'));
            const esc = v => $('<div>').text(v == null ? '' : v).html();
            const csrf = () => $('meta[name="csrf-token"]').attr('content');
            const fmt = n => Number(n || 0).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});

            function load() {
                if ($.fn.DataTable.isDataTable('#dataTable')) { table.destroy(); $('#dataTable tbody').empty(); }
                table = $('#dataTable').DataTable({
                    serverSide: true, processing: false, autoWidth: false, lengthChange: false, pageLength: 25, ordering: false,
                    dom: 'rt<"row mt-2"<"col-sm-12 col-md-5"i><"col-sm-12 col-md-7 d-flex justify-content-end"p>>',
                    ajax: {
                        url: '/invoice/provisional-cost/data', type: 'POST', data: d => { d.tab = tab; d.customSearch = $('#customSearch').val(); d._token = csrf(); d.filterData = filters(); },
                        dataSrc: function (json) {
                            const c = json.cards || {}, n = json.counts || {};
                            $('#pcWaiting').text(c.waiting_count || 0); $('#pcWaitingAmt').text(c.waiting_count ? '· ' + fmt(c.waiting_amount) + ' ' + (c.currency || '') : '');
                            $('#pcOldest').text(c.oldest_days != null ? c.oldest_days + ' ' + T.days : '—'); $('#pcOldestJob').text(c.oldest_job || '');
                            $('#pcReplaced').text(c.replaced_month || 0); $('#pcOpenAmt').text(fmt(c.waiting_amount)); $('#pcCur').text(c.currency || '');
                            $('#waitingCount').text(n.waiting || 0); $('#replacedCount').text(n.replaced || 0); $('#cancelledCount').text(n.cancelled || 0);
                            return json.data;
                        },
                    },
                    columns: [
                        {data: 'row_no', render: (d, t, r) => `<span class="fw-bold text-primary">${esc(d)}</span>`},
                        {data: 'job_no', render: (d, t, r) => `${esc(d)}<span class="pc-sub">${esc(r.customer)}</span>`},
                        {data: 'supplier_name', render: d => esc(d)},
                        {data: 'description', render: (d, t, r) => esc(d) + (r.note ? `<span class="pc-sub">${esc(r.note)}</span>` : '')},
                        {data: 'amount_f', class: 'text-end', render: (d, t, r) => `<b>${esc(d)}</b><span class="pc-sub">${esc(r.currency)}</span>`},
                        {data: 'date_f', render: d => esc(d)},
                        {data: 'status', render: function (d, t, r) {
                            if (d == 2) return `<span class="badge rounded-pill bg-success-subtle text-success-emphasis">${esc(T.replacedBy)} ${esc(r.replaced_by_no)}</span><span class="pc-sub">${esc(r.replaced_f)}</span>`;
                            if (d == 3) return `<span class="badge rounded-pill bg-secondary-subtle text-secondary-emphasis">${esc(T.cancelled)}</span>`;
                            const old = r.days > 30;
                            return `<span class="badge rounded-pill ${old ? 'bg-danger-subtle text-danger-emphasis' : 'bg-warning-subtle text-warning-emphasis'}">${esc(T.waiting)} · ${r.days} ${r.days === 1 ? T.day : T.days}</span>`;
                        }},
                        {data: null, class: 'text-nowrap text-end', render: function (d, t, r) {
                            const btn = (cls, icon, title, extra = '') => `<button type="button" class="btn btn-sm btn-light ${cls} ${extra}" data-id="${r.id}" title="${esc(title)}" aria-label="${esc(title)}"><i class="bi ${icon}"></i></button>`;
                            let h = btn('pc-history', 'bi-clock-history', T.history);
                            if (r.status == 1 && canEdit) h += ' ' + btn('pc-edit', 'bi-pencil', T.edit) + ' ' + btn('pc-cancel', 'bi-x-circle', T.cancel, 'text-danger');
                            return h;
                        }},
                    ],
                    language: {search: '', emptyTable: @json(__('Nothing here.'))},
                });
            }
            // the filter panel (funnel button) and the applied-filter chips, the same machinery as the other lists
            const filters = () => { const o = {}; new URLSearchParams($('#list-filter').serialize()).forEach((v, k) => { o[k] = o[k] ? [].concat(o[k], v) : v; }); return o; };
            if (typeof datepicker === 'function') datepicker();
            // (the funnel button is already wired by the shared script; only the applied-filter chips are drawn here)
            if (window.FILTER) FILTER.filteredColumn();
            $('#apply-filter').on('click', function () { if (window.FILTER) FILTER.filteredColumn(); load(); });
            load();

            // Hide / show the summary tiles (remembered in this browser), as on the other lists
            (function () {
                const KEY = 'provisional_cost_hide_summary', box = document.getElementById('summary-cards'), btn = document.getElementById('toggle-summary');
                const apply = hide => {
                    box.classList.toggle('d-none', hide);
                    btn.querySelector('i').className = 'bi ' + (hide ? 'bi-eye' : 'bi-eye-slash');
                    const t = hide ? @json(__('Show Summary')) : @json(__('Hide Summary'));
                    btn.title = t; btn.setAttribute('aria-label', t);
                };
                let hidden = false;
                try { hidden = localStorage.getItem(KEY) === '1'; } catch (e) {}
                apply(hidden);
                btn.addEventListener('click', () => { hidden = !hidden; try { localStorage.setItem(KEY, hidden ? '1' : '0'); } catch (e) {} apply(hidden); });
            })();

            $('#listTabs').on('click', '.status-btn', function () { $('#listTabs .status-btn').removeClass('active'); $(this).addClass('active'); tab = this.id; load(); });
            let timer; $('#customSearch').on('keyup', () => { clearTimeout(timer); timer = setTimeout(() => table.ajax.reload(), 400); });

            const modalEl = document.getElementById('pcModal');
            function openForm(id) {
                $.get('/invoice/provisional-cost/form' + (id ? '/' + id : ''), html => {
                    $(modalEl).find('.modal-content').html(html);
                    if (typeof initTomSelectForm === 'function') initTomSelectForm($(modalEl));
                    if (window.flatpickr) flatpickr('#pcDate', {dateFormat: 'd-m-Y', allowInput: true, disableMobile: true});
                    bootstrap.Modal.getOrCreateInstance(modalEl).show();
                });
            }
            $('#new').on('click', () => openForm());
            $(document).on('click', '.pc-edit', function () { openForm($(this).data('id')); });
            $(document).on('click', '.pc-cancel', function () {
                const id = $(this).data('id');
                $.confirm({title: T.title, content: T.confirm, buttons: {cancel: {text: T.no, btnClass: 'btn-secondary'}, confirm: {text: T.yes, btnClass: 'btn-danger', action: () => {
                    $.post('/invoice/provisional-cost/' + id + '/cancel', {_token: csrf()}).done(r => { toastr.success(r.message); table.ajax.reload(null, false); }).fail(x => toastr.error((x.responseJSON && x.responseJSON.message) || 'Error'));
                }}}});
            });
            $(document).on('click', '.pc-history', function () {
                $.get('/invoice/provisional-cost/' + $(this).data('id') + '/history', html => { $(modalEl).find('.modal-content').html(html); bootstrap.Modal.getOrCreateInstance(modalEl).show(); });
            });
            $(document).on('change', '#pcCurrency', function () { $('#pcRateWrap').toggleClass('d-none', $(this).val() === $('#pcForm').data('base')); });
            $(document).on('submit', '#pcForm', function (e) {
                e.preventDefault();
                const $f = $(this);
                $('#pcError').text(''); $('#pcSave').prop('disabled', true);
                $.post($f.data('url'), $f.serialize())
                    .done(r => { toastr.success(r.message); bootstrap.Modal.getInstance(modalEl).hide(); table.ajax.reload(null, false); })
                    .fail(x => $('#pcError').text((x.responseJSON && (x.responseJSON.message || Object.values(x.responseJSON.errors || {})[0])) || 'Error'))
                    .always(() => $('#pcSave').prop('disabled', false));
            });
        });
    </script>
</x-app-layout>
