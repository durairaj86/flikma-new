{{-- "Scan Bill": upload a supplier bill (photo or PDF), watch the fields get read one by one,
     and the form below is pre-filled. Shown on new supplier invoices only. --}}
<style>
    .btn-indigo { background-color: #4f46e5; border-color: #4f46e5; color: #fff; }
    .btn-indigo:hover { background-color: #4338ca; border-color: #4338ca; color: #fff; }
    .ai-scan-card { background: linear-gradient(135deg, #f5f3ff 0%, #eef2ff 100%); border: 1px solid #e0e7ff !important; }
    .ai-scan-icon { width: 34px; height: 34px; border-radius: 50%; background: #4f46e5; color: #fff; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; }
    .extra-small { font-size: .72rem; }
    .ai-reveal-row { animation: aiRevealFadeIn .35s ease-out; border-bottom: 1px solid #f3f4f6; }
    .ai-reveal-row:last-child { border-bottom: none; }
    @keyframes aiRevealFadeIn { from { opacity: 0; transform: translateY(4px); } to { opacity: 1; transform: translateY(0); } }
</style>

{{-- The visible "Scan Bill" button is in the top bar of the form (supplier-invoice-form); this is the file it opens, and the
     input that receives the scanned file so it is saved as an attachment with the invoice. --}}
<input type="file" id="aiScanBillInput" accept="image/jpeg,image/png,image/webp,application/pdf" class="d-none">
<input type="file" name="attachments[]" id="supplierInvoiceAttachmentsInput" class="d-none" multiple>

<div class="modal fade" id="aiScanBillModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-0 pb-0">
                <h6 class="modal-title fw-bold d-flex align-items-center gap-2">
                    <span class="ai-scan-icon" style="width:26px;height:26px;font-size:.8rem;"><i class="bi bi-stars"></i></span>
                    {{ __('Scanning Bill') }}
                </h6>
                <button type="button" class="btn-close" id="aiScanBillModalCloseX" data-bs-dismiss="modal" aria-label="{{ __('Close') }}" style="display:none;"></button>
            </div>
            <div class="modal-body pt-2">
                <div id="aiScanBillModalLoading" class="text-center py-4">
                    <div class="spinner-border text-primary mb-3" role="status"></div>
                    <div class="fw-semibold" id="aiScanBillModalStatusText">{{ __('Scanning your bill…') }}</div>
                    <div class="text-muted small mt-1">{{ __('This usually takes a few seconds') }}</div>
                </div>
                <ul class="list-unstyled mb-0" id="aiScanBillModalList" style="display:none;"></ul>
                <div class="alert alert-danger border-0 mb-0" id="aiScanBillModalError" style="display:none;"></div>
            </div>
            <div class="modal-footer border-0 pt-0" id="aiScanBillModalFooter" style="display:none;">
                <button type="button" class="btn btn-indigo btn-sm px-4" data-bs-dismiss="modal">
                    <i class="bi bi-check-lg me-1"></i> {{ __('Done — Review & Save') }}
                </button>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    // The scan popup lives in <body>, not inside the invoice popup, so it stacks above it.
    document.querySelectorAll('body > #aiScanBillModal').forEach(function (old) { old.remove(); });
    var modalEl = document.getElementById('aiScanBillModal');
    document.body.appendChild(modalEl);

    var fileInput = document.getElementById('aiScanBillInput');
    var labelText = document.getElementById('aiScanBillLabelText');
    var attachInput = document.getElementById('supplierInvoiceAttachmentsInput');
    var TXT = {
        upload: @json(__('Scan Bill')),
        scanning: @json(__('Scanning...')),
        collecting: @json(__('Collecting data…')),
        failed: @json(__('Could not read the bill. Please fill the form manually.')),
        addSupplier: @json(__('Add Supplier')),
        adding: @json(__('Adding...')),
        supplierAdded: @json(__('Supplier Added')),
        notMatched: @json(__('not in your suppliers yet')),
        matched: @json(__('matched')),
        supplier: @json(__('Supplier')),
        invoiceNo: @json(__('Invoice No')),
        invoiceDate: @json(__('Invoice Date')),
        dueDate: @json(__('Due Date')),
        currency: @json(__('Currency')),
        item: @json(__('Item')),
        noDescription: @json(__('no matching description')),
        addDescription: @json(__('Add')),
        descAdded: @json(__('Added')),
        unitMissing: @json(__('unit not found')),
        rate: @json(__('tax')),
        document: @json(__('Document')),
        reference: @json(__('Reference')),
        total: @json(__('Total')),
        check: @json(__('Check')),
        attachment: @json(__('Attachment')),
        attachedNote: @json(__('saved with the invoice'))
    };

    function csrf() { return document.querySelector('meta[name="csrf-token"]').content; }
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
    function bsModal() { return window.bootstrap ? bootstrap.Modal.getOrCreateInstance(modalEl) : null; }
    function $id(i) { return document.getElementById(i); }

    function resetModal() {
        $id('aiScanBillModalLoading').style.display = 'block';
        $id('aiScanBillModalStatusText').textContent = @json(__('Scanning your bill…'));
        $id('aiScanBillModalList').style.display = 'none';
        $id('aiScanBillModalList').innerHTML = '';
        $id('aiScanBillModalError').style.display = 'none';
        $id('aiScanBillModalFooter').style.display = 'none';
        $id('aiScanBillModalCloseX').style.display = 'none';
    }

    function showError(message) {
        $id('aiScanBillModalLoading').style.display = 'none';
        var el = $id('aiScanBillModalError');
        el.style.display = 'block';
        el.textContent = message;
        $id('aiScanBillModalFooter').style.display = 'flex';
        $id('aiScanBillModalCloseX').style.display = 'block';
    }

    function setDate(name, iso) {
        var input = document.querySelector('#moduleForm input[name="' + name + '"]');
        if (!input || !iso) return;
        var p = String(iso).split('-');
        if (p.length === 3 && input._flatpickr) {
            input._flatpickr.setDate(new Date(+p[0], +p[1] - 1, +p[2]), true);
        } else {
            input.value = iso;
            input.dispatchEvent(new Event('change', { bubbles: true }));
        }
    }

    function setSelect(select, value) {
        if (!select || value === null || value === undefined || value === '') return false;
        if (select.tomselect) {
            if (!select.tomselect.options[String(value)]) return false;
            select.tomselect.setValue(String(value));
            return true;
        }
        select.value = String(value);
        select.dispatchEvent(new Event('change', { bubbles: true }));
        return true;
    }

    function taxCodeFor(row, rate) {
        var sel = row.querySelector('select.tax');
        if (!sel) return null;
        var best = null;
        Array.prototype.forEach.call(sel.options, function (o) {
            if (o.value === '') return;
            if (parseFloat(o.dataset.percent) === parseFloat(rate) && (best === null || o.value === 'STANDARD' || o.value === 'ZERO')) best = o.value;
        });
        return best;
    }

    // Fills one line-item row of the invoice table.
    function fillLine(row, line) {
        setSelect(row.querySelector('select[name="description_id[]"]'), line.matched_description_id);
        var comment = row.querySelector('textarea[name="comment[]"]');
        if (comment) comment.value = line.description || '';
        setSelect(row.querySelector('select[name="unit_id[]"]'), line.matched_unit_id);
        var q = row.querySelector('.quantity'), pr = row.querySelector('.unit_price');
        if (q) { q.value = line.quantity; q.dispatchEvent(new Event('input', { bubbles: true })); }
        if (pr) { pr.value = line.unit_price; pr.dispatchEvent(new Event('input', { bubbles: true })); }
        setSelect(row.querySelector('select.tax'), taxCodeFor(row, line.tax_rate));
    }

    var lineRows = [];

    function fillForm(data) {
        var supplierSel = $id('supplier');
        if (data.supplier_id) setSelect(supplierSel, data.supplier_id);

        var no = document.querySelector('#moduleForm input[name="invoice_number"]');
        if (no && data.invoice_number) no.value = data.invoice_number;
        setDate('invoice_date', data.invoice_date);
        setDate('due_date', data.due_date);
        if (data.currency) setSelect($id('currency-code'), data.currency);

        var tbody = $id('SUPPLIER_INVOICE-tbody');
        lineRows = [];
        if (!tbody) return;
        (data.line_items || []).forEach(function (line, i) {
            if (i > 0) {
                var adder = tbody.querySelector('tr:last-child .add-row');
                if (adder && window.jQuery) window.jQuery(adder).trigger('click');
            }
            var rows = tbody.querySelectorAll('tr');
            var target = rows[i] || rows[rows.length - 1];
            lineRows[i] = target;
            fillLine(target, line);
        });
        if (window.CALCULATION) { CALCULATION.finalTotals(); }
    }

    // Creates the description master record, makes it available in every row's dropdown and selects it on this line's row.
    function addDescriptionButton(btn, name, index) {
        btn.addEventListener('click', function () {
            btn.disabled = true;
            btn.innerHTML = '<i class="bi bi-hourglass-split me-1"></i> ' + TXT.adding;
            var fd = new FormData();
            fd.append('_token', csrf());
            fd.append('description', name);
            fetch(@json(route('invoices.supplier.ai.save-description')), { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
                .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, d: d }; }); })
                .then(function (res) {
                    if (!(res.ok && res.d.status === 'success')) throw new Error('fail');
                    var id = String(res.d.description.id), label = res.d.description.name;
                    document.querySelectorAll('#SUPPLIER_INVOICE-tbody select[name="description_id[]"]').forEach(function (sel) {
                        if (sel.tomselect) {
                            if (!sel.tomselect.options[id]) sel.tomselect.addOption({ value: id, text: label });
                            sel.tomselect.refreshOptions(false);
                        } else if (!sel.querySelector('option[value="' + id + '"]')) {
                            sel.add(new Option(label, id));
                        }
                    });
                    var row = lineRows[index];
                    var target = row && row.querySelector('select[name="description_id[]"]');
                    if (target) setSelect(target, id);
                    btn.className = 'btn btn-success btn-sm px-3';
                    btn.innerHTML = '<i class="bi bi-check-lg me-1"></i> ' + TXT.descAdded;
                })
                .catch(function () {
                    btn.disabled = false;
                    btn.innerHTML = '<i class="bi bi-plus-lg me-1"></i> ' + TXT.addDescription;
                });
        });
    }

    function addSupplierButton(btn, sup) {
        btn.addEventListener('click', function () {
            btn.disabled = true;
            btn.innerHTML = '<i class="bi bi-hourglass-split me-1"></i> ' + TXT.adding;
            var fd = new FormData();
            fd.append('_token', csrf());
            fd.append('name', sup.name);
            fd.append('email', sup.email || '');
            fd.append('phone', sup.phone || '');
            fd.append('address', sup.address || '');
            fd.append('city', sup.city || '');
            fd.append('tax_number', sup.tax_number || '');
            if (sup.currency) fd.append('currency', sup.currency);
            fetch(@json(route('invoices.supplier.ai.save-supplier')), { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
                .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, d: d }; }); })
                .then(function (res) {
                    if (res.ok && res.d.status === 'success' && res.d.party) {
                        var sel = $id('supplier');
                        if (sel && sel.tomselect) {
                            if (!sel.tomselect.options[res.d.party.id]) sel.tomselect.addOption({ value: String(res.d.party.id), text: res.d.party.name });
                            sel.tomselect.setValue(String(res.d.party.id));
                        }
                        btn.className = 'btn btn-success btn-sm px-3';
                        btn.innerHTML = '<i class="bi bi-check-lg me-1"></i> ' + TXT.supplierAdded;
                    } else {
                        btn.disabled = false;
                        btn.innerHTML = '<i class="bi bi-plus-lg me-1"></i> ' + TXT.addSupplier;
                    }
                })
                .catch(function () {
                    btn.disabled = false;
                    btn.innerHTML = '<i class="bi bi-plus-lg me-1"></i> ' + TXT.addSupplier;
                });
        });
    }

    // Shows what was read, one row at a time.
    function reveal(data) {
        var rows = [];
        if (data.document) rows.push({ label: TXT.document, value: esc(data.document.type_label) });
        if (data.supplier_name) {
            rows.push({ label: TXT.supplier, value: esc(data.supplier_name) + ' <span class="text-muted fw-normal">(' + (data.supplier_id ? TXT.matched : TXT.notMatched) + ')</span>', warn: !data.supplier_id, addSupplier: !data.supplier_id });
        }
        if (data.invoice_number) rows.push({ label: TXT.invoiceNo, value: esc(data.invoice_number) });
        if (data.invoice_date) rows.push({ label: TXT.invoiceDate, value: esc(data.invoice_date) });
        if (data.due_date) rows.push({ label: TXT.dueDate, value: esc(data.due_date) });
        if (data.currency) rows.push({ label: TXT.currency, value: esc(data.currency) });
        var refs = [data.supplier_reference, data.buyer_reference, data.payment_terms].filter(Boolean);
        if (refs.length) rows.push({ label: TXT.reference, value: esc(refs.join(' · ')) });
        (data.line_items || []).forEach(function (l, i) {
            var notes = [];
            if (l.unit_text && !l.matched_unit_id) notes.push(TXT.unitMissing + ': ' + esc(l.unit_text));
            rows.push({
                label: TXT.item + ' ' + (i + 1),
                value: esc(l.description) + ' <span class="text-muted fw-normal">— ' + l.quantity + ' × ' + l.unit_price + (l.tax_rate ? ' (' + TXT.rate + ' ' + l.tax_rate + '%)' : '') + (notes.length ? ' · ' + notes.join(' · ') : '') + '</span>',
                warn: notes.length > 0 || !l.matched_description_id,
                addDesc: !l.matched_description_id ? { name: l.description, index: i } : null
            });
        });

        if (data.grand_total) rows.push({ label: TXT.total, value: esc((data.currency ? data.currency + ' ' : '') + Number(data.grand_total).toFixed(2)) });
        if (data._fileName) rows.push({ label: TXT.attachment, value: '<i class="bi bi-paperclip"></i> ' + esc(data._fileName) + ' <span class="text-muted fw-normal">(' + TXT.attachedNote + ')</span>' });
        (data.warnings || []).forEach(function (w) { rows.push({ label: TXT.check, value: '<span class="fw-normal">' + esc(w) + '</span>', warn: true }); });

        var list = $id('aiScanBillModalList');
        $id('aiScanBillModalLoading').style.display = 'none';
        list.style.display = 'block';
        list.innerHTML = '';
        rows.forEach(function (row, i) {
            setTimeout(function () {
                var li = document.createElement('li');
                li.className = 'd-flex align-items-center gap-2 py-1 ai-reveal-row';
                li.innerHTML = '<i class="bi ' + (row.warn ? 'bi-exclamation-triangle-fill text-warning' : 'bi-check-circle-fill text-success') + '"></i>' +
                    '<span class="text-muted small" style="min-width:90px;">' + esc(row.label) + '</span>' +
                    '<span class="fw-semibold small flex-grow-1">' + row.value + '</span>' +
                    (row.addDesc ? '<button type="button" class="btn btn-indigo btn-sm px-3 scan-add-desc"><i class="bi bi-plus-lg me-1"></i> ' + TXT.addDescription + '</button>' : '') +
                    (row.addSupplier ? '<button type="button" class="btn btn-indigo btn-sm px-3"><i class="bi bi-plus-lg me-1"></i> ' + TXT.addSupplier + '</button>' : '');
                list.appendChild(li);
                if (row.addDesc) addDescriptionButton(li.querySelector('.scan-add-desc'), row.addDesc.name, row.addDesc.index);
                if (row.addSupplier) {
                    addSupplierButton(li.querySelector('button'), { name: data.supplier_name, email: data.supplier_email, phone: data.supplier_phone, address: data.supplier_address, city: data.supplier_city, tax_number: data.supplier_tax_number, currency: data.currency });
                }
                if (i === rows.length - 1) {
                    setTimeout(function () {
                        $id('aiScanBillModalFooter').style.display = 'flex';
                        $id('aiScanBillModalCloseX').style.display = 'block';
                    }, 250);
                }
            }, i * 350);
        });
        if (!rows.length) showError(TXT.failed);
    }

    // Visible proof, next to the Scan Bill button, that the scanned file goes with the invoice.
    function showAttachedChip(name) {
        var label = $id('aiScanBillLabel');
        if (!label) return;
        var chip = $id('aiScanAttachedChip');
        if (!chip) {
            chip = document.createElement('span');
            chip.id = 'aiScanAttachedChip';
            chip.className = 'badge rounded-pill text-bg-light border text-truncate';
            chip.style.maxWidth = '220px';
            label.insertAdjacentElement('afterend', chip);
        }
        chip.title = name;
        chip.innerHTML = '<i class="bi bi-paperclip me-1"></i>' + esc(name);
    }

    if (!fileInput) return;
    fileInput.addEventListener('change', function (e) {
        var file = fileInput.files && fileInput.files[0];
        if (!file) return;
        e.target.value = '';
        labelText.textContent = TXT.scanning;
        resetModal();
        var m = bsModal();
        if (m) m.show();

        var statusTimer = setTimeout(function () { $id('aiScanBillModalStatusText').textContent = TXT.collecting; }, 900);
        var fd = new FormData();
        fd.append('image', file);
        fd.append('_token', csrf());

        fetch(@json(route('invoices.supplier.ai.scan-bill')), { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
            .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, d: d }; }); })
            .then(function (res) {
                clearTimeout(statusTimer);
                labelText.textContent = TXT.upload;
                if (!res.ok) { showError(res.d.error || res.d.message || TXT.failed); return; }
                if (attachInput && typeof DataTransfer !== 'undefined') {
                    var dt = new DataTransfer();
                    dt.items.add(file);
                    attachInput.files = dt.files;
                    res.d._fileName = file.name;
                    showAttachedChip(file.name);
                }
                fillForm(res.d);
                reveal(res.d);
            })
            .catch(function () {
                clearTimeout(statusTimer);
                labelText.textContent = TXT.upload;
                showError(TXT.failed);
            });
    });
})();
</script>
