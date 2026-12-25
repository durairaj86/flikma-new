PAYMENT = {
    title: trans('Payment'),
    baseUrl: 'transaction/payments',
    actionUrl: 'transaction/payments',
    currentTab: 'all',
    load() {
        PAYMENT.form.load();
        datepicker();
        PAYMENT.filter.load();
        PAYMENT.fromLink();
        FILTER.filteredColumn();
    },
    // opened from a statement: ?supplier=<id> lists that supplier's payments (all dates); with &new=1 the form opens for that supplier
    fromLink() {
        const q = new URLSearchParams(window.location.search), party = q.get('supplier');
        if (!party) return;
        PAYMENT._autoTab = true;   // opened from a statement: if the first tab has nothing, move to the tab that has this party's records
        const box = document.getElementById('suppliers');
        if (box) {
            box.tomselect ? box.tomselect.setValue([party], true) : $(box).find('option[value="' + party + '"]').prop('selected', true);
        }
        // from the earliest date the picker allows (its minDate), so the whole history shows
        $('#filter-from-date').each(function () {
            const fp = this._flatpickr;
            fp ? fp.setDate(fp.config.minDate || new Date(2000, 0, 1), false) : $(this).val('01-01-2000');
        });
        if (q.get('new') === '1') {
            webModal.openGlobalModal({
                title: trans('Create Payment'),
                url: GLOBAL_FN.buildUrl(`${PAYMENT.baseUrl}/create?supplier=${encodeURIComponent(party)}`),
                content: null,
                size: 'xl',
                scroll: true,
                minHeight: 'min-height:70vh;',
            });
        }
    },
    filter: {
        load() {
            $('#apply-filter').off().on('click', function () {
                PAYMENT.list.dataTable();
                FILTER.filteredColumn();
            });
        },
        default() {
            let data = {};
            new URLSearchParams($('#list-filter').serialize()).forEach((value, key) => {
                data[key] = data[key] ? [].concat(data[key], value) : value;
            });
            return data;
        },
    },

    /*load() {
        // Initialize list functionality
        PAYMENT.list.load(this.currentTab);

        // Initialize form functionality
        PAYMENT.form.open();

        // Initialize disapproval reason submission
        $('#submitDisapprovalReason').off().on('click', function() {
            PAYMENT.actions.submitDisapprovalReason();
        });
    },*/
    list: {
        load(activeTab) {
            PAYMENT.list.dataTable(activeTab);

            // Tab change event
            /*$('#paymentTabs button').off().on('click', function(e) {
                PAYMENT.currentTab = $(this).attr('id').replace('-tab', '');
                PAYMENT.list.dataTable(PAYMENT.currentTab);
            });*/

            // Row click for view
            /*$(document).off('click', '.row-item').on('click', '.row-item', function() {
                const id = $(this).data('id');
                window.location.href = `/${PAYMENT.baseUrl}/${id}`;
            });*/

            // Context menu for row actions
            /*$(document).off('contextmenu', '.row-item').on('contextmenu', '.row-item', function(e) {
                e.preventDefault();
                const id = $(this).data('id');

                $.ajax({
                    url: GLOBAL_FN.buildUrl(`${PAYMENT.baseUrl}/${id}/actions`),
                    method: 'GET',
                    success: function(response) {
                        showContextMenu(e, response);
                    }
                });
            });*/
        },

        dataTable(activeTab = null) {
            GLOBAL_FN.destroyDataTable();
            activeTab = (activeTab && (typeof activeTab !== 'object')) ? activeTab : $("#listTabs").find('li button.active').attr('id');
            console.log(activeTab);
            let table = $('#dataTable').DataTable({
                processing: false,
                serverSide: true,
                autoWidth: false,
                lengthChange: false,
                pageLength: 25,
                dom: 'rt<"row mt-2"<"col-sm-12 col-md-5"i><"col-sm-12 col-md-7 d-flex justify-content-end"p>>',
                /*order: [[1, 'desc']],*/
                ajax: {
                    url: GLOBAL_FN.buildUrl('transaction/payments/data'),
                    type: 'POST',
                    data: function (d) {
                        d.tab = activeTab;
                        d.filterData = PAYMENT.filter.default();
                    },
                    dataSrc: function (json) {
                        // Update status counts
                        $('#dataTable tbody').find('.loading-row').remove();
                        GLOBAL_FN.setStatusCounts(json.statusCounts);
                        if (PAYMENT._autoTab) {
                            PAYMENT._autoTab = false;
                            const sc = {};
                            Object.entries(json.statusCounts || {}).forEach(([k, v]) => { sc[k.toLowerCase()] = v; });
                            const target = ['approved', 'draft', 'cancelled'].find(k => (sc[k] || 0) > 0);
                            if (!json.data.length && target && target !== activeTab) setTimeout(() => document.getElementById(target)?.click(), 0);
                        }
                        PAYMENT.list.cardSummary(json.salesSummary, json.statusCounts);
                        return json.data;
                    }
                },
                columnDefs: [
                    {targets: [0], searchable: false},
                    {targets: [0], orderable: false},
                ],
                columns: [
                    {data: 'DT_RowIndex', class: 'hide-tooltip fav-index'},
                    {
                        data: 'row_no', name: 'row_no', render: function (data, type, row) {
                            return '<span class="fw-bold text-primary payment-no-link" style="cursor:pointer;">' + (row.row_no ?? '') + '</span>'
                                + (row.doc_label ? '<div class="mt-1">' + row.doc_label + '</div>' : '');
                        }
                    },
                    {data: 'supplier_name', name: 'supplier_name'},
                    /*{data: 'job_no', name: 'job_no'},*/
                    {data: 'payment_date', name: 'payment_date'},
                    {data: 'account', name: 'account'},
                    /*{data: 'payment_method', name: 'payment_method'},*/
                    {data: 'reference_no', name: 'reference_no'},
                    {data: 'currency', name: 'currency'},
                    {
                        // the advance kept / used by this document is shown under its total, not in a column of its own
                        data: 'total_received', name: 'total_received', orderable: false, searchable: false, className: 'text-end',
                        render: (data, type, row) => type === 'display' && row.advance ? data + row.advance : data
                    },
                    {data: 'grand_total', name: 'grand_total'},
                    {data: 'status', name: 'status'},
                    // Actions column
                    GLOBAL_FN.dataTable.optionButton()
                ],
                language: {
                    search: "" // removes "Search:" label
                },
                deferLoading: 0, // don't load immediately
                initComplete: function () {
                    PAYMENT.form.open();
                    webDataTable.actions.menu();
                    // a link from the Ctrl K record search (?open=<id>) opens that record's drawer once
                    window.ffOpenFromUrl && window.ffOpenFromUrl(function (id) { PAYMENT.list.openDrawer(id, ''); });
                },
                createdRow: function (row, data, dataIndex) {
                    $(row).addClass('row-item');
                    $(row).attr('data-id', data.id);
                    $(row).attr('data-name', 'Payment #' + data.row_no);
                    $(row).attr('id', 'payment-' + data.id);
                }
            });

            $('#customSearch').off('keyup').on('keyup', function () {
                table.search(this.value).draw();
            });

            // Initialize table utilities
            webDataTable.loader(table);
            webDataTable.search(table);

            $('#dataTable tbody').off('click', '.payment-no-link').on('click', '.payment-no-link', function (e) {
                e.preventDefault();
                e.stopPropagation();
                let $row = $(this).closest('tr');
                PAYMENT.list.openDrawer($row.attr('data-id'), $row.attr('data-name'));
            });
        },

        cardSummary(data, counts) {
            if (data) {
                ['draft', 'approved'].forEach(k => {
                    ['grand', 'advance'].forEach(t => $('#total_' + k + '_' + t).text(amountFormat(data['total_' + k + '_' + t] || 0)));
                });
            }
            if (counts) {
                $('#cardAllCount').text(counts.all ?? 0);
                $('#cardApprovedCount').text(counts.APPROVED ?? 0);
                $('#cardDraftCount').text(counts.DRAFT ?? 0);
                $('#total_approved_count').text(counts.APPROVED ?? 0);
                $('#total_draft_count').text(counts.DRAFT ?? 0);
                // the split bar of the Summary card: approved vs draft share of the documents that are one or the other
                const ap = Number(counts.APPROVED ?? 0), dr = Number(counts.DRAFT ?? 0), sum = ap + dr;
                $('#cardApprovedBar').css('width', sum ? (ap / sum * 100) + '%' : '0');
                $('#cardDraftBar').css('width', sum ? (dr / sum * 100) + '%' : '0');
            }
        },

        openDrawer(paymentId, paymentNo) {
            $('#drawerSubtitle').text(paymentNo || '');

            let drawer = bootstrap.Offcanvas.getOrCreateInstance(document.getElementById('moduleDrawer'));
            drawer.show();

            $('#moduleOverview').html('<div class="text-center py-5 text-muted"><div class="spinner-border spinner-border-sm me-2" role="status"></div> ' + trans('Loading...') + '</div>');
            $.get('/' + PAYMENT.baseUrl + '/' + paymentId + '/overview-drawer', function (data) {
                $('#moduleOverview').html(data);
            }).fail(function () {
                $('#moduleOverview').html('<div class="alert alert-danger m-3">' + trans('Failed to load payment details.') + '</div>');
            });
        },

        extraActions(row) {
            PAYMENT.list.actions.statusChange(row);
            PAYMENT.list.actions.view(row);
            PAYMENT.list.actions.print(row);
            PAYMENT.list.actions.download(row);
        },

        actions: {
            statusChange(row) {
                $('#row_approved, #row_draft, #row_cancelled').off().on('click', function () {
                    const id = row.attr('data-id');
                    const status = $(this).attr('data-value');

                    if ($(this).attr('id') === 'row_cancelled_later') {//later right now no time
                        $('#payment_id').val(id);
                        $('#disapprovalReasonModal').modal('show');
                    } else {
                        // say what approving / taking it back does first (App\\Support\\ActionEffects)
                        confirmEffects(GLOBAL_FN.buildUrl(PAYMENT.baseUrl + '/' + id + '/status/' + status), 'POST', () => PAYMENT.actions.updateStatus(id, status));
                    }
                });
            },

            view(row) {
                $('#row_view').off().on('click', function () {
                    PAYMENT.list.openDrawer(row.attr('data-id'), row.attr('data-name'));
                });
            },

            /*edit(row) {
                $('#row_edit').off().on('click', function () {
                    const id = row.attr('data-id');
                    PAYMENT.form.edit(id);
                });
            },*/

            delete(row) {
                $('#row_delete').off().on('click', function () {
                    const id = row.attr('data-id');
                    const name = row.attr('data-name');

                    if (confirm(trans('Are you sure you want to delete :name?').replace(':name', name))) {
                        $.ajax({
                            url: GLOBAL_FN.buildUrl(`${PAYMENT.baseUrl}/${id}`),
                            method: 'DELETE',
                            headers: {
                                'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                            },
                            success: function (response) {
                                toastr.success(response.message);
                                GLOBAL_FN.refreshDataTable();
                            },
                            error: function (xhr) {
                                toastr.error(xhr.responseJSON?.message || 'Error deleting payment');
                            }
                        });
                    }
                });
            },

            print(row) {
                $('#row_print').off().on('click', function () {
                    const id = row.attr('data-id');
                    PAYMENT.printPreview(id);
                });
            },

            download(row) {
                $('#row_download').off().on('click', function () {
                    const id = row.attr('data-id');
                    PAYMENT.downloadPDF(id);
                });
            }
        }
    },

    actions: {
        updateStatus: function (id, status) {
            $.ajax({
                url: GLOBAL_FN.buildUrl(`${PAYMENT.baseUrl}/${id}/status/${status}`),
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                },
                success: function (response) {
                    toastr.success(response.message);
                    loadJs('list.dataTable');
                },
                error: function (xhr) {
                    toastr.error(xhr.responseJSON?.message || 'Error updating status');
                }
            });
        },

        submitDisapprovalReason: function () {
            const id = $('#payment_id').val();
            const reason = $('#reason').val();

            if (!reason) {
                toastr.error(trans('Please provide a reason for disapproval'));
                return;
            }

            $.ajax({
                url: GLOBAL_FN.buildUrl(`${PAYMENT.baseUrl}/${id}/disapprove`),
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                },
                data: {
                    reason: reason
                },
                success: function (response) {
                    $('#disapprovalReasonModal').modal('hide');
                    $('#reason').val('');
                    toastr.success(response.message);
                    GLOBAL_FN.refreshDataTable();
                },
                error: function (xhr) {
                    toastr.error(xhr.responseJSON?.message || 'Error disapproving payment');
                }
            });
        }
    },
    before: {
        submit() {
            if ($('#refund-form').length) return true;   // a refund has no invoices
            if ($('.invoice-checkbox:checked').length === 0 && parseNum($('#total_paid').val() || 0) <= 0) {
                toastr.error(trans('Please select at least one invoice'));
                return false;
            }
            return true;
        }
    },

    form: {
        load() {
            PAYMENT.form.open();
        },

        addTransaction() {
            const newRow = `
                <tr class="additional-transaction-row">
                    <td>
                        <select class="form-select account-select" name="additional_transaction_accounts[]" required>
                            <option value="">${trans('Select Account')}</option>
                            ${PAYMENT.form.getAccountOptions()}
                        </select>
                    </td>
                    <td>
                        <input type="text" class="form-control" name="additional_transaction_descriptions[]" placeholder="Description">
                    </td>
                    <td>
                        <input type="text" class="form-control float additional-transaction-amount" name="additional_transaction_amounts[]" placeholder="0.00" required>
                    </td>
                    <td>
                        <select class="form-select" name="additional_transaction_types[]" required>
                            <option value="debit">${trans('Debit')}</option>
                            <option value="credit">${trans('Credit')}</option>
                        </select>
                    </td>
                    <td>
                        <button type="button" class="btn btn-danger btn-sm remove-transaction"><i class="fas fa-trash"></i></button>
                    </td>
                </tr>
            `;
            $('#additional-transactions-body').append(newRow);
            $('#additional-transactions-wrap').show();

            // Initialize any plugins for the new row
            if ($.fn.inputmask) $('.float').inputmask({
                alias: 'numeric',
                groupSeparator: ',',
                autoGroup: true,
                digits: 2,
                digitsOptional: false,
                placeholder: '0.00',
                rightAlign: false,
                allowMinus: false,
                removeMaskOnSubmit: true
            });
        },

        getAccountOptions() {
            // Preferred: the account list passed down from the controller, so
            // this works even when the table starts with zero rows (a brand-new
            // payment has no server-rendered row to clone options from).
            if (Array.isArray(window.PAYMENT_SUB_ACCOUNTS) && window.PAYMENT_SUB_ACCOUNTS.length) {
                return window.PAYMENT_SUB_ACCOUNTS.map(a => `<option value="${a.id}">${a.name}</option>`).join('');
            }
            // Fallback: clone options from an existing row.
            let options = '';
            $('#additional-transactions-table select.account-select:first option').each(function() {
                options += `<option value="${$(this).val()}">${$(this).text()}</option>`;
            });
            return options;
        },
        open() {
            $('#newAdvance').off().on('click', function () {
                webModal.openGlobalModal({
                    title: trans('New Advance'),
                    url: GLOBAL_FN.buildUrl(`${PAYMENT.baseUrl}/create?advance=1`),
                    content: null,
                    size: 'lg',     // same as the refund modal: an advance has no invoice table
                    scroll: true,
                });
            });
            $('#newRefund').off().on('click', function () {
                webModal.openGlobalModal({
                    title: trans('New Refund'),
                    url: GLOBAL_FN.buildUrl(`${PAYMENT.baseUrl}/refund`),
                    content: null,
                    size: 'lg',
                    scroll: true,
                });
            });
            $('#new').off().on('click', function () {
                webModal.openGlobalModal({
                    title: trans('Create Payment'),
                    url: GLOBAL_FN.buildUrl(`${PAYMENT.baseUrl}/create`),
                    content: null,
                    size: 'xl',
                    scroll: true,
                    //callBack: PAYMENT.form.openCallback,
                    minHeight: 'min-height:70vh;',
                });
            });
        },

        /*edit(id) {
            webModal.openGlobalModal({
                title: 'Edit Payment',
                url: GLOBAL_FN.buildUrl(`${PAYMENT.baseUrl}/${id}/edit`),
                content: null,
                size: 'xl',
                scroll: true,
                minHeight: 'min-height:70vh;',
            });
        },*/

        openCallback() {
            // Initialize supplier select
            $('#supplier').off('change').on('change', function () {
                const supplierId = $(this).val();
                if (supplierId && $('#refund-form').length) { PAYMENT.form.loadSupplierAdvance(supplierId); return; }
                if (supplierId && $('#advance-mode').length) return;   // an advance has no invoices to load
                if (supplierId) {
                    PAYMENT.form.loadSupplierAdvance(supplierId);
                    PAYMENT.form.loadSupplierInvoices(supplierId);
                } else {
                    $('#no-invoices-message').show();
                    $('#invoices-table-container').hide();
                }
            });

            // "Use advance": pay only what the advance does not cover
            $(document).off('click.useAdv', '#use-advance').on('click.useAdv', '#use-advance', function () {
                // the button reads "Revoke advance" while the advance is in use: pay the full invoice amount again
                if ($(this).attr('data-revoke') === '1') {
                    $('#total_paid').val('').attr('data-touched', '0');
                    PAYMENT.form.calculateTotal();
                    return;
                }
                let inv = 0;
                $('.invoice-amount').each(function () { if ($(this).closest('tr').find('.invoice-checkbox').is(':checked')) inv += parseNum($(this).val() || 0); });
                const avail = parseFloat($('#advance-available').attr('data-available')) || 0;
                $('#total_paid').val((Math.round(Math.max(0, inv - avail) * 100) / 100).toFixed(2)).attr('data-touched', '1');
                PAYMENT.form.calculateTotal();
            });

            // typing the amount paid by hand stops it following the invoices
            $(document).off('input.paid', '#total_paid').on('input.paid', '#total_paid', function () {
                $(this).attr('data-touched', '1');
                PAYMENT.form.calculateTotal();
            });

            // Initialize if supplier is already selected
            if ($('#supplier').val()) {
                //PAYMENT.form.loadSupplierInvoices($('#supplier').val());
                $('.invoice-checkbox').off('change').on('change', function () {
                    PAYMENT.form.handleInvoiceCheckboxChange($(this));
                });

                // Update total when amount changes
                $('.invoice-amount').off('input').on('input', function () {
                    PAYMENT.form.handleAmountChange($(this));
                });

                // Calculate initial total
                PAYMENT.form.calculateTotal();
            }

            // Handle adding additional transactions
            $('#add-transaction').off('click').on('click', function() {
                PAYMENT.form.addTransaction();
            });

            // Handle removing additional transactions
            $(document).off('click', '.remove-transaction').on('click', '.remove-transaction', function() {
                $(this).closest('tr').remove();
                // no rows left: hide the table, only the Add Transaction button stays
                if (!$('#additional-transactions-body tr').length) $('#additional-transactions-wrap').hide();
                PAYMENT.form.calculateTotal();
            });

            // Handle additional transaction amount changes
            $(document).off('input', '.additional-transaction-amount').on('input', '.additional-transaction-amount', function() {
                PAYMENT.form.calculateTotal();
            });

            // a new payment opened with the supplier already chosen (Record payment on the statement): load its invoices
            if (!$('#payment_id').val() && $('#supplier').val() && !$('#advance-mode').length && !$('#refund-form').length) {
                $('#supplier').trigger('change');
            }

            // Form submission
            /*$('#moduleForm').off('submit').on('submit', function (e) {
                return PAYMENT.form.prepareFormData($(this));
            });*/
        },

        // The supplier's opening balance (what is left of it to pay) is one more row under the invoices.
        loadSupplierOpening(supplierId) {
            $.get(GLOBAL_FN.buildUrl(`${PAYMENT.baseUrl}/supplier/${supplierId}/opening`), {payment: $('#payment_id').val() || ''}, function (r) {
                $('#invoices-body .ob-row').remove();
                const bal = Number(r.balance || 0);
                if (bal <= 0.004) return;
                $('#no-invoices-message').hide();
                $('#invoices-table-container').show();
                const cur = String(r.currency || '').toUpperCase(), b = bal.toFixed(2);
                $('#invoices-body').append(`
                    <tr class="ob-row">
                        <td><input type="checkbox" class="invoice-checkbox" name="opening_check" value="1" data-id="ob" data-amount="${b}" data-currency="${cur}"></td>
                        <td>${trans('Opening Balance')} <span class="badge bg-light text-dark border">${cur}</span></td>
                        <td></td><td></td><td></td>
                        <td class="text-end">${PAYMENT.form.formatNumber(bal)}</td>
                        <td class="text-end"><input type="text" step="0.01" data-decimal="2" class="form-control invoice-amount float text-end" data-id="ob" name="opening_amount" value="${b}" min="0" max="${b}" data-balance="${b}" disabled></td>
                        <td class="text-end">${PAYMENT.form.formatNumber(bal)}</td>
                    </tr>`);
                $('.invoice-checkbox').off('change').on('change', function () { PAYMENT.form.handleInvoiceCheckboxChange($(this)); });
                $('.invoice-amount').off('input').on('input', function () { PAYMENT.form.handleAmountChange($(this)); });
                PAYMENT.form.calculateTotal();
            });
        },
        loadSupplierInvoices(supplierId) {
            $.ajax({
                url: GLOBAL_FN.buildUrl(`${PAYMENT.baseUrl}/supplier/${supplierId}/invoices`),
                method: 'GET',
                success: function (response) {
                    if (response.length === 0) {
                        $('#no-invoices-message').text(trans('No approved invoices found for this supplier.')).show();
                        $('#invoices-table-container').hide();
                        PAYMENT.form.loadSupplierOpening(supplierId);
                        return;
                    }

                    $('#no-invoices-message').hide();
                    $('#invoices-table-container').show();

                    let html = '';
                    response.forEach(function (invoice) {
                        // Check if this invoice is already selected
                        /*const existingInvoice = PAYMENT.form.selectedInvoices ?
                            PAYMENT.form.selectedInvoices.find(inv => inv.id === invoice.id) : null;
                        const isChecked = existingInvoice !== undefined;*/

                        //const existingInvoice = PAYMENT.form.selectedInvoices.find(inv => inv.id === invoice.id);
                        const isChecked = false;

                        // Use the balance amount from the server, or default to the current amount if it's already selected
                        const balanceAmount = invoice.balance_amount || 0;
                        const amount = balanceAmount > 0 ? balanceAmount : 0;

                        html += `
                            <tr>
                                <td>
                                    <input type="checkbox" class="invoice-checkbox" data-id="${invoice.id}" name="supplier_invoice_ids[]" value="${invoice.id}" data-amount="${invoice.grand_total}" data-currency="${String(invoice.currency || '').toUpperCase()}" data-paid="${invoice.paid_amount || 0}" ${isChecked ? 'checked' : ''}>
                                </td>
                                <td>${invoice.row_no}</td>
                                <td>${invoice.job_no}</td>
                                <td>${invoice.invoice_date}</td>
                                <td>${invoice.due_at}</td>
                                <td class="text-end">${PAYMENT.form.formatNumber(invoice.grand_total)}</td>
                                <td class="text-end">
                                    <input type="text" step="0.01" class="form-control invoice-amount float text-end" name="invoice_amounts[${invoice.id}]" data-id="${invoice.id}" value="${amount}" min="0" max="${balanceAmount}" data-balance="${balanceAmount}" ${!isChecked ? 'disabled' : ''}>
                                </td>
                                <td class="text-end">${PAYMENT.form.formatNumber(balanceAmount)}</td>
                            </tr>
                        `;
                    });

                    $('#invoices-body').html(html);

                    // Enable/disable amount inputs based on checkbox
                    $('.invoice-checkbox').off('change').on('change', function () {
                        PAYMENT.form.handleInvoiceCheckboxChange($(this));
                    });

                    // Update total when amount changes
                    $('.invoice-amount').off('input').on('input', function () {
                        PAYMENT.form.handleAmountChange($(this));
                    });

                    // Calculate initial total
                    PAYMENT.form.calculateTotal();
                    PAYMENT.form.loadSupplierOpening(supplierId);
                },
                error: function (xhr) {
                    toastr.error(xhr.responseJSON?.message || 'Error loading supplier invoices');
                }
            });
        },

        selectedInvoices: [],

        handleInvoiceCheckboxChange($checkbox) {
            const isChecked = $checkbox.is(':checked');
            const amountInput = $checkbox.closest('tr').find('.invoice-amount');
            const id = $checkbox.data('id');

            amountInput.prop('disabled', !isChecked);
            if (isChecked) {
                amountInput.addClass('bg-white');
            } else {
                amountInput.removeClass('bg-white');
            }


            if (isChecked) {
                // Add to selected invoices
                PAYMENT.form.selectedInvoices.push({
                    id: id,
                    amount: parseNum(amountInput.val())
                });
            } else {
                // Remove from selected invoices
                PAYMENT.form.selectedInvoices = PAYMENT.form.selectedInvoices.filter(inv => inv.id !== id);
            }

            PAYMENT.form.calculateTotal();
        },

        handleAmountChange($input) {
            const id = $input.data('id');
            const amount = parseNum($input.val() || 0);
            const balanceAmount = parseFloat($input.attr('max') || 0);

            // Ensure amount doesn't exceed the balance amount
            if (amount > balanceAmount) {
                $input.val(balanceAmount);
                toastr.error(trans('Payment amount cannot exceed the balance amount'));
                return;
            }

            // Update in selected invoices
            const index = PAYMENT.form.selectedInvoices.findIndex(inv => inv.id === id);
            if (index !== -1) {
                PAYMENT.form.selectedInvoices[index].amount = amount;
            }

            // Update the balance amount display
            const $row = $input.closest('tr');
            const $balanceCell = $row.find('td:last');
            const newBalance = balanceAmount - amount;
            $balanceCell.text(PAYMENT.form.formatNumber(newBalance));

            // Update the data-balance attribute for future validations
            $input.data('balance', newBalance);

            PAYMENT.form.calculateTotal();
        },

        /**
         * A supplier that allows other currencies: a payment is in the currency of the bills ticked. Ticking one sets the
         * payment's currency to it and locks it; bills in another currency cannot be ticked (pay those in a separate payment).
         * A supplier with one currency is untouched (its currency is locked from the supplier).
         */
        lockCurrency() {
            if ($('#supplier option:selected').attr('data-multi-currency') !== '1') return;
            const cur = $('.invoice-checkbox:checked').filter(function () { return $(this).data('currency'); }).first().data('currency');
            $('.invoice-checkbox').each(function () {
                const other = !!cur && $(this).data('currency') && $(this).data('currency') !== cur && !$(this).is(':checked');
                $(this).prop('disabled', other);
                $(this).closest('tr').toggleClass('opacity-50', other).attr('title', other ? trans('Other currency: pay it in a separate payment') : null);
            });
            const ts = document.getElementById('currency-code')?.tomselect;
            if (!ts) return;
            if (cur) {
                if (ts.getValue() !== cur) ts.setValue(cur);
                ts.lock();
            } else {
                ts.unlock();
            }
        },

        calculateTotal() {
            PAYMENT.form.lockCurrency();
            let total = 0;

            // Sum invoice amounts
            $('.invoice-amount').each(function () {
                if ($(this).closest('tr').find('.invoice-checkbox').is(':checked')) {
                    total += parseNum($(this).val() || 0);
                }
            });

            // Add additional transaction amounts
            $('.additional-transaction-amount').each(function() {
                const amount = parseNum($(this).val());
                if (!isNaN(amount)) {
                    total += amount;
                }
            });

            $('#total-payment-amount').text(PAYMENT.form.formatNumber(total));

            // the amount paid follows the chosen invoices until it is typed by hand; more = advance, less = taken from the advance
            let inv = 0;
            $('.invoice-amount').each(function () {
                if ($(this).closest('tr').find('.invoice-checkbox').is(':checked')) inv += parseNum($(this).val() || 0);
            });
            const $tp = $('#total_paid');
            if ($tp.length) {
                if ($tp.attr('data-touched') !== '1') $tp.val(inv > 0 ? (Math.round(inv * 100) / 100).toFixed(2) : '');
                PAYMENT.form.advanceNote(inv, $tp.val() !== '' ? parseNum($tp.val()) : inv);
            }
        },

        advanceNote(inv, paid) {
            const $n = $('#advance-note'); if (!$n.length) return;
            const diff = Math.round((paid - inv) * 100) / 100, avail = parseFloat($('#advance-available').attr('data-available')) || 0;
            const using = diff < -0.004;   // paid less than the invoices: the rest comes from the advance
            $('#use-advance').attr('data-revoke', using ? 1 : 0).text(using ? trans('Revoke advance') : trans('Use advance'))
                .toggleClass('btn-outline-primary', !using).toggleClass('btn-outline-danger', using)
                .toggle((avail > 0.004 || using) && inv > 0.004 && !$('#refund-form').length);
            // paid entirely from the advance: no cash, so no account to choose
            const $acct = $('#globalModal select[name^="account"]').first();
            if ($acct.length) {
                const none = paid <= 0.004 && inv > 0.004;
                $acct.prop('required', !none);
                if (none) { $acct.removeClass('is-invalid'); const ts = $acct[0].tomselect; if (ts) ts.wrapper.classList.remove('is-invalid'); }
            }
            if (Math.abs(diff) < 0.005) { $n.hide().text(''); return; }
            if (diff > 0) {
                $n.removeClass('text-danger').addClass('text-success').text(trans('Excess kept as advance') + ': ' + PAYMENT.form.formatNumber(diff)).show();
            } else if (-diff <= avail + 0.004) {
                $n.removeClass('text-danger').addClass('text-success').text(trans('Taken from the supplier advance') + ': ' + PAYMENT.form.formatNumber(-diff)).show();
            } else {
                $n.removeClass('text-success').addClass('text-danger').text(trans('Total paid does not match the chosen invoices')).show();
            }
        },
        loadSupplierAdvance(supplierId) {
            $.get(GLOBAL_FN.buildUrl(`${PAYMENT.baseUrl}/supplier/${supplierId}/advance`), {payment: $('#payment_id').val() || ''}, function (r) {
                const a = Number(r.available || 0);
                if ($('#refund-available').length) { $('#refund-available').text(PAYMENT.form.formatNumber(a)); return; }
                $('#advance-available').text(PAYMENT.form.formatNumber(a)).attr('data-available', a);
                PAYMENT.form.calculateTotal();
            });
        },

        formatNumber(num) {
            return parseFloat(num).toFixed(2).replace(/\d(?=(\d{3})+\.)/g, '$&,');
        },

        /* prepareFormData($form) {
             // Validate form
             if (!$('#supplier').val()) {
                 toastr.error(trans('Please select a supplier'));
                 return false;
             }

             if (PAYMENT.form.selectedInvoices.length === 0) {
                 toastr.error(trans('Please select at least one invoice'));
                 return false;
             }

             // Remove any existing hidden fields for supplier_invoice_ids and invoice_amounts
             $form.find('input[name="supplier_invoice_ids[]"]').remove();
             $form.find('input[name="invoice_amounts[]"]').remove();

             // Add hidden fields for each selected invoice
             PAYMENT.form.selectedInvoices.forEach(function(invoice) {
                 $form.append(`<input type="hidden" name="supplier_invoice_ids[]" value="${invoice.id}">`);
                 $form.append(`<input type="hidden" name="invoice_amounts[]" value="${invoice.amount}">`);
             });

             return true;
         }*/
    },

    // Print opens the browser's print preview straight away (hidden frame), instead of opening the voucher in a new tab.
    printPreview: function (id) {
        let frame = document.getElementById('print-frame');
        if (!frame) {
            frame = document.createElement('iframe');
            frame.id = 'print-frame';
            frame.style.cssText = 'display:none;';
            document.body.appendChild(frame);
        }
        frame.onload = function () {
            try {
                frame.contentWindow.focus();
                frame.contentWindow.print();
            } catch (e) {
                window.open(`/${PAYMENT.baseUrl}/${id}/print`, '_blank');   // the frame cannot be printed here: fall back to a tab
            }
        };
        frame.src = `/${PAYMENT.baseUrl}/${id}/print`;
    },

    downloadPDF: function (id) {
        window.open(`/${PAYMENT.baseUrl}/${id}/download`, '_blank');
    }
};
