@section('page-title', __('Email Sending'))
<x-app-layout>
    <main class="gmail-content bg-white d-flex">
        @include('includes.settings-navigation')
        <section class="flex-grow-1 px-4 d-flex flex-column">
            <div class="card border-0 shadow-sm rounded-3 p-4 mt-4" style="max-width: 1100px;">
                <h5 class="fw-semibold mb-1">{{ __('Email Sending') }}</h5>
                <p class="small text-muted mb-3">{{ __('Send your emails to customers, suppliers and agents through your own mail server, so they come from your company address.') }}</p>

                <div class="alert alert-light border small mb-4">
                    <div class="fw-semibold mb-1"><i class="bi bi-info-circle me-1"></i>{{ __('Which emails use your server') }}</div>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="text-success fw-medium">{{ __('Your server') }}</div>
                            <ul class="mb-0 ps-3">
                                <li>{{ __('Quotations') }}</li>
                                <li>{{ __('Rate requests to agents') }}</li>
                                <li>{{ __('Customer and supplier statements') }}</li>
                                <li>{{ __('Payment reminders') }}</li>
                            </ul>
                        </div>
                        <div class="col-md-6">
                            <div class="text-secondary fw-medium">{{ __('Always the Flikma mail server') }}</div>
                            <ul class="mb-0 ps-3 text-muted">
                                <li>{{ __('Login codes, password and portal access') }}</li>
                                <li>{{ __('Reminders and alerts to your staff') }}</li>
                                <li>{{ __('Other emails from the software') }}</li>
                            </ul>
                        </div>
                    </div>
                </div>

                <form id="emailSendingForm" class="row g-3" novalidate autocomplete="off">
                    @csrf
                    <div class="col-lg-6">
                        <label class="form-label fw-medium" for="es_mode">{{ __('Send business emails through') }}</label>
                        <select name="mode" id="es_mode" class="tom-select" required>
                            @foreach(\App\Services\Mail\CompanySmtp::MODES as $k => $label)
                                <option value="{{ $k }}" @selected($settings['mode'] === $k)>{{ __($label) }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="es-own row g-3 m-0 p-0">
                        <div class="col-lg-6">
                            <label class="form-label fw-medium" for="es_preset">{{ __('Mail provider') }}</label>
                            <select id="es_preset" class="tom-select">
                                <option value="">{{ __('Other (enter the server below)') }}</option>
                                @foreach(\App\Services\Mail\CompanySmtp::PRESETS as $k => $p)
                                    <option value="{{ $k }}" data-host="{{ $p['host'] }}" data-port="{{ $p['port'] }}" data-encryption="{{ $p['encryption'] }}" @selected($settings['host'] === $p['host'])>{{ $p['label'] }}</option>
                                @endforeach
                            </select>
                            <div class="form-text">{{ __('Fills in the server, port and encryption.') }}</div>
                        </div>
                        <div class="col-lg-6">
                            <label class="form-label fw-medium" for="es_host">{{ __('SMTP server') }} <span class="text-danger">*</span></label>
                            <input type="text" name="host" id="es_host" class="form-control" maxlength="191" value="{{ $settings['host'] }}" placeholder="smtp.office365.com">
                        </div>
                        <div class="col-lg-3">
                            <label class="form-label fw-medium" for="es_port">{{ __('Port') }} <span class="text-danger">*</span></label>
                            <input type="text" name="port" id="es_port" class="form-control integer" maxlength="5" value="{{ $settings['port'] }}">
                        </div>
                        <div class="col-lg-3">
                            <label class="form-label fw-medium" for="es_encryption">{{ __('Encryption') }}</label>
                            <select name="encryption" id="es_encryption" class="tom-select">
                                @foreach(\App\Services\Mail\CompanySmtp::ENCRYPTIONS as $k => $label)
                                    <option value="{{ $k }}" @selected($settings['encryption'] === $k)>{{ __($label) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-lg-6">
                            <label class="form-label fw-medium" for="es_username">{{ __('Username') }}</label>
                            <input type="text" name="username" id="es_username" class="form-control" maxlength="191" value="{{ $settings['username'] }}" autocomplete="off" placeholder="{{ __('Usually the full email address') }}">
                        </div>
                        <div class="col-lg-6">
                            <label class="form-label fw-medium" for="es_password">{{ __('Password') }}</label>
                            <input type="password" name="password" id="es_password" class="form-control" maxlength="500" autocomplete="new-password"
                                   placeholder="{{ filled($settings['password']) ? __('Saved. Leave empty to keep it.') : __('Password or app password') }}">
                            <div class="form-text">{{ __('Stored encrypted. Microsoft 365, Gmail and Zoho with two-step sign-in need an app password.') }}</div>
                        </div>
                        <div class="col-lg-6">
                            <label class="form-label fw-medium" for="es_from_address">{{ __('From email') }} <span class="text-danger">*</span></label>
                            <input type="email" name="from_address" id="es_from_address" class="form-control" maxlength="191" value="{{ $settings['from_address'] }}" placeholder="sales@yourcompany.com">
                            <div class="form-text">{{ __('The server must be allowed to send from this address.') }}</div>
                        </div>
                        <div class="col-lg-6">
                            <label class="form-label fw-medium" for="es_from_name">{{ __('From name') }}</label>
                            <input type="text" name="from_name" id="es_from_name" class="form-control" maxlength="100" value="{{ $settings['from_name'] }}" placeholder="{{ optional(authUserCompany())->name }}">
                        </div>
                    </div>

                    <div class="col-12 d-flex gap-2 mt-4">
                        <button type="submit" class="btn btn-primary" id="emailSendingSave"><i class="bi bi-save me-1"></i>{{ __('Save') }}</button>
                        <button type="button" class="btn btn-outline-secondary es-own-btn" id="emailSendingTest"><i class="bi bi-send me-1"></i>{{ __('Send test email to me') }}</button>
                    </div>
                </form>
            </div>
        </section>
    </main>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            initTomSelectForm($('#emailSendingForm'));
            const $f = $('#emailSendingForm');
            const showOwn = () => { const own = $('#es_mode').val() === 'own'; $('.es-own').toggle(own); $('.es-own-btn').toggle(own); };
            $('#es_mode').on('change', showOwn);
            showOwn();
            $('#es_preset').on('change', function () {
                const o = this.selectedOptions[0];
                if (!o || !o.value) return;
                $('#es_host').val(o.dataset.host);
                $('#es_port').val(o.dataset.port);
                document.getElementById('es_encryption').tomselect?.setValue(o.dataset.encryption);
            });
            const clearErrors = () => { $f.find('.is-invalid').removeClass('is-invalid'); $f.find('.invalid-feedback').remove(); };
            const showErrors = xhr => {
                const errors = (xhr.responseJSON || {}).errors || {};
                Object.entries(errors).forEach(([name, msgs]) => {
                    const $i = $f.find('[name="' + name + '"]').addClass('is-invalid');
                    $i.after('<div class="invalid-feedback d-block">' + $('<span>').text(msgs[0]).html() + '</div>');
                });
                toastr.error((xhr.responseJSON || {}).message || trans('Something went wrong.'));
            };
            const post = (url, $btn) => {
                clearErrors();
                $btn.prop('disabled', true);
                return $.post(GLOBAL_FN.buildUrl(url), $f.serialize()).fail(showErrors).always(() => $btn.prop('disabled', false));
            };
            $f.on('submit', function (e) {
                e.preventDefault();
                post('settings/email', $('#emailSendingSave')).done(res => { toastr.success(res.message); $('#es_password').val(''); });
            });
            $('#emailSendingTest').on('click', function () {
                post('settings/email/test', $(this)).done(res => toastr.success(res.message));
            });
        });
    </script>
</x-app-layout>
