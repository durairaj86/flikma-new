<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin\ActivityLog;
use App\Models\Admin\Setting;
use Illuminate\Http\Request;

/**
 * Platform settings (same sections as fatoora). "Admin email" is used: website contact-form messages go there.
 * SMTP, payment and social values are stored for reference; sending still uses the MAIL_* values in .env.
 */
class SettingController extends Controller
{
    public function index()
    {
        return view('admin.settings.index', [
            'settings' => Setting::getGroup('general'),
            'smtp' => Setting::getGroup('smtp'),
            'payment' => Setting::getGroup('payment'),
            'social' => Setting::getGroup('social'),
            'alerts' => \App\Services\SlackAlert::settings(),
            'maintenance' => Setting::maintenance(),
            'chat' => Setting::websiteChat(),
            'popup' => Setting::homePopup(),
            // every company (the User model's company scope would show only the admin's own)
            'chatCheckUsers' => \Illuminate\Support\Facades\DB::table('users')->whereIn('users.id', Setting::flikmachatAlertCheckUsers() ?: [0])
                ->leftJoin('companies', 'companies.id', '=', 'users.company_id')->orderBy('users.name')
                ->get(['users.id', 'users.name', 'users.email', 'companies.name as company']),
        ]);
    }

    public function updateGeneral(Request $request)
    {
        $request->validate([
            'app_name' => 'required|string|max:255',
            'app_url' => 'nullable|url|max:255',
            'admin_email' => 'nullable|email|max:255',
            'app_description' => 'nullable|string|max:500',
            'logo' => 'nullable|image|mimes:png,jpg,jpeg|max:2048',
            'favicon' => 'nullable|mimes:png,ico|max:1024',
        ]);
        foreach ($request->only(['app_name', 'app_url', 'admin_email', 'app_description']) as $key => $value) {
            Setting::set($key, $value, 'general');
        }
        foreach (['logo', 'favicon'] as $file) {
            if ($request->hasFile($file)) {
                Setting::set($file, $request->file($file)->store('settings', 'public'), 'general');
            }
        }
        ActivityLog::log('updated', 'settings', null, 'Updated general settings');

        return back()->with('success', 'General settings saved.');
    }

    public function updateSmtp(Request $request)
    {
        $keys = ['mail_mailer', 'mail_host', 'mail_port', 'mail_username', 'mail_password', 'mail_encryption', 'mail_from_address', 'mail_from_name'];
        $request->validate([
            'mail_mailer' => 'required|string|max:50',
            'mail_host' => 'required|string|max:255',
            'mail_port' => 'required|integer|min:1|max:65535',
            'mail_username' => 'nullable|string|max:255',
            'mail_password' => 'nullable|string|max:255',
            'mail_encryption' => 'nullable|string|max:20',
            'mail_from_address' => 'nullable|email|max:255',
            'mail_from_name' => 'nullable|string|max:255',
        ]);
        foreach ($request->only($keys) as $key => $value) {
            // an empty password box keeps the saved one
            if ($key === 'mail_password' && blank($value)) continue;
            Setting::set($key, $value, 'smtp');
        }
        ActivityLog::log('updated', 'settings', null, 'Updated SMTP settings');

        return back()->with('success', 'SMTP settings saved.');
    }

    public function updatePayment(Request $request)
    {
        $request->validate([
            'payment_gateway' => 'required|in:stripe,paypal,manual',
            'stripe_key' => 'nullable|string|max:255',
            'stripe_secret' => 'nullable|string|max:255',
            'paypal_client_id' => 'nullable|string|max:255',
            'paypal_secret' => 'nullable|string|max:255',
        ]);
        foreach ($request->only(['payment_gateway', 'stripe_key', 'stripe_secret', 'paypal_client_id', 'paypal_secret']) as $key => $value) {
            if (in_array($key, Setting::SECRET, true) && blank($value)) continue;
            Setting::set($key, $value, 'payment');
        }
        ActivityLog::log('updated', 'settings', null, 'Updated payment settings');

        return back()->with('success', 'Payment settings saved.');
    }

    public function updateSocial(Request $request)
    {
        $keys = ['facebook', 'twitter', 'linkedin', 'instagram', 'youtube'];
        $request->validate(array_fill_keys($keys, 'nullable|url|max:255'));
        foreach ($request->only($keys) as $key => $value) {
            Setting::set($key, $value, 'social');
        }
        ActivityLog::log('updated', 'settings', null, 'Updated social media links');

        return back()->with('success', 'Social links saved.');
    }

    /** Which live-chat widget the public website shows (Collect.chat, Crisp or none). */
    /** FlikmaChat › Alerts check: give one user (by email) the testing screen in the phone app. */
    public function addAlertCheck(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:191']]);
        $user = \Illuminate\Support\Facades\DB::table('users')->where('email', $data['email'])->first(['id', 'name', 'email']);
        if (!$user) {
            return back()->withErrors(['email' => 'No user with this email.'])->withInput()->withFragment('flikmachat');
        }
        $ids = Setting::flikmachatAlertCheckUsers();
        if (!in_array($user->id, $ids, true)) {
            Setting::set(Setting::FLIKMACHAT_ALERT_CHECK, json_encode(array_merge($ids, [$user->id])), 'flikmachat');
            ActivityLog::log('updated', 'settings', null, 'FlikmaChat Alerts check turned on for ' . $user->email);
        }

        return redirect()->to(route('admin.settings.index') . '#flikmachat')->with('success', 'Alerts check is now shown to ' . $user->name . ' in FlikmaChat.');
    }

    public function removeAlertCheck(int $user)
    {
        Setting::set(Setting::FLIKMACHAT_ALERT_CHECK, json_encode(array_values(array_diff(Setting::flikmachatAlertCheckUsers(), [$user]))), 'flikmachat');
        $email = \Illuminate\Support\Facades\DB::table('users')->where('id', $user)->value('email');
        ActivityLog::log('updated', 'settings', null, 'FlikmaChat Alerts check turned off for ' . ($email ?: '#' . $user));

        return redirect()->to(route('admin.settings.index') . '#flikmachat')->with('success', 'Alerts check hidden for ' . ($email ?: 'that user') . '.');
    }

    public function updateChat(Request $request)
    {
        $data = $request->validate([
            'website_chat_provider' => 'required|in:' . implode(',', array_keys(Setting::CHAT_PROVIDERS)),
            'collectchat_id' => 'nullable|required_if:website_chat_provider,collectchat|string|max:100|regex:/^[A-Za-z0-9_-]+$/',
            'crisp_website_id' => 'nullable|required_if:website_chat_provider,crisp,crisp_direct|string|max:100|regex:/^[A-Za-z0-9_-]+$/',
        ], [
            'collectchat_id.required_if' => 'Enter the Collect.chat bot ID.',
            'crisp_website_id.required_if' => 'Enter the Crisp website ID.',
        ]);

        foreach ($data as $key => $value) {
            Setting::set($key, $value, 'chat');
        }
        \Illuminate\Support\Facades\Cache::forget('website_chat_settings');
        ActivityLog::log('updated', 'settings', null, 'Website chat set to ' . Setting::CHAT_PROVIDERS[$data['website_chat_provider']]);

        return back()->with('success', 'Website chat set to ' . Setting::CHAT_PROVIDERS[$data['website_chat_provider']] . '.');
    }

    /** Slack alerts: a webhook and an on/off switch for each channel (errors, sign-ups, enquiries). */
    public function updateAlerts(Request $request)
    {
        $rules = [];
        foreach (array_keys(\App\Services\SlackAlert::CHANNELS) as $ch) {
            $rules["alert_{$ch}_webhook"] = ['nullable', 'string', 'max:300', function ($attr, $value, $fail) {
                if ($value && ! \App\Services\SlackAlert::validWebhook($value)) {
                    $fail('Enter a Slack incoming-webhook URL (https://hooks.slack.com/services/…).');
                }
            }];
        }
        $rules['alert_slow_query_ms'] = 'nullable|integer|min:100|max:600000';
        $rules['alert_slow_page_ms'] = 'nullable|integer|min:500|max:600000';
        $request->validate($rules, [], ['alert_slow_query_ms' => 'slow query limit (ms)', 'alert_slow_page_ms' => 'slow page limit (ms)']);

        foreach (array_keys(\App\Services\SlackAlert::CHANNELS) as $ch) {
            $url = trim((string) $request->input("alert_{$ch}_webhook"));
            Setting::set("alert_{$ch}_webhook", $url, 'alerts');
            Setting::set("alert_{$ch}_enabled", ($request->boolean("alert_{$ch}_enabled") && $url !== '') ? '1' : '0', 'alerts');
        }
        $request->validate(['alert_monitor_cpu' => 'nullable|integer|min:50|max:100', 'alert_monitor_memory' => 'nullable|integer|min:50|max:100', 'alert_monitor_disk' => 'nullable|integer|min:1|max:50']);
        $d = \App\Services\SlackAlert::MONITOR_DEFAULTS;
        Setting::set('alert_monitor_enabled', $request->boolean('alert_monitor_enabled') ? '1' : '0', 'alerts');
        foreach (['cpu', 'memory', 'disk'] as $k) {
            Setting::set("alert_monitor_{$k}", (string) ($request->input("alert_monitor_{$k}") ?: $d[$k]), 'alerts');
        }
        foreach (['query_ms', 'page_ms'] as $k) {
            Setting::set("alert_slow_{$k}", (string) ($request->input("alert_slow_{$k}") ?: \App\Services\SlackAlert::SLOW_DEFAULTS[$k]), 'alerts');
        }
        \App\Services\SlackAlert::forget();
        ActivityLog::log('updated', 'settings', null, 'Updated Slack alerts');

        return back()->with('success', 'Slack alert settings saved.');
    }

    /** "Check now": run the health checks, send nothing, show the readings. */
    public function checkHealth()
    {
        $r = \App\Services\ServerHealth::run(false);
        $fmt = fn ($k, $suffix = '') => ($r[$k]['value'] ?? null) === null ? 'n/a' : $r[$k]['value'] . $suffix;
        $msg = 'Site ' . $fmt('site') . ' · Database ' . $fmt('database') . ' · CPU ' . $fmt('cpu', '%') . ' · Memory ' . $fmt('memory', '%') . ' used · Disk ' . $fmt('disk', '% free');
        $bad = array_keys(array_filter($r, fn ($c) => $c['bad']));

        return back()->with($bad ? 'error' : 'success', $msg . ($bad ? ' — problem: ' . implode(', ', $bad) : ' — all fine.'));
    }

    /** Raise a real exception through Laravel's own error reporting, exactly as a live 500 would, and show what happened to it. */
    public function testError()
    {
        $e = new \RuntimeException('Test error from Admin → Settings → Slack alerts (not a real problem)');
        \App\Services\SlackAlert::allowAgain($e);
        report($e);   // the same call the framework makes for an unhandled error
        $d = \App\Services\SlackAlert::lastDecision();

        return back()->with(str_contains((string) ($d['decision'] ?? ''), 'sending') ? 'success' : 'error',
            'Test error raised. Alert system: ' . ($d ? $d['decision'] : 'it was never called — the error hook is not active on this server (upload bootstrap/app.php and run php artisan optimize:clear)') . '.');
    }

    public function testAlert(string $channel)
    {
        abort_unless(isset(\App\Services\SlackAlert::CHANNELS[$channel]), 404);
        $ok = \App\Services\SlackAlert::send($channel, ':white_check_mark: Test message from ' . config('app.name') . ' — ' . \App\Services\SlackAlert::CHANNELS[$channel][0] . ' alerts are connected.', true);

        if (! $ok) {
            return back()->with('error', 'Slack did not accept the message. Save a valid webhook URL first, then try again.');
        }
        $off = ! \App\Services\SlackAlert::enabled($channel);

        return back()->with($off ? 'error' : 'success', $off
            ? 'The test reached Slack, but this channel is switched OFF (or not saved), so real alerts are NOT being sent. Turn its switch On and press Save Slack alerts.'
            : 'Test message sent. Check your Slack channel.');
    }

    /** Homepage popup: on/off, wording, buttons and delay. */
    public function updatePopup(Request $request)
    {
        $data = $request->validate([
            'popup_badge' => 'nullable|string|max:40',
            'popup_title' => 'required|string|max:120',
            'popup_message' => 'required|string|max:400',
            'popup_cta_label' => 'nullable|string|max:40',
            'popup_cta_url' => ['nullable', 'string', 'max:255', 'regex:#^(/|https?://)#'],
            'popup_chat_label' => 'nullable|string|max:60',
            'popup_delay' => 'required|integer|min:0|max:120',
        ], ['popup_cta_url.regex' => 'The button link must start with / or http(s)://']);
        $data['popup_enabled'] = $request->boolean('popup_enabled') ? '1' : '0';
        $data['popup_show_chat'] = $request->boolean('popup_show_chat') ? '1' : '0';

        foreach ($data as $key => $value) {
            Setting::set($key, $value, 'popup');
        }
        \Illuminate\Support\Facades\Cache::forget('home_popup_settings');
        ActivityLog::log('updated', 'settings', null, 'Updated homepage popup (' . ($data['popup_enabled'] === '1' ? 'on' : 'off') . ')');

        return back()->with('success', 'Homepage popup saved.');
    }

    /** Switch maintenance on (optionally with a planned end + message) or off. */
    public function toggleMaintenance(Request $request)
    {
        if (Setting::maintenance()['switched_on']) {
            Setting::set('maintenance_mode', 'false', 'general');
            Setting::set('maintenance_until', '', 'general');
            ActivityLog::log('updated', 'settings', null, 'Maintenance mode disabled');

            return back()->with('success', 'Maintenance mode is off. The site is open to everyone.');
        }

        $data = $request->validate([
            'duration_minutes' => 'nullable|integer|min:1|max:43200',
            'ends_at' => 'nullable|date_format:Y-m-d\TH:i',
            'message' => 'nullable|string|max:300',
        ]);

        $until = null;
        if (! empty($data['ends_at'])) {
            $until = \Illuminate\Support\Carbon::createFromFormat('Y-m-d\TH:i', $data['ends_at'], Setting::MAINTENANCE_TZ)->getTimestamp();
            if ($until <= time()) {
                return back()->withInput()->with('error', 'The end time must be in the future.');
            }
        } elseif (! empty($data['duration_minutes'])) {
            $until = time() + $data['duration_minutes'] * 60;
        }

        Setting::set('maintenance_mode', 'true', 'general');
        Setting::set('maintenance_until', $until ? (string) $until : '', 'general');
        Setting::set('maintenance_message', trim((string) ($data['message'] ?? '')), 'general');
        ActivityLog::log('updated', 'settings', null, 'Maintenance mode enabled' . ($until ? ' until ' . \Illuminate\Support\Carbon::createFromTimestamp($until, Setting::MAINTENANCE_TZ)->format('Y-m-d H:i') : ' (no end time)'));

        return back()->with('success', 'Maintenance mode is on' . ($until ? ' until ' . \Illuminate\Support\Carbon::createFromTimestamp($until, Setting::MAINTENANCE_TZ)->format('d M Y H:i') . ' (Riyadh time) and then ends automatically.' : ' until you switch it off.'));
    }
}
