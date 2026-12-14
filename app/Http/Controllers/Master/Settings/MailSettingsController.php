<?php

namespace App\Http\Controllers\Master\Settings;

use App\Http\Controllers\Controller;
use App\Services\Mail\AutoMailDetector;
use App\Services\Mail\MailReaderFactory;
use App\Services\Mail\MailSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Settings › Auto Mail Detect: the company's mailbox and what may be read from it. */
class MailSettingsController extends Controller
{
    public function edit()
    {
        $companyId = (int) companyId();
        $settings = MailSettings::all($companyId);
        $active = MailSettings::provider($settings);

        $providers = [];
        foreach (MailSettings::PROVIDERS as $key => $label) {
            $providers[] = [
                'key' => $key,
                'label' => __($label),
                'hint' => __(MailSettings::HINTS[$key] ?? ''),
                'image' => asset('img/mail-providers/' . $key . '.svg'),
                'url' => route('settings.mail.provider', $key),
                'active' => $active === $key,
                'configured' => $active === $key && MailSettings::isConfigured($settings),
            ];
        }

        return view('modules.settings.mail', compact('providers'));
    }

    public function provider(string $provider)
    {
        $requested = strtolower(trim($provider));
        if (!isset(MailSettings::PROVIDERS[$requested]) || MailSettings::provider(['provider' => $requested]) !== $requested) {
            return redirect()->route('settings.mail');
        }

        $companyId = (int) companyId();
        $saved = MailSettings::all($companyId);
        $settings = $saved;
        if (MailSettings::provider($saved) !== $requested) {
            // A different provider starts from that provider's server defaults, not from the old provider's host.
            foreach (['imap_host', 'imap_port', 'imap_encryption', 'imap_username', 'oauth_token_url', 'oauth_scope'] as $key) {
                $settings[$key] = MailSettings::PRESETS[$requested][$key]
                    ?? ($key === 'imap_port' ? 993 : ($key === 'imap_encryption' ? 'ssl' : ''));
            }
        }
        $settings['provider'] = $requested;
        $settings = MailSettings::withProviderDefaults($settings);

        $form = $this->formData($settings, $companyId);
        if (MailSettings::provider($saved) !== $requested) {
            foreach (['imap_password', 'oauth_client_secret', 'oauth_refresh_token'] as $key) {
                $form['hasSecrets'][$key] = false;
            }
        }

        return view('modules.settings.mail-provider', array_merge($form, [
            'provider' => $requested,
            'providerLabel' => __(MailSettings::PROVIDERS[$requested]),
            'providerHint' => __(MailSettings::HINTS[$requested] ?? ''),
            'providerImage' => asset('img/mail-providers/' . $requested . '.svg'),
            'providerConfigured' => MailSettings::provider($saved) === $requested && MailSettings::isConfigured($saved),
        ]));
    }

    public function store(Request $request)
    {
        $companyId = (int) companyId();
        $current = MailSettings::all($companyId);
        $provider = MailSettings::provider(['provider' => $request->input('provider', $current['provider'])]);
        $authType = MailSettings::authType(['auth_type' => $request->input('auth_type', $current['auth_type'])]);
        $needsMail = $request->boolean('read_enquiry') || $request->boolean('read_supplier_invoice') || $request->boolean('read_carrier_rate') || $request->boolean('read_quotation_reply');
        $isOutlook = $provider === 'outlook';
        $isOauth = !$isOutlook && $authType === 'oauth';
        $providerChanged = $provider !== MailSettings::provider($current);
        $hasPresetHost = filled(MailSettings::PRESETS[$provider]['imap_host'] ?? null);

        $rules = [
            'provider' => ['required', Rule::in(array_keys(MailSettings::PROVIDERS))],
            'auth_type' => ['required', Rule::in(array_keys(MailSettings::AUTH_TYPES))],
            'mailbox' => [$needsMail ? 'required' : 'nullable', 'email', 'max:255'],
            'folder' => ['nullable', 'string', 'max:100'],
            'extra_mailboxes' => ['nullable', 'array', 'max:20'],
            'extra_mailboxes.*' => ['nullable', 'email', 'max:255'],
            'sender_filter' => ['nullable', 'string', 'max:1000'],
            'imap_host' => [$needsMail && !$isOutlook && !$hasPresetHost ? 'required' : 'nullable', 'string', 'max:255'],
            'imap_port' => ['nullable', 'integer', 'between:1,65535'],
            'imap_encryption' => ['nullable', Rule::in(array_keys(MailSettings::ENCRYPTIONS))],
            'imap_username' => ['nullable', 'string', 'max:255'],
            'imap_password' => [$needsMail && !$isOutlook && !$isOauth && ($providerChanged || blank($current['imap_password'] ?? null)) ? 'required' : 'nullable', 'string', 'max:500'],
            'imap_validate_cert' => ['nullable', 'boolean'],
            'tenant_id' => [$needsMail && $isOutlook ? 'required' : 'nullable', 'string', 'max:255'],
            'client_id' => [$needsMail && $isOutlook ? 'required' : 'nullable', 'string', 'max:255'],
            'client_secret' => [$needsMail && $isOutlook && blank($current['client_secret'] ?? null) ? 'required' : 'nullable', 'string', 'max:500'],
            'oauth_client_id' => [$needsMail && $isOauth ? 'required' : 'nullable', 'string', 'max:255'],
            'oauth_client_secret' => [$needsMail && $isOauth && ($providerChanged || blank($current['oauth_client_secret'] ?? null)) ? 'required' : 'nullable', 'string', 'max:500'],
            'oauth_refresh_token' => [$needsMail && $isOauth && ($providerChanged || blank($current['oauth_refresh_token'] ?? null)) ? 'required' : 'nullable', 'string', 'max:2000'],
            'oauth_token_url' => [$needsMail && $isOauth && $provider === 'imap' ? 'required' : 'nullable', 'string', 'max:500'],
            'oauth_scope' => ['nullable', 'string', 'max:500'],
            'default_activity_id' => [
                'nullable', 'integer',
                Rule::exists('logistic_activities', 'id')->where(fn ($q) => $q->where('company_id', $companyId)->orWhereNull('company_id')),
            ],
            'default_supplier_id' => [
                'nullable', 'integer',
                Rule::exists('suppliers', 'id')->where('company_id', $companyId),
            ],
        ];

        $data = $request->validate($rules, [], [
            'provider' => __('Mail provider'),
            'auth_type' => __('Authentication'),
            'mailbox' => __('Mailbox email'),
            'folder' => __('Folder'),
            'extra_mailboxes.*' => __('Mailbox email'),
            'sender_filter' => __('Read only emails from'),
            'imap_host' => __('IMAP host'),
            'imap_port' => __('IMAP port'),
            'imap_encryption' => __('IMAP encryption'),
            'imap_username' => __('IMAP username'),
            'imap_password' => __('IMAP password'),
            'tenant_id' => __('Tenant ID'),
            'client_id' => __('Client ID'),
            'client_secret' => __('Client secret'),
            'oauth_client_id' => __('OAuth client ID'),
            'oauth_client_secret' => __('OAuth client secret'),
            'oauth_refresh_token' => __('OAuth refresh token'),
            'oauth_token_url' => __('OAuth token URL'),
            'oauth_scope' => __('OAuth scope'),
            'default_activity_id' => __('Default department for auto enquiries'),
            'default_supplier_id' => __('Default supplier for auto supplier invoices'),
        ]);

        foreach (['client_secret', 'imap_password', 'oauth_client_secret', 'oauth_refresh_token'] as $secret) {
            if (blank($request->input($secret))) {
                unset($data[$secret]);
            }
        }

        $data['provider'] = $provider;
        $data['auth_type'] = $authType;
        $data['imap_encryption'] = isset(MailSettings::ENCRYPTIONS[(string) $request->input('imap_encryption')])
            ? (string) $request->input('imap_encryption')
            : 'ssl';
        $data['imap_port'] = $request->filled('imap_port') ? (int) $request->input('imap_port') : null;
        $data['imap_validate_cert'] = $request->boolean('imap_validate_cert') ? 'on' : 'off';
        $data['read_enquiry'] = $request->boolean('read_enquiry') ? 'on' : 'off';
        $data['read_supplier_invoice'] = $request->boolean('read_supplier_invoice') ? 'on' : 'off';
        $data['read_carrier_rate'] = $request->boolean('read_carrier_rate') ? 'on' : 'off';
        $data['read_quotation_reply'] = $request->boolean('read_quotation_reply') ? 'on' : 'off';
        $data['mark_as_read'] = $request->boolean('mark_as_read') ? 'on' : 'off';
        $data['ai_analyse'] = $request->boolean('ai_analyse') ? 'on' : 'off';
        $data['folder'] = trim((string) ($data['folder'] ?? '')) ?: 'inbox';
        $data['extra_mailboxes'] = $this->extraMailboxes($request, (string) ($data['mailbox'] ?? ''));
        $data['sender_filter'] = $this->senderList($request->input('sender_filter'));
        $data['default_activity_id'] = $request->filled('default_activity_id') ? (int) $request->input('default_activity_id') : null;
        $data['default_supplier_id'] = $request->filled('default_supplier_id') ? (int) $request->input('default_supplier_id') : null;

        if ($providerChanged) {
            foreach (['imap_host', 'imap_port', 'imap_encryption', 'imap_username', 'oauth_token_url', 'oauth_scope'] as $key) {
                if (!$request->filled($key)) {
                    $data[$key] = MailSettings::PRESETS[$provider][$key]
                        ?? ($key === 'imap_port' ? 993 : ($key === 'imap_encryption' ? 'ssl' : ''));
                }
            }
        }

        MailSettings::save($data, $companyId);

        return response()->json(['status' => 'success', 'message' => __('Auto Mail Detect settings saved')]);
    }

    public function test(Request $request, MailReaderFactory $readers)
    {
        $settings = $this->settingsFromRequest($request);
        $result = $readers->for($settings)->test($settings);

        return response()->json($result, $result['ok'] ? 200 : 422);
    }

    public function run(Request $request, AutoMailDetector $detector)
    {
        $result = $detector->runForCompany((int) companyId(), 25, $this->settingsFromRequest($request));
        $message = __('Read :n email(s): :e enquiry(ies), :s supplier invoice(s), :r carrier rate(s), :q quotation reply(ies), :i ignored.', [
            'n' => $result['messages'],
            'e' => $result['enquiries'],
            's' => $result['supplier_invoices'],
            'r' => $result['carrier_rates'] ?? 0,
            'q' => $result['quotation_replies'] ?? 0,
            'i' => $result['ignored'],
        ]);
        if (!empty($result['errors'])) {
            $message .= ' ' . implode(' ', $result['errors']);
        }

        return response()->json([
            'status' => empty($result['errors']) ? 'success' : 'warning',
            'message' => $message,
            'summary' => $result,
        ]);
    }

    /** The extra mailboxes of the form: valid, lower case, no repeats, never the main mailbox again. */
    private function extraMailboxes(Request $request, string $main): array
    {
        $main = strtolower(trim($main));

        return array_values(array_unique(array_filter(array_map(
            fn ($m) => strtolower(trim((string) $m)),
            (array) $request->input('extra_mailboxes', [])
        ), fn ($m) => $m !== '' && $m !== $main && filter_var($m, FILTER_VALIDATE_EMAIL))));
    }

    /** "name@x.com" / "@x.com" per line (or comma): the senders that may be read. */
    private function senderList(?string $text): array
    {
        $items = preg_split('/[\s,;]+/', strtolower((string) $text), -1, PREG_SPLIT_NO_EMPTY);

        return array_values(array_unique(array_filter($items, fn ($s) => (bool) preg_match('/^@?[a-z0-9._%+\-]*@?[a-z0-9.\-]+\.[a-z]{2,}$/', $s))));
    }

    private function formData(array $settings, int $companyId): array
    {
        // Secrets are never sent back to the browser; the form shows "saved" and keeps them when left empty.
        $hasSecrets = [
            'client_secret' => filled($settings['client_secret'] ?? null),
            'imap_password' => filled($settings['imap_password'] ?? null),
            'oauth_client_secret' => filled($settings['oauth_client_secret'] ?? null),
            'oauth_refresh_token' => filled($settings['oauth_refresh_token'] ?? null),
        ];
        foreach (array_keys($hasSecrets) as $key) {
            unset($settings[$key]);
        }

        $activities = DB::table('logistic_activities')
            ->where(fn ($q) => $q->where('company_id', $companyId)->orWhereNull('company_id'))
            ->whereNull('deleted_at')
            ->orderBy('name')
            ->get(['id', 'name', 'mode']);

        $suppliers = DB::table('suppliers')
            ->where('company_id', $companyId)
            ->whereNull('deleted_at')
            ->orderBy('name_en')
            ->get(['id', 'name_en', 'name_ar', 'email', 'currency']);

        $recent = DB::table('mail_messages')
            ->where('company_id', $companyId)
            ->orderByDesc('id')
            ->limit(15)
            ->get();

        return compact('settings', 'hasSecrets', 'activities', 'suppliers', 'recent');
    }

    /** The saved settings with the values currently in the form on top (Test / Read Mail Now use the form before it is saved). */
    private function settingsFromRequest(Request $request): array
    {
        $settings = MailSettings::all((int) companyId());
        $savedProvider = MailSettings::provider($settings);

        foreach (['provider', 'auth_type', 'mailbox', 'tenant_id', 'client_id', 'folder', 'imap_host', 'imap_encryption', 'imap_username', 'oauth_client_id', 'oauth_token_url', 'oauth_scope'] as $key) {
            if ($request->has($key)) {
                $settings[$key] = trim((string) $request->input($key));
            }
        }
        $providerChanged = MailSettings::provider($settings) !== $savedProvider;
        if ($providerChanged) {
            unset($settings['imap_password'], $settings['oauth_client_secret'], $settings['oauth_refresh_token']);
            foreach (['imap_host', 'imap_port', 'imap_encryption', 'imap_username', 'oauth_token_url', 'oauth_scope'] as $key) {
                if (!$request->filled($key)) {
                    $settings[$key] = MailSettings::PRESETS[$settings['provider']][$key]
                        ?? ($key === 'imap_port' ? 993 : ($key === 'imap_encryption' ? 'ssl' : ''));
                }
            }
        }
        if ($request->has('imap_port')) {
            $settings['imap_port'] = $request->filled('imap_port') ? (int) $request->input('imap_port') : null;
        }
        foreach (['client_secret', 'imap_password', 'oauth_client_secret', 'oauth_refresh_token'] as $key) {
            if (filled($request->input($key))) {
                $settings[$key] = (string) $request->input($key);
            }
        }
        if ($request->has('extra_mailboxes') || $request->has('mailbox')) {
            $settings['extra_mailboxes'] = $this->extraMailboxes($request, (string) ($settings['mailbox'] ?? ''));
        }
        if ($request->has('sender_filter')) {
            $settings['sender_filter'] = $this->senderList($request->input('sender_filter'));
        }
        if ($request->has('imap_validate_cert')) {
            $settings['imap_validate_cert'] = $request->boolean('imap_validate_cert') ? 'on' : 'off';
        }
        if ($request->has('read_enquiry')) {
            $settings['read_enquiry'] = $request->boolean('read_enquiry') ? 'on' : 'off';
        }
        if ($request->has('read_supplier_invoice')) {
            $settings['read_supplier_invoice'] = $request->boolean('read_supplier_invoice') ? 'on' : 'off';
        }
        if ($request->has('read_quotation_reply')) {
            $settings['read_quotation_reply'] = $request->boolean('read_quotation_reply') ? 'on' : 'off';
        }
        if ($request->has('read_carrier_rate')) {
            $settings['read_carrier_rate'] = $request->boolean('read_carrier_rate') ? 'on' : 'off';
        }
        if ($request->has('ai_analyse')) {
            $settings['ai_analyse'] = $request->boolean('ai_analyse') ? 'on' : 'off';
        }
        if ($request->has('mark_as_read')) {
            $settings['mark_as_read'] = $request->boolean('mark_as_read') ? 'on' : 'off';
        }
        if ($request->has('default_activity_id')) {
            $settings['default_activity_id'] = $request->filled('default_activity_id') ? (int) $request->input('default_activity_id') : null;
        }
        if ($request->has('default_supplier_id')) {
            $settings['default_supplier_id'] = $request->filled('default_supplier_id') ? (int) $request->input('default_supplier_id') : null;
        }

        return MailSettings::withProviderDefaults($settings);
    }
}
