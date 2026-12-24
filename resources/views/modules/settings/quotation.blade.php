@section('page-title', __('Quotation Settings'))
<x-app-layout>
    <main class="gmail-content bg-white d-flex">
        @include('includes.settings-navigation')
        <section class="flex-grow-1 px-4 d-flex flex-column">
            <div class="card border-0 shadow-sm rounded-3 p-4 mt-4" style="max-width: 1100px;">
                <h5 class="fw-semibold mb-1">{{ __('Quotation Settings') }}</h5>
                <p class="small text-muted mb-4">{{ __('How a quotation is printed and the letter text around the rates. {company} is replaced with your company name.') }}</p>
                <form id="quotationSettingsForm" class="row g-3" novalidate>
                    @csrf
                    <div class="col-lg-8">
                        <label class="form-label fw-medium" for="qs_print_style">{{ __('Print layout') }}</label>
                        <select name="print_style" id="qs_print_style" class="tom-select" required>
                            @foreach(\App\Services\Sales\QuotationSettings::PRINT_STYLES as $k => $label)
                                <option value="{{ $k }}" @selected($settings['print_style'] === $k)>{{ __($label) }}</option>
                            @endforeach
                        </select>
                        <div class="form-text">{{ __('Table shows each carrier option as its own table with qty, VAT, an option comparison and the grand total. Letter writes the rates as sentences, like a forwarder email.') }}</div>
                    </div>
                    <div class="col-lg-4">
                        <label class="form-label fw-medium" for="qs_bank_details">{{ __('Bank details on the print') }}</label>
                        <select name="bank_details" id="qs_bank_details" class="tom-select" required>
                            @foreach(\App\Services\Sales\QuotationSettings::BANK_DETAILS as $k => $label)
                                <option value="{{ $k }}" @selected($settings['bank_details'] === $k)>{{ __($label) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-lg-4">
                        <label class="form-label fw-medium" for="qs_greeting">{{ __('Greeting') }}</label>
                        <input type="text" name="greeting" id="qs_greeting" class="form-control" maxlength="100" value="{{ $settings['greeting'] }}">
                    </div>
                    <div class="col-lg-6">
                        <label class="form-label fw-medium" for="qs_opening">{{ __('Opening text') }}</label>
                        <textarea name="opening" id="qs_opening" class="form-control" rows="5" maxlength="2000" style="min-height: 120px;">{{ $settings['opening'] }}</textarea>
                    </div>
                    <div class="col-lg-6">
                        <label class="form-label fw-medium" for="qs_closing">{{ __('Closing text') }}</label>
                        <textarea name="closing" id="qs_closing" class="form-control" rows="5" maxlength="2000" style="min-height: 120px;">{{ $settings['closing'] }}</textarea>
                    </div>
                    <div class="col-lg-6">
                        <label class="form-label fw-medium" for="qs_opening_ar">{{ __('Opening text (Arabic)') }}</label>
                        <textarea name="opening_ar" id="qs_opening_ar" class="form-control" rows="3" maxlength="2000" dir="rtl" style="min-height: 80px;">{{ $settings['opening_ar'] }}</textarea>
                        <div class="form-text">{{ __('Optional. Printed under the English text.') }}</div>
                    </div>
                    <div class="col-lg-6">
                        <label class="form-label fw-medium" for="qs_closing_ar">{{ __('Closing text (Arabic)') }}</label>
                        <textarea name="closing_ar" id="qs_closing_ar" class="form-control" rows="3" maxlength="2000" dir="rtl" style="min-height: 80px;">{{ $settings['closing_ar'] }}</textarea>
                    </div>
                    <div class="col-lg-4">
                        <label class="form-label fw-medium" for="qs_sign_off">{{ __('Sign-off') }}</label>
                        <input type="text" name="sign_off" id="qs_sign_off" class="form-control" maxlength="100" value="{{ $settings['sign_off'] }}">
                        <div class="form-text">{{ __('Printed above the name, phone and email of the person who prepared the quotation.') }}</div>
                    </div>
                    <div class="col-12">
                        <button type="submit" class="btn btn-primary px-4" id="quotationSettingsSave">{{ __('Save') }}</button>
                    </div>
                </form>
            </div>
        </section>
    </main>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            initTomSelectForm($('#quotationSettingsForm'));
            $('#quotationSettingsForm').on('submit', function (e) {
                e.preventDefault();
                const $f = $(this);
                $f.find('.is-invalid').removeClass('is-invalid');
                $f.find('.invalid-feedback').remove();
                $('#quotationSettingsSave').prop('disabled', true);
                $.post(GLOBAL_FN.buildUrl('settings/quotation'), $f.serialize())
                    .done(res => toastr.success(res.message))
                    .fail(function (xhr) {
                        const errors = (xhr.responseJSON || {}).errors || {};
                        Object.entries(errors).forEach(([name, msgs]) => {
                            const $i = $f.find('[name="' + name + '"]').addClass('is-invalid');
                            $i.after('<div class="invalid-feedback d-block">' + $('<span>').text(msgs[0]).html() + '</div>');
                        });
                        toastr.error((xhr.responseJSON || {}).message || trans('Something went wrong.'));
                    })
                    .always(() => $('#quotationSettingsSave').prop('disabled', false));
            });
        });
    </script>
</x-app-layout>
