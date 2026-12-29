<!-- Send Email Offcanvas -->
<div class="offcanvas offcanvas-end" tabindex="-1" id="sendEmailDrawer" style="width: 600px;">
    <div class="offcanvas-header border-bottom">
        <h5 id="sendEmailDrawerLabel">{{ __('Send Email') }}</h5>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas"></button>
    </div>

    <div class="offcanvas-body p-3">
        <form id="sendEmailForm" enctype="multipart/form-data">
            <!-- From: the company's default sender, or the logged-in user's own address -->
            @php($me = auth()->user())
            @if(!empty($fromLogin) && $me && filter_var($me->email, FILTER_VALIDATE_EMAIL))
            {{-- enquiries and quotations: sent with the logged-in user's name, and replies come to their own email; no choice --}}
            <div class="mb-3">
                <label for="emailFromFixed" class="form-label mb-1">{{ __('From') }}</label>
                <input type="text" id="emailFromFixed" class="form-control" readonly tabindex="-1" value="{{ $me->name }} <{{ $me->email }}>">
                <small class="text-muted">{{ __('Replies come to your email.') }}</small>
            </div>
            @else
            <div class="mb-3">
                <label for="emailFrom" class="form-label mb-1">{{ __('From') }}</label>
                <select id="emailFrom" name="from_choice" class="form-select">
                    {{-- the company's own mail server when set up (Settings), else the software's own sender, whose address is never shown --}}
                    @if(\App\Services\Mail\CompanySmtp::active(companyId()))
                        @php([$defAddress, $defName] = \App\Services\Mail\CompanySmtp::sender(companyId()))
                        @php($defName = $defName === \App\Services\Mail\EmailSender::DEFAULT_NAME ? (optional(authUserCompany())->name ?: $defName) : $defName)
                        <option value="default">{{ __('Company email') }}: {{ $defName }} &lt;{{ $defAddress }}&gt;</option>
                    @else
                        <option value="default">{{ __('Default') }}</option>
                    @endif
                    @if($me && $me->email)<option value="me">{{ __('My email') }}: {{ $me->name }} &lt;{{ $me->email }}&gt;</option>@endif
                </select>
                <small class="text-muted d-none" id="emailFromHint">{{ __('Replies come to your own mailbox, so agent rates in them are not read into the enquiry automatically.') }}</small>
            </div>
            @endif
            <!-- To / CC -->
            @if(!empty($agentPicker))
                {{-- enquiries: pick agents from Sales > Agents, and/or type other addresses; an address in both gets one email --}}
                @php($agentOptions = \App\Models\Sales\Agent::options())
                <div class="mb-2">
                    <div class="d-flex justify-content-between align-items-center">
                        <label for="emailTo" class="form-label mb-1">{{ __('To: agents') }}</label>
                        <a href="/sales/agents" target="_blank" class="small text-decoration-none"><i class="bi bi-people me-1"></i>{{ __('Manage agents') }}</a>
                    </div>
                    <select id="emailTo" name="to[]" multiple class="agent-select" data-placeholder="{{ $agentOptions->isEmpty() ? __('No agents yet') : __('Select agents') }}">
                        @foreach($agentOptions as $agent)
                            <option value="{{ $agent->email }}" data-agent="{{ $agent->name }}" data-country="{{ $agent->country }}">{{ $agent->name }} &lt;{{ $agent->email }}&gt;</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-3">
                    <label for="emailToManual" class="form-label mb-1">{{ __('To: other email addresses') }}</label>
                    <input type="text" class="form-control" id="emailToManual" name="to_manual" maxlength="2000" autocomplete="off"
                           placeholder="{{ __('Type one or more addresses, separated by commas') }}">
                    <small class="text-muted d-block mt-1" id="emailToCount">{{ __('Use either box or both. Everyone gets their own email, and an address in both boxes gets only one.') }}</small>
                </div>
            @else
            <div class="mb-3">
                <label for="emailTo" class="form-label">{{ __('To') }}</label>
                <input type="email" multiple class="form-control" id="emailTo" name="to"
                       placeholder="{{ __('Enter recipient email') }}" required>
            </div>
            @endif
            <div class="mb-3">
                <label for="emailCc" class="form-label">{{ __('CC') }}</label>
                <input type="email" multiple class="form-control" id="emailCc" name="cc"
                       placeholder="{{ __('Enter CC email (optional)') }}">
            </div>

            <!-- Subject -->
            <div class="mb-3">
                <label for="emailSubject" class="form-label">{{ __('Subject') }}</label>
                <input type="text" class="form-control" id="emailSubject" name="subject"
                       placeholder="{{ __('Email subject') }}" required>
            </div>

            <!-- Template Dropdown -->
            <div class="mb-3">
                <label for="emailTemplate" class="form-label">{{ __('Template') }}</label>
                <select class="tom-select" id="emailTemplate" name="template">
                    <option value="">{{ __('-- Select Template --') }}</option>
                    <option value="welcome">{{ __('Welcome Message') }}</option>
                    <option value="payment_reminder">{{ __('Payment Reminder') }}</option>
                    <option value="invoice">{{ __('Invoice Notification') }}</option>
                    <!-- Add more templates here -->
                </select>
            </div>

            <!-- Message Editor -->
            <div class="mb-3">
                <label for="emailBody" class="form-label">{{ __('Message') }}</label>
                <textarea class="form-control" style="min-height: 10rem" id="emailBody" name="body" rows="8"
                          placeholder="{{ __('Write your message...') }}"></textarea>
            </div>

            {{-- the sender's own signature, added at the foot of the email (like Outlook) --}}
            @php($mySignature = \App\Services\Mail\EmailSignature::of(auth()->user()))
            <div class="mb-3" id="emailSignatureWrap">
                <div class="d-flex align-items-center gap-2">
                    <div class="form-check mb-0">
                        <input class="form-check-input" type="checkbox" name="use_signature" value="1" id="emailUseSignature" @checked($mySignature)>
                        <label class="form-check-label" for="emailUseSignature">{{ __('Add my signature') }}</label>
                    </div>
                    <a href="#" id="emailSignatureEdit" class="ms-auto small text-decoration-none"><i class="bi bi-pencil me-1"></i><span>{{ $mySignature ? __('Edit signature') : __('Set up signature') }}</span></a>
                </div>
                <div id="emailSignaturePreview" class="small text-muted border-start border-3 ps-2 mt-2 {{ $mySignature ? '' : 'd-none' }}" style="white-space:pre-line">{{ $mySignature }}</div>
                <div id="emailSignatureBox" class="mt-2 d-none">
                    <textarea id="emailSignatureText" class="form-control" rows="5" maxlength="2000"
                              placeholder="{{ __('Your name, title, company, phone...') }}">{{ $mySignature }}</textarea>
                    <div class="d-flex justify-content-end gap-2 mt-2">
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="emailSignatureCancel">{{ __('Cancel') }}</button>
                        <button type="button" class="btn btn-sm btn-primary" id="emailSignatureSave">{{ __('Save signature') }}</button>
                    </div>
                </div>
            </div>

            @if(!empty($customerLink))
                {{-- quotations: a button in the email to the customer's accept / reject page --}}
                <input type="hidden" name="quotation_id" id="emailQuotationId">
                <div class="form-check mb-3">
                    <input class="form-check-input" type="checkbox" name="customer_link" value="1" id="emailCustomerLink" checked>
                    <label class="form-check-label" for="emailCustomerLink">{{ __('Include a link for the customer to accept or reject online') }}</label>
                </div>
            @endif

            <!-- Attachments -->
            <div class="mb-3">
                <label for="emailAttachment" class="form-label">{{ __('Attachment') }}</label>
                <input type="file" class="form-control" id="emailAttachment" name="attachment[]" multiple>
                <small class="text-muted">{{ __('You can attach multiple files') }}</small>
            </div>

            <!-- Send Button -->
            <div class="d-flex justify-content-end">
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-send me-1"></i> {{ __('Send Email') }}
                </button>
            </div>
        </form>
    </div>
</div>

<style>
    #sendEmailDrawer .form-label {
        font-weight: 600;
    }

    #sendEmailDrawer input,
    #sendEmailDrawer textarea,
    #sendEmailDrawer select {
        border-radius: 0.4rem;
    }

    #sendEmailDrawer button.btn-primary {
        min-width: 120px;
    }

    #emailSignatureText {
        min-height: 6.5rem;
    }

    #sendEmailDrawer .offcanvas-body {
        max-height: calc(100vh - 70px);
        overflow-y: auto;
    }
</style>

<script>
    // Populate email body when template is selected
    document.getElementById('emailTemplate').addEventListener('change', function () {
        const template = this.value;
        const bodyField = document.getElementById('emailBody');

        switch (template) {
            case 'welcome':
                bodyField.value = "{{ __('Hello [Name],') }}\n\n{{ __('Welcome to our platform!') }}";
                break;
            case 'payment_reminder':
                bodyField.value = "{{ __('Dear [Name],') }}\n\n{{ __('This is a friendly reminder for your pending payment.') }}";
                break;
            case 'invoice':
                bodyField.value = "{{ __('Hello [Name],') }}\n\n{{ __('Please find attached your latest invoice.') }}";
                break;
            default:
                bodyField.value = "";
        }
    });

    // From: remember this person's choice on this computer; the hint explains where replies go
    (function () {
        var sel = document.getElementById('emailFrom'), hint = document.getElementById('emailFromHint');
        if (!sel) return;
        try { var saved = localStorage.getItem('emailFromChoice'); if (saved && sel.querySelector('option[value="' + saved + '"]')) sel.value = saved; } catch (e) {}
        var sync = function () { if (hint) hint.classList.toggle('d-none', sel.value !== 'me'); };
        sel.addEventListener('change', function () { try { localStorage.setItem('emailFromChoice', sel.value); } catch (e) {} sync(); });
        sync();
    })();

    // Agents dropdown (enquiry); other addresses go in the box under it
    (function () {
        var el = document.querySelector('#sendEmailDrawer select.agent-select');
        if (!el || typeof TomSelect === 'undefined') return;
        window.emailToSelect = new TomSelect(el, {
            plugins: ['remove_button'],
            maxItems: null,
            create: false,
            persist: false,
            openOnFocus: true,
            closeAfterSelect: false,
            searchField: ['text', 'agent', 'country'],
            render: {
                option: function (d, esc) {
                    return '<div><span class="fw-semibold">' + esc(d.agent || d.value) + '</span>' + (d.agent ? ' <span class="text-muted small">' + esc(d.value) + '</span>' : '') + (d.country ? ' <span class="badge bg-light text-secondary border ms-1">' + esc(d.country) + '</span>' : '') + '</div>';
                },
                item: function (d, esc) { return '<div>' + esc(d.agent || d.value) + '</div>'; },
                no_results: function () { return '<div class="no-results">' + @json(__('No agent found. Type the address in the other box below.')) + '</div>'; }
            }
        });
    })();

    // Signature: tick to add it at the foot of the email; edit and save it here
    (function () {
        var $ = function (id) { return document.getElementById(id); };
        if (!$('emailSignatureWrap')) return;
        var box = $('emailSignatureBox'), preview = $('emailSignaturePreview'), check = $('emailUseSignature');
        var msgs = {saved: @json(__('Signature saved')), removed: @json(__('Signature removed')), failed: @json(__('The signature could not be saved.')), edit: @json(__('Edit signature')), setup: @json(__('Set up signature'))};
        $('emailSignatureEdit').addEventListener('click', function (e) {
            e.preventDefault();
            box.classList.toggle('d-none');
            if (!box.classList.contains('d-none')) $('emailSignatureText').focus();
        });
        $('emailSignatureCancel').addEventListener('click', function () {
            box.classList.add('d-none');
            $('emailSignatureText').value = preview.textContent;
        });
        $('emailSignatureSave').addEventListener('click', function () {
            var btn = this, fd = new FormData();
            fd.append('signature', $('emailSignatureText').value);
            btn.disabled = true;
            fetch('/profile/email-signature', {
                method: 'POST', body: fd, credentials: 'same-origin',
                headers: {'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}
            }).then(function (r) { return r.json().then(function (j) { return {ok: r.ok, j: j}; }); }).then(function (res) {
                if (!res.ok) { throw new Error((res.j && res.j.message) || msgs.failed); }
                var text = res.j.signature || '';
                preview.textContent = text;
                preview.classList.toggle('d-none', !text);
                check.checked = !!text;
                $('emailSignatureEdit').querySelector('span').textContent = text ? msgs.edit : msgs.setup;
                box.classList.add('d-none');
                if (window.toastr) toastr.success(text ? msgs.saved : msgs.removed);
            }).catch(function (err) {
                if (window.toastr) toastr.error(err.message || msgs.failed);
            }).finally(function () { btn.disabled = false; });
        });
    })();
</script>
