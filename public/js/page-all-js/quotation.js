QUOTATION = {
    title: trans('Quotation'),
    baseUrl: 'sales/quotation',
    actionUrl: 'sales/quotation',
    load() {
        QUOTATION.form.load();
        QUOTATION.filter.load();
        datepicker();
        QUOTATION.columnSettings.bindBtn();
    },
    filter: {
        load: function () {
            QUOTATION.filter.filterBox();
            QUOTATION.filter.shipmentMode();
            QUOTATION.filter.polPodLoad();
        },
        filterBox: function () {
            $('#apply-filter').off().on({
                click: function () {
                    QUOTATION.list.dataTable();
                    FILTER.filteredColumn();
                }
            });
        },
        default: function (status = 0) {
            let data = {}, tab = status ?? $("#listTabs").find('li button.active').attr('id');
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
            initTomSelectSearch('#filter-pol', 'sea', 100, preLoad);
            initTomSelectSearch('#filter-pod', 'sea', 100, preLoad);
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
        iframe.src = '/' + QUOTATION.baseUrl + '/' + printId + '/print';
    },
    // the print page (FastFatoora layout) as an A4 PDF: scaled to the page width (it is 780px wide), named after the quotation number
    downloadPDF(printId) {
        printDocPDF('/' + QUOTATION.baseUrl + '/' + printId + '/print', 'quotation', printId);
    },

    // ─── Column Settings ───────────────────────────────────────────────────────
    columnSettings: {
        page: 'quotation',
        _cache: null,      // {fields, columns, is_custom}
        _state: [],        // columns being edited in modal
        _fields: [],       // all available fields
        _dragAbort: null,  // AbortController — removes stale drag listeners on each re-render

        // Mirrors App\Helpers\ModuleDefaultColumns::quotation() — used only if the
        // /column-settings/quotation request fails, so the list/modal never renders empty.
        _fallback: {
            fields: [
                {key: 'row_no', label: trans('Quote No'), category: 'General', min_width: 140, fixed: true},
                {key: 'linked_enquiry_no', label: trans('Enquiry No'), category: 'General', min_width: 140},
                {key: 'linked_job_no', label: trans('Job No'), category: 'General', min_width: 140},
                {key: 'client_name', label: trans('Client'), category: 'General', min_width: 200},
                {key: 'posted_at', label: trans('Date'), category: 'General', min_width: 100, orderable: true},
                {key: 'valid_until', label: trans('Valid To'), category: 'General', min_width: 90, orderable: true},
                {key: 'status', label: trans('Status'), category: 'General', min_width: 90},
                {key: 'activity_name', label: trans('Department'), category: 'General', min_width: 150},
                {key: 'salesperson_name', label: trans('Sales Person'), category: 'General', min_width: 120},
                {key: 'pol', label: trans('Origin (POL)'), category: 'Routing', min_width: 130, orderable: true},
                {key: 'pod', label: trans('Destination (POD)'), category: 'Routing', min_width: 160, orderable: true},
                {key: 'incoterm', label: trans('INCO Term'), category: 'Cargo', min_width: 90},
                {key: 'carrier', label: trans('Carrier'), category: 'Cargo', min_width: 140},
            ],
            columns: [
                {key: 'row_no', label: trans('Quote No'), type: 'parent', children: [{key: 'linked_enquiry_no', label: trans('Enquiry No')}, {key: 'linked_job_no', label: trans('Job No')}]},
                {key: 'client_name', label: trans('Client'), type: 'parent', children: []},
                {key: 'posted_at', label: trans('Date'), type: 'parent', children: [{key: 'valid_until', label: trans('Valid To')}]},
                {key: 'status', label: trans('Status'), type: 'parent', children: []},
                {key: 'activity_name', label: trans('Department'), type: 'parent', children: []},
                {key: 'pol', label: trans('Origin'), type: 'parent', children: [{key: 'pod', label: trans('Destination')}]},
                {key: 'salesperson_name', label: trans('Sales Person'), type: 'parent', children: []},
                {key: 'incoterm', label: trans('INCO Term'), type: 'parent', children: [{key: 'carrier', label: trans('Carrier')}]},
            ],
            is_custom: false,
        },

        bindBtn() {
            $('#columnSettingsBtn').off().on('click', () => QUOTATION.columnSettings.openModal());
            $('#csSaveBtn').off().on('click', () => QUOTATION.columnSettings.save());
            $('#csResetBtn').off().on('click', () => QUOTATION.columnSettings.reset());
        },

        fetch(callback) {
            if (this._cache) {
                callback(this._cache);
                return;
            }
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
                // Deep copy so edits don't mutate the cache until save
                this._state = JSON.parse(JSON.stringify(res.columns));
                this._fields = res.fields;
                this.renderFieldList();
                this.renderColumnOrder();
                this.renderPreview();
                new bootstrap.Modal(document.getElementById('columnSettingsModal')).show();
            });
        },

        // ── helpers ────────────────────────────────────────────────────────────
        _selectedKeys() {
            const keys = new Set();
            this._state.forEach(col => {
                keys.add(col.key);
                (col.children || []).forEach(c => keys.add(c.key));
            });
            return keys;
        },

        _fieldMeta(key) {
            return this._fields.find(f => f.key === key) || {};
        },

        // ── Left panel ─────────────────────────────────────────────────────────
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
                    const isChild = !isParent && selected.has(f.key);
                    const isFixed = f.fixed;

                    // Badges go OUTSIDE the label so search text stays clean
                    let badgeHtml = '';
                    if (isFixed) badgeHtml += `<span class="badge bg-secondary" style="font-size:0.6rem;">${trans('Fixed')}</span>`;
                    if (isParent) badgeHtml += `<span class="badge bg-primary" style="font-size:0.6rem;">${trans('Column')}</span>`;
                    if (isChild) badgeHtml += `<span class="badge bg-info text-dark" style="font-size:0.6rem;">${trans('Sub')}</span>`;

                    const checked = selected.has(f.key) ? 'checked' : '';
                    const disabled = isFixed ? 'disabled' : '';

                    html += `<div class="d-flex align-items-center gap-2 px-2 py-1 cs-field-item rounded hover-bg"
                                  style="cursor:pointer;" data-key="${f.key}" data-label="${f.label.toLowerCase()}">
                        <input type="checkbox" class="form-check-input cs-field-check flex-shrink-0 mt-0"
                               id="csf_${f.key}" data-key="${f.key}" ${checked} ${disabled}>
                        <label class="mb-0 small" for="csf_${f.key}" style="cursor:pointer;flex:1;">
                            ${f.label}
                        </label>
                        <div class="flex-shrink-0 d-flex gap-1">${badgeHtml}</div>
                    </div>`;
                });
                html += '</div>';
            });

            const $list = $('#csFieldList').html(html);

            // Helper: filter items using data-label attribute (avoids reading badge text from DOM)
            const applySearch = () => {
                const q = $('#csFieldSearch').val().trim().toLowerCase();
                $list.find('.cs-field-item').each(function () {
                    const matches = q === '' || ($(this).attr('data-label') || '').includes(q);
                    $(this).toggle(matches).attr('data-matches', matches ? '1' : '0');
                });
                $list.find('.cs-field-group').each(function () {
                    // Show group if query is empty OR if it has at least one matching child
                    $(this).toggle(q === '' || $(this).find('.cs-field-item[data-matches="1"]').length > 0);
                });
            };

            // Re-apply current query after every re-render (checkbox toggle calls renderFieldList again).
            // Only run if there's already something typed — avoids the :visible false-negative
            // that occurs when the modal isn't yet in the DOM / visible.
            if ($('#csFieldSearch').val().trim() !== '') {
                applySearch();
            }

            // Bind input event (namespaced so checkbox re-renders don't stack listeners)
            $('#csFieldSearch').off('input.cs').on('input.cs', applySearch);

            // Toggle click
            $list.find('.cs-field-check').off('change').on('change', (e) => {
                const key = $(e.currentTarget).data('key');
                if ($(e.currentTarget).is(':checked')) {
                    this._addAsParent(key);
                } else {
                    this._removeField(key);
                }
                this.renderFieldList();
                this.renderColumnOrder();
                this.renderPreview();
            });
        },

        _addAsParent(key) {
            const meta = this._fieldMeta(key);
            // Remove from any existing children first
            this._state.forEach(col => {
                col.children = (col.children || []).filter(c => c.key !== key);
            });
            // Add as parent if not already
            if (!this._state.some(c => c.key === key)) {
                this._state.push({key, label: meta.label || key, type: 'parent', children: []});
            }
        },

        _removeField(key) {
            // Remove as parent
            this._state = this._state.filter(c => c.key !== key);
            // Remove as child from all parents
            this._state.forEach(col => {
                col.children = (col.children || []).filter(c => c.key !== key);
            });
        },

        // ── Right panel ────────────────────────────────────────────────────────
        renderColumnOrder() {
            const selected = this._selectedKeys();
            let html = '';

            this._state.forEach((col, idx) => {
                const meta = this._fieldMeta(col.key);
                const isFixed = meta.fixed;

                // Start as draggable="false"; _initDrag enables it only on grip-handle mousedown
                html += `<div class="cs-col-item border rounded mb-2 bg-white shadow-sm"
                              draggable="false"
                              data-idx="${idx}"
                              data-fixed="${isFixed ? '1' : '0'}"
                              style="user-select:none;">
                    <div class="d-flex align-items-center gap-2 px-3 py-2">
                        <i class="bi bi-grip-vertical text-muted cs-drag-handle" style="cursor:${isFixed ? 'default' : 'grab'};"></i>
                        <input type="text" class="form-control form-control-sm border-0 p-0 fw-semibold cs-col-label"
                               data-idx="${idx}" value="${col.label}" style="outline:none;background:transparent;min-width:60px;">
                        <span class="badge bg-light text-muted border ms-auto" style="font-size:0.65rem;">${meta.category || ''}</span>
                        ${isFixed ? '' : `<button type="button" class="btn btn-sm p-0 text-muted cs-remove-col" data-idx="${idx}" title="Remove">
                            <i class="bi bi-x-lg" style="font-size:0.75rem;"></i>
                        </button>`}
                    </div>`;

                // Children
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
                                <i class="bi bi-x" style="font-size:0.75rem;"></i>
                            </button>
                        </div>`;
                    });
                    html += '</div>';
                }

                // Available children to add
                const usedKeys = selected;
                const available = this._fields.filter(f => !usedKeys.has(f.key));
                if (available.length) {
                    html += `<div class="border-top mx-3 mb-2 pt-2">
                        <select class="form-select form-select-sm cs-add-child" data-idx="${idx}"
                                style="font-size:0.78rem;">
                            <option value="">+ Add sub-column…</option>
                            ${available.map(f => `<option value="${f.key}" data-label="${f.label}">${f.label}</option>`).join('')}
                        </select>
                    </div>`;
                }

                html += '</div>';
            });

            const $list = $('#csColumnList').html(html || '<p class="text-muted small text-center pt-4">' + trans('No columns selected. Click fields on the left to add them.') + '</p>');

            // Label rename
            $list.find('.cs-col-label').off('change').on('change', (e) => {
                const idx = +$(e.currentTarget).data('idx');
                this._state[idx].label = $(e.currentTarget).val();
                this.renderPreview();
            });
            $list.find('.cs-child-label').off('change').on('change', (e) => {
                const idx = +$(e.currentTarget).data('idx');
                const cIdx = +$(e.currentTarget).data('cidx');
                this._state[idx].children[cIdx].label = $(e.currentTarget).val();
                this.renderPreview();
            });

            // Remove parent column
            $list.find('.cs-remove-col').off('click').on('click', (e) => {
                const idx = +$(e.currentTarget).data('idx');
                this._state.splice(idx, 1);
                this.renderFieldList();
                this.renderColumnOrder();
                this.renderPreview();
            });

            // Remove child
            $list.find('.cs-remove-child').off('click').on('click', (e) => {
                const idx = +$(e.currentTarget).data('idx');
                const cIdx = +$(e.currentTarget).data('cidx');
                this._state[idx].children.splice(cIdx, 1);
                this.renderFieldList();
                this.renderColumnOrder();
                this.renderPreview();
            });

            // Add child from select
            $list.find('.cs-add-child').off('change').on('change', (e) => {
                const idx = +$(e.currentTarget).data('idx');
                const key = $(e.currentTarget).val();
                if (!key) return;
                const label = $(e.currentTarget).find('option:selected').data('label') || key;
                this._state[idx].children.push({key, label});
                this.renderFieldList();
                this.renderColumnOrder();
                this.renderPreview();
            });

            // Drag-to-reorder
            this._initDrag($list[0]);
        },

        _initDrag(container) {
            // Abort any listeners from a previous render so we never stack duplicates.
            if (this._dragAbort) this._dragAbort.abort();
            this._dragAbort = new AbortController();
            const signal = this._dragAbort.signal;

            let dragSrcIdx = null;

            // Enable draggable ONLY while the grip handle is held down,
            // so inputs/selects/buttons inside the card don't start a text-drag.
            container.addEventListener('mousedown', (e) => {
                const item = e.target.closest('.cs-col-item');
                if (!item) return;
                const onGrip = !!e.target.closest('.cs-drag-handle');
                const isFixed = item.dataset.fixed === '1';
                item.setAttribute('draggable', (onGrip && !isFixed) ? 'true' : 'false');
            }, {signal});

            container.addEventListener('dragstart', (e) => {
                const item = e.target.closest('.cs-col-item[draggable="true"]');
                if (!item) {
                    e.preventDefault();
                    return;
                }
                dragSrcIdx = +item.dataset.idx;
                item.style.opacity = '0.45';
                e.dataTransfer.effectAllowed = 'move';
                e.dataTransfer.setData('text/plain', String(dragSrcIdx)); // required by Firefox
            }, {signal});

            container.addEventListener('dragend', () => {
                container.querySelectorAll('.cs-col-item').forEach(el => {
                    el.style.opacity = '';
                    el.classList.remove('cs-drag-over');
                    el.setAttribute('draggable', 'false');
                });
                dragSrcIdx = null;
            }, {signal});

            container.addEventListener('dragover', (e) => {
                e.preventDefault();
                e.dataTransfer.dropEffect = 'move';
                const item = e.target.closest('.cs-col-item');
                container.querySelectorAll('.cs-col-item').forEach(el => el.classList.remove('cs-drag-over'));
                // Don't highlight fixed columns — they are not valid drop targets
                if (item && item.dataset.fixed !== '1') item.classList.add('cs-drag-over');
            }, {signal});

            container.addEventListener('dragleave', (e) => {
                if (!container.contains(e.relatedTarget)) {
                    container.querySelectorAll('.cs-col-item').forEach(el => el.classList.remove('cs-drag-over'));
                }
            }, {signal});

            container.addEventListener('drop', (e) => {
                e.preventDefault();
                e.stopPropagation();
                container.querySelectorAll('.cs-col-item').forEach(el => {
                    el.classList.remove('cs-drag-over');
                    el.setAttribute('draggable', 'false');
                });

                const item = e.target.closest('.cs-col-item');
                if (!item || dragSrcIdx === null) return;

                const targetIdx = +item.dataset.idx;
                if (dragSrcIdx === targetIdx) return;

                // Never allow dropping onto a fixed column — it would displace it
                if (item.dataset.fixed === '1') return;

                const moved = this._state.splice(dragSrcIdx, 1)[0];
                this._state.splice(targetIdx, 0, moved);
                dragSrcIdx = null;
                this.renderColumnOrder();
                this.renderPreview();
            }, {signal});
        },

        // ── Preview ────────────────────────────────────────────────────────────
        renderPreview() {
            let headHtml = '', dataHtml = '';
            this._state.forEach(col => {
                const children = col.children || [];
                let childHead = children.map(c => `<small class="d-block text-muted lh-sm">${c.label}</small>`).join('');
                let childData = children.map(() => `<small class="d-block text-muted">—</small>`).join('');
                headHtml += `<th class="text-nowrap small py-1 px-2">${col.label}${childHead}</th>`;
                dataHtml += `<td class="small py-1 px-2">—${childData}</td>`;
            });
            // Actions column
            headHtml += '<th class="small py-1 px-2" style="width:50px;"></th>';
            dataHtml += '<td class="small py-1 px-2"><i class="bi bi-three-dots-vertical text-muted"></i></td>';

            $('#csPreviewRow').html(headHtml);
            $('#csPreviewDataRow').html(dataHtml);
        },

        // ── Save / Reset ───────────────────────────────────────────────────────
        save() {
            const token = $('meta[name="csrf-token"]').attr('content');
            $.ajax({
                url: '/column-settings/' + this.page,
                method: 'POST',
                contentType: 'application/json',
                data: JSON.stringify({_token: token, columns: this._state}),
                success: (res) => {
                    this._cache = null; // bust cache so next fetch is fresh
                    toastr.success(res.message || 'Saved.');
                    bootstrap.Modal.getInstance(document.getElementById('columnSettingsModal')).hide();
                    QUOTATION.list.dataTable();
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
                    this.renderFieldList();
                    this.renderColumnOrder();
                    this.renderPreview();
                    toastr.success(res.message || 'Reset to defaults.');
                },
                error: () => toastr.error(trans('Could not reset column settings.')),
            });
        },
    },

    // ─── List ──────────────────────────────────────────────────────────────────
    list: {
        load(activeTab) {
            QUOTATION.list.dataTable(activeTab);
        },

        openDrawer(quotationId, quotationNo) {
            // Update drawer subtitle
            $('#drawerSubtitle').text(quotationNo || '');

            // Reset to the General tab
            let generalTab = document.getElementById('quotation-general-tab');
            if (generalTab) {
                bootstrap.Tab.getOrCreateInstance(generalTab).show();
            }

            // Show drawer
            let drawer = bootstrap.Offcanvas.getOrCreateInstance(document.getElementById('moduleDrawer'));
            drawer.show();

            // Load all tabs' content in one call
            $('#moduleOverview').html('<div class="text-center py-5 text-muted"><div class="spinner-border spinner-border-sm me-2" role="status"></div> ' + trans('Loading...') + '</div>');
            $.get('/sales/quotation/' + quotationId + '/overview-drawer', function (data) {
                $('#moduleOverview').html(data);
            }).fail(function () {
                $('#moduleOverview').html('<div class="alert alert-danger m-3">' + trans('Failed to load quotation details.') + '</div>');
            });
        },

        // Special cell renderers keyed by field key
        renderers: {
            row_no(data) {
                return `<span class="fw-semibold text-primary quotation-no-link" style="cursor:pointer;">${data ?? ''}</span>`;
            },
            status(data) {
                const map = {
                    'pending': ['Pending', 'warning'],
                    'accepted': ['Accepted', 'success'],
                    'converted': ['Converted', 'info'],
                    'cancelled': ['Cancelled', 'danger'],
                    'expired': ['Expired', 'secondary'],
                    'draft': ['Draft', 'secondary'],
                    'sent': ['Sent', 'primary'],
                    'rejected': ['Rejected', 'danger'],
                    'confirmed': ['Confirmed', 'success'],
                };
                const key = (data ?? '').toString().toLowerCase();
                const [label, color] = map[key] ?? ['—', 'secondary'];
                return `<span class="badge bg-${color} text-capitalize">${label}</span>`;
            },
            services(data) {
                if (!data) return '';
                const items = Array.isArray(data) ? data : data.toString().split(',');
                return items.filter(Boolean).map(s =>
                    `<span class="badge bg-light text-dark border me-1">${s.trim()}</span>`
                ).join('');
            },
        },

        /** Build a DataTable column definition from a column_json entry. */
        _buildDtColumn(colDef, fields) {
            const children = colDef.children || [];
            const renderer = QUOTATION.list.renderers[colDef.key] || null;

            if (!children.length) {
                // Simple column
                return {
                    data: colDef.key,
                    defaultContent: '',
                    render: renderer ? (data) => renderer(data) : undefined,
                };
            }

            // Parent with children stacked in one cell
            return {
                data: colDef.key,
                defaultContent: '',
                render(data, type, row) {
                    const parentVal = renderer ? renderer(data) : (data ?? '');
                    const childHtml = children.map(child => {
                        const r = QUOTATION.list.renderers[child.key] || null;
                        const val = row[child.key] ?? '';
                        return `<small class="d-block text-muted lh-sm">${r ? r(val) : val}</small>`;
                    }).join('');
                    return parentVal + childHtml;
                },
            };
        },

        /** Build the dynamic <thead><tr> HTML from column_json. */
        _buildThead(columns, fields) {
            const fieldMap = {};
            fields.forEach(f => {
                fieldMap[f.key] = f;
            });

            let html = '';
            columns.forEach(col => {
                const meta = fieldMap[col.key] || {};
                const minWidth = meta.min_width ? `min-width:${meta.min_width}px;` : '';
                const children = col.children || [];
                const childHtml = children.map(c =>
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

            // Fetch column settings first, then init DataTable.
            // destroyDataTable() is intentionally INSIDE the callback so that
            // rapid double-calls (from startup.js timeout + window.load) don't
            // race: each callback destroys whatever is there right before it
            // creates the new table, avoiding a DataTables double-init error.
            QUOTATION.columnSettings.fetch((settings) => {
                $('#dtFooter').empty();   // clear relocated pagination before destroy
                GLOBAL_FN.destroyDataTable();

                const columns = settings.columns;
                const fields = settings.fields;
                const fieldMap = {};
                fields.forEach(f => {
                    fieldMap[f.key] = f;
                });

                // Rebuild thead
                $('#dataTable thead tr').html(QUOTATION.list._buildThead(columns, fields));

                // Build DataTable columns array
                const dtColumns = columns.map(col => QUOTATION.list._buildDtColumn(col, fields));

                // Orderable / non-orderable column indices
                const noSort = dtColumns.map((_, i) => {
                    const key = columns[i].key;
                    const meta = fieldMap[key] || {};
                    return meta.orderable ? null : i;
                }).filter(i => i !== null);
                // Always disable last column (actions)
                noSort.push(dtColumns.length);

                // Default sort on first orderable column (or 0)
                const firstOrderable = dtColumns.findIndex((_, i) => {
                    const key = columns[i].key;
                    const meta = fieldMap[key] || {};
                    return !!meta.orderable;
                });
                const defaultOrder = firstOrderable >= 0 ? [[firstOrderable, 'desc']] : [[0, 'desc']];

                const actionBtn = GLOBAL_FN.dataTable.optionButton();
                actionBtn.className = (actionBtn.className ? actionBtn.className + ' ' : '') + 'text-center';

                let table = $('#dataTable').DataTable({
                    processing: false,
                    serverSide: true,
                    autoWidth: false,
                    lengthChange: false,
                    pageLength: 25,
                    dom: 'rtip',
                    order: defaultOrder,
                    ajax: {
                        url: GLOBAL_FN.buildUrl('sales/quotation/data'),
                        type: 'POST',
                        data(d) {
                            d.tab = activeTab;
                            d.filterData = QUOTATION.filter.default();
                        },
                        dataSrc(json) {
                            $('#dataTable tbody').find('.loading-row').remove();
                            GLOBAL_FN.setStatusCounts(json.statusCounts);
                            return json.data;
                        }
                    },
                    columnDefs: [
                        {targets: noSort, orderable: false, searchable: false},
                    ],
                    columns: [...dtColumns, actionBtn],
                    language: {
                        search: '',
                        emptyTable: ' ',
                        zeroRecords: ' ',
                    },
                    deferLoading: 0,

                    drawCallback() {
                        const info = this.api().page.info();
                        const noData = info.recordsTotal === 0;
                        const noResults = !noData && info.recordsDisplay === 0;
                        const hasRows = info.recordsDisplay > 0;

                        $('#tableWrapper').toggleClass('d-none', !hasRows);
                        $('#dtFooter').toggleClass('d-none', !hasRows);
                        $('#quotationEmptyState').toggleClass('d-none', hasRows);
                        // nothing in this tab / period: the same friendly message as the other lists
                        if (noData) $('#emptyStateNoData').html(window.ciEmptyHtml(trans('quotations')));
                        $('#emptyStateNoData').toggleClass('d-none', !noData);
                        $('#emptyStateNoResults').toggleClass('d-none', !noResults);
                    },

                    initComplete() {
                        QUOTATION.form.open();
                        webDataTable.actions.menu();
                        // a link from the CRM pipeline / follow-ups (?open=<id>) opens that record's drawer once
                        const openId = new URLSearchParams(window.location.search).get('open');
                        if (openId && /^\d+$/.test(openId)) {
                            history.replaceState(null, '', window.location.pathname);
                            QUOTATION.list.openDrawer(openId, '');
                        }

                        // Move info and pagination outside #tableWrapper so they
                        // don't scroll sideways with the table content.
                        const $wrap = $('#dataTable').closest('.dataTables_wrapper');
                        $('#dtFooter').append($wrap.find('.dataTables_info, .dataTables_paginate'));
                    }
                });

                $('#customSearch').on('keyup input', window.debounceSearch(function () {
                    table.search(this.value).draw();
                }));
                webDataTable.loader(table);
                webDataTable.search(table);

                // Clicking the quote number itself also opens the details drawer,
                // same as the "View" row action.
                $('#dataTable tbody').off('click', '.quotation-no-link').on('click', '.quotation-no-link', function (e) {
                    e.preventDefault();
                    e.stopPropagation();
                    let $row = $(this).closest('tr');
                    QUOTATION.list.openDrawer($row.attr('data-id'), $row.attr('data-name'));
                });
            });
        },

        extraActions(row) {
            QUOTATION.list.actions.statusChange(row);
            QUOTATION.list.actions.view(row);
            QUOTATION.list.actions.email(row);
        },
        actions: {
            statusChange(row) {
                $('#row_rejected').off().on('click', function () {
                    // a cancelled quotation is a lost deal: ask why
                    CRM.lost({
                        url: GLOBAL_FN.buildUrl('sales/quotation/' + row.attr('data-id') + '/status/' + $(this).attr('data-value')),
                        title: trans('Cancel quotation'),
                        button: trans('Cancel quotation'),
                        onDone: () => $('#dataTable').DataTable().ajax.reload(null, false)
                    });
                });
                $('#row_log_activity').off().on('click', function () {
                    CRM.logActivity('quotation', row.attr('data-id'));
                });
                $('#row_revise').off().on('click', function () {
                    CRM.revise(row.attr('data-id'), () => $('#dataTable').DataTable().ajax.reload(null, false));
                });
                $('#row_pending,#row_accepted,#row_convert_to_job').off().on('click', function () {
                    let fd = new FormData();
                    // Quotation's CONVERTED status code happens to collide
                    // with Customer's REJECTED code in the shared confirm
                    // dialog (both are 5) — pass an explicit message per
                    // action so the right one always shows regardless of
                    // the raw status value.
                    let confirmMessage = null;
                    if (this.id === 'row_convert_to_job') {
                        confirmMessage = 'Are you sure you want to convert this quotation to a job?';
                    } else if (this.id === 'row_accepted') {
                        confirmMessage = 'Are you sure you want to mark this quotation as Accepted?';
                    } else if (this.id === 'row_pending') {
                        confirmMessage = 'Are you sure you want to move this quotation back to Pending?';
                    } else if (this.id === 'row_rejected') {
                        confirmMessage = 'Are you sure you want to cancel this quotation?';
                    }
                    changeCustomerStatus(GLOBAL_FN.buildUrl('sales/quotation/' + row.attr('data-id') + '/status/' + $(this).attr('data-value')), {
                        method: 'POST',
                        data: fd,
                        callBack: 'datatable',
                        confirmMessage: confirmMessage
                    }, $(this).attr('data-value'));
                })
            },
            view(row) {
                $('#row_view').off().on('click', function () {
                    QUOTATION.list.openDrawer(row.attr('data-id'), row.attr('data-name'));
                });
            },
            email(row) {
                $('#row_email').off().on('click', function () {
                    let quotationId = row.attr('data-id');
                    $.get('/sales/quotation/' + quotationId + '/email-data', function (data) {
                        $('#emailTo').val(data.to);
                        $('#emailCc').val(data.cc);
                        $('#emailSubject').val('Quotation #' + data.id);
                        let drawer = new bootstrap.Offcanvas(document.getElementById('sendEmailDrawer'));
                        drawer.show();
                        $('#sendEmailForm').off('submit').on('submit', function (e) {
                            e.preventDefault();
                            let formData = new FormData(this);
                            const submitBtn = $(this).find('button[type="submit"]');
                            const originalBtnText = submitBtn.html();
                            submitBtn.html('<span class="spinner-border spinner-border-sm"></span> Sending...');
                            submitBtn.prop('disabled', true);
                            $.ajax({
                                url: '/sales/quotation/send-email',
                                type: 'POST',
                                data: formData,
                                processData: false,
                                contentType: false,
                                success(response) {
                                    bootstrap.Offcanvas.getInstance(document.getElementById('sendEmailDrawer')).hide();
                                    toastr.success(response.message);
                                    $('#sendEmailForm')[0].reset();
                                },
                                error(xhr) {
                                    toastr.error(xhr.responseJSON?.message || 'An error occurred while sending the email.');
                                },
                                complete() {
                                    submitBtn.html(originalBtnText);
                                    submitBtn.prop('disabled', false);
                                }
                            });
                        });
                    });
                });
            }
        }
    },

    // ─── Form ──────────────────────────────────────────────────────────────────
    form: {
        load() {
            QUOTATION.form.open();
            let enquiryId = localStorage.getItem('convert-enquiry');
            if (enquiryId) {
                webModal.openGlobalModal({
                    title: trans('New Quotation'),
                    url: GLOBAL_FN.buildUrl('sales/quotation/create'),
                    size: 'xl',
                    scroll: false,
                    minHeight: '700px',
                    content: {enquiryId}
                });
                localStorage.removeItem('convert-enquiry');
            }
        },
        open() {
            $('#new,#new-first').off().on('click', function () {
                let dataTableData = $('#dataTable');
                let modelSize = dataTableData.data('model-size');
                let minHeight = dataTableData.data('min-height');
                webModal.openGlobalModal({
                    title: trans('New Quotation'),
                    url: GLOBAL_FN.buildUrl('sales/quotation/create'),
                    content: null,
                    size: modelSize || 'xl',
                    scroll: false,
                    minHeight: minHeight,
                });
            });
        },
        openCallback() {
            QUOTATION.form.addContainer();
            QUOTATION.form.addPackage();
            QUOTATION.form.removeRow();
            QUOTATION.form.initOptions();
            QUOTATION.form.initCharges();
            QUOTATION.form.carrierRatePicker();
            QUOTATION.form.termSections();
            QUOTATION.form.rateSheets();
            QUOTATION.form.shipmentMode();
            setTimeout(function () {
                QUOTATION.form.customerProspectToggle();
                QUOTATION.form.customerAddressFetch();
            });
            GLOBAL_FN.activity.activityChange();
            QUOTATION.form.polPodLoad();
            QUOTATION.form.termsAutoFill();
        },
        // Term sections from the Quotation Terms master: every active term of the department (its own first, then the general ones),
        // one section each. Filled when the department is picked and the sections are still empty or still what we filled; after
        // typing, a department change asks first. "Load department terms" does the same on demand.
        //
        // Bound via delegation on the form (not directly on #activity-id): GLOBAL_FN.activity.activityChange() rebuilds the
        // department's TomSelect when the shipment type changes, which would drop a listener bound to the old element.
        termsAutoFill() {
            let lastAutoFilled = null;
            let lastActivity = $('#activity-id').val() || null;
            const current = () => JSON.stringify(QUOTATION.form.termSectionValues());
            const isEmpty = () => QUOTATION.form.termSectionValues().every(s => !s.body.trim());
            const load = function (activityId, ask) {
                $.get(GLOBAL_FN.buildUrl('sales/quotation-term/sections/' + activityId), function (res) {
                    const sections = (res && res.sections) || [];
                    if (!sections.length) {
                        if (ask) toastr.warning(trans('There are no terms set up for this department.'));
                        return;
                    }
                    const apply = () => { QUOTATION.form.setTermSections(sections); lastAutoFilled = current(); };
                    if (isEmpty() || current() === lastAutoFilled) { apply(); return; }
                    $.confirm({
                        title: trans('Check the terms and conditions'),
                        content: $('<div>').text(trans('Replace the terms sections on this quotation with the terms of the department?')).html(),
                        type: 'orange', useBootstrap: false, boxWidth: 'min(480px, 92vw)',
                        buttons: {
                            keep: {text: trans('Keep current terms'), btnClass: 'btn-secondary'},
                            use: {text: trans('Use the new terms'), btnClass: 'btn-primary', action: apply}
                        }
                    });
                });
            };

            $('#moduleForm').off('change.termsAutoFill', '#activity-id')
                .on('change.termsAutoFill', '#activity-id', function () {
                    const activityId = $(this).val();
                    if (!activityId || activityId === lastActivity) return;
                    lastActivity = activityId;
                    load(activityId, false);
                });
            $('#btnLoadTerms').off('click').on('click', function () {
                const activityId = $('#activity-id').val();
                if (!activityId) { toastr.warning(trans('Choose the department first.')); return; }
                load(activityId, true);
            });
            // a new quotation with a department already set (from an enquiry) starts with its terms
            if (lastActivity && isEmpty()) load(lastActivity, false);
        },
        termSectionValues() {
            return $('#termSections .term-section').map(function () {
                return {title: String($(this).find('[name="term_title[]"]').val() || ''), body: String($(this).find('[name="term_body[]"]').val() || '')};
            }).get();
        },
        setTermSections(sections) {
            const $wrap = $('#termSections');
            const $tpl = $wrap.find('.term-section:first').clone();
            $wrap.empty();
            (sections.length ? sections : [{title: '', body: ''}]).forEach(function (sec) {
                const $s = $tpl.clone();
                $s.find('[name="term_title[]"]').val(sec.title || '');
                $s.find('[name="term_body[]"]').val(sec.body || '');
                $wrap.append($s);
            });
        },
        termSections() {
            $('#btnAddTermSection').off('click').on('click', function () {
                const $s = $('#termSections .term-section:first').clone();
                $s.find('input, textarea').val('');
                $('#termSections').append($s);
                $s.find('input').trigger('focus');
            });
            $('#termSections').off('click', '.term-remove').on('click', '.term-remove', function () {
                const $all = $('#termSections .term-section');
                const $s = $(this).closest('.term-section');
                if ($all.length > 1) $s.remove(); else $s.find('input, textarea').val('');
            });
        },
        // Set a dropdown on a charge / option row whether or not it is a Tom Select yet; a value it does not list is added.
        // silent = no change event (the totals are worked out by the caller).
        setSel(el, value, silent) {
            el = el && el.jquery ? el[0] : el;
            if (!el) return;
            const v = value == null ? '' : String(value);
            if (el.tomselect) {
                const ts = el.tomselect;
                if (v !== '' && !ts.options[v]) ts.addOption({value: v, text: v});
                ts.setValue(v, !!silent);
                return;
            }
            if (v !== '' && !$(el).find('option').filter(function () { return this.value === v; }).length) $(el).append(new Option(v, v));
            $(el).val(v);
            if (!silent) $(el).trigger('change');
        },
        // Carrier options (Option 1, 2 ...): rows are numbered in order; the Option dropdown on every charge line follows the numbers
        // (a line keeps pointing at the same option when one above it is removed; lines of a removed option go back to "All options").
        initOptions() {
            const $body = $('#optionsBody');
            const renumber = function (removedNo) {
                const map = {};
                $body.find('.option-row').each(function (i) {
                    const old = parseInt($(this).find('.opt-no').val(), 10);
                    map[old] = i + 1;
                    $(this).find('.opt-no').val(i + 1);
                    $(this).find('.opt-no-label').text(i + 1);
                    $(this).find('.opt-primary').val(i + 1);
                });
                if (!$body.find('.opt-primary:checked').length) $body.find('.opt-primary:first').prop('checked', true);
                const count = $body.find('.option-row').length;
                const list = [{value: '0', text: trans('All options')}];
                for (let n = 1; n <= count; n++) list.push({value: String(n), text: trans('Option :n').replace(':n', n)});
                $('#chargesBody select.chg-option').each(function () {
                    let v = parseInt($(this).val(), 10) || 0;
                    v = v === removedNo ? 0 : (map[v] || (v > count ? 0 : v));
                    // the <select> itself gets the new list too: a copied line is built from it
                    $(this).html(list.map(o => '<option value="' + o.value + '">' + $('<span>').text(o.text).html() + '</option>').join('')).val(String(v));
                    if (this.tomselect) this.tomselect.sync();
                });
                QUOTATION.form.chargeTotals();
            };
            QUOTATION.form.renumberOptions = renumber;
            const addRow = function () {
                const $row = $body.find('.option-row:first').clone();
                $row.find('input[type=text], input.opt-rate-id').val('');
                $row.find('.opt-primary').prop('checked', false);
                $row.find('.opt-no').val(999);
                $body.append($row);
                renumber();
                return $row;
            };
            QUOTATION.form.addOptionRow = addRow;
            $body.off('click.opt').on('click.opt', '.opt-add-row', function () {
                addRow().find('.opt-carrier').trigger('focus');
            }).on('click.opt', '.opt-remove-row', function () {
                const $row = $(this).closest('.option-row');
                const no = parseInt($row.find('.opt-no').val(), 10);
                // the option's own charge lines go with it (left behind they would count for every option)
                const $lines = $('#chargesBody .charge-row').filter(function () { return parseInt($(this).find('select.chg-option').val(), 10) === no; });
                const remove = function () {
                    $lines.each(function () {
                        if ($('#chargesBody .charge-row').length > 1) $(this).find('.chg-remove-row').trigger('click');
                        else { $(this).find('.chg-remove-row').trigger('click'); QUOTATION.form.setSel($(this).find('select.chg-option'), '0', true); }
                    });
                    if ($body.find('.option-row').length > 1) {
                        $row.remove();
                    } else {
                        $row.find('input[type=text], input.opt-rate-id').val('');
                    }
                    renumber(no);
                };
                if (!$lines.length) { remove(); return; }
                $.confirm({
                    title: trans('Remove option'),
                    content: $('<div>').text(trans('Remove Option :n and its :c charge lines?').replace(':n', no).replace(':c', $lines.length)).html(),
                    type: 'red', useBootstrap: false, boxWidth: 'min(440px, 92vw)',
                    buttons: {
                        cancel: {text: trans('Cancel'), btnClass: 'btn-secondary'},
                        remove: {text: trans('Remove'), btnClass: 'btn-danger', action: remove}
                    }
                });
            }).on('change.opt', '.opt-primary', function () { QUOTATION.form.chargeTotals(); })
              .on('input.opt', '.opt-carrier', function () { QUOTATION.form.chargeTotals(); });

            // the wording follows the department's mode: air = airline / AOL / AOD, land = transporter + truck type, sea = shipping line + free time at POD
            const labels = function () {
                const m = String($('#activity-id-hidden').val() || '').toLowerCase();
                const air = m === 'air', land = m === 'land' || m === 'road';
                $('#optionsTable .opt-lbl-carrier').text(air ? trans('Airline') : (land ? trans('Transport Company') : trans('Shipping Line')));
                $('#optionsTable .opt-lbl-pol').text(air ? trans('AOL') : (land ? trans('Pickup Point') : trans('POL')));
                $('#optionsTable .opt-lbl-pod').text(air ? trans('AOD') : (land ? trans('Delivery Point') : trans('POD')));
                $('#optionsTable .opt-lbl-free').text(land ? trans('Free Time') : trans('Free Time at POD'));
                $('#optionsTable .opt-col-truck').toggle(land);
                // Tentative ETD only for sea FCL / break bulk (own vessel booking): not air, LCL / consolidation, courier or land
                const cat = String($('#q_shipment_category').val() || '').toLowerCase();
                $('#optionsTable .opt-col-etd').toggle(m === 'sea' && ['', 'fcl', 'break-bulk'].includes(cat));
            };
            labels();
            setTimeout(labels, 400);   // the department's mode box is filled a moment after the form opens
            $(document).off('change.qtOptLabel', '#activity-id, #q_shipment_category').on('change.qtOptLabel', '#activity-id, #q_shipment_category', function () { setTimeout(labels, 50); });
        },
        // Totals under the charges: the chosen option (common fixed lines + its own) in the footer, every option's total on the line below
        chargeTotals() {
            const $rows = $('#chargesBody .charge-row');
            const opts = $('#optionsBody .option-row').map(function () {
                return {no: parseInt($(this).find('.opt-no').val(), 10), carrier: String($(this).find('.opt-carrier').val() || '').trim(),
                    primary: $(this).find('.opt-primary').is(':checked')};
            }).get().filter(o => o.carrier || $('#optionsBody .option-row').length > 1);
            const sum = function (no) {
                let f = 0, l = 0;
                $rows.each(function () {
                    if ($(this).find('select.chg-basis').val() !== 'fixed') return;
                    const o = parseInt($(this).find('select.chg-option').val(), 10) || 0;
                    if (o !== 0 && o !== no) return;
                    f += parseNum($(this).find('.chg-fcy-amount').val()) || 0;
                    l += parseNum($(this).find('.chg-local-amount').val()) || 0;
                });
                return {f, l};
            };
            const primary = opts.find(o => o.primary) || opts[0];
            const t = sum(primary ? primary.no : 0);
            $('#chgGrandFcy').text(t.f.toFixed(2));
            $('#chgGrandLocal').text(t.l.toFixed(2));
            $('#chgTotalsFor').text(primary && opts.length > 1 ? '(' + trans('Option :n').replace(':n', primary.no) + (primary.carrier ? ' - ' + primary.carrier : '') + ')' : '');
            if (opts.length > 1) {
                $('#chgOptionTotals').html(opts.map(function (o) {
                    return '<span class="me-3">' + $('<span>').text(trans('Option :n').replace(':n', o.no) + (o.carrier ? ' (' + o.carrier + ')' : '')).html()
                        + ': <b>' + sum(o.no).l.toFixed(2) + '</b></span>';
                }).join(''));
                $('#chgOptionTotalsRow').show();
            } else {
                $('#chgOptionTotalsRow').hide();
            }
        },
        // "Pick from carrier rates": the enquiry's confirmed carrier rates; each one picked becomes a new option with its cost lines as charges
        carrierRatePicker() {
            const $btn = $('#btnPickCarrierRates'), $panel = $('#carrierRatePanel');
            if (!$btn.length) return;
            let rates = [];
            const esc = v => $('<span>').text(v == null ? '' : String(v)).html();
            const render = function () {
                if (!rates.length) {
                    $panel.html('<div class="text-muted small p-2">' + esc(trans('No confirmed carrier rates on this enquiry yet.')) + '</div>');
                    return;
                }
                $panel.html(rates.map(function (r, i) {
                    const used = $('#optionsBody .opt-rate-id').filter(function () { return String($(this).val()) === String(r.id); }).length > 0;
                    return '<div class="d-flex align-items-center justify-content-between gap-3 py-2 ' + (i ? 'border-top' : '') + '">'
                        + '<div><div class="fw-semibold">' + esc(r.carrier || trans('Carrier')) + (r.selected ? ' <span class="badge bg-success-subtle text-success-emphasis">' + esc(trans('Selected')) + '</span>' : '')
                        + (r.expired ? ' <span class="badge bg-danger-subtle text-danger-emphasis">' + esc(trans('Expired')) + '</span>' : '') + '</div>'
                        + '<div class="small text-muted">' + esc([r.origin, r.destination].filter(Boolean).join(' → '))
                        + (r.transit_days ? ' · ' + esc(trans(':n days').replace(':n', r.transit_days)) : '') + (r.equipment ? ' · ' + esc(r.equipment) : '')
                        + ' · ' + esc(trans('Cost')) + ' ' + Number(r.cost_total).toFixed(2) + (r.valid_until ? ' · ' + esc(trans('Valid until')) + ' ' + esc(r.valid_until) : '') + '</div></div>'
                        + '<button type="button" class="btn btn-sm ' + (used ? 'btn-outline-secondary' : 'btn-primary') + ' rounded-pill px-3 cr-add" data-i="' + i + '"' + (used ? ' disabled' : '') + '>'
                        + esc(used ? trans('Added') : trans('Add as option')) + '</button></div>';
                }).join(''));
            };
            const addRate = function (r) {
                // fill the first empty option row, else add one
                let $opt = $('#optionsBody .option-row').filter(function () {
                    return !$(this).find('input[type=text]').filter(function () { return $(this).val(); }).length;
                }).first();
                if (!$opt.length) $opt = QUOTATION.form.addOptionRow();
                const no = parseInt($opt.find('.opt-no').val(), 10);
                $opt.find('.opt-carrier').val(r.carrier || '');
                $opt.find('.opt-rate-id').val(r.id);
                $opt.find('[name="opt_transit[]"]').val(r.transit_days ? trans(':n days approx.').replace(':n', r.transit_days) : '');
                const $tbody = $('#chargesBody');
                (r.lines || []).forEach(function (l) {
                    let $row = $tbody.find('.charge-row').filter(function () {
                        return !$(this).find('select.chg-description').val() && !parseNum($(this).find('.chg-amt-qty').val());
                    }).first();
                    if (!$row.length) {
                        $tbody.find('.charge-row:first .chg-add-row').trigger('click');
                        $row = $tbody.find('.charge-row:last');
                    }
                    QUOTATION.form.setSel($row.find('select.chg-description'), l.description, true);
                    QUOTATION.form.setSel($row.find('select.chg-option'), String(no), true);
                    QUOTATION.form.setSel($row.find('select.chg-basis'), 'fixed');
                    if ($row.find('select.chg-currency option[value="' + l.currency + '"]').length) QUOTATION.form.setSel($row.find('select.chg-currency'), l.currency, true);
                    $row.find('.chg-qty').val(l.qty);
                    $row.find('.chg-ex-rate').val(l.ex_rate);
                    $row.find('.chg-amt-qty').val(Number(l.rate).toFixed(4)).trigger('input');
                });
                QUOTATION.form.chargeTotals();
                toastr.success(trans(':carrier added as Option :n. Add your margin to its charges.').replace(':carrier', r.carrier || trans('Carrier')).replace(':n', no));
                render();
            };
            $btn.off('click').on('click', function () {
                if ($panel.is(':visible')) { $panel.hide(); return; }
                $panel.html('<div class="text-muted small p-2">' + esc(trans('Loading...')) + '</div>').show();
                $.getJSON('/sales/quotation/carrier-rates/' + $btn.data('enquiry')).done(function (res) { rates = res.rates || []; render(); })
                    .fail(() => $panel.html('<div class="text-danger small p-2">' + esc(trans('Something went wrong.')) + '</div>'));
            });
            $panel.off('click').on('click', '.cr-add', function () { addRate(rates[parseInt($(this).data('i'), 10)]); });
        },
        customerProspectToggle() {
            $('#customer').on('change', function () {
                const customerValue = $(this).val();
                const prospectSelect = document.querySelector('#prospect');
                if (customerValue && customerValue !== '') {
                    if (prospectSelect?.tomselect) prospectSelect.tomselect.disable();
                } else {
                    if (prospectSelect?.tomselect) prospectSelect.tomselect.enable();
                }
            });

            $('#prospect').on('change', function () {
                const prospectValue = $(this).val();
                const customerSelect = document.querySelector('#customer');
                if (prospectValue && prospectValue !== '') {
                    if (customerSelect?.tomselect) customerSelect.tomselect.disable();
                } else {
                    if (customerSelect?.tomselect) customerSelect.tomselect.enable();
                }
            });

            const customerValue = $('#customer').val();
            const prospectValue = $('#prospect').val();
            const customerSelect = document.querySelector('#customer');
            const prospectSelect = document.querySelector('#prospect');
            const isEditMode = $('#data-id').val() && $('#prospect').length > 0;
            const hasProspectId = $('#prospect').data('has-prospect') === true ||
                $('[name="prospect"]').find('option:selected').val() !== '';

            if (customerValue && customerValue !== '') {
                if (prospectSelect?.tomselect) prospectSelect.tomselect.disable();
            } else if ((prospectValue && prospectValue !== '') || (isEditMode && hasProspectId)) {
                if (customerSelect?.tomselect) customerSelect.tomselect.disable();
            }
        },
        customerAddressFetch() {
            function loadAddress(encodedId) {
                if (!encodedId || encodedId === '__new__') {
                    $('#customerAddressWrapper').hide();
                    $('#customerAddress').val('');
                    return;
                }
                $.get('/customer/' + encodedId + '/address', function (res) {
                    $('#customerAddress').val(res.address || '');
                    $('#customerAddressWrapper').toggle(!!res.address);
                });
            }

            const initial = $('#customer').val();
            if (initial) loadAddress(initial);

            $('#customer').on('change', function () {
                loadAddress($(this).val());
            });
        },
        shipmentMode(destroy = null) {
            if (destroy) {
                document.querySelector('#pol').tomselect.destroy();
                document.querySelector('#pod').tomselect.destroy();
                QUOTATION.form.polPodLoad(true);
            }
        },
        polPodLoad(preLoad = null) {
            let port = $('#activity-id-hidden').val();
            initTomSelectSearch('#pol', port, 50, preLoad);
            initTomSelectSearch('#pod', port, 50, preLoad);
            initTomSelectSearch('#carrier', port + 'Lines', 50, preLoad);
            QUOTATION.form.portGuard();
        },
        // Origin / destination are optional, but their port list follows the department: with none chosen yet, say so and go there.
        // Caught at the page (capture phase) so it survives the boxes being rebuilt when the department changes; set up once.
        portGuard() {
            if (window.__qtPortGuard) return;
            window.__qtPortGuard = true;
            let busy = false;
            const guard = e => {
                const box = e.target.closest && e.target.closest('#pol + .ts-wrapper, #pod + .ts-wrapper');
                if (!box || !$('#activity-id').length || $('#activity-id').val()) return;
                e.preventDefault();
                e.stopPropagation();
                if (busy) return;   // one message per attempt: moving the focus below must not set this off again
                busy = true;
                toastr.warning(trans('Choose the department first.'));
                const dep = document.querySelector('#activity-id');
                setTimeout(() => {
                    if (dep && dep.tomselect) dep.tomselect.focus(); else if (dep) dep.focus();
                    setTimeout(() => { busy = false; }, 600);
                }, 0);
            };
            ['mousedown', 'click', 'focusin'].forEach(type => document.addEventListener(type, guard, true));
        },
        // Suggest freight from the Rate Sheets module for the chosen origin / destination.
        rateSheets() {
            const mode = () => { const m = String($('#activity-id-hidden').val() || 'sea').toLowerCase(); return m === 'land' ? 'road' : m; };
            const fetchRates = () => $.getJSON('/sales/rate-sheet/lookup', {mode: mode(), pol: $('#pol').val() || '', pod: $('#pod').val() || ''});
            const money = (n) => Number(n).toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
            let rates = [];

            const refresh = () => {
                if (!$('#pol').val() || !$('#pod').val()) { rates = []; $('#rateSheetHint').hide(); $('#rateSheetCount').text(''); return $.Deferred().resolve().promise(); }
                return fetchRates().done(function (rows) {
                    rates = rows || [];
                    $('#rateSheetCount').text(rates.length || '');
                    $('#rateSheetHint').html(rates.length
                        ? '<i class="bi bi-tags me-1"></i>' + rates.length + ' rate sheet' + (rates.length > 1 ? 's' : '') + ' match this lane. Open the Charges tab to add freight.'
                        : '').toggle(rates.length > 0);
                    if ($('#rateSheetPanel').is(':visible')) render();
                });
            };

            const addCharge = (r) => {
                const $tbody = $('#chargesBody');
                let $row = $tbody.find('.charge-row').filter(function () {
                    return !parseNum($(this).find('.chg-amt-qty').val()) && !$(this).find('select.chg-description').val();
                }).first();
                if (!$row.length) {
                    $tbody.find('.charge-row:first .chg-add-row').trigger('click');
                    $row = $tbody.find('.charge-row:last');
                }
                const pick = ($sel, re) => { const o = $sel.find('option').filter(function () { return re.test($(this).text()); }).first(); if (o.length) QUOTATION.form.setSel($sel, o.val(), true); };
                pick($row.find('select.chg-description'), /freight/i);
                const unitRe = {per_container: /container/i, per_cbm: /cbm|volume/i, per_kg: /kg|weight/i, per_pallet: /pallet/i, per_shipment: /shipment/i}[r.basis];
                if (unitRe) pick($row.find('select.chg-unit'), unitRe);
                if ($row.find('select.chg-currency option[value="' + r.currency + '"]').length) QUOTATION.form.setSel($row.find('select.chg-currency'), r.currency, true);
                $row.find('.chg-qty').val(1);
                $row.find('.chg-amt-qty').val(Number(r.sell_rate).toFixed(4)).trigger('input');
                $row.find('input[name="chg_remarks[]"]').val('Rate sheet ' + r.row_no + (r.carrier ? ' - ' + r.carrier : '') + (r.container_type ? ' - ' + r.container_type : ''));
                if (window.toastr) toastr.success(trans('Rate :no added to charges').replace(':no', r.row_no));
            };

            const render = () => {
                const $p = $('#rateSheetPanel');
                if (!rates.length) {
                    $p.html('<div class="text-muted small p-2">No active rate sheet for this origin and destination. Choose both first, or add one under Sales &gt; Rate Sheets.</div>');
                    return;
                }
                $p.html(rates.map(function (r, i) {
                    return '<div class="d-flex align-items-center justify-content-between gap-3 py-2 ' + (i ? 'border-top' : '') + '">'
                        + '<div><div class="fw-semibold">' + r.row_no + ' &middot; ' + (r.carrier || 'Any carrier') + (r.container_type ? ' &middot; ' + r.container_type : '') + '</div>'
                        + '<div class="small text-muted">' + r.currency + ' ' + money(r.sell_rate) + ' / ' + r.basis_label.toLowerCase()
                        + (r.transit_days ? ' &middot; ' + r.transit_days + ' days' : '') + (r.valid_to ? ' &middot; valid till ' + r.valid_to : '')
                        + (r.expiring ? ' <span class="badge bg-warning-subtle text-warning-emphasis">' + trans('expiring') + '</span>' : '') + '</div></div>'
                        + '<button type="button" class="btn btn-sm btn-primary rounded-pill px-3 rs-add" data-i="' + i + '">' + trans('Add to charges') + '</button></div>';
                }).join(''));
            };

            $('#btnRateSheets').off('click.rs').on('click.rs', function () {
                const $p = $('#rateSheetPanel');
                if ($p.is(':visible')) { $p.hide(); return; }
                $p.html('<div class="text-muted small p-2">' + trans('Loading...') + '</div>').show();
                refresh().always(render);
            });
            $('#rateSheetPanel').off('click.rs').on('click.rs', '.rs-add', function () { addCharge(rates[parseInt($(this).data('i'), 10)]); });
            $('#pol,#pod').off('change.rs').on('change.rs', refresh);
            $('#activity-id').off('change.rs').on('change.rs', function () { setTimeout(refresh, 400); });
            setTimeout(refresh, 600);
        },
        addContainer() {
            // Same table-row-clone pattern as JOB.form.addContainer()
            $('#containerTable').off('click', '.addContainerRow').on('click', '.addContainerRow', function () {
                let $tbody = $(this).closest('tbody');
                let $newRow = $tbody.find('tr:first').clone();

                $newRow.find('input, select, textarea').val('');
                $newRow.find('select').removeClass('tomselected').removeClass('ts-hidden-accessible');
                $newRow.find('div.ts-wrapper').remove();
                initTomSelectForm($newRow);

                $tbody.append($newRow);
            });
        },
        addPackage() {
            // Same table-row-clone pattern as JOB.form.addPackage()
            $('#packageTable').off('click', '.addPackageRow').on('click', '.addPackageRow', function () {
                let $tbody = $(this).closest('tbody');
                let $newRow = $tbody.find('tr:first').clone();

                $newRow.find('input, select, textarea').val('');
                $newRow.find('select').removeClass('tomselected').removeClass('ts-hidden-accessible');
                $newRow.find('div.ts-wrapper').remove();
                initTomSelectForm($newRow);

                $tbody.append($newRow);
            });
        },
        removeRow() {
            // Container / package table rows (same table structure for both)
            $('#containerTable,#packageTable').off('click', '.remove-row').on('click', '.remove-row', function () {
                let $tbody = $(this).closest('tbody');
                const $tr = $(this).closest('tr');
                if ($tbody.find('tr').length > 1) {
                    $tr.remove();
                } else {
                    $tr.find('input').val('');
                    $tr.find('select').each(function () {
                        if (this.tomselect) {
                            this.tomselect.clear();
                        } else {
                            $(this).val('');
                        }
                    });
                }
            });
        },

        initCharges() {
            const $tbody = $('#chargesBody');

            /* ── helpers ── */
            function calcRow($row) {
                const qty    = parseNum($row.find('.chg-qty').val())     || 0;
                const exRate = parseNum($row.find('.chg-ex-rate').val()) || 1;
                const amtQty = parseNum($row.find('.chg-amt-qty').val()) || 0;

                const fcy   = amtQty ? (qty * amtQty) : 0;
                const local = fcy    ? (fcy * exRate) : 0;

                $row.find('.chg-fcy-amount').val(fcy   ? fcy.toFixed(4)   : '');   // a line keeps 4 decimals, the grand totals 2
                $row.find('.chg-local-amount').val(local ? local.toFixed(4) : '');
                calcFooterTotals();
            }

            function calcFooterTotals() {
                QUOTATION.form.chargeTotals();
            }

            // "As per actual" has no amount: the rate box is cleared and locked
            function applyBasis($row) {
                const actual = $row.find('select.chg-basis').val() === 'actual';
                const $amt = $row.find('.chg-amt-qty');
                if (actual) $amt.val('');
                $amt.prop('readonly', actual).toggleClass('bg-light', actual).attr('placeholder', actual ? trans('Actual') : '0.0000');
                calcRow($row);
            }

            function renumberRows() {
                $tbody.find('.charge-row').each(function (i) {
                    $(this).find('.chg-line-no').text(i + 1);
                });
            }

            // what a new, empty line starts with
            const lineDefaults = {'chg_description[]': '', 'chg_option[]': '0', 'chg_basis[]': 'fixed', 'chg_unit[]': '', 'chg_currency[]': 'SAR', 'chg_tax_group[]': ''};

            // A copy of a line as plain selects (the Tom Select boxes are built again once it is on the page): values copied, or the defaults.
            function cloneRow($src, clearValues) {
                const values = {};
                $src.find('select').each(function () { values[this.name] = $(this).val(); });
                let $newRow = $src.clone();
                $newRow.find('.ts-wrapper').remove();
                $newRow.find('select').each(function () {
                    $(this).removeClass('tomselected ts-hidden-accessible').removeAttr('tabindex hidden aria-hidden style id');
                    const v = clearValues ? (lineDefaults[this.name] ?? '') : (values[this.name] ?? '');
                    $(this).find('option').prop('selected', false);
                    $(this).val(v);
                    if ($(this).val() !== v) $(this).prop('selectedIndex', 0);
                });
                if (clearValues) {
                    $newRow.find('input:not([readonly])').val('');
                    $newRow.find('.chg-qty').val(1);
                    $newRow.find('.chg-ex-rate').val(1);
                    $newRow.find('.chg-amt-qty').prop('readonly', false).removeClass('bg-light').attr('placeholder', '0.0000');
                }
                $newRow.find('.chg-fcy-amount, .chg-local-amount').val('');
                return $newRow;
            }

            // a line just put on the page: its dropdowns become searchable Tom Selects, then its events are bound
            function activate($row) {
                initTomSelectForm($row);
                bindRowEvents($row);
                applyBasis($row);
            }

            function destroySelects($row) {
                $row.find('select').each(function () { if (this.tomselect) this.tomselect.destroy(); });
            }

            function bindRowEvents($row) {
                /* auto-calc on change */
                $row.find('.chg-qty, .chg-ex-rate, .chg-amt-qty').off('input.chg').on('input.chg', function () {
                    calcRow($row);
                });
                $row.find('select.chg-basis').off('change.chg').on('change.chg', function () { applyBasis($row); });
                $row.find('select.chg-option').off('change.chg').on('change.chg', calcFooterTotals);

                /* Add new empty row at the end (matches the Container/
                   Package tabs' "+" icon: always clones the first row with
                   values cleared, appended last, regardless of which row's
                   icon was clicked) */
                $row.find('.chg-add-row').off('click.chg').on('click.chg', function () {
                    let $first = $tbody.find('.charge-row:first');
                    let $newRow = cloneRow($first, true);
                    $tbody.append($newRow);
                    activate($newRow);
                    renumberRows();
                });

                /* Clone this row */
                $row.find('.chg-clone-row').off('click.chg').on('click.chg', function () {
                    let $clone = cloneRow($row, false);
                    $row.after($clone);
                    activate($clone);
                    renumberRows();
                    calcFooterTotals();
                });

                /* Delete row */
                $row.find('.chg-remove-row').off('click.chg').on('click.chg', function () {
                    if ($tbody.find('.charge-row').length > 1) {
                        destroySelects($row);
                        $row.remove();
                    } else {
                        $row.find('input:not([readonly])').val('');
                        $row.find('select').each(function () { QUOTATION.form.setSel(this, lineDefaults[this.name] ?? '', true); });
                        $row.find('.chg-qty').val(1);
                        $row.find('.chg-ex-rate').val(1);
                        $row.find('.chg-fcy-amount, .chg-local-amount').val('');
                        applyBasis($row);
                    }
                    renumberRows();
                    calcFooterTotals();
                });
            }

            /* bind events to existing rows */
            $tbody.find('.charge-row').each(function () {
                bindRowEvents($(this));
            });

            // the row lists live on <body>: remove them with the form
            $('#globalModal').off('hidden.bs.modal.qtChg').one('hidden.bs.modal.qtChg', function () {
                $tbody.find('.charge-row').each(function () { destroySelects($(this)); });
            });

            /* initial totals */
            $tbody.find('.charge-row').each(function () {
                applyBasis($(this));
            });
        }
    },
}
