@extends('admin.layouts.app')
@section('title', 'Settings')
@section('content')
    <div class="mb-4">
        <h4 class="fw-bold text-dark mb-1">Settings</h4>
        <p class="text-muted small mb-0">Platform-wide settings: application, mail, payment, social links, homepage popup, website chat, Slack alerts and maintenance mode.</p>
    </div>

    <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
        <div class="card-header bg-white border-0 py-3 px-4"><span class="fw-bold text-dark">General settings</span></div>
        <div class="card-body p-4 pt-2">
            <form action="{{ route('admin.settings.general.update') }}" method="POST" enctype="multipart/form-data">
                @csrf
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="sAppName">Application name</label>
                        <input type="text" id="sAppName" name="app_name" maxlength="255" class="form-control" value="{{ old('app_name', $settings['app_name'] ?? config('app.name')) }}" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="sAppUrl">Application URL</label>
                        <input type="url" id="sAppUrl" name="app_url" maxlength="255" class="form-control" value="{{ old('app_url', $settings['app_url'] ?? config('app.url')) }}">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="sAdminEmail">Admin email</label>
                        <input type="email" id="sAdminEmail" name="admin_email" maxlength="255" class="form-control" value="{{ old('admin_email', $settings['admin_email'] ?? '') }}" placeholder="support@flikma.com">
                        <div class="form-text">Website contact-form messages are emailed here (support@flikma.com when empty).</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="sDesc">App description</label>
                        <input type="text" id="sDesc" name="app_description" maxlength="500" class="form-control" value="{{ old('app_description', $settings['app_description'] ?? '') }}">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="sLogo">Logo</label>
                        <input type="file" id="sLogo" name="logo" class="form-control" accept="image/png,image/jpeg">
                        @if(!empty($settings['logo']))<img src="{{ asset('storage/' . $settings['logo']) }}" alt="Current logo" class="mt-2" style="height: 32px;">@endif
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="sFavicon">Favicon</label>
                        <input type="file" id="sFavicon" name="favicon" class="form-control" accept="image/png,image/x-icon">
                        @if(!empty($settings['favicon']))<img src="{{ asset('storage/' . $settings['favicon']) }}" alt="Current favicon" class="mt-2" style="height: 24px;">@endif
                    </div>
                </div>
                <div class="mt-4"><button type="submit" class="btn btn-primary">Save general settings</button></div>
            </form>
        </div>
    </div>

    <div class="card border-0 shadow-sm rounded-4 overflow-hidden mt-4">
        <div class="card-header bg-white border-0 py-3 px-4">
            <span class="fw-bold text-dark">SMTP settings</span>
            <div class="small text-muted">Kept for reference. Emails are still sent with the MAIL_* values in <code>.env</code> (check them with <code>php artisan mail:check</code>).</div>
        </div>
        <div class="card-body p-4 pt-2">
            <form action="{{ route('admin.settings.smtp.update') }}" method="POST">@csrf
                <div class="row g-3">
                    <div class="col-md-4"><label class="form-label" for="mMailer">Mail driver</label><input type="text" id="mMailer" name="mail_mailer" maxlength="50" class="form-control" value="{{ $smtp['mail_mailer'] ?? 'smtp' }}" required></div>
                    <div class="col-md-4"><label class="form-label" for="mHost">Host</label><input type="text" id="mHost" name="mail_host" maxlength="255" class="form-control" value="{{ $smtp['mail_host'] ?? '' }}" required></div>
                    <div class="col-md-4"><label class="form-label" for="mPort">Port</label><input type="text" inputmode="numeric" id="mPort" name="mail_port" maxlength="5" class="form-control integer" value="{{ $smtp['mail_port'] ?? '587' }}" required></div>
                    <div class="col-md-4"><label class="form-label" for="mUser">Username</label><input type="text" id="mUser" name="mail_username" maxlength="255" class="form-control" value="{{ $smtp['mail_username'] ?? '' }}" autocomplete="off"></div>
                    <div class="col-md-4"><label class="form-label" for="mPass">Password</label><input type="password" id="mPass" name="mail_password" maxlength="255" class="form-control" autocomplete="new-password" placeholder="{{ !empty($smtp['mail_password']) ? '•••••••• (saved — leave empty to keep)' : '' }}"></div>
                    <div class="col-md-4"><label class="form-label" for="mEnc">Encryption</label><input type="text" id="mEnc" name="mail_encryption" maxlength="20" class="form-control" value="{{ $smtp['mail_encryption'] ?? 'tls' }}"></div>
                    <div class="col-md-6"><label class="form-label" for="mFrom">From address</label><input type="email" id="mFrom" name="mail_from_address" maxlength="255" class="form-control" value="{{ $smtp['mail_from_address'] ?? '' }}"></div>
                    <div class="col-md-6"><label class="form-label" for="mFromName">From name</label><input type="text" id="mFromName" name="mail_from_name" maxlength="255" class="form-control" value="{{ $smtp['mail_from_name'] ?? '' }}"></div>
                </div>
                <div class="mt-4"><button type="submit" class="btn btn-primary">Save SMTP settings</button></div>
            </form>
        </div>
    </div>

    <div class="card border-0 shadow-sm rounded-4 overflow-hidden mt-4">
        <div class="card-header bg-white border-0 py-3 px-4">
            <span class="fw-bold text-dark">Payment gateway</span>
            <div class="small text-muted">Stored for when online payment is connected; secrets are kept encrypted.</div>
        </div>
        <div class="card-body p-4 pt-2">
            <form action="{{ route('admin.settings.payment.update') }}" method="POST">@csrf
                <div class="row g-3">
                    <div class="col-md-6"><label class="form-label" for="pGateway">Default gateway</label>
                        <select id="pGateway" name="payment_gateway" class="form-select">
                            @foreach(['manual' => 'Manual / offline', 'stripe' => 'Stripe', 'paypal' => 'PayPal'] as $k => $l)
                                <option value="{{ $k }}" @selected(($payment['payment_gateway'] ?? 'manual') === $k)>{{ $l }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-6"><label class="form-label" for="pStripeKey">Stripe key</label><input type="text" id="pStripeKey" name="stripe_key" maxlength="255" class="form-control" value="{{ $payment['stripe_key'] ?? '' }}" autocomplete="off"></div>
                    <div class="col-md-6"><label class="form-label" for="pStripeSecret">Stripe secret</label><input type="password" id="pStripeSecret" name="stripe_secret" maxlength="255" class="form-control" autocomplete="new-password" placeholder="{{ !empty($payment['stripe_secret']) ? '•••••••• (saved — leave empty to keep)' : '' }}"></div>
                    <div class="col-md-6"><label class="form-label" for="pPaypalId">PayPal client ID</label><input type="text" id="pPaypalId" name="paypal_client_id" maxlength="255" class="form-control" value="{{ $payment['paypal_client_id'] ?? '' }}" autocomplete="off"></div>
                    <div class="col-md-6"><label class="form-label" for="pPaypalSecret">PayPal secret</label><input type="password" id="pPaypalSecret" name="paypal_secret" maxlength="255" class="form-control" autocomplete="new-password" placeholder="{{ !empty($payment['paypal_secret']) ? '•••••••• (saved — leave empty to keep)' : '' }}"></div>
                </div>
                <div class="mt-4"><button type="submit" class="btn btn-primary">Save payment settings</button></div>
            </form>
        </div>
    </div>

    <div class="card border-0 shadow-sm rounded-4 overflow-hidden mt-4">
        <div class="card-header bg-white border-0 py-3 px-4"><span class="fw-bold text-dark">Social media links</span></div>
        <div class="card-body p-4 pt-2">
            <form action="{{ route('admin.settings.social.update') }}" method="POST">@csrf
                <div class="row g-3">
                    @foreach(['facebook' => 'Facebook', 'twitter' => 'Twitter / X', 'linkedin' => 'LinkedIn', 'instagram' => 'Instagram', 'youtube' => 'YouTube'] as $k => $l)
                        <div class="col-md-4"><label class="form-label" for="so{{ $k }}">{{ $l }}</label><input type="url" id="so{{ $k }}" name="{{ $k }}" maxlength="255" class="form-control" value="{{ $social[$k] ?? '' }}" placeholder="https://"></div>
                    @endforeach
                </div>
                <div class="mt-4"><button type="submit" class="btn btn-primary">Save social links</button></div>
            </form>
        </div>
    </div>

<div class="card border-0 shadow-sm rounded-4 overflow-hidden mt-4" id="home-popup">
    <div class="card-header bg-white border-0 py-3 px-4 d-flex align-items-start justify-content-between gap-3">
        <div>
            <span class="fw-bold text-dark">Homepage popup</span>
            <div class="small text-muted">Shown once per visit on the website home page — an offer plus a chat button.</div>
        </div>
    </div>
    <div class="card-body p-4 pt-2">
        <form action="{{ route('admin.settings.popup.update') }}" method="POST" id="popupForm">@csrf
            <div class="row g-4">
                <div class="col-lg-7">
                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" role="switch" id="popupEnabled" name="popup_enabled" value="1" @checked(old('popup_enabled', $popup['enabled']))>
                        <label class="form-check-label fw-semibold" for="popupEnabled">Show the popup on the home page</label>
                    </div>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label">Badge</label>
                            <input type="text" name="popup_badge" maxlength="40" class="form-control @error('popup_badge') is-invalid @enderror" value="{{ old('popup_badge', $popup['badge']) }}" data-pv="badge">
                        </div>
                        <div class="col-md-8">
                            <label class="form-label">Title <span class="text-danger">*</span></label>
                            <input type="text" name="popup_title" maxlength="120" class="form-control @error('popup_title') is-invalid @enderror" value="{{ old('popup_title', $popup['title']) }}" data-pv="title" required>
                            @error('popup_title')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-12">
                            <label class="form-label">Message <span class="text-danger">*</span></label>
                            <textarea name="popup_message" rows="2" maxlength="400" class="form-control @error('popup_message') is-invalid @enderror" data-pv="message" required>{{ old('popup_message', $popup['message']) }}</textarea>
                            @error('popup_message')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            <div class="form-text">Keep any offer in line with the pricing page.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Button text</label>
                            <input type="text" name="popup_cta_label" maxlength="40" class="form-control" value="{{ old('popup_cta_label', $popup['cta_label']) }}" data-pv="cta">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Button link</label>
                            <input type="text" name="popup_cta_url" maxlength="255" class="form-control @error('popup_cta_url') is-invalid @enderror" value="{{ old('popup_cta_url', $popup['cta_url']) }}" placeholder="/pricing">
                            @error('popup_cta_url')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Chat button text</label>
                            <input type="text" name="popup_chat_label" maxlength="60" class="form-control" value="{{ old('popup_chat_label', $popup['chat_label']) }}" data-pv="chat">
                            <div class="form-check mt-2">
                                <input class="form-check-input" type="checkbox" id="popupShowChat" name="popup_show_chat" value="1" @checked(old('popup_show_chat', $popup['show_chat']))>
                                <label class="form-check-label small" for="popupShowChat">Show chat button (opens Crisp and says "Hi")</label>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Show after (seconds)</label>
                            <input type="text" inputmode="numeric" maxlength="3" name="popup_delay" class="form-control integer" value="{{ old('popup_delay', $popup['delay']) }}" required>
                        </div>
                    </div>
                </div>
                <div class="col-lg-5">
                    <div class="small fw-semibold text-secondary mb-2">Preview</div>
                    <div class="pp-preview">
                        <span class="pp-badge" data-pv-out="badge"></span>
                        <div class="pp-title" data-pv-out="title"></div>
                        <div class="pp-msg" data-pv-out="message"></div>
                        <div class="pp-btn pp-btn-chat" data-pv-chat><i class="bi bi-chat-dots-fill"></i> <span data-pv-out="chat"></span></div>
                        <div class="pp-btn pp-btn-main" data-pv-out="cta"></div>
                    </div>
                </div>
            </div>
            <div class="mt-4"><button type="submit" class="btn btn-primary">Save popup</button></div>
        </form>
    </div>
</div>

<div class="card border-0 shadow-sm rounded-4 overflow-hidden mt-4" id="website-chat">
    <div class="card-header bg-white border-0 py-3 px-4">
        <span class="fw-bold text-dark">Website chat</span>
        <div class="small text-muted">The live-chat bubble on the right side of the public website and documentation.</div>
    </div>
    <div class="card-body p-4 pt-2">
        <form action="{{ route('admin.settings.chat.update') }}" method="POST" id="chatForm">@csrf
            <div class="row g-3 mb-3">
                @foreach(\App\Models\Admin\Setting::CHAT_PROVIDERS as $key => $label)
                    <div class="col-md-6 col-xl-3">
                        <label class="chat-opt">
                            <input type="radio" name="website_chat_provider" value="{{ $key }}" @checked(old('website_chat_provider', $chat['provider']) === $key)>
                            <span class="chat-opt-icon"><i class="bi {{ ['collectchat' => 'bi-robot', 'crisp' => 'bi-person-vcard', 'crisp_direct' => 'bi-chat-dots', 'none' => 'bi-slash-circle'][$key] }}"></i></span>
                            <span>
                                <span class="d-block fw-semibold text-dark">{{ $label }}</span>
                                <span class="d-block small text-muted">{{ ['collectchat' => 'Chatbot with lead capture', 'crisp' => 'Asks name & email, then opens Crisp', 'crisp_direct' => 'Crisp opens straight away; opens by itself when you reply', 'none' => 'Hide the chat bubble'][$key] }}</span>
                            </span>
                        </label>
                    </div>
                @endforeach
            </div>
            <div class="row g-3">
                <div class="col-md-6" data-chat-field="collectchat">
                    <label class="form-label">Collect.chat bot ID</label>
                    <input type="text" name="collectchat_id" class="form-control font-monospace @error('collectchat_id') is-invalid @enderror" value="{{ old('collectchat_id', $chat['collectchat_id']) }}">
                    @error('collectchat_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <div class="form-text">The <code>CollectId</code> value from Collect.chat's install code.</div>
                </div>
                <div class="col-md-6" data-chat-field="crisp">
                    <label class="form-label">Crisp website ID</label>
                    <input type="text" name="crisp_website_id" class="form-control font-monospace @error('crisp_website_id') is-invalid @enderror" value="{{ old('crisp_website_id', $chat['crisp_website_id']) }}">
                    @error('crisp_website_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <div class="form-text">Crisp → Settings → Website settings → Setup &amp; integrations.</div>
                </div>
            </div>
            <div class="mt-4"><button type="submit" class="btn btn-primary">Save chat setting</button></div>
        </form>
    </div>
</div>

<div class="card border-0 shadow-sm rounded-4 overflow-hidden mt-4" id="flikmachat">
    <div class="card-header bg-white border-0 py-3 px-4">
        <span class="fw-bold text-dark">FlikmaChat: Alerts check</span>
        <div class="small text-muted">A testing screen in the phone app that shows why lock-screen alerts may not arrive (server keys, alert checker, this phone). Only the users listed here see it, under Settings and in the Inbox.</div>
    </div>
    <div class="card-body p-4 pt-2">
        @forelse ($chatCheckUsers as $u)
            <div class="d-flex align-items-center justify-content-between gap-3 py-2 border-bottom">
                <div><span class="fw-semibold">{{ $u->name }}</span> <span class="text-secondary small">{{ $u->email }}@if ($u->company) &middot; {{ $u->company }}@endif</span></div>
                <form action="{{ route('admin.settings.flikmachat.alert-check.remove', $u->id) }}" method="POST">@csrf @method('DELETE')
                    <button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Hide Alerts check for {{ $u->name }}"><i class="bi bi-x-lg"></i> Remove</button>
                </form>
            </div>
        @empty
            <p class="text-secondary small mb-2">Nobody sees Alerts check yet.</p>
        @endforelse
        <form action="{{ route('admin.settings.flikmachat.alert-check.add') }}" method="POST" class="row g-2 align-items-end mt-2">@csrf
            <div class="col-md-6">
                <label class="form-label small fw-semibold" for="fc-check-email">Add user by email</label>
                <input type="email" class="form-control @error('email') is-invalid @enderror" id="fc-check-email" name="email" value="{{ old('email') }}" maxlength="191" placeholder="name@company.com" required>
                @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-3"><button type="submit" class="btn btn-primary"><i class="bi bi-plus-lg"></i> Show Alerts check</button></div>
        </form>
    </div>
</div>

<div class="card border-0 shadow-sm rounded-4 overflow-hidden mt-4" id="slack-alerts">
    <div class="card-header bg-white border-0 py-3 px-4">
        <span class="fw-bold text-dark">Slack alerts</span>
        <div class="small text-muted">Get a Slack message for server errors, new registrations and new enquiries. Use a different channel for each: in Slack create an Incoming Webhook (api.slack.com/apps → Incoming Webhooks) and paste its URL.</div>
    </div>
    <div class="card-body p-4 pt-2">
        <form action="{{ route('admin.settings.alerts.update') }}" method="POST">@csrf
            @foreach(\App\Services\SlackAlert::CHANNELS as $ch => [$label, $hint])
                <div class="row g-2 align-items-center mb-3 pb-3 border-bottom">
                    <div class="col-lg-3">
                        <div class="fw-semibold text-dark">{{ $label }}</div>
                        <div class="small text-muted">{{ $hint }}</div>
                    </div>
                    <div class="col-lg-6">
                        <input type="password" name="alert_{{ $ch }}_webhook" autocomplete="off" class="form-control font-monospace @error("alert_{$ch}_webhook") is-invalid @enderror" placeholder="https://hooks.slack.com/services/…" value="{{ old("alert_{$ch}_webhook", $alerts[$ch]['webhook'] ?? '') }}">
                        @error("alert_{$ch}_webhook")<div class="invalid-feedback">{{ $message }}</div>@enderror
                        @php($live = \App\Services\SlackAlert::enabled($ch))
                        @php($last = \App\Services\SlackAlert::last($ch))
                        <div class="small mt-1 {{ $live ? 'text-success' : 'text-danger' }}">
                            {{ $live ? 'Active — real alerts are being sent.' : 'NOT active — switch is off or the URL is not saved. Real alerts are not sent (Send test still works).' }}
                            @if($last)<span class="text-muted"> · Last Slack result: {{ $last['at'] }} — {{ $last['ok'] ? 'accepted' : 'failed: ' . $last['why'] }}</span>@endif
                        </div>
                    </div>
                    <div class="col-lg-3 d-flex align-items-center gap-3">
                        <div class="form-check form-switch m-0">
                            <input class="form-check-input" type="checkbox" role="switch" id="alert_{{ $ch }}_on" name="alert_{{ $ch }}_enabled" value="1" @checked(old("alert_{$ch}_enabled", $alerts[$ch]['enabled'] ?? false))>
                            <label class="form-check-label" for="alert_{{ $ch }}_on">On</label>
                        </div>
                        <button type="submit" class="btn btn-sm btn-outline-secondary" formaction="{{ route('admin.settings.alerts.test', $ch) }}" formnovalidate title="Sends a test message with the saved URL">Send test</button>
                    </div>
                </div>
            @endforeach
            @php($mon = $alerts['_monitor'] ?? \App\Services\SlackAlert::MONITOR_DEFAULTS)
            <div class="row g-2 align-items-center mb-3 pb-3 border-bottom">
                <div class="col-lg-3">
                    <div class="fw-semibold text-dark">Server health</div>
                    <div class="small text-muted">Site down, database down, high CPU / memory, low disk. Sent to the <em>Server errors</em> channel, checked every 5 minutes.</div>
                </div>
                <div class="col-lg-6">
                    <div class="row g-2">
                        <div class="col-4"><label class="form-label small mb-0">CPU above %</label><input type="text" inputmode="numeric" min="50" max="100" name="alert_monitor_cpu" class="form-control form-control-sm integer" value="{{ old('alert_monitor_cpu', $mon['cpu']) }}"></div>
                        <div class="col-4"><label class="form-label small mb-0">Memory above %</label><input type="text" inputmode="numeric" min="50" max="100" name="alert_monitor_memory" class="form-control form-control-sm integer" value="{{ old('alert_monitor_memory', $mon['memory']) }}"></div>
                        <div class="col-4"><label class="form-label small mb-0">Disk free below %</label><input type="text" inputmode="numeric" min="1" max="50" name="alert_monitor_disk" class="form-control form-control-sm integer" value="{{ old('alert_monitor_disk', $mon['disk']) }}"></div>
                    </div>
                </div>
                <div class="col-lg-3 d-flex align-items-center gap-3">
                    <div class="form-check form-switch m-0">
                        <input class="form-check-input" type="checkbox" role="switch" id="alert_monitor_on" name="alert_monitor_enabled" value="1" @checked(old('alert_monitor_enabled', $mon['enabled']))>
                        <label class="form-check-label" for="alert_monitor_on">On</label>
                    </div>
                    <button type="submit" class="btn btn-sm btn-outline-secondary" formaction="{{ route('admin.settings.alerts.health') }}" formnovalidate title="Reads the current values and shows them here; sends nothing">Check now</button>
                </div>
            </div>
            @php($slow = $alerts['_slow'] ?? \App\Services\SlackAlert::SLOW_DEFAULTS)
            <div class="row g-2 align-items-center mb-3 pb-3 border-bottom">
                <div class="col-lg-3">
                    <div class="fw-semibold text-dark">Slow limits</div>
                    <div class="small text-muted">Sent to the <em>Slow queries</em> channel with the slowest queries, the code line that ran each and repeated (N+1) queries. Also filed in <a href="{{ route('admin.error-logs.index', ['kind' => 'slow']) }}">Error Log</a>.</div>
                </div>
                <div class="col-lg-6">
                    <div class="row g-2">
                        <div class="col-6"><label class="form-label small mb-0" for="alert_slow_query_ms">One query slower than (ms)</label><input type="text" inputmode="numeric" id="alert_slow_query_ms" name="alert_slow_query_ms" class="form-control form-control-sm integer @error('alert_slow_query_ms') is-invalid @enderror" value="{{ old('alert_slow_query_ms', $slow['query_ms']) }}">@error('alert_slow_query_ms')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                        <div class="col-6"><label class="form-label small mb-0" for="alert_slow_page_ms">Page / request slower than (ms)</label><input type="text" inputmode="numeric" id="alert_slow_page_ms" name="alert_slow_page_ms" class="form-control form-control-sm integer @error('alert_slow_page_ms') is-invalid @enderror" value="{{ old('alert_slow_page_ms', $slow['page_ms']) }}">@error('alert_slow_page_ms')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    </div>
                </div>
                <div class="col-lg-3 small text-muted">Same page or query is sent once per 10 minutes; every time still counts in Error Log.</div>
            </div>
            @php($dec = \App\Services\SlackAlert::lastDecision())
            <div class="alert alert-light border small d-flex flex-wrap align-items-center gap-2 mb-3">
                <div class="flex-grow-1">
                    <strong>Last error seen by the alert system:</strong>
                    @if($dec) {{ $dec['at'] }} — <code>{{ $dec['what'] }}</code> → {{ $dec['decision'] }}
                    @else none yet. If your server has shown a 500 error and this still says "none", the error hook is not active on this server — upload <code>bootstrap/app.php</code> and run <code>php artisan optimize:clear</code>.
                    @endif
                </div>
                <button type="submit" class="btn btn-sm btn-outline-danger" formaction="{{ route('admin.settings.alerts.test-error') }}" formnovalidate title="Raises a harmless test error through the real error path and shows what happened to it">Raise a test error</button>
            </div>
            <div class="small text-muted mb-3">Errors are sent once every 10 minutes per problem, and not-found pages, validation and login errors are skipped. Save first, then press "Send test". A database backup runs daily at 02:30 (Riyadh) and keeps the last 14. If the whole server is down nothing can alert from inside it — also point a free uptime monitor (UptimeRobot, Better Stack) at <code>{{ url('/up') }}</code>.</div>
            <button type="submit" class="btn btn-primary">Save Slack alerts</button>
        </form>
    </div>
</div>

<div class="card border-0 shadow-sm rounded-4 overflow-hidden mt-4">
    <div class="card-header bg-white border-0 py-3 px-4"><span class="fw-bold text-dark">Maintenance Mode</span></div>
    <div class="card-body p-4">
        <form action="{{ route('admin.settings.maintenance.toggle') }}" method="POST">@csrf
            @if ($maintenance['switched_on'])
                <p class="mb-2">Current status:
                    <span class="badge rounded-pill {{ $maintenance['active'] ? 'bg-danger-subtle text-danger' : 'bg-success-subtle text-success' }} px-2 py-1">{{ $maintenance['active'] ? 'Enabled - signed-in users see the countdown' : 'Ended automatically' }}</span>
                </p>
                @if ($maintenance['until'])
                    <p class="mb-2 small">Scheduled end: <strong>{{ \Illuminate\Support\Carbon::createFromTimestamp($maintenance['until'], \App\Models\Admin\Setting::MAINTENANCE_TZ)->format('d M Y, H:i') }}</strong> (Riyadh time)
                        @if ($maintenance['active'])
                            &middot; remaining <strong id="mt-remaining" data-until="{{ $maintenance['until'] }}">--</strong>
                        @else
                            &middot; the site is open again. Press the button to clear this setting.
                        @endif
                    </p>
                @else
                    <p class="mb-2 small text-secondary">No end time set: stays on until you disable it.</p>
                @endif
                @if ($maintenance['message'])<p class="mb-2 small text-secondary">Message shown: {{ $maintenance['message'] }}</p>@endif
                <button type="submit" class="btn btn-success">Disable Maintenance</button>
            @else
                <p class="mb-3">Current status: <span class="badge rounded-pill bg-success-subtle text-success px-2 py-1">Disabled</span></p>
                <div class="row g-3 mb-3">
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold" for="mt-duration">Duration (minutes)</label>
                        <input type="text" inputmode="numeric" maxlength="5" class="form-control integer" id="mt-duration" name="duration_minutes" value="{{ old('duration_minutes') }}" placeholder="e.g. 60">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold" for="mt-ends">or end date &amp; time (Riyadh)</label>
                        <input type="datetime-local" class="form-control" id="mt-ends" name="ends_at" value="{{ old('ends_at') }}">
                    </div>
                    <div class="col-md-5">
                        <label class="form-label small fw-semibold" for="mt-message">Message for users (optional)</label>
                        <input type="text" class="form-control" id="mt-message" name="message" maxlength="300" value="{{ old('message') }}" placeholder="We are upgrading our servers.">
                    </div>
                </div>
                <p class="small text-secondary">Leave both time fields empty to keep maintenance on until you disable it. With an end time, signed-in users see a live countdown and the app reopens automatically. The public website, the login page and this admin panel keep running.</p>
                <button type="submit" class="btn btn-warning">Enable Maintenance</button>
            @endif
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var el = document.getElementById('mt-remaining');
    if (!el) return;
    var until = parseInt(el.getAttribute('data-until'), 10) * 1000;
    function tick() {
        var left = Math.max(0, Math.floor((until - Date.now()) / 1000));
        var d = Math.floor(left / 86400), h = Math.floor(left % 86400 / 3600), m = Math.floor(left % 3600 / 60), sec = left % 60;
        el.textContent = (d ? d + 'd ' : '') + h + 'h ' + m + 'm ' + sec + 's';
        if (left > 0) setTimeout(tick, 1000);
    }
    tick();
})();
</script>
@endpush

@push('styles')
<style>
    .chat-opt { display: flex; align-items: center; gap: 12px; border: 1.5px solid #e5e7eb; border-radius: 12px; padding: 12px 14px; cursor: pointer; height: 100%; margin: 0; transition: border-color .12s, background .12s; }
    .chat-opt:hover { border-color: #c7d2fe; }
    .chat-opt input { position: absolute; opacity: 0; pointer-events: none; }
    .chat-opt:has(input:checked) { border-color: #4f46e5; background: #f5f7ff; box-shadow: 0 0 0 3px rgba(79,70,229,.12); }
    .pp-preview { border: 1px solid #e5e7eb; border-radius: 16px; padding: 22px; background: linear-gradient(160deg, #ecfdf5 0%, #fff 55%); text-align: center; }
    .pp-badge { display: inline-block; font-size: .7rem; font-weight: 700; text-transform: uppercase; letter-spacing: .06em; color: #047857; background: #d1fae5; border-radius: 999px; padding: 3px 10px; }
    .pp-badge:empty { display: none; }
    .pp-title { font-weight: 800; font-size: 1.15rem; color: #0a0f1e; margin: 10px 0 6px; }
    .pp-msg { font-size: .85rem; color: #4a5578; margin-bottom: 14px; }
    .pp-btn { border-radius: 10px; padding: 9px; font-size: .85rem; font-weight: 600; margin-top: 8px; }
    .pp-btn:empty { display: none; }
    .pp-btn-main { background: #fff; color: #00a863; border: 1.5px solid #00c97b; }
    .pp-btn-chat { background: linear-gradient(135deg, #1972f5 0%, #4f46e5 100%); color: #fff; box-shadow: 0 8px 20px rgba(25,114,245,.35); padding: 11px; }
    .chat-opt-icon { width: 38px; height: 38px; border-radius: 10px; background: #eef2ff; color: #4f46e5; display: flex; align-items: center; justify-content: center; font-size: 1.15rem; flex: 0 0 38px; }
</style>
@endpush

@push('scripts')
<script>
    (function () {
        // only show the ID box for the chosen provider
        const form = document.getElementById('chatForm');
        const sync = () => {
            const v = form.querySelector('input[name=website_chat_provider]:checked')?.value;
            const field = v === 'crisp_direct' ? 'crisp' : v;      // both Crisp options use the same website ID
            form.querySelectorAll('[data-chat-field]').forEach(el => { el.hidden = el.dataset.chatField !== field; });
        };
        form.addEventListener('change', sync);
        sync();
    })();
    (function () {
        // live preview of the homepage popup
        const form = document.getElementById('popupForm');
        const sync = () => {
            form.querySelectorAll('[data-pv]').forEach(el => {
                const out = form.querySelector('[data-pv-out="' + el.dataset.pv + '"]');
                if (out) out.textContent = el.value;
            });
            form.querySelector('[data-pv-chat]').hidden = ! document.getElementById('popupShowChat').checked;
        };
        form.addEventListener('input', sync);
        form.addEventListener('change', sync);
        sync();
    })();
</script>
@endpush

