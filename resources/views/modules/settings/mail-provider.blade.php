@section('page-title', __('Configure :provider', ['provider' => $providerLabel]))
<x-app-layout>
    @php
        $isOutlook = $provider === 'outlook';
        $isOauth = !$isOutlook && $settings['auth_type'] === 'oauth';
        $authHints = [
            'password' => __('Use an app password if the provider requires it.'),
            'oauth' => __('Use an OAuth2 client and refresh token. The token is exchanged for an access token when mail is read.'),
        ];
    @endphp
    <main class="gmail-content bg-white d-flex">
        @include('includes.settings-navigation')
        <section class="flex-grow-1 px-4 d-flex flex-column">
            <div class="card border-0 shadow-sm rounded-3 p-4 mt-4" style="max-width: 1180px;">
                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
                    <a href="{{ route('settings.mail') }}" class="btn btn-sm btn-outline-secondary rounded-pill"><i class="bi bi-arrow-left me-1"></i>{{ __('Back to providers') }}</a>
                    <span class="small text-muted">{{ __('Only unread emails are read, and nothing is approved automatically.') }}</span>
                </div>

                <form id="mailSettingsForm" class="row g-4" novalidate>
                    @csrf
                    <input type="hidden" name="provider" value="{{ $provider }}">
                    @if($isOutlook)
                        <input type="hidden" name="auth_type" value="{{ $settings['auth_type'] }}">
                    @endif

                    <div class="col-xl-7">
                        <div class="border rounded-3 p-3 mb-3">
                            <div class="d-flex align-items-center gap-3 mb-3">
                                <img src="{{ $providerImage }}" alt="{{ $providerLabel }}" width="54" height="54" class="rounded-3 flex-shrink-0">
                                <div>
                                    <div class="fw-semibold">{{ $providerLabel }}</div>
                                    @if($providerConfigured)
                                        <span class="badge bg-success-subtle text-success-emphasis small"><i class="bi bi-check-circle me-1"></i>{{ __('Integrated') }}</span>
                                    @else
                                        <span class="badge bg-secondary-subtle text-secondary-emphasis small">{{ __('Not connected') }}</span>
                                    @endif
                                </div>
                            </div>
                            <p class="small text-muted mb-3">{{ $providerHint }}</p>
                            <div class="row g-3">
                                @if(!$isOutlook)
                                    <div class="col-md-6">
                                        <label class="form-label fw-medium" for="auth_type">{{ __('Authentication') }}</label>
                                        <select id="auth_type" name="auth_type" class="form-select">
                                            @foreach(\App\Services\Mail\MailSettings::AUTH_TYPES as $value => $label)
                                                <option value="{{ $value }}" @selected($settings['auth_type'] === $value)>{{ __($label) }}</option>
                                            @endforeach
                                        </select>
                                        <div class="form-text" id="authTypeHint"></div>
                                    </div>
                                @endif
                                <div class="col-md-6">
                                    <label class="form-label fw-medium" for="mailbox">{{ __('Mailbox email') }}</label>
                                    <input type="email" id="mailbox" name="mailbox" class="form-control" maxlength="255" value="{{ $settings['mailbox'] }}" placeholder="inbox@company.com" autocomplete="off">
                                    <div class="form-text">{{ __('The mailbox that is read.') }}</div>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-medium" for="folder">{{ __('Folder') }}</label>
                                    <input type="text" id="folder" name="folder" class="form-control" maxlength="100" value="{{ $settings['folder'] ?: 'inbox' }}" placeholder="inbox">
                                    <div class="form-text">{{ __('inbox, or the name of another mail folder.') }}</div>
                                </div>
                                @if($isOutlook)
                                    <div class="col-12">
                                        <label class="form-label fw-medium">{{ __('More mailboxes') }}</label>
                                        <div id="extraMailboxes" class="d-flex flex-column gap-2">
                                            @foreach((array) ($settings['extra_mailboxes'] ?? []) as $extra)
                                                <div class="input-group extra-mailbox-row">
                                                    <input type="email" name="extra_mailboxes[]" class="form-control" maxlength="255" value="{{ $extra }}" placeholder="another@company.com" autocomplete="off">
                                                    <button type="button" class="btn btn-outline-danger extra-mailbox-remove" title="{{ __('Remove') }}" aria-label="{{ __('Remove') }}"><i class="bi bi-x-lg"></i></button>
                                                </div>
                                            @endforeach
                                        </div>
                                        <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill mt-2" id="addMailbox"><i class="bi bi-plus-lg me-1"></i>{{ __('Add mailbox') }}</button>
                                        <div class="form-text">{{ __('Each mailbox is read on its own, with the same Outlook app below. Only the mailboxes listed here are read, never another one.') }}</div>
                                    </div>
                                @endif
                                <div class="col-12">
                                    <label class="form-label fw-medium" for="sender_filter">{{ __('Read only emails from') }}</label>
                                    <textarea id="sender_filter" name="sender_filter" class="form-control" rows="2" maxlength="1000" placeholder="name@company.com&#10;@company.com">{{ implode("\n", (array) ($settings['sender_filter'] ?? [])) }}</textarea>
                                    <div class="form-text">{{ __('One per line: an email address, or @domain.com for everyone of a company. Leave empty to read every sender.') }}</div>
                                </div>
                            </div>
                        </div>

                        @if($isOutlook)
                            <div class="border rounded-3 p-3 mb-3">
                                <div class="fw-semibold mb-1"><i class="bi bi-microsoft text-primary me-1"></i>{{ __('Outlook Configuration') }}</div>
                                <p class="small text-muted mb-3">{{ __('Create an app registration in Microsoft Entra ID (Azure AD), add the Microsoft Graph application permission Mail.Read and grant admin consent. Use its values here.') }}</p>
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label fw-medium" for="tenant_id">{{ __('Tenant ID') }}</label>
                                        <input type="text" id="tenant_id" name="tenant_id" class="form-control" maxlength="255" value="{{ $settings['tenant_id'] }}" autocomplete="off">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label fw-medium" for="client_id">{{ __('Client ID') }}</label>
                                        <input type="text" id="client_id" name="client_id" class="form-control" maxlength="255" value="{{ $settings['client_id'] }}" autocomplete="off">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label fw-medium" for="client_secret">{{ __('Client secret') }}</label>
                                        <input type="password" id="client_secret" name="client_secret" class="form-control" maxlength="500" autocomplete="new-password"
                                               placeholder="{{ $hasSecrets['client_secret'] ? __('•••••••• (saved — leave empty to keep)') : __('Enter the client secret') }}">
                                    </div>
                                </div>
                            </div>
                        @else
                            <div class="border rounded-3 p-3 mb-3">
                                <div class="fw-semibold mb-1"><i class="bi bi-server text-primary me-1"></i>{{ __('IMAP Server') }}</div>
                                <p class="small text-muted mb-3" id="imapProviderHelp">{{ __('Use SSL/TLS on port 993, or STARTTLS on port 143. The server host is filled automatically for Gmail and Zoho.') }}</p>
                                <div class="row g-3">
                                    <div class="col-md-8">
                                        <label class="form-label fw-medium" for="imap_host">{{ __('IMAP host') }}</label>
                                        <input type="text" id="imap_host" name="imap_host" class="form-control" maxlength="255" value="{{ $settings['imap_host'] }}" placeholder="imap.example.com" autocomplete="off">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label fw-medium" for="imap_port">{{ __('IMAP port') }}</label>
                                        <input type="text" inputmode="numeric" id="imap_port" name="imap_port" class="form-control integer" maxlength="5" min="1" max="65535" value="{{ $settings['imap_port'] ?: 993 }}">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label fw-medium" for="imap_encryption">{{ __('IMAP encryption') }}</label>
                                        <select id="imap_encryption" name="imap_encryption" class="form-select">
                                            @foreach(\App\Services\Mail\MailSettings::ENCRYPTIONS as $value => $label)
                                                <option value="{{ $value }}" @selected($settings['imap_encryption'] === $value)>{{ __($label) }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label fw-medium" for="imap_username">{{ __('IMAP username') }}</label>
                                        <input type="text" id="imap_username" name="imap_username" class="form-control" maxlength="255" value="{{ $settings['imap_username'] }}" placeholder="{{ __('Defaults to the mailbox email') }}" autocomplete="off">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label fw-medium" for="imap_validate_cert">{{ __('Validate SSL certificate') }}</label>
                                        <select id="imap_validate_cert" name="imap_validate_cert" class="form-select">
                                            <option value="1" @selected($settings['imap_validate_cert'] === 'on')>{{ __('Yes') }}</option>
                                            <option value="0" @selected($settings['imap_validate_cert'] !== 'on')>{{ __('No (self-signed certificates)') }}</option>
                                        </select>
                                    </div>
                                </div>
                            </div>

                            <div class="border rounded-3 p-3 mb-3 {{ $isOauth ? 'd-none' : '' }}" id="imapPasswordWrap">
                                <div class="fw-semibold mb-1"><i class="bi bi-key text-primary me-1"></i>{{ __('Password / app password') }}</div>
                                <p class="small text-muted mb-3">{{ __('Gmail and Zoho require an app-specific password when not using OAuth2.') }}</p>
                                <label class="form-label fw-medium" for="imap_password">{{ __('IMAP password / app password') }}</label>
                                <input type="password" id="imap_password" name="imap_password" class="form-control" maxlength="500" autocomplete="new-password"
                                       placeholder="{{ $hasSecrets['imap_password'] ? __('•••••••• (saved — leave empty to keep)') : __('Enter the password or app password') }}">
                            </div>

                            <div class="border rounded-3 p-3 mb-3 {{ $isOauth ? '' : 'd-none' }}" id="oauthSection">
                                <div class="fw-semibold mb-1"><i class="bi bi-shield-lock text-primary me-1"></i>{{ __('OAuth2') }}</div>
                                <p class="small text-muted mb-3">{{ __('The refresh token is exchanged for an access token when mail is read. Gmail and Zoho token URLs are filled automatically.') }}</p>
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label fw-medium" for="oauth_client_id">{{ __('OAuth client ID') }}</label>
                                        <input type="text" id="oauth_client_id" name="oauth_client_id" class="form-control" maxlength="255" value="{{ $settings['oauth_client_id'] }}" autocomplete="off">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label fw-medium" for="oauth_client_secret">{{ __('OAuth client secret') }}</label>
                                        <input type="password" id="oauth_client_secret" name="oauth_client_secret" class="form-control" maxlength="500" autocomplete="new-password"
                                               placeholder="{{ $hasSecrets['oauth_client_secret'] ? __('•••••••• (saved — leave empty to keep)') : __('Enter the OAuth client secret') }}">
                                    </div>
                                    <div class="col-md-12">
                                        <label class="form-label fw-medium" for="oauth_refresh_token">{{ __('OAuth refresh token') }}</label>
                                        <input type="password" id="oauth_refresh_token" name="oauth_refresh_token" class="form-control" maxlength="2000" autocomplete="new-password"
                                               placeholder="{{ $hasSecrets['oauth_refresh_token'] ? __('•••••••• (saved — leave empty to keep)') : __('Enter the OAuth refresh token') }}">
                                    </div>
                                    <div class="col-md-8">
                                        <label class="form-label fw-medium" for="oauth_token_url">{{ __('OAuth token URL') }}</label>
                                        <input type="text" id="oauth_token_url" name="oauth_token_url" class="form-control" maxlength="500" value="{{ $settings['oauth_token_url'] }}" placeholder="https://provider.example.com/oauth/token" autocomplete="off">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label fw-medium" for="oauth_scope">{{ __('OAuth scope') }}</label>
                                        <input type="text" id="oauth_scope" name="oauth_scope" class="form-control" maxlength="500" value="{{ $settings['oauth_scope'] }}" autocomplete="off">
                                    </div>
                                </div>
                            </div>
                        @endif

                        <div class="border rounded-3 p-3">
                            <div class="fw-semibold mb-1"><i class="bi bi-envelope-check text-primary me-1"></i>{{ __('What to read') }}</div>
                            <p class="small text-muted mb-3">{{ __('Only unread emails are read. Each email is handled once; processed emails are remembered.') }}</p>

                            <div class="form-check form-switch mb-1">
                                <input type="hidden" name="read_enquiry" value="0">
                                <input class="form-check-input" type="checkbox" role="switch" id="read_enquiry" name="read_enquiry" value="1" @checked($settings['read_enquiry'] === 'on')>
                                <label class="form-check-label fw-medium" for="read_enquiry">{{ __('Read enquiries') }}</label>
                            </div>
                            <div class="form-text mb-3">{{ __('A new enquiry email becomes an enquiry in the Pending (draft) list, marked "Auto generated enquiry". Replies, offers from partners, paperwork and duplicates are not read. It is not approved.') }}</div>

                            <div class="form-check form-switch mb-1">
                                <input type="hidden" name="ai_analyse" value="0">
                                <input class="form-check-input" type="checkbox" role="switch" id="ai_analyse" name="ai_analyse" value="1" @checked(($settings['ai_analyse'] ?? 'on') === 'on')>
                                <label class="form-check-label fw-medium" for="ai_analyse">{{ __('AI analyses each email') }}</label>
                            </div>
                            <div class="form-text mb-3">{{ __('The AI reads every email that could be an enquiry or invoice, decides what it is and fills the details (ports, containers, incoterm, commodity ...). It uses AI tokens of your company. When the AI cannot be used, simpler rules decide instead.') }}</div>

                            <div class="form-check form-switch mb-1">
                                <input type="hidden" name="read_supplier_invoice" value="0">
                                <input class="form-check-input" type="checkbox" role="switch" id="read_supplier_invoice" name="read_supplier_invoice" value="1" @checked($settings['read_supplier_invoice'] === 'on')>
                                <label class="form-check-label fw-medium" for="read_supplier_invoice">{{ __('Read supplier invoices') }}</label>
                            </div>
                            <div class="form-text mb-3">{{ __('Invoice emails become draft supplier invoices with their attachments. They are not approved.') }}</div>

                            <div class="form-check form-switch mb-1">
                                <input type="hidden" name="read_carrier_rate" value="0">
                                <input class="form-check-input" type="checkbox" role="switch" id="read_carrier_rate" name="read_carrier_rate" value="1" @checked(($settings['read_carrier_rate'] ?? 'off') === 'on')>
                                <label class="form-check-label fw-medium" for="read_carrier_rate">{{ __('Read agent carrier rates') }}</label>
                            </div>
                            <div class="form-text mb-3">{{ __('An agent\'s answer to one of your enquiries (found by the enquiry reference in the subject, or by the conversation) adds its charges to the Carrier rates tab of that enquiry as "Auto-fetched". Nothing is used in a quotation until a person confirms it. Needs the AI.') }}</div>

                            <div class="form-check form-switch mb-1">
                                <input type="hidden" name="read_quotation_reply" value="0">
                                <input class="form-check-input" type="checkbox" role="switch" id="read_quotation_reply" name="read_quotation_reply" value="1" @checked(($settings['read_quotation_reply'] ?? 'off') === 'on')>
                                <label class="form-check-label fw-medium" for="read_quotation_reply">{{ __('Read customer replies to quotations') }}</label>
                            </div>
                            <div class="form-text mb-3">{{ __('A customer\'s answer to one of your quotations (found by the quotation number in the subject or the text) is stored on that quotation: accepts, asks for a revision, declines or has a question. Nothing changes on the quotation until a person applies it. No quotation is created from an email. Needs the AI.') }}</div>

                            <div class="form-check form-switch mb-3">
                                <input type="hidden" name="mark_as_read" value="0">
                                <input class="form-check-input" type="checkbox" role="switch" id="mark_as_read" name="mark_as_read" value="1" @checked($settings['mark_as_read'] === 'on')>
                                <label class="form-check-label fw-medium" for="mark_as_read">{{ __('Mark processed emails as read') }}</label>
                            </div>
                            <div class="form-text mb-3">{{ __('Already processed emails are not duplicated.') }}</div>

                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label fw-medium" for="default_activity_id">{{ __('Default department for auto enquiries') }}</label>
                                    <select id="default_activity_id" name="default_activity_id" class="tom-select">
                                        <option value="">{{ __('Use the first department') }}</option>
                                        @foreach($activities as $activity)
                                            <option value="{{ $activity->id }}" @selected((int) $settings['default_activity_id'] === (int) $activity->id)>{{ $activity->name }}</option>
                                        @endforeach
                                    </select>
                                    <div class="form-text">{{ __('Used when the email does not say which department it is for.') }}</div>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-medium" for="default_supplier_id">{{ __('Default supplier for auto supplier invoices') }}</label>
                                    <select id="default_supplier_id" name="default_supplier_id" class="tom-select">
                                        <option value="">{{ __('Use the supplier whose email matches') }}</option>
                                        @foreach($suppliers as $supplier)
                                            <option value="{{ $supplier->id }}" @selected((int) $settings['default_supplier_id'] === (int) $supplier->id)>{{ $supplier->name_en ?: $supplier->name_ar }} @if($supplier->email)· {{ $supplier->email }}@endif</option>
                                        @endforeach
                                    </select>
                                    <div class="form-text">{{ __('Used when the sender is not a known supplier.') }}</div>
                                </div>
                            </div>
                        </div>

                        <div class="d-flex flex-wrap gap-2 mt-3">
                            <button type="submit" class="btn btn-primary rounded-pill px-4" id="mailSettingsSave">{{ __('Save Settings') }}</button>
                            <button type="button" class="btn btn-outline-secondary rounded-pill px-3" id="mailTest">{{ __('Test Connection') }}</button>
                            <button type="button" class="btn btn-outline-primary rounded-pill px-4" id="mailRun">{{ __('Read Mail Now') }}</button>
                        </div>
                    </div>

                    <div class="col-xl-5">
                        <div class="border rounded-3 p-3 bg-light-subtle mb-3">
                            <div class="fw-semibold mb-2">{{ __('Last run') }}</div>
                            @php $last = is_array($settings['last_result'] ?? null) ? $settings['last_result'] : null; @endphp
                            @if($settings['last_run_at'])
                                <div class="small text-muted mb-2">{{ \Illuminate\Support\Carbon::parse($settings['last_run_at'])->format('d-m-Y H:i') }}</div>
                            @else
                                <div class="small text-muted mb-2">{{ __('Never') }}</div>
                            @endif
                            @if($last)
                                <div class="d-flex flex-wrap gap-3 small">
                                    <span><b>{{ (int) ($last['messages'] ?? 0) }}</b> {{ __('emails') }}</span>
                                    <span class="text-success"><b>{{ (int) ($last['enquiries'] ?? 0) }}</b> {{ __('enquiries') }}</span>
                                    <span class="text-primary"><b>{{ (int) ($last['supplier_invoices'] ?? 0) }}</b> {{ __('supplier invoices') }}</span>
                                    <span class="text-info"><b>{{ (int) ($last['carrier_rates'] ?? 0) }}</b> {{ __('carrier rates') }}</span>
                                    <span class="text-info"><b>{{ (int) ($last['quotation_replies'] ?? 0) }}</b> {{ __('quotation replies') }}</span>
                                    <span class="text-muted"><b>{{ (int) ($last['ignored'] ?? 0) }}</b> {{ __('ignored') }}</span>
                                </div>
                                @if(!empty($last['errors']))
                                    <div class="alert alert-warning small py-2 px-3 mt-2 mb-0">{{ implode(' ', (array) $last['errors']) }}</div>
                                @endif
                            @endif
                        </div>

                        <div class="border rounded-3 p-3">
                            <div class="fw-semibold mb-2">{{ __('Recent detections') }}</div>
                            @if($recent->isEmpty())
                                <div class="small text-muted">{{ __('No emails detected yet.') }}</div>
                            @else
                                <div class="table-responsive">
                                    <table class="table table-sm align-middle small mb-0">
                                        <thead>
                                            <tr>
                                                <th>{{ __('Type') }}</th>
                                                <th>{{ __('Subject') }}</th>
                                                <th class="text-end">{{ __('Record') }}</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach($recent as $row)
                                                <tr>
                                                    <td>
                                                        @switch($row->detected_type)
                                                            @case('enquiry')
                                                                <span class="badge bg-success-subtle text-success-emphasis">{{ __('Enquiry') }}</span>
                                                                @break
                                                            @case('supplier_invoice')
                                                                <span class="badge bg-primary-subtle text-primary-emphasis">{{ __('Supplier invoice') }}</span>
                                                                @break
                                                            @case('error')
                                                                <span class="badge bg-danger-subtle text-danger-emphasis">{{ __('Error') }}</span>
                                                                @break
                                                            @default
                                                                <span class="badge bg-secondary-subtle text-secondary-emphasis">{{ __('Ignored') }}</span>
                                                        @endswitch
                                                    </td>
                                                    <td>
                                                        <div class="text-truncate" style="max-width: 230px;" title="{{ $row->subject }}">{{ $row->subject ?: __('No subject') }}</div>
                                                        <div class="text-muted text-truncate" style="max-width: 230px;">{{ $row->from_email }}</div>
                                                    </td>
                                                    <td class="text-end">
                                                        @if($row->note)
                                                            <span class="text-muted" title="{{ $row->note }}">{{ \Illuminate\Support\Str::limit($row->note, 34) }}</span>
                                                        @else
                                                            <span class="text-muted">—</span>
                                                        @endif
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @endif
                        </div>
                    </div>
                </form>
            </div>
        </section>
    </main>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            initTomSelectForm($('#mailSettingsForm'));

            // more mailboxes: add / remove a row
            $('#addMailbox').on('click', function () {
                const $row = $('<div class="input-group extra-mailbox-row">'
                    + '<input type="email" name="extra_mailboxes[]" class="form-control" maxlength="255" placeholder="another@company.com" autocomplete="off">'
                    + '<button type="button" class="btn btn-outline-danger extra-mailbox-remove" title="' + trans('Remove') + '" aria-label="' + trans('Remove') + '"><i class="bi bi-x-lg"></i></button></div>');
                $('#extraMailboxes').append($row);
                $row.find('input').trigger('focus');
            });
            $('#extraMailboxes').on('click', '.extra-mailbox-remove', function () { $(this).closest('.extra-mailbox-row').remove(); });

            const authHints = @json($authHints);
            const $auth = $('#auth_type');
            const syncAuth = () => {
                if (!$auth.length) {
                    return;
                }
                const auth = $auth.val();
                $('#imapPasswordWrap').toggle(auth !== 'oauth');
                $('#oauthSection').toggle(auth === 'oauth');
                $('#authTypeHint').text(authHints[auth] || '');
            };
            $auth.on('change', syncAuth);
            syncAuth();

            const post = (url, $btn) => {
                $btn.prop('disabled', true);
                return $.post(GLOBAL_FN.buildUrl(url), $('#mailSettingsForm').serialize())
                    .always(() => $btn.prop('disabled', false));
            };

            $('#mailSettingsForm').on('submit', function (e) {
                e.preventDefault();
                const $f = $(this);
                $f.find('.is-invalid').removeClass('is-invalid');
                $f.find('.invalid-feedback').remove();
                post('settings/mail', $('#mailSettingsSave'))
                    .done(res => toastr.success(res.message))
                    .fail(function (xhr) {
                        const errors = (xhr.responseJSON || {}).errors || {};
                        Object.entries(errors).forEach(([name, msgs]) => {
                            const $i = $f.find('[name="' + name + '"]').addClass('is-invalid');
                            $i.after('<div class="invalid-feedback d-block">' + $('<span>').text(msgs[0]).html() + '</div>');
                        });
                        toastr.error((xhr.responseJSON || {}).message || trans('Something went wrong.'));
                    });
            });

            $('#mailTest').on('click', function () {
                post('settings/mail/test', $(this))
                    .done(res => toastr.success(res.message))
                    .fail(xhr => toastr.error((xhr.responseJSON || {}).message || trans('Connection failed.')));
            });

            $('#mailRun').on('click', function () {
                post('settings/mail/run', $(this))
                    .done(res => toastr[res.status === 'warning' ? 'warning' : 'success'](res.message))
                    .fail(xhr => toastr.error((xhr.responseJSON || {}).message || trans('Something went wrong.')));
            });
        });
    </script>
</x-app-layout>
