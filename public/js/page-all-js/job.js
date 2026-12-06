JOB = {
    title: trans('Job'),
    baseUrl: 'operation/job',
    actionUrl: 'operation/job',
    load() {
        JOB.columnSettings.bindBtn();
        JOB.form.load();
        JOB.filter.load();
        JOB.list.insights.load();
        datepicker();
    },

    // ─── Column Settings ───────────────────────────────────────────────────────
    columnSettings: {
        page: 'job',
        _cache: null,
        _state: [],
        _fields: [],
        _dragAbort: null,

        // Mirrors App\Helpers\ModuleDefaultColumns::job() — used only if the
        // /column-settings/job request fails, so the list/modal never renders empty.
        _fallback: {
            fields: [
                {key: 'row_no', label: trans('Job No'), category: 'General', min_width: 130, fixed: true},
                {key: 'linked_quotation_no', label: trans('Quote No'), category: 'General', min_width: 140},
                {key: 'customer_name', label: trans('Customer'), category: 'General', min_width: 180},
                {key: 'status', label: trans('Status'), category: 'General', min_width: 90},
                {key: 'services', label: trans('Services'), category: 'General', min_width: 140},
                {key: 'activity_name', label: trans('Activity'), category: 'General', min_width: 150},
                {key: 'shipment_mode', label: trans('Shipment Mode'), category: 'General', min_width: 120},
                {key: 'posted_at', label: trans('Job Date'), category: 'General', min_width: 100, orderable: true},
                {key: 'created_at', label: trans('Created At'), category: 'General', min_width: 130, orderable: true},
                {key: 'pol', label: trans('Origin (POL)'), category: 'Routing', min_width: 130},
                {key: 'pod', label: trans('Destination (POD)'), category: 'Routing', min_width: 160},
                {key: 'carrier', label: trans('Carrier'), category: 'Vessel', min_width: 140},
                {key: 'etd', label: trans('ETD'), category: 'Vessel', min_width: 100, orderable: true},
                {key: 'eta', label: trans('ETA'), category: 'Vessel', min_width: 100, orderable: true},
            ],
            columns: [
                {key: 'row_no', label: trans('Job No'), type: 'parent', children: [{key: 'services', label: trans('Services')}, {key: 'linked_quotation_no', label: trans('Quote No')}]},
                {key: 'customer_name', label: trans('Customer'), type: 'parent', children: []},
                {key: 'pol', label: trans('Origin'), type: 'parent', children: [{key: 'pod', label: trans('Destination')}]},
                {key: 'carrier', label: trans('Carrier'), type: 'parent', children: [{key: 'etd', label: trans('ETD')}, {key: 'eta', label: trans('ETA')}]},
                {key: 'status', label: trans('Status'), type: 'parent', children: []},
                {key: 'posted_at', label: trans('Job Date'), type: 'parent', children: []},
            ],
            is_custom: false,
        },

        bindBtn() {
            // Move modal to body to avoid stacking-context/overflow clipping issues
            const $modal = $('#columnSettingsModal');
            if ($modal.length && $modal.parent()[0] !== document.body) {
                $modal.appendTo(document.body);
            }

            // Use event delegation so handlers survive DOM refresh
            $(document).off('click.cs-job-btn', '#columnSettingsBtn')
                       .on('click.cs-job-btn', '#columnSettingsBtn', () => JOB.columnSettings.openModal());
            $(document).off('click.cs-job-save', '#csSaveBtn')
                       .on('click.cs-job-save', '#csSaveBtn', () => JOB.columnSettings.save());
            $(document).off('click.cs-job-reset', '#csResetBtn')
                       .on('click.cs-job-reset', '#csResetBtn', () => JOB.columnSettings.reset());
        },

        fetch(callback) {
            // /operation/jobs uses the standard columns; only /operation/jobs/new lets users change them.
            if (window.JOB_FIXED_COLUMNS) { callback(this._fallback); return; }
            if (this._cache) { callback(this._cache); return; }
            $.get('/column-settings/' + this.page)
                .done((res) => {
                    const hasColumns = res && Array.isArray(res.columns) && res.columns.length > 0;
                    this._cache = hasColumns ? res : this._fallback;
                    callback(this._cache);
                })
                .fail(() => {
                    console.warn('Column settings fetch failed – using built-in defaults.');
                    callback(this._fallback);
                });
        },

        openModal() {
            this.fetch((res) => {
                this._state  = JSON.parse(JSON.stringify(Array.isArray(res.columns) ? res.columns : []));
                this._fields = Array.isArray(res.fields) ? res.fields : [];
                this.renderFieldList();
                this.renderColumnOrder();
                this.renderPreview();
                const el = document.getElementById('columnSettingsModal');
                if (el) new bootstrap.Modal(el).show();
            });
        },

        _selectedKeys() {
            const keys = new Set();
            this._state.forEach(col => {
                keys.add(col.key);
                (col.children || []).forEach(c => keys.add(c.key));
            });
            return keys;
        },

        _fieldMeta(key) { return this._fields.find(f => f.key === key) || {}; },

        renderFieldList() {
            const selected = this._selectedKeys();
            const groups = {};
            this._fields.forEach(f => {
                if (!groups[f.category]) groups[f.category] = [];
                groups[f.category].push(f);
            });
            let html = '';
            Object.entries(groups).forEach(([cat, fields]) => {
                html += `<div class="mb-3 cs-field-group">
                    <div class="text-muted fw-semibold small px-2 mb-1 text-uppercase cs-field-group-label" style="font-size:0.7rem;">${cat}</div>`;
                fields.forEach(f => {
                    const isParent = this._state.some(c => c.key === f.key);
                    const isChild  = !isParent && selected.has(f.key);
                    const isFixed  = f.fixed;
                    let badgeHtml  = '';
                    if (isFixed)  badgeHtml += `<span class="badge bg-secondary" style="font-size:0.6rem;">${trans('Fixed')}</span>`;
                    if (isParent) badgeHtml += `<span class="badge bg-primary"   style="font-size:0.6rem;">${trans('Column')}</span>`;
                    if (isChild)  badgeHtml += `<span class="badge bg-info text-dark" style="font-size:0.6rem;">${trans('Sub')}</span>`;
                    const checked  = selected.has(f.key) ? 'checked' : '';
                    const disabled = isFixed ? 'disabled' : '';
                    html += `<div class="d-flex align-items-center gap-2 px-2 py-1 cs-field-item rounded hover-bg"
                                  style="cursor:pointer;" data-key="${f.key}" data-label="${f.label.toLowerCase()}">
                        <input type="checkbox" class="form-check-input cs-field-check flex-shrink-0 mt-0"
                               id="csf_${f.key}" data-key="${f.key}" ${checked} ${disabled}>
                        <label class="mb-0 small" for="csf_${f.key}" style="cursor:pointer;flex:1;">${f.label}</label>
                        <div class="flex-shrink-0 d-flex gap-1">${badgeHtml}</div>
                    </div>`;
                });
                html += '</div>';
            });
            const $list = $('#csFieldList').html(html);
            const applySearch = () => {
                const q = $('#csFieldSearch').val().trim().toLowerCase();
                $list.find('.cs-field-item').each(function () {
                    const matches = q === '' || ($(this).attr('data-label') || '').includes(q);
                    $(this).toggle(matches).attr('data-matches', matches ? '1' : '0');
                });
                $list.find('.cs-field-group').each(function () {
                    $(this).toggle(q === '' || $(this).find('.cs-field-item[data-matches="1"]').length > 0);
                });
            };
            if ($('#csFieldSearch').val().trim() !== '') applySearch();
            $('#csFieldSearch').off('input.cs').on('input.cs', applySearch);
            $list.find('.cs-field-check').off('change').on('change', (e) => {
                const key = $(e.currentTarget).data('key');
                if ($(e.currentTarget).is(':checked')) this._addAsParent(key);
                else this._removeField(key);
                this.renderFieldList();
                this.renderColumnOrder();
                this.renderPreview();
            });
        },

        _addAsParent(key) {
            const meta = this._fieldMeta(key);
            this._state.forEach(col => { col.children = (col.children || []).filter(c => c.key !== key); });
            if (!this._state.some(c => c.key === key))
                this._state.push({key, label: meta.label || key, type: 'parent', children: []});
        },

        _removeField(key) {
            this._state = this._state.filter(c => c.key !== key);
            this._state.forEach(col => { col.children = (col.children || []).filter(c => c.key !== key); });
        },

        renderColumnOrder() {
            const selected = this._selectedKeys();
            let html = '';
            this._state.forEach((col, idx) => {
                const meta    = this._fieldMeta(col.key);
                const isFixed = meta.fixed;
                html += `<div class="cs-col-item border rounded mb-2 bg-white shadow-sm" draggable="false"
                              data-idx="${idx}" data-fixed="${isFixed ? '1' : '0'}" style="user-select:none;">
                    <div class="d-flex align-items-center gap-2 px-3 py-2">
                        <i class="bi bi-grip-vertical text-muted cs-drag-handle" style="cursor:${isFixed ? 'default' : 'grab'};"></i>
                        <input type="text" class="form-control form-control-sm border-0 p-0 fw-semibold cs-col-label"
                               data-idx="${idx}" value="${col.label}" style="outline:none;background:transparent;min-width:60px;">
                        <span class="badge bg-light text-muted border ms-auto" style="font-size:0.65rem;">${meta.category || ''}</span>
                        ${isFixed ? '' : `<button type="button" class="btn btn-sm p-0 text-muted cs-remove-col" data-idx="${idx}" title="Remove">
                            <i class="bi bi-x-lg" style="font-size:0.75rem;"></i></button>`}
                    </div>`;
                const children = col.children || [];
                if (children.length) {
                    html += `<div class="border-top mx-3 mb-2 pt-2 ps-2">
                        <div class="text-muted" style="font-size:0.7rem;font-weight:600;text-transform:uppercase;margin-bottom:4px;">${trans('Sub-columns')}</div>`;
                    children.forEach((child, cIdx) => {
                        html += `<div class="d-flex align-items-center gap-2 mb-1">
                            <i class="bi bi-arrow-return-right text-muted" style="font-size:0.7rem;"></i>
                            <input type="text" class="form-control form-control-sm border-0 p-0 cs-child-label"
                                   data-idx="${idx}" data-cidx="${cIdx}" value="${child.label}"
                                   style="outline:none;background:transparent;font-size:0.8rem;min-width:60px;">
                            <button type="button" class="btn btn-sm p-0 text-muted ms-auto cs-remove-child"
                                    data-idx="${idx}" data-cidx="${cIdx}" title="Remove sub-column">
                                <i class="bi bi-x" style="font-size:0.75rem;"></i></button>
                        </div>`;
                    });
                    html += '</div>';
                }
                const available = this._fields.filter(f => !selected.has(f.key));
                if (available.length) {
                    html += `<div class="border-top mx-3 mb-2 pt-2">
                        <select class="form-select form-select-sm cs-add-child" data-idx="${idx}" style="font-size:0.78rem;">
                            <option value="">+ Add sub-column…</option>
                            ${available.map(f => `<option value="${f.key}" data-label="${f.label}">${f.label}</option>`).join('')}
                        </select></div>`;
                }
                html += '</div>';
            });
            const $list = $('#csColumnList').html(html || '<p class="text-muted small text-center pt-4">' + trans('No columns selected. Click fields on the left to add them.') + '</p>');
            $list.find('.cs-col-label').off('change').on('change', (e) => {
                this._state[+$(e.currentTarget).data('idx')].label = $(e.currentTarget).val();
                this.renderPreview();
            });
            $list.find('.cs-child-label').off('change').on('change', (e) => {
                this._state[+$(e.currentTarget).data('idx')].children[+$(e.currentTarget).data('cidx')].label = $(e.currentTarget).val();
                this.renderPreview();
            });
            $list.find('.cs-remove-col').off('click').on('click', (e) => {
                this._state.splice(+$(e.currentTarget).data('idx'), 1);
                this.renderFieldList(); this.renderColumnOrder(); this.renderPreview();
            });
            $list.find('.cs-remove-child').off('click').on('click', (e) => {
                this._state[+$(e.currentTarget).data('idx')].children.splice(+$(e.currentTarget).data('cidx'), 1);
                this.renderFieldList(); this.renderColumnOrder(); this.renderPreview();
            });
            $list.find('.cs-add-child').off('change').on('change', (e) => {
                const idx   = +$(e.currentTarget).data('idx');
                const key   = $(e.currentTarget).val();
                if (!key) return;
                const label = $(e.currentTarget).find('option:selected').data('label') || key;
                this._state[idx].children.push({key, label});
                this.renderFieldList(); this.renderColumnOrder(); this.renderPreview();
            });
            this._initDrag($list[0]);
        },

        _initDrag(container) {
            if (this._dragAbort) this._dragAbort.abort();
            this._dragAbort = new AbortController();
            const signal = this._dragAbort.signal;
            let dragSrcIdx = null;
            container.addEventListener('mousedown', (e) => {
                const item = e.target.closest('.cs-col-item');
                if (!item) return;
                item.setAttribute('draggable', (!!e.target.closest('.cs-drag-handle') && item.dataset.fixed !== '1') ? 'true' : 'false');
            }, {signal});
            container.addEventListener('dragstart', (e) => {
                const item = e.target.closest('.cs-col-item[draggable="true"]');
                if (!item) { e.preventDefault(); return; }
                dragSrcIdx = +item.dataset.idx;
                item.style.opacity = '0.45';
                e.dataTransfer.effectAllowed = 'move';
                e.dataTransfer.setData('text/plain', String(dragSrcIdx));
            }, {signal});
            container.addEventListener('dragend', () => {
                container.querySelectorAll('.cs-col-item').forEach(el => {
                    el.style.opacity = ''; el.classList.remove('cs-drag-over'); el.setAttribute('draggable', 'false');
                });
                dragSrcIdx = null;
            }, {signal});
            container.addEventListener('dragover', (e) => {
                e.preventDefault(); e.dataTransfer.dropEffect = 'move';
                const item = e.target.closest('.cs-col-item');
                container.querySelectorAll('.cs-col-item').forEach(el => el.classList.remove('cs-drag-over'));
                if (item && item.dataset.fixed !== '1') item.classList.add('cs-drag-over');
            }, {signal});
            container.addEventListener('dragleave', (e) => {
                if (!container.contains(e.relatedTarget))
                    container.querySelectorAll('.cs-col-item').forEach(el => el.classList.remove('cs-drag-over'));
            }, {signal});
            container.addEventListener('drop', (e) => {
                e.preventDefault(); e.stopPropagation();
                container.querySelectorAll('.cs-col-item').forEach(el => {
                    el.classList.remove('cs-drag-over'); el.setAttribute('draggable', 'false');
                });
                const item = e.target.closest('.cs-col-item');
                if (!item || dragSrcIdx === null) return;
                const targetIdx = +item.dataset.idx;
                if (dragSrcIdx === targetIdx || item.dataset.fixed === '1') return;
                const moved = this._state.splice(dragSrcIdx, 1)[0];
                this._state.splice(targetIdx, 0, moved);
                dragSrcIdx = null;
                this.renderColumnOrder(); this.renderPreview();
            }, {signal});
        },

        renderPreview() {
            let headHtml = '', dataHtml = '';
            this._state.forEach(col => {
                const children = col.children || [];
                const childHead = children.map(c => `<small class="d-block text-muted lh-sm">${c.label}</small>`).join('');
                const childData = children.map(() => `<small class="d-block text-muted">—</small>`).join('');
                headHtml += `<th class="text-nowrap small py-1 px-2">${col.label}${childHead}</th>`;
                dataHtml += `<td class="small py-1 px-2">—${childData}</td>`;
            });
            headHtml += '<th class="small py-1 px-2" style="width:50px;"></th>';
            dataHtml += '<td class="small py-1 px-2"><i class="bi bi-three-dots-vertical text-muted"></i></td>';
            $('#csPreviewRow').html(headHtml);
            $('#csPreviewDataRow').html(dataHtml);
        },

        save() {
            const token = $('meta[name="csrf-token"]').attr('content');
            $.ajax({
                url: '/column-settings/' + this.page,
                method: 'POST',
                contentType: 'application/json',
                data: JSON.stringify({_token: token, columns: this._state}),
                success: (res) => {
                    this._cache = null;
                    toastr.success(res.message || 'Saved.');
                    bootstrap.Modal.getInstance(document.getElementById('columnSettingsModal')).hide();
                    JOB.list.dataTable();
                },
                error: () => toastr.error(trans('Could not save column settings.')),
            });
        },

        reset() {
            if (!confirm('Reset columns to default settings?')) return;
            const token = $('meta[name="csrf-token"]').attr('content');
            $.ajax({
                url: '/column-settings/' + this.page,
                method: 'DELETE',
                data: {_token: token},
                success: (res) => {
                    this._cache = null;
                    this._state = JSON.parse(JSON.stringify(res.columns));
                    this.renderFieldList(); this.renderColumnOrder(); this.renderPreview();
                    toastr.success(res.message || 'Reset to defaults.');
                },
                error: () => toastr.error(trans('Could not reset column settings.')),
            });
        },
    },
    filter: {
        load: function () {
            JOB.filter.filterBox();
            JOB.filter.shipmentMode();
            JOB.filter.polPodLoad();
        },
        filterBox: function () {
            $('#apply-filter').off().on({
                click: function () {
                    JOB.list.dataTable();
                    /*setFilterCount();*/
                    FILTER.filteredColumn();
                }
            });
        },
        default: function (status = 0) {
            let data = {}, tab = status ?? $("#listTabs").find('li button.active').attr('id');
            //let filterData = $('#list-filter').formSerialize() + '&' + $('#individual-filter').formSerialize() + '&tab=' + tab + "&limit=25&dummy=" + $('#dataTable_length').val();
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
            if (JOB.list.quick) data['quick'] = JOB.list.quick;
            if (JOB.list.mode) data['mode'] = JOB.list.mode;
            if ($('#jobSort').val()) data['sort'] = $('#jobSort').val();
            //JOB.list.dataTable(tab, data);
            return data;
        },
        shipmentMode() {
            $('input[name=shipment_mode],input[name=shipment_mode_2]').off().on('change', function () {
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

                JOB.filter.polPodLoad();
            })
        },
        polPodLoad(preLoad = null) {
            let port = $('input[name=shipment_mode]:checked').val();
            initTomSelectSearch('#filter-pol', port, 100, preLoad);
            initTomSelectSearch('#filter-pod', port, 100, preLoad);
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
        iframe.src = '/' + JOB.baseUrl + '/' + printId + '/print';
    },
    downloadPDF(printId) {
        printDocPDF('/' + JOB.baseUrl + '/' + printId + '/print', 'job', printId);
    },
    list: {
        load(activeTab) {
            JOB.list.dataTable(activeTab);
        },

        setSummaryCards(counts) {
            if (!counts) return;
            // Backend keys may come back in any case (e.g. "PENDING"),
            // normalize to lowercase before reading.
            const normalized = {};
            Object.entries(counts).forEach(([key, value]) => {
                normalized[key.toLowerCase()] = value;
            });

            const pending = normalized.pending || 0;
            const completed = normalized.completed || 0;
            const cancelled = normalized.cancelled || 0;
            const trashed = normalized.trashed || 0;
            const total = pending + completed + cancelled + trashed;
            const rate = total > 0 ? Math.round((completed / total) * 100) : 0;

            $('#summaryTotalJobs').text(total);
            $('#summaryPendingJobs').text(pending);
            $('#summaryCompletedJobs').text(completed);
            $('#completedJobsCount').text(completed);
            $('#completionRate').text(rate + '%');
            $('#cancelledJobsCount').text(cancelled);
            $('#trashedJobsCount').text(trashed);
        },

        /** The job's cost sheet (Settings › Finance › Cost sheet on), in the same modal as the invoice form. */
        openCostSheet(jobId, jobNo) {
            webModal.openGlobalModal({
                title: trans('Cost Sheet') + (jobNo ? ' - ' + jobNo : ''),
                url: GLOBAL_FN.buildUrl('invoice/cost-sheets/job/' + jobId),
                content: null, size: '3xl', scroll: true, heightPct: 90,
            });
        },
        openDrawer(jobId, jobNo) {
            // Update drawer subtitle
            $('#drawerSubtitle').text(jobNo || '');

            // Reset to the General tab
            let generalTab = document.getElementById('job-general-tab');
            if (generalTab) {
                bootstrap.Tab.getOrCreateInstance(generalTab).show();
            }

            // Show drawer
            let drawer = bootstrap.Offcanvas.getOrCreateInstance(document.getElementById('moduleDrawer'));
            drawer.show();

            // Load all tabs' content in one call
            $('#moduleOverview').html('<div class="text-center py-5 text-muted"><div class="spinner-border spinner-border-sm me-2" role="status"></div> ' + trans('Loading...') + '</div>');
            $.get('/operation/job/' + jobId + '/overview-drawer', function (data) {
                $('#moduleOverview').html(data);
            }).fail(function () {
                $('#moduleOverview').html('<div class="alert alert-danger m-3">' + trans('Failed to load job details.') + '</div>');
            });
        },

        // Field-level renderers (plain data → HTML)
        renderers: {
            row_no(data) {
                return `<span class="fw-bold text-primary job-no-link" style="cursor:pointer;">${data ?? ''}</span>`;
            },
            status(data) {
                const map = {
                    'pending':   ['Pending',   'warning'],
                    'active':    ['Active',    'primary'],
                    'completed': ['Completed', 'success'],
                    'cancelled': ['Cancelled', 'danger'],
                    'trashed':   ['Trashed',   'secondary'],
                };
                const key = (data ?? '').toString().toLowerCase();
                const [label, color] = map[key] ?? [data ?? '—', 'secondary'];
                return `<span class="badge bg-${color} text-capitalize">${label}</span>`;
            },
            services(data) {
                if (!data) return '';
                const items = Array.isArray(data) ? data : data.toString().split(',');
                return items.filter(Boolean).map(s =>
                    `<span class="badge bg-light text-dark border me-1">${s.trim()}</span>`
                ).join('');
            },
            clearance_status(data) {
                if (!data) return '';
                return `<span class="badge bg-info-subtle text-info border border-info-subtle">${data}</span>`;
            },
        },

        /** Build a DataTable column definition from a column_json entry. */
        _buildDtColumn(colDef) {
            const children = colDef.children || [];
            const renderer = JOB.list.renderers[colDef.key] || null;
            if (!children.length) {
                return {data: colDef.key, defaultContent: '', render: renderer ? (data) => renderer(data) : undefined};
            }
            return {
                data: colDef.key,
                defaultContent: '',
                render(data, type, row) {
                    const parentVal = renderer ? renderer(data) : (data ?? '');
                    const childHtml = children.map(child => {
                        const r   = JOB.list.renderers[child.key] || null;
                        const val = row[child.key] ?? '';
                        return `<small class="d-block text-muted lh-sm">${r ? r(val) : val}</small>`;
                    }).join('');
                    return parentVal + childHtml;
                },
            };
        },

        /** Build the dynamic <thead><tr> HTML. */
        _buildThead(columns, fields) {
            const fieldMap = {};
            fields.forEach(f => { fieldMap[f.key] = f; });
            let html = '';
            columns.forEach(col => {
                const meta     = fieldMap[col.key] || {};
                const minWidth = meta.min_width ? `min-width:${meta.min_width}px;` : '';
                const childHtml = (col.children || []).map(c =>
                    `<small class="d-block text-muted lh-sm" style="font-weight:400;">${c.label}</small>`
                ).join('');
                html += `<th style="${minWidth}">${col.label}${childHtml}</th>`;
            });
            html += '<th style="min-width:50px;"></th>';
            return html;
        },

        dataTable(activeTab = null) {
            activeTab = (activeTab && (typeof activeTab !== 'object'))
                ? activeTab
                : $("#listTabs").find('li button.active').attr('id');

            // Loading state first: never flash "No Jobs Yet" while the list is on its way.
            $('#jobLoading').removeClass('d-none');
            $('#jobEmptyState, #tableWrapper, #dtFooter').addClass('d-none');
            let loaded = false;

            JOB.columnSettings.fetch((settings) => {
                $('#dtFooter').empty();   // clear relocated pagination before destroy
                GLOBAL_FN.destroyDataTable();

                const columns  = settings.columns;
                const fields   = settings.fields;
                const fieldMap = {};
                fields.forEach(f => { fieldMap[f.key] = f; });

                // Rebuild thead
                // /operation/jobs shows the smart layout; /operation/jobs/new keeps the configurable columns.
                const smart = !!window.JOB_FIXED_COLUMNS;
                $('#dataTable thead tr').html(smart ? JOB.list.smart.thead() : JOB.list._buildThead(columns, fields));

                const dtColumns = smart ? JOB.list.smart.columns() : columns.map(col => JOB.list._buildDtColumn(col, fields));

                // Orderable column indices
                const noSort = dtColumns.map((_, i) => {
                    const meta = smart ? {} : (fieldMap[columns[i].key] || {});
                    return meta.orderable ? null : i;
                }).filter(i => i !== null);
                noSort.push(dtColumns.length); // always disable action column

                const defaultOrder = (() => {
                    if (smart) return [[0, 'desc']];
                    const first = dtColumns.findIndex((_, i) => (fieldMap[columns[i].key] || {}).orderable);
                    return first >= 0 ? [[first, 'desc']] : [[0, 'desc']];
                })();

                const actionBtn = GLOBAL_FN.dataTable.optionButton(activeTab !== 'trashed');

                let table = $('#dataTable').DataTable({
                    processing: false,
                    serverSide: true,
                    autoWidth: false,
                    lengthChange: false,
                    pageLength: parseInt($('#pageLength').val(), 10) || 25,
                    dom: 'rtip',
                    order: defaultOrder,
                    ajax: {
                        url: GLOBAL_FN.buildUrl('operation/job/data'),
                        type: 'POST',
                        data(d) {
                            d.tab = activeTab;
                            d.filterData = JOB.filter.default();
                        },
                        dataSrc(json) {
                            loaded = true;
                            $('#dataTable tbody').find('.loading-row').remove();
                            GLOBAL_FN.setStatusCounts(json.statusCounts);
                            JOB.list.setSummaryCards(json.statusCounts);
                            return json.data;
                        }
                    },
                    createdRow(row, data) {
                        if (!smart) return;
                        const st = data.health?.state;
                        if (JOB.list.flashId && String(data.id) === String(JOB.list.flashId)) { $(row).addClass('jc-flash'); JOB.list.flashId = null; }
                        if (st === 'delayed') $(row).addClass('jc-delayed');
                        else if (st === 'soon') $(row).addClass('jc-soon');
                        else if (data.status === 2 || data.status === '2' || st === 'arrived') $(row).addClass('jc-done');
                    },
                    columnDefs: [{targets: noSort, orderable: false, searchable: false}],
                    columns: [...dtColumns, actionBtn],
                    language: {search: '', emptyTable: ' ', zeroRecords: ' '},
                    deferLoading: 0,
                    drawCallback() {
                        // The first draw happens before the server has answered: keep showing the loader.
                        if (!loaded) return;
                        $('#jobLoading').addClass('d-none');
                        const info = this.api().page.info();
                        const noData = info.recordsTotal === 0;
                        const noResults = !noData && info.recordsDisplay === 0;
                        const hasRows = info.recordsDisplay > 0;

                        $('#tableWrapper').toggleClass('d-none', !hasRows);
                        $('#dtFooter').toggleClass('d-none', !hasRows);
                        $('#jobEmptyState').toggleClass('d-none', hasRows);
                        $('#emptyStateNoData').toggleClass('d-none', !noData);
                        $('#emptyStateNoResults').toggleClass('d-none', !noResults);
                    },
                    initComplete() {
                        JOB.form.open();
                        webDataTable.actions.menu();
                        // a link from the customer's Activity tab (?open=<id>) opens that job's drawer once
                        const openId = new URLSearchParams(window.location.search).get('open');
                        if (openId && /^\d+$/.test(openId)) {
                            history.replaceState(null, '', window.location.pathname);
                            JOB.list.openDrawer(openId, '');
                        }
                        const $wrap = $('#dataTable').closest('.dataTables_wrapper');
                        $('#dtFooter').append($wrap.find('.dataTables_info, .dataTables_paginate'));
                    }
                });

                $('#customSearch').on('keyup input', window.debounceSearch(function () {
                    table.search(this.value).draw();
                }));
                $('#pageLength').off('change').on('change', function () {
                    table.page.len(parseInt(this.value, 10) || 25).draw();
                });
                webDataTable.loader(table);
                webDataTable.search(table);

                // Clicking the job number itself also opens the details drawer,
                // same as the "View" row action.
                const openTracking = (row) => webModal.openGlobalModal({
                    title: trans('Update Tracking') + ' - ' + row.attr('data-name'),
                    url: GLOBAL_FN.buildUrl('operation/tracking/' + row.attr('data-id')),
                    content: null, size: 'lg', scroll: true,
                });
                $('#dataTable tbody').off('click', '.job-trk-edit').on('click', '.job-trk-edit', function () { openTracking($(this).closest('tr')); });
                $('#dataTable tbody').off('click', '.job-complete').on('click', '.job-complete', function () {
                    const $b = $(this).prop('disabled', true);
                    $.post(GLOBAL_FN.buildUrl('operation/job/' + $b.closest('tr').attr('data-id') + '/status/2'), {_token: $('meta[name="csrf-token"]').attr('content')})
                        .done(r => { toastr.success(r.message); $('#dataTable').DataTable().ajax.reload(null, false); JOB.list.insights.refresh(); })
                        .fail(() => { toastr.error(trans('Something went wrong!')); $b.prop('disabled', false); });
                });
                $('#dataTable tbody').off('click', '.job-trk-skip').on('click', '.job-trk-skip', function () {
                    const $b = $(this).prop('disabled', true);
                    $.post(GLOBAL_FN.buildUrl('operation/tracking/' + $b.closest('tr').attr('data-id') + '/skip'), {_token: $('meta[name="csrf-token"]').attr('content')})
                        .done(r => { toastr.info(r.message); $('#dataTable').DataTable().ajax.reload(null, false); })
                        .fail(x => { toastr.error(x.responseJSON?.message || trans('Something went wrong!')); $b.prop('disabled', false); });
                });
                $('#dataTable tbody').off('click', '.job-trk-next').on('click', '.job-trk-next', function () {
                    const $b = $(this).prop('disabled', true);
                    $.post(GLOBAL_FN.buildUrl('operation/tracking/' + $b.closest('tr').attr('data-id') + '/next'), {_token: $('meta[name="csrf-token"]').attr('content')})
                        .done(r => { JOB.list.flashId = $b.closest('tr').attr('data-id'); toastr.success(trans('Stage updated') + ': ' + r.message); $('#dataTable').DataTable().ajax.reload(null, false); JOB.list.insights.refresh(); })
                        .fail(x => { toastr.error(x.responseJSON?.message || trans('Something went wrong!')); $b.prop('disabled', false); });
                });
                // Edit from the header strip of a long card: the same modal the row menu's Edit opens
                $('#dataTable tbody').off('click', '.jl-edit').on('click', '.jl-edit', function (e) {
                    e.preventDefault();
                    const $t = $('#dataTable');
                    webModal.openGlobalModal({
                        title: trans('Edit') + ' ' + ($t.data('title') || trans('Job')),
                        url: GLOBAL_FN.buildUrl(JOB.baseUrl + '/' + $(this).closest('tr').attr('data-id') + '/create'),
                        content: null, size: $t.data('model-size') || 'xl', scroll: true, callBack: null,
                        heightPct: $t.data('modal-height') || null, minHeight: $t.data('min-height'),
                    });
                });
                $('#dataTable tbody').off('click', '.job-no-link').on('click', '.job-no-link', function (e) {
                    e.preventDefault();
                    e.stopPropagation();
                    let $row = $(this).closest('tr');
                    JOB.list.openDrawer($row.attr('data-id'), $row.attr('data-name'));
                });
            });
        },
        /** The job list people actually work from: who, where, when, how far along, billed or not. */
        smart: {
            // DataTables already HTML-escapes every server column, so values are used as they come.
            esc: (v) => v ?? '',
            // A small flag (bundled in public/img/flags) with the country name on hover; nothing when the country is not known.
            flag(cc) {
                if (!/^[A-Za-z]{2}$/.test(cc || '')) return '';
                let name = cc.toUpperCase();
                try { name = new Intl.DisplayNames([document.documentElement.lang || 'en'], {type: 'region'}).of(cc.toUpperCase()) || name; } catch (e) { /* keep the code */ }
                return `<img class="jl-flag" src="/img/flags/${cc.toLowerCase()}.svg" alt="${name}" title="${name}" onerror="this.remove()">`;
            },
            // One card per job; the card holds everything, the second column is the row menu.
            // Rows look: one header strip on the same six-zone grid as the card (.jr-row), so each zone is named; other looks keep it empty.
            thead: () => (window.JOB_LONG_CARDS && (window.JOB_CARD_STYLE || 'row') === 'row')
                ? `<th class="jr-hd"><div class="jr-row jr-hd-row"><div>${trans('Job No')}</div><div>${trans('Route / Carrier')}</div><div>${trans('Customer')}</div>${(window.JOB_CARDS || ['eta', 'finance_amount']).concat(['', '']).slice(0, 2).map(k => `<div>${k && (window.JOB_CARD_DEFS || {})[k] ? window.JOB_CARD_DEFS[k].label : ''}</div>`).join('')}<div></div></div></th><th></th>`
                : '<th></th><th style="min-width:50px;"></th>',
            health(h) {
                if (!h) return '';
                const map = {
                    delayed: ['danger', 'bi-exclamation-triangle-fill'], soon: ['warning', 'bi-clock-fill'],
                    ontime: ['success', 'bi-check-circle-fill'], arrived: ['primary', 'bi-geo-alt-fill'], noeta: ['secondary', 'bi-question-circle'],
                };
                const [c, ic] = map[h.state] || ['secondary', 'bi-dot'];
                return `<span class="badge bg-${c}-subtle text-${c}-emphasis border border-${c}-subtle job-health"><i class="bi ${ic} me-1"></i>${trans(h.label)}</span>`;
            },
            /**
             * The two job-card looks: 'row' (default, /operation/jobs: six zones and a facts line) and 'tracker' (/operation/jobs/tracker:
             * the key tracking stages as a stepper). Same data and row actions as the compact card.
             */
            cardColumns(style) {
                const S = JOB.list.smart;
                const money = (n) => `${baseCurrency} ${Number(n || 0).toLocaleString(undefined, {maximumFractionDigits: 0})}`;
                const initials = (n) => String(n || '?').trim().split(/\s+/).slice(0, 2).map(w => w.charAt(0)).join('').toUpperCase();
                // Open jobs: Arrived / In transit (a departure date is entered) / Pending (not departed yet); the others by their status
                const pill = (st, r) => {
                    const open = st === 1 || st === '1' || st === 'pending';
                    if (open) {
                        if (r.health && r.health.state === 'arrived') return `<span class="jl-pill jl-accent">${trans('Arrived')}</span>`;
                        if (r.atd) return `<span class="jl-pill jl-accent">${trans('In transit')}</span>`;
                        return `<span class="jl-pill jl-warning">${trans('Pending')}</span>`;
                    }
                    const k = {2: 'success', completed: 'success', 3: 'danger', cancelled: 'danger', 4: 'muted', trashed: 'muted'}[st] || 'muted';
                    const t = {2: 'Completed', completed: 'Completed', 3: 'Cancelled', cancelled: 'Cancelled', 4: 'Trashed', trashed: 'Trashed'}[st] || '';
                    return `<span class="jl-pill jl-${k}">${trans(t)}</span>`;
                };
                // The key stages for the stepper: booked, departed (or picked up), arrived, customs, delivered (a road job has no "arrived")
                const KEY = [['booked'], ['departed', 'in_transit', 'picked_up'], ['arrived'], ['customs'], ['delivered']];
                const KEY_LABEL = {booked: 'Booked', departed: 'Departed', in_transit: 'Departed', picked_up: 'Departed', arrived: 'Arrival', customs: 'Customs', delivered: 'Delivered'};
                const stepper = (pg) => {
                    const all = (pg && pg.steps) || [];
                    const picked = KEY.map(codes => all.find(x => codes.includes(x.code))).filter(Boolean);
                    let cur = true;
                    return picked.map(x => {
                        let st = x.date ? 'done' : (x.skipped ? 'skip' : 'todo');
                        if (st === 'todo' && cur) { st = 'cur'; cur = false; }
                        return `<div class="jt-st ${st}"><span class="jt-dot">${st === 'done' ? '<i class="bi bi-check-lg"></i>' : ''}</span><b>${trans(KEY_LABEL[x.code])}</b><small>${x.date ? S.esc(x.date) : '-'}</small></div>`;
                    }).join('');
                };
                return [{data: 'row_no', defaultContent: '', render: (d, t, r) => {
                    const mode = (r.shipment_mode || '').toLowerCase();
                    const ic = mode === 'air' ? 'bi-airplane-fill' : (['sea', 'ocean'].includes(mode) ? 'bi-water' : 'bi-truck');
                    const cargo = r.cargo || {};
                    const bits = [];
                    if (cargo.containers) bits.push(`${cargo.containers} ${trans('containers')}`);
                    if (cargo.weight) bits.push(`${Number(cargo.weight).toLocaleString()} kg`);
                    if (cargo.volume) bits.push(`${Number(cargo.volume).toLocaleString()} CBM`);
                    if (cargo.pieces) bits.push(`${cargo.pieces} ${trans('pcs')}`);
                    const cargoTxt = [S.esc(r.activity_name), bits.join(' · ') || S.esc(cargo.commodity)].filter(Boolean).join(' · ');
                    // Rows look: the container / package figures sit under the carrier; the job number zone keeps the department (or the commodity)
                    const cargoBits = bits.join(' · ');
                    const deptTxt = [S.esc(r.activity_name), cargoBits ? '' : S.esc(cargo.commodity)].filter(Boolean).join(' · ');
                    const tags = (r.services || '').split(',').filter(Boolean).map(x => `<span class="jl-tag">${S.esc(x.trim())}</span>`).join('');
                    const hs = r.health?.state;
                    const dys = r.health?.days;
                    const pg = r.progress;
                    const open = r.status === 1 || r.status === '1' || r.status === 'pending';
                    const editable = open || r.status === 2 || r.status === '2' || r.status === 'completed';
                    const barCol = r.status === 2 || r.status === '2' || hs === 'arrived' ? '#16a34a' : (hs === 'delayed' ? '#dc2626' : (hs === 'soon' ? '#d97706' : '#2563eb'));
                    const pct = pg && pg.total ? Math.round((pg.done + pg.skipped) / pg.total * 100) : 0;
                    const tip = pg ? `${trans('Stages')} ${pg.done} ${trans('of')} ${pg.total} ${trans('done')} · ${pg.current ? trans('Last') + ': ' + trans(pg.current) : trans('No stage confirmed yet')}${pg.next ? ' · ' + trans('Next') + ': ' + trans(pg.next) : ''}` : '';
                    const quote = [r.linked_quotation_no ? trans('Quote') + ' ' + S.esc(r.linked_quotation_no) : trans('No quote'), S.esc(cargo.incoterm)].filter(Boolean).join(' · ');
                    const refs = r.refs || {};
                    const ref = refs.bl ? `B/L ${S.esc(refs.bl)}` : (refs.awb ? `${trans('AWB')} ${S.esc(refs.awb)}` : (refs.ref ? `${trans('Ref')} ${S.esc(refs.ref)}` : ''));
                    const cs = refs.containers || [];
                    const refLine = [ref, cs.length ? cs.map(S.esc).join(', ') + (refs.container_count > cs.length ? ' +' + (refs.container_count - cs.length) : '') : ''].filter(Boolean).join(' · ');
                    // dates: ETA and how long is left (or late)
                    let etaBadge = '', etaTone = '';
                    if (hs === 'arrived') { etaBadge = trans('Arrived'); etaTone = 'jl-ok'; }
                    else if (hs === 'delayed') { etaBadge = `${Math.abs(dys)} ${trans('days late')}`; etaTone = 'jl-bad'; }
                    else if (hs === 'soon' || hs === 'ontime') { etaBadge = dys === 0 ? trans('Arrives today') : `${trans('Arrives in')} ${dys} ${trans('days')}`; etaTone = hs === 'soon' ? 'jl-warn' : ''; }
                    const etaDate = hs === 'arrived' && r.ata ? r.ata : r.eta;
                    const dt = r.detention;
                    const free = dt ? (dt.state === 'detention' ? `<span class="jl-bad">${trans('In detention')} · ${dt.over}d</span>` : `<span class="${dt.state === 'ending' ? 'jl-warn' : 'jl-ok'}">${dt.left}d ${trans('free left')}</span>`) : '';
                    // money
                    const m = r.money || {};
                    const margin = m.invoiced > 0 ? Math.round((m.est ? m.est_profit : m.profit) / m.invoiced * 100) + '%' : '';
                    const billed = m.invoiced > 0 ? money(m.invoiced) : trans('Not invoiced');
                    // an expected cost still to come (provisional cost waiting, or cost sheet / quotation): the estimated cost and profit
                    const est = !!m.est;
                    const estTip = est ? (m.est_kind === 'provisional' ? trans('Provisional cost') + ' ' + (m.est_note || '') : (m.est_kind === 'cost_sheet' ? trans('Cost sheet') : trans('Quotation')) + ' ' + (m.est_note || '')) : '';
                    // "estimated" comes before the amount; the amount never breaks onto two lines
                    const estChip = est ? `<span class="jr-chip jr-amb" title="${S.esc(estTip)}">${trans('estimated')}</span>` : '';
                    const amt = (v) => `<span class="jr-amt">${v}</span>`;
                    const cost = (est ? estChip + amt(money(m.est_cost)) : (m.cost > 0 ? amt(money(m.cost)) : trans('No cost yet')));
                    const profit = est ? estChip + amt(money(m.est_profit)) : (m.invoiced > 0 || m.cost > 0 ? amt(money(m.profit)) : '-');
                    const due = m.invoiced > 0 ? (m.due > 0 ? money(m.due) : '✓ ' + trans('Paid')) : '-';
                    // facts
                    const inv = r.invoice_json || {};
                    const cnt = (k, l) => { const x = inv[k] || {}; const a = x.approved || 0, dr = x.draft || 0; return a || dr ? `${l} ${a}${dr ? ' (+' + dr + ' ' + trans('draft') + ')' : ''}` : ''; };
                    const docsTxt = [cnt('ci', trans('CI')), cnt('si', trans('SI')), cnt('cn', trans('CN'))].filter(Boolean).join(' · ');
                    const cu = r.customs && r.customs.status ? String(r.customs.status).toLowerCase() : '';
                    const cuDone = cu === 'cleared';
                    const cuTxt = cuDone ? trans('Customs cleared') : (cu ? trans('Customs') + ': ' + S.esc(cu) : trans('Customs not started'));
                    const done = pg && pg.total && pg.done + pg.skipped >= pg.total;
                    const upd = r.updated ? (r.updated.days === 0 ? trans('Updated today') : `${trans('Updated')} ${r.updated.days}d ${trans('ago')}`) : '';
                    const acts = pg && open ? `<span class="jl-acts"><button type="button" class="jl-lnk job-trk-edit">${trans('Update')}</button>${pg.next
                        ? `<button type="button" class="jl-lnk job-trk-skip" title="${trans('Skip this step (not needed for this job)')}">${trans('Skip')}</button>`
                        : `<button type="button" class="jl-lnk jl-lnk-ok job-complete"><i class="bi bi-check2-circle"></i> ${trans('Complete job')}</button>`}</span>` : '';
                    const menu = r.company_id ? `<div class="dropdown"><a class="btn jl-ib" role="button" data-bs-toggle="dropdown" aria-expanded="false" title="${trans('More')}"><i class="bi bi-three-dots-vertical"></i></a><ul class="dropdown-menu dropdown-menu-end"></ul></div>` : '';
                    const edit = editable && r.company_id ? `<a href="#" class="jl-ib jl-edit" title="${trans('Edit')}" aria-label="${trans('Edit')}"><i class="bi bi-pencil-square"></i></a>` : '';

                    if (style === 'tracker') {
                        const tone = {accent: ['#e7efff', '#1d4ed8'], warning: ['#fdf0d5', '#b45309'], success: ['#e4f6ea', '#15803d']}[
                            r.status === 2 || r.status === '2' || hs === 'arrived' ? 'success' : (r.atd ? 'accent' : 'warning')];
                        return `<div class="jt-card ${hs === 'delayed' ? 'jl-late' : ''}">
                            <div class="jt-top">
                                <div class="jt-id"><span class="jt-ic" style="background:${tone[0]};color:${tone[1]}"><i class="bi ${ic}"></i></span>
                                    <div><div><a href="#" class="jl-no job-no-link">${S.esc(d) || '—'}</a>${tags}${cargoTxt ? `<span class="jl-tag">${cargoTxt}</span>` : ''}</div>
                                    <div class="jl-sub"><i class="bi bi-person"></i> ${S.esc(r.customer_name) || '—'}${r.owner ? ' · ' + trans('Sales') + ' ' + S.esc(r.owner) : ''} · ${trans('Job Date')} ${S.esc(r.posted_at) || ''}</div></div></div>
                                <div class="jt-r">${etaBadge ? `<span class="jt-eta ${etaTone}"><i class="bi bi-clock-history"></i>${etaBadge}</span>` : ''}${pill(r.status, r)}<a href="#" class="jl-ib job-no-link" title="${trans('View')}" aria-label="${trans('View')}"><i class="bi bi-eye"></i></a>${edit}${menu}</div>
                            </div>
                            <div class="jt-route">
                                <div class="jt-city"><small>${trans('FROM')}</small><b>${S.flag(r.pol_cc)}${S.esc(r.route_from) || '?'}</b><span>${r.etd ? 'ETD ' + S.esc(r.etd) : ''}</span></div>
                                <div class="jt-steps" title="${tip}">${stepper(pg) || '<div class="jl-sub">' + trans('No stage confirmed yet') + '</div>'}</div>
                                <div class="jt-city end"><small>${trans('TO')}</small><b>${S.flag(r.pod_cc)}${S.esc(r.route_to) || '?'}</b><span>${etaDate ? 'ETA ' + S.esc(etaDate) : ''}</span></div>
                            </div>
                            <div class="jt-bot">
                                <div class="jt-mt"><small>${trans('Billed')}</small><b>${billed}</b></div><div class="jt-mt"><small>${trans('Cost')}</small><b>${cost}</b></div>
                                <div class="jt-mt"><small>${trans('Profit')}</small><b class="${m.profit < 0 ? 'jl-bad' : (m.invoiced > 0 ? 'jl-ok' : '')}">${profit}${margin ? ' · ' + margin : ''}</b></div><div class="jt-mt"><small>${trans('Due')}</small><b class="${m.due > 0 ? 'jl-warn' : (m.invoiced > 0 ? 'jl-ok' : '')}">${due}</b></div>
                                <div class="jt-info"><span><i class="bi bi-truck-front"></i>${S.esc(r.carrier) || '—'}</span>${refLine ? `<span><i class="bi bi-upc-scan"></i>${refLine}</span>` : ''}<span class="${cuDone ? 'jl-ok' : ''}"><i class="bi bi-shield-check"></i>${cuTxt}</span><span><i class="bi bi-paperclip"></i>${r.documents_count || 0} ${trans('documents')}</span>${free ? `<span>${free}</span>` : ''}${acts}</div>
                            </div>
                        </div>`;
                    }

                    // ETA / Delivery zone: every date has its label, and the state is a coloured tag
                    const dateRow = (label, v, late) => `<div class="jr-kv"><span>${label}</span><span class="${late ? 'jl-bad' : ''}">${v ? S.esc(v) : '—'}</span></div>`;
                    const etaTag = etaBadge ? `<span class="jr-chip ${etaTone === 'jl-bad' ? 'jr-red' : (etaTone === 'jl-warn' ? 'jr-amb' : (etaTone === 'jl-ok' ? 'jr-grn' : 'jr-gry'))}">${hs === 'delayed' ? trans('ETA') + ' ' : ''}${etaBadge}</span>` : '';
                    const etaChips = (!etaDate && !etaTag ? `<span class="jr-chip jr-gry">${trans('No ETA set')}</span>` : etaTag) + (r.delivery_late ? `<span class="jr-chip jr-red">${trans('Delivery late')}</span>` : '');
                    const paidPct = m.invoiced > 0 ? Math.max(0, Math.min(100, Math.round((m.invoiced - m.due) / m.invoiced * 100))) : 0;
                    // the last two columns are the two cards this user chose (Alter columns); default: ETA / Delivery and Finance Amount
                    // a zero is a muted grey dot with no number
                    // each dot sits in a fixed-width cell, so the dots stay in straight columns whether or not a number is shown
                    const dotNum = (n, cls) => `<span class="jr-cnt">${n ? `<i class="jr-dot ${cls}"></i><b>${n}</b>` : `<i class="jr-dot jr-off"></i>`}</span>`;
                    const cnt2 = (label, k) => { const x = inv[k] || {}; return `<div class="jr-kv"><span>${label}</span><span>${dotNum(x.approved, 'jr-g')} ${dotNum(x.draft, 'jr-r')}</span></div>`; };
                    const CARDS = {
                        eta: () => `${dateRow(trans('ETD'), r.etd)}${dateRow(trans('ETA'), etaDate)}${dateRow(trans('Delivery'), r.delivery, r.delivery_late)}<div>${etaChips}${free ? `<span class="jr-chip jr-gry">${free}</span>` : ''}</div>`,
                        finance_amount: () => `
                                <div class="jr-kv"><span>${trans('Billed')}</span>${m.invoiced > 0 ? `<b>${money(m.invoiced)}</b>` : `<span class="jr-chip jr-amb" style="margin:0">${trans('Not invoiced')}</span>`}</div>
                                <div class="jr-kv"><span>${trans('Cost')}</span><span class="jr-val ${(m.cost > 0 || est) ? '' : 'jr-dim'}">${cost}</span></div>
                                <div class="jr-kv"><span>${trans('Profit')}</span><span class="jr-val ${(est ? m.est_profit : m.profit) < 0 ? 'jl-bad' : (m.invoiced > 0 ? 'jl-ok' : 'jr-dim')}">${profit}</span></div>
                                ${margin ? `<div class="jr-kv"><span>${trans('Margin')}</span><span class="jr-val"><span class="jr-chip ${(est ? m.est_profit : m.profit) < 0 ? 'jr-red' : 'jr-grn'}">${margin}</span></span></div>` : ''}
                                ${m.invoiced > 0 ? `<div class="jr-pbar"><i style="width:${paidPct}%"></i></div><div class="jr-leg"><span>${trans('Paid')} ${paidPct}%</span><span class="${m.due > 0 ? 'jl-warn' : 'jl-ok'}">${m.due > 0 ? trans('Due') + ' ' + money(m.due) : '✓ ' + trans('Paid in full')}</span></div>` : `<div class="jr-leg"><span>${trans('Nothing billed yet')}</span></div>`}`,
                        finance_count: () => `${cnt2(trans('Customer Invoice'), 'ci')}${cnt2(trans('Supplier Invoice'), 'si')}${cnt2(trans('Credit Note'), 'cn')}`,
                        stages: () => pg && pg.total ? `<div class="jr-kv"><span>${trans('Stages')}</span><b>${pg.done} ${trans('of')} ${pg.total}</b></div><div class="jr-pbar"><i style="width:${pct}%;background:#2563eb"></i></div>
                                ${pg.current ? `<div class="jr-kv"><span>${trans('Last')}</span><span>${trans(pg.current)}</span></div>` : ''}${pg.next && !done ? `<div class="jr-kv"><span>${trans('Next')}</span><span>${trans(pg.next)}</span></div>` : (done ? `<span class="jr-chip jr-grn">${trans('All stages done')}</span>` : '')}` : `<span class="jr-dim">—</span>`,
                        customs: () => `<div class="jr-kv"><span>${trans('Customs')}</span><span class="jr-chip ${cuDone ? 'jr-grn' : (cu ? 'jr-amb' : 'jr-gry')}" style="margin:0">${cuDone ? trans('Customs cleared') : (cu ? S.esc(cu) : trans('Not started'))}</span></div>
                                <div class="jr-kv"><span>${trans('Documents')}</span><span>${r.documents_count || 0}</span></div>${refLine ? `<div class="jr-kv"><span>${trans('B/L, AWB')}</span><span class="text-end">${refLine}</span></div>` : ''}`,
                        free_days: () => dt ? `<div class="jr-kv"><span>${trans('Free days')}</span>${free ? `<span>${free}</span>` : '—'}</div><div class="jr-kv"><span>${trans('Detention')}</span><span class="${dt.state === 'detention' ? 'jl-bad' : 'jr-dim'}">${dt.state === 'detention' ? dt.over + 'd' : '—'}</span></div>` : `<span class="jr-dim">${trans('No containers out')}</span>`,
                    };
                    const picked = (window.JOB_CARDS && window.JOB_CARDS.length ? window.JOB_CARDS : ['eta', 'finance_amount']);
                    // the strip under the card leaves out what a chosen card already shows (no duplicates)
                    const has = (k) => picked.slice(0, 2).includes(k);
                    const cardZone = (i) => picked[i] && CARDS[picked[i]] ? `<div class="jr-z ${picked[i] === 'finance_amount' ? 'jr-mny' : ''}">${CARDS[picked[i]]()}</div>` : '<div class="jr-z"></div>';
                    // default: row with more data
                    return `<div class="jr-card ${hs === 'delayed' ? 'jl-late' : (hs === 'soon' ? 'jl-soon' : '')}">
                        <div class="jr-row">
                            <div class="jr-z"><div><a href="#" class="jl-no job-no-link">${S.esc(d) || '—'}</a> ${pill(r.status, r)}</div><div class="jl-sub">${tags ? tags + ' ' : ''}${deptTxt}</div><div class="jl-sub">${quote}</div></div>
                            <div class="jr-z"><div class="jl-route"><b>${S.flag(r.pol_cc)}${S.esc(r.route_from) || '?'}</b><span class="jl-ln"><i class="bi ${ic}"></i></span><b>${S.flag(r.pod_cc)}${S.esc(r.route_to) || '?'}</b></div>
                                <div class="jl-bar" title="${tip}"><i style="width:${pct}%;background:${barCol}"></i></div>
                                <div class="jl-sub">${r.etd ? 'ETD ' + S.esc(r.etd) + ' · ' : ''}${S.esc(r.carrier) || '—'}</div>${refLine || cargoBits ? `<div class="jl-sub d-flex justify-content-between gap-2"><span>${refLine}</span>${cargoBits ? `<span class="text-nowrap ms-auto"><i class="bi bi-box-seam"></i> ${cargoBits}</span>` : ''}</div>` : ''}</div>
                            <div class="jr-z"><div class="jl-cust"><span class="fw-medium">${S.esc(r.customer_name) || '—'}</span></div>
                                ${r.owner ? `<div class="jl-sub">${trans('Sales')}: ${S.esc(r.owner)}</div>` : ''}<div class="jl-sub">${trans('Job Date')} ${S.esc(r.posted_at) || ''}</div></div>
                            ${cardZone(0)}${cardZone(1)}
                            <div class="jr-act">${edit}${menu}</div>
                        </div>
                        <div class="jr-facts">
                            ${has('customs') ? '' : `<span class="${cuDone ? 'jl-ok' : ''}"><i class="bi bi-shield-check"></i>${cuTxt}</span>`}
                            ${r.billing === 'none' && open && !has('finance_amount') ? `<span class="jl-warn"><i class="bi bi-exclamation-triangle"></i>${trans('Not invoiced')}</span>` : ''}
                            ${docsTxt && !has('finance_count') ? `<span><i class="bi bi-receipt"></i>${docsTxt}</span>` : ''}
                            ${has('customs') ? '' : `<span><i class="bi bi-paperclip"></i>${r.documents_count || 0} ${trans('documents')}</span>`}
                            ${pg && pg.total && !has('stages') ? `<span class="${done ? 'jl-ok' : ''}"><i class="bi bi-list-check"></i>${done ? trans('All stages done') : trans('Stages') + ' ' + pg.done + ' ' + trans('of') + ' ' + pg.total}${pg.next && !done ? ' · ' + trans('Next') + ': ' + trans(pg.next) : ''}</span>` : ''}
                            ${acts}<span class="jr-upd">${upd}</span>
                        </div>
                    </div>`;
                }}];
            },
            columns() {
                if (window.JOB_LONG_CARDS) return JOB.list.smart.cardColumns(window.JOB_CARD_STYLE || 'row');
                const S = JOB.list.smart;
                const statusDot = (st) => {
                    const m = {1: ['#2563eb', 'Open'], 2: ['#16a34a', 'Completed'], 3: ['#dc2626', 'Cancelled'], 4: ['#6b7280', 'Trashed'],
                        pending: ['#2563eb', 'Open'], completed: ['#16a34a', 'Completed'], cancelled: ['#dc2626', 'Cancelled'], trashed: ['#6b7280', 'Trashed']}[st] || ['#6b7280', ''];
                    return `<span class="jc-dot"><i style="background:${m[0]}"></i><span style="color:${m[0]}">${trans(m[1])}</span></span>`;
                };
                // Supplier invoices, customer invoices and credit notes on one line, each with its Approved / Draft / Cancelled counts.
                const docCounts = (j, m) => {
                    j = j || {};
                    const none = {created: 0, approved: 0, draft: 0, cancelled: 0};
                    const badge = (n, cls, tip) => n ? `<span class="jd-n ${cls}" data-tip="${n} ${trans(tip)}">${n}</span>` : '';
                    const grp = (short, full, d, amount) => `<span class="jd-grp ${d.created ? '' : 'jd-empty'}" title="${trans(full)}${amount > 0 ? ': ' + Number(amount).toLocaleString(undefined, {maximumFractionDigits: 2}) : ''}"><span class="jd-l">${trans(short)}</span>${d.created
                        ? `${badge(d.approved, 'ok', 'Approved')}${badge(d.draft, 'dr', 'Draft')}${badge(d.cancelled, 'cx', 'Cancelled')}` : '<span class="jd-z">—</span>'}</span>`;
                    return `<div class="jd jd-line">${grp('SI', 'Supplier Inv.', j.si || none)}${grp('CI', 'Cus Inv.', j.ci || none)}${grp('CN', 'Credit Notes', j.cn || none, m && m.credits)}</div>`;
                };
                // B/L, AWB, reference and container numbers: what people quote on the phone.
                const refs = (x) => {
                    if (!x) return '';
                    const bits = [];
                    if (x.bl) bits.push(`<span><b>B/L</b> ${S.esc(x.bl)}</span>`);
                    if (x.awb) bits.push(`<span><b>${trans('AWB')}</b> ${S.esc(x.awb)}</span>`);
                    if (x.ref) bits.push(`<span><b>${trans('Ref')}</b> ${S.esc(x.ref)}</span>`);
                    const cs = x.containers || [];
                    if (cs.length) bits.push(`<span><i class="bi bi-box-seam"></i> ${cs.map(S.esc).join(', ')}${x.container_count > cs.length ? ' +' + (x.container_count - cs.length) : ''}</span>`);
                    return bits.length ? `<div class="jc-refs">${bits.join('')}</div>` : '';
                };
                // Revenue (customer invoices), cost (supplier invoices), profit and amount still due on this job (approved documents only).
                const money = (m) => {
                    if (!m || (!m.invoiced && !m.cost)) return '';
                    const full = (n) => Number(n).toLocaleString(undefined, {maximumFractionDigits: 0});
                    // a million or more is shortened (523.8M) so it fits the card; the full figure is in the tooltip
                    const fmt = (n) => Math.abs(Number(n)) >= 1e6 ? `<span title="${full(n)}">${Number(n).toLocaleString('en-US', {notation: 'compact', maximumFractionDigits: 1})}</span>` : full(n);
                    const pc = m.profit < 0 ? 'text-danger' : 'text-success';
                    return `<div class="jc-money"><div class="jc-stat"${m.credits > 0 ? ` title="${trans('Credit Notes')}: ${full(m.credits)}"` : ''}><span>${trans('Revenue')}</span><b>${fmt(m.invoiced || 0)}</b></div>
                            <div class="jc-stat"><span>${trans('Cost')}</span><b>${fmt(m.cost || 0)}</b></div>
                            <div class="jc-stat"><span>${trans('Profit')}</span><b class="${pc}">${m.profit < 0 ? '-' : ''}${fmt(Math.abs(m.profit))}</b></div>
                            <div class="jc-stat"><span>${trans('Due')}</span><b class="${m.due > 0 ? 'text-warning-emphasis' : 'text-muted'}">${m.due > 0 ? fmt(m.due) : '✓'}</b></div></div>`;
                };
                // Free days / detention for containers that are still out.
                const detention = (d) => {
                    if (!d) return '';
                    const m = {detention: ['danger', 'bi-exclamation-octagon-fill', trans('In detention') + ' · ' + d.over + 'd'],
                        ending: ['warning', 'bi-hourglass-split', d.left + 'd ' + trans('free left')], free: ['success', 'bi-hourglass', d.left + 'd ' + trans('free left')]}[d.state];
                    return m ? `<div class="mt-1"><span class="badge bg-${m[0]}-subtle text-${m[0]}-emphasis border border-${m[0]}-subtle"><i class="bi ${m[1]} me-1"></i>${m[2]}</span></div>` : '';
                };
                const stat = (l, v) => v ? `<div class="jc-stat"><span>${trans(l)}</span><b>${v}</b></div>` : '';
                return [
                    {data: 'row_no', defaultContent: '', render: (d, t, r) => {
                        const mode = (r.shipment_mode || '').toLowerCase();
                        const ic = mode === 'air' ? 'bi-airplane-fill' : (['sea', 'ocean'].includes(mode) ? 'bi-water' : 'bi-truck');
                        const cargo = r.cargo || {};
                        const label = [r.activity_name, ''].filter(Boolean)[0] || (mode ? mode.toUpperCase() : '');
                        const bits = [];
                        if (cargo.containers) bits.push(`${cargo.containers} ${trans('containers')}`);
                        if (cargo.weight) bits.push(`${Number(cargo.weight).toLocaleString()} kg`);
                        if (cargo.volume) bits.push(`${Number(cargo.volume).toLocaleString()} CBM`);
                        if (cargo.pieces) bits.push(`${cargo.pieces} ${trans('pcs')}`);
                        const services = (r.services || '').split(',').filter(Boolean).map(x => `<span class="badge bg-light text-dark border me-1">${S.esc(x.trim())}</span>`).join('');
                        const inv = r.invoices || {draft: 0, approved: 0};
                        const billing = {approved: ['success', 'Invoiced'], draft: ['warning', 'Draft invoice'], none: ['light text-muted border', 'Not invoiced']}[r.billing] || ['light', ''];
                        const c = r.customs;
                        const customs = c && c.status ? `<span class="badge bg-info-subtle text-info-emphasis border border-info-subtle text-capitalize">${S.esc(c.status)}</span>` : '';
                        const pg = r.progress;
                        const pending = r.status === 1 || r.status === '1' || r.status === 'pending';
                        const btns = pg && pending ? `<div class="mt-2 d-flex gap-1 justify-content-end flex-wrap">
                                <button type="button" class="btn btn-sm btn-outline-primary rounded-pill py-0 px-2 job-trk-edit" style="font-size:.72rem">${trans('Update')}</button>
                                ${pg.next ? `<button type="button" class="btn btn-sm btn-outline-warning rounded-pill py-0 px-2 job-trk-skip" style="font-size:.72rem" title="${trans('Skip this step (not needed for this job)')}">${trans('Skip')}</button>`
                                          : `<button type="button" class="btn btn-sm btn-success rounded-pill py-0 px-2 job-complete" style="font-size:.72rem"><i class="bi bi-check2-circle"></i> ${trans('Complete job')}</button>`}</div>` : '';
                        return `<div class="jc">
                            <div>
                                <a href="#" class="jc-no job-no-link">${S.esc(d) || '—'}</a>
                                <div class="small fw-semibold text-dark">${S.esc(r.customer_name)}</div>
                                <div class="cell-secondary"><i class="bi bi-calendar3 me-1"></i>${S.esc(r.posted_at) || ''}</div>
                                ${r.owner ? `<div class="cell-secondary"><i class="bi bi-person me-1"></i>${S.esc(r.owner)}</div>` : ''}
                                <div class="mt-1">${statusDot(r.status)}</div>
                            </div>
                            <div>
                            <div class="jc-route">
                                <div class="jc-city text-end">${S.flag(r.pol_cc)}${S.esc(r.route_from) || '?'}</div>
                                <div class="jc-line">
                                    <div class="cell-secondary fw-semibold text-dark">${S.esc(label)}</div>
                                    <div class="jc-rail"><i class="bi ${ic} jc-ico"></i></div>
                                    <div class="cell-secondary">${bits.join(' · ') || S.esc(cargo.commodity) || ''}</div>
                                    <div class="mt-1">${services}</div>
                                </div>
                                <div class="jc-city">${S.flag(r.pod_cc)}${S.esc(r.route_to) || '?'}</div>
                            </div>
                                ${refs(r.refs)}
                            </div>
                            <div class="jc-stats">
                                ${stat('Carrier', S.esc(r.carrier))}
                                ${stat('Value', S.esc(r.value))}
                                ${stat('Incoterm', S.esc(cargo.incoterm))}
                                ${docCounts(r.invoice_json, r.money)}
                                ${money(r.money)}
                                <div class="mt-1 d-flex gap-1 flex-wrap"><span class="badge bg-${billing[0]}">${trans(billing[1])}</span>${customs}</div>
                            </div>
                            <div class="jc-act">
                                ${(() => {
                                    const st = r.health?.state;
                                    const fmt = (v) => { const d = new Date(v); return isNaN(d) ? S.esc(v) : d.toLocaleDateString('en-GB', {day: '2-digit', month: 'short', year: 'numeric'}).replace(/ /g, '-'); };
                                    // planned hand-over to the customer, under the ETA / ETD; red once the date has passed and the job is still open
                                    const delivery = r.delivery ? `<div class="cell-secondary ${r.delivery_late ? 'text-danger fw-semibold' : ''}">${trans('Delivery')} ${S.esc(r.delivery)}</div>` : '';
                                    if (st === 'arrived') return `<div class="fw-semibold small">${r.ata ? trans('Arrived') + ' ' + fmt(r.ata) : (r.eta ? 'ETA ' + S.esc(r.eta) : '')}</div>` + delivery;
                                    if (st === 'noeta' || !r.eta) return delivery;
                                    return `<div class="fw-semibold small">ETA ${S.esc(r.eta)}</div><div class="cell-secondary">${r.etd ? 'ETD ' + S.esc(r.etd) : ''}</div>` + delivery;
                                })()}
                                <div class="mt-1">${S.health(r.health)}</div>
                                ${detention(r.detention)}
                                ${pg ? `<div class="job-prog ms-auto mt-2" style="max-width:190px"><div class="job-seg">${(pg.segments || []).map(x => `<span class="${x}"></span>`).join('')}</div>
                                    <div class="cell-secondary mt-1">${pg.done}/${pg.total}${pg.skipped ? ' · ' + pg.skipped + ' ' + trans('skipped') : ''}${pg.next ? ' · ' + trans('Next') + ': ' + trans(pg.next) : ''}</div></div>` : ''}
                                ${r.updated ? `<div class="cell-secondary mt-1" title="${S.esc(r.updated.at)}">${trans('Updated')} ${r.updated.days === 0 ? trans('Today') : r.updated.days + 'd ' + trans('ago')}</div>` : ''}
                                ${btns}
                            </div>
                        </div>`;
                    }},
                ];
            },
        },

        /** Quick filter chosen from the panel above the list ('' = none). */
        quick: '',
        mode: '',

        insights: {
            refresh() { if (window.JOB_FIXED_COLUMNS) JOB.list.insights.load(); },
            load() {
                if (!window.JOB_FIXED_COLUMNS) return;
                $.getJSON(GLOBAL_FN.buildUrl('operation/job/insights'), function (r) {
                    const c = r.counts || {};
                    Object.keys(c).forEach(k => $('#jq-' + k + ' .jq-n').text(c[k]));
                    $('#jq-active .jq-n').text(r.active ?? 0);
                    const parts = [];
                    if (c.delayed) parts.push(`<b>${c.delayed}</b> ${trans('jobs are past their ETA')}`);
                    if (c.arriving) parts.push(`<b>${c.arriving}</b> ${trans('arrive within a week')}`);
                    if (c.unbilled) parts.push(`<b>${c.unbilled}</b> ${trans('have no invoice yet')}`);
                    if (c.clearance) parts.push(`<b>${c.clearance}</b> ${trans('are in customs clearance')}`);
                    $('#jobAiSummary').html(parts.length ? parts.join(' · ') : trans('Everything looks on track.'));
                });
                $('#jobModeChips').off('click', '.jc-chip').on('click', '.jc-chip', function () {
                    JOB.list.mode = $(this).data('mode') || '';
                    $('#jobModeChips .jc-chip').removeClass('active');
                    $(this).addClass('active');
                    JOB.list.dataTable();
                });
                $('#jobSort').off('change').on('change', () => JOB.list.dataTable());
                $('#jobAiBtn').off('click').on('click', function () {
                    const open = $('#jobAiPanel').hasClass('d-none');
                    $('#jobAiPanel').toggleClass('d-none', !open);
                    $(this).toggleClass('active', open);
                    if (open) $('#jobAiInput').trigger('focus');
                });
                $('#jobQuick').off('click', '.jq').on('click', '.jq', function () {
                    const k = $(this).data('quick') || '';
                    JOB.list.quick = (JOB.list.quick === k) ? '' : k;
                    $('#jobQuick .jq').removeClass('active');
                    if (JOB.list.quick) $(this).addClass('active');
                    $('#pending').tab('show');
                    JOB.list.dataTable('pending');
                });
                const ask = (q) => {
                    q = $.trim(q);
                    if (!q) return;
                    const $a = $('#jobAiAnswer').removeClass('d-none').html('<span class="spinner-border spinner-border-sm me-2"></span>' + trans('Thinking...'));
                    $.post(GLOBAL_FN.buildUrl('operation/job/ask'), {_token: $('meta[name="csrf-token"]').attr('content'), question: q})
                        .done(r => {
                            // Escape first, then allow only **bold** and bullet marks from the reply.
                            const safe = $('<div>').text(r.answer).html()
                                .replace(/\*\*(.+?)\*\*/g, '<b>$1</b>').replace(/^\s*[*-]\s+/gm, '• ');
                            $a.html(safe).css('white-space', 'pre-line');
                        })
                        .fail(x => $a.text(x.responseJSON?.message || trans('Something went wrong!')));
                };
                $('#jobAiForm').off('submit').on('submit', function (e) { e.preventDefault(); ask($('#jobAiInput').val()); });
                $('.job-ai-chip').off('click').on('click', function () { $('#jobAiInput').val($(this).text()); ask($(this).text()); });
            },
        },

        templates: {
            rowInfo: (data, row) => {
                const services = row.services ? row.services.split(',') : [];

                const badges = services.map(service => {
                    const s = service.trim().toLowerCase();
                    let colorClass = 'bg-primary-subtle text-primary border-primary'; // Default
                    style = 'font-size: 0.6rem;';

                    // Define color logic
                    if (s === 'transportation') {
                        colorClass = 'bg-info-subtle text-info border-info';
                    } else if (s === 'freight forwarding') {
                        colorClass = 'bg-purple-subtle text-purple border-purple'; // Ensure your CSS has .text-purple
                        style = 'font-size: 0.65rem; background-color: #f3ebff; color: #6610f2;';
                    } else if (s === 'warehousing') {
                        colorClass = 'bg-success-subtle text-success border-success';
                    }

                    return `
                <span class="badge ${colorClass} border border-opacity-10"
                      style="${style}">
                    ${service.trim()}
                </span>`;
                }).join('');

                return `<div class="fw-semibold">
        <div class="fw-bold text-dark">${data}</div>
        <div class="d-flex flex-wrap gap-1 mt-1">
        ${badges}
        </div>
        <small class="text-muted d-block mt-1" style="font-size: 0.7rem;">${trans('Mode:')} <i class="bi bi-airplane-engines-fill"></i> ${row.activity_id}</small>
        </div>
        <small class="text-muted d-block mt-1" style="font-size: 0.7rem;">Cust: ${row.customer.name_en}</small>`
            },

            polPod: (row) => `<div class="d-flex align-items-center gap-2"><div class="lh-1"><span class="fw-bold d-block">${row.polCode}</span><small class="text-muted" style="font-size: 0.65rem;">${row.etd}</small></div>${row.etd || row.polCode ? '<i class="bi bi-chevron-right text-muted small"></i>' : ''}<div class="lh-1"><span class="fw-bold d-block">${row.podCode}</span><small class="text-muted" style="font-size: 0.65rem;">${row.eta}</small></div></div><div class="mt-1 x-small text-secondary">${row.carrier ? '<i class="bi bi-info-circle me-1"></i>Flight: ' + row.carrier : ''}</div>`,
            payload: (row) => `<div class="small fw-bold text-dark">${row.weight ?? ''}</div><div class="text-muted" style="font-size: 0.65rem;">Vol: ${row.volume ?? '-'} ${row.no_of_pieces ? ' | ' + row.no_of_pieces : ''}</div><div class="text-muted" style="font-size: 0.65rem;">Commodity: ${row.commodity ?? '-'}</div>`,
            tracking: (row) => `<div style="font-size: 0.7rem;"><span class="text-muted text-uppercase">${trans('AWB:')}</span> ${row.awb_no ?? '-'}</div><div style="font-size: 0.7rem;"><div style="font-size: 0.7rem;"><span class="text-muted">${trans('Bayan:')}</span> ${row.clearance?.bayan_no ?? '-'}</div>`,
            consignee: (row) => `<div class="lh-1"><span class="small fw-bold d-block text-truncate" style="max-width: 150px;">${row.shipper ?? ''}</span>${row.shipper ? '<i class="bi bi-arrow-down text-muted" style="font-size: 0.7rem;"></i>' : ''}<span class="small fw-bold d-block text-truncate text-primary" style="max-width: 150px;">${row.consignee ?? ''}</span></div>`,
            invoices: (data) => `<div class="text-end"><span class="text-muted">Draft : ${data.draft}</span></div><div class="text-end"><span class="text-success">Approved : ${data.approved}</span></div>`,

            //<div class="text-info fw-medium" style="font-size: 0.7rem;"><i class="bi bi-person-check me-1"></i>Ops: Anil S.</div>
        },
        extraActions(row) {
            $('#row_tracking').off().on('click', function () {
                webModal.openGlobalModal({
                    title: trans('Update Tracking') + ' - ' + row.attr('data-name'),
                    url: GLOBAL_FN.buildUrl('operation/tracking/' + row.attr('data-id')),
                    content: null, size: 'lg', scroll: true,
                });
            });
            JOB.list.actions.statusChange(row);
            JOB.list.actions.view(row);
            JOB.list.actions.email(row);
            JOB.list.actions.delete(row);
        },
        actions: {
            statusChange(row) {
                $('#row_pending,#row_completed,#row_rejected,#row_trashed').off().on('click', function () {
                    let fd = new FormData();
                    changeCustomerStatus(GLOBAL_FN.buildUrl('operation/job/' + row.attr('data-id') + '/status/' + $(this).attr('data-value')), {
                        method: 'POST',
                        data: fd,
                        callBack: 'datatable'
                    }, $(this).attr('data-value'));
                })
                $('#customer_invoice,#supplier_invoice,#proforma_invoice').off().on('click', function () {
                    location.href = $(this).attr('data-value');
                })
                $('#cost_sheet').off().on('click', function () {
                    JOB.list.openCostSheet(row.attr('data-id'), row.attr('data-name'));
                })
            },
            view(row) {
                $('#row_view').off().on('click', function () {
                    JOB.list.openDrawer(row.attr('data-id'), row.attr('data-name'));
                });
            },
            delete(row) {
                $('#row_delete').off().on('click', function () {
                    // shared delete: confirm, DELETE, and the reasons in a dialog when the job still has documents
                    deleteRecord(GLOBAL_FN.buildUrl('operation/job/' + row.attr('data-id') + '/delete'), function () { JOB.list.dataTable(); },
                        {name: row.attr('data-name')});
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
    form: {
        load() {
            JOB.form.open();
            /*let quotationId = localStorage.getItem('convert-quotation');
            if (quotationId) {
                webModal.openGlobalModal({
                    title: 'New Job',
                    url: GLOBAL_FN.buildUrl('operation/job/create'),
                    size: 'xxl',
                    content: {
                        quotationId: quotationId
                    }
                });
                localStorage.removeItem('convert-quotation');
            }*/
        },
        open() {
            $('#new,#new-first').off().on('click', function () {
                let dataTableData = $('#dataTable');
                let modelSize = dataTableData.data('model-size');
                let minHeight = dataTableData.data('min-height');
                webModal.openGlobalModal({
                    title: trans('New Job'),
                    url: GLOBAL_FN.buildUrl('operation/job/create'),
                    content: null,
                    minHeight: minHeight,
                    size: modelSize,
                });
            })
        },
        // Shipment labels follow the department: the same fields, worded for sea, air, road or courier (labels come from the form).
        shipmentLabels() {
            const L = window.JOB_LABELS || {};
            const mode = String($('#activity-id-hidden').val() || '').toLowerCase();
            const set = L[mode === 'land' ? 'road' : mode] || L.default;
            if (!set) return;
            $('#lbl-awb').text(set.awb); $('#lbl-hbl').text(set.hbl); $('#lbl-carrier').text(set.carrier); $('#lbl-voyage').text(set.voyage);
        },
        openCallback() {
            JOB.form.shipmentLabels();
            $('#activity-id').off('change.jobLabels').on('change.jobLabels', () => setTimeout(JOB.form.shipmentLabels));
            JOB.form.addContainer();
            JOB.form.addPackage();
            //JOB.form.removeRow();
            //JOB.form.shipmentMode();
            GLOBAL_FN.activity.activityChange();
            JOB.form.polPodLoad();
            //JOB.form.calculation.package();
        },
        /*calculation: {
            package() {
                $('#tab-packages .quantity,#tab-packages .length,#tab-packages .width,#tab-packages .height,#tab-packages .weight').off().on('change', function () {
                    let element = $(this).closest('tr');
                    let quantity = element.find('.quantity').val();
                    console.log(quantity);
                    let length = element.find('.length').val();
                    let width = element.find('.width').val();
                    let height = element.find('.height').val();
                    let weight = element.find('.weight').val();
                    let total = element.find('.total').val();
                    let volume = ((quantity * (length * width * height)) / 1000000).toFixed(8);
                    let total_weight = (quantity * weight).toFixed(3);
                    let v_weight = ((quantity * (length * width * height)) / 6000).toFixed(3);
                    let chargeable_weight = Math.max(total_weight,v_weight);
                    element.find('.volume').val(volume);
                    element.find('.total_weight').val(total_weight);
                    element.find('.chargeable_weight').val(chargeable_weight);
                })
            }
        },*/
        shipmentMode() {
            //$('#shipment_mode').off().on('change', function () {
            let jobPol = document.querySelector('#pol');
            let jobPod = document.querySelector('#pod');
            //let jobCarrier = document.querySelector('#carrier');

            // If already initialized, destroy first

            jobPol.tomselect.destroy();
            jobPod.tomselect.destroy();
            //jobCarrier.tomselect.destroy();

            JOB.form.polPodLoad();
            //})
        },
        polPodLoad(preLoad = null) {
            let port = $('#activity-id-hidden').val();
            initTomSelectSearch('#pol', port, 100, preLoad);
            initTomSelectSearch('#pod', port, 100, preLoad);
            /*initTomSelectSearch('#carrier', port + 'Lines', 50, preLoad);*/
        },
        addContainer() {
            // Add Container Row
            $('#containerTable').off('click', '.addContainerRow').on('click', '.addContainerRow', function () {
                let $tbody = $(this).closest('tbody');
                let $newRow = $tbody.find('tr:first').clone();

                // Clear values in cloned row
                $newRow.find('input, select, textarea').val('');
                $newRow.find('select').removeClass('tomselected').removeClass('ts-hidden-accessible');
                $newRow.find('div.ts-wrapper').remove();
                initTomSelectForm($newRow);

                $tbody.append($newRow);
            });
        },
        addPackage() {
            // Add Package Row
            $('#packageTable').off('click', '.addPackageRow').on('click', '.addPackageRow', function () {
                let $tbody = $(this).closest('tbody');
                let $newRow = $tbody.find('tr:first').clone();

                // Clear values in cloned row
                $newRow.find('input, select, textarea').val('');
                $newRow.find('select').removeClass('tomselected').removeClass('ts-hidden-accessible');
                $newRow.find('div.ts-wrapper').remove();
                initTomSelectForm($newRow);

                $tbody.append($newRow);
            });
        },
        /*removeRow() {
            // Remove Row (for both tables)
            $('#containerTable,#packageTable').off('click', '.remove-row').on('click', '.remove-row', function () {
                let $tbody = $(this).closest('tbody');
                const $tr = $(this).closest('tr');
                if ($tbody.find('tr').length > 1) {
                    $tr.remove();
                } else {
                    // If only one row left, just clear it
                    // $(this).closest('tr').find('input, select').val('');
                    $tr.find('input').val('');
                    $tr.find('select').each(function () {
                        $(this).val('');
                        if ($(this).hasClass('selectpicker')) {
                            $(this).selectpicker('destroy').addClass('selectpicker');
                            selectPicker('#' + $(this).closest('table').attr('id'));
                        }
                    });
                }
            })
        }*/
    },
};

/* Jobs list > Alter columns: pick up to 2 cards for the last two columns of the Rows look; saved per user, then the list reloads. */
(function () {
    let chosen = [];
    const csrf = () => $('meta[name="csrf-token"]').attr('content');
    function paint() {
        $('#alterColsModal .ac-card').each(function () {
            const k = $(this).data('card'), i = chosen.indexOf(k);
            $(this).toggleClass('on', i > -1);
            $(this).find('.ac-mark').text(i > -1 ? i + 1 : '');
        });
        $('#acCount').text(chosen.length + ' / 2').toggleClass('bg-danger-subtle text-danger-emphasis', chosen.length > 2).toggleClass('bg-primary-subtle text-primary-emphasis', chosen.length <= 2);
        $('#acApply').prop('disabled', !chosen.length);
    }
    $(document).on('click.acOpen', '#alterCols', function () {
        chosen = (window.JOB_CARDS || ['eta', 'finance_amount']).slice(0, 2);
        paint();
        bootstrap.Modal.getOrCreateInstance(document.getElementById('alterColsModal')).show();
    });
    $(document).on('click.acPick', '#alterColsModal .ac-card', function () {
        const k = $(this).data('card'), i = chosen.indexOf(k);
        if (i > -1) chosen.splice(i, 1); else chosen.push(k);   // any number can be ticked; Apply says when it is more than 2
        paint();
    });
    $(document).on('click.acApply', '#acApply', function () {
        if (chosen.length > 2) {
            const m = $('#alterColsModal');
            $.alert({title: m.data('max-title'), content: m.data('max-msg'), type: 'orange', buttons: {ok: {text: m.data('ok'), btnClass: 'btn-primary'}}});
            return;
        }
        $.ajax({url: '/operation/job-cards', type: 'POST', data: {_token: csrf(), cards: chosen}})
            .done(() => location.reload())
            .fail(xhr => toastr.error((xhr.responseJSON && xhr.responseJSON.message) || 'Error'));
    });
    $(document).on('click.acReset', '#acReset', function () {
        $.ajax({url: '/operation/job-cards', type: 'DELETE', data: {_token: csrf()}})
            .done(() => location.reload())
            .fail(xhr => toastr.error((xhr.responseJSON && xhr.responseJSON.message) || 'Error'));
    });
})();
