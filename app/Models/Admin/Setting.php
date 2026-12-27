<?php

namespace App\Models\Admin;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/** Platform-wide key/value settings edited in /admin/settings. Secrets are stored encrypted. */
class Setting extends Model
{
    protected $fillable = ['key', 'value', 'group'];

    /** keys whose value is encrypted at rest */
    public const SECRET = ['mail_password', 'stripe_secret', 'paypal_secret'];

    /** FlikmaChat phone app: users who see Settings › Alerts check (a testing screen, hidden from everyone else). JSON list of user ids. */
    public const FLIKMACHAT_ALERT_CHECK = 'flikmachat_alert_check_users';

    public static function flikmachatAlertCheckUsers(): array
    {
        return array_values(array_unique(array_map('intval', json_decode((string) static::get(self::FLIKMACHAT_ALERT_CHECK, '[]'), true) ?: [])));
    }

    public static function get(string $key, $default = null)
    {
        $setting = static::where('key', $key)->first();

        return $setting ? static::decode($key, $setting->value) : $default;
    }

    public static function set(string $key, $value, string $group = 'general'): self
    {
        if (in_array($key, self::SECRET, true) && filled($value)) {
            $value = Crypt::encryptString((string) $value);
        }

        return static::updateOrCreate(['key' => $key], ['value' => $value, 'group' => $group]);
    }

    public static function getGroup(string $group)
    {
        return static::where('group', $group)->pluck('value', 'key')->map(fn ($v, $k) => static::decode($k, $v));
    }

    private static function decode(string $key, $value)
    {
        if (!in_array($key, self::SECRET, true) || blank($value)) {
            return $value;
        }
        try {
            return Crypt::decryptString($value);
        } catch (\Throwable) {
            return null;
        }
    }

    /** Live-chat widget on the public website and docs: provider + its id (cached; cleared when saved). */
    public const CHAT_PROVIDERS = ['collectchat' => 'Collect.chat', 'crisp' => 'Crisp (asks details first)', 'crisp_direct' => 'Crisp (direct)', 'none' => 'No chat'];

    /** Providers that use the Crisp website ID. */
    public const CRISP_PROVIDERS = ['crisp', 'crisp_direct'];

    public static function websiteChat(): array
    {
        return \Illuminate\Support\Facades\Cache::rememberForever('website_chat_settings', function () {
            $saved = static::getGroup('chat');

            return [
                'provider' => $saved['website_chat_provider'] ?? 'none',
                'collectchat_id' => $saved['collectchat_id'] ?? '',
                'crisp_website_id' => $saved['crisp_website_id'] ?? '',
            ];
        });
    }

    /** Homepage popup (offer / chat prompt) edited in Admin → Settings (cached; cleared when saved). */
    public static function homePopup(): array
    {
        return \Illuminate\Support\Facades\Cache::rememberForever('home_popup_settings', function () {
            $saved = static::getGroup('popup');

            return [
                'enabled' => ($saved['popup_enabled'] ?? '0') === '1',
                'badge' => $saved['popup_badge'] ?? 'Freight software',
                'title' => $saved['popup_title'] ?? 'Freight forwarding software for Saudi Arabia',
                'message' => $saved['popup_message'] ?? 'Jobs, quotations, invoices and ZATCA Phase 2 e-invoicing in one place. Book a demo and see it with your own data.',
                'cta_label' => $saved['popup_cta_label'] ?? 'See pricing',
                'cta_url' => $saved['popup_cta_url'] ?? '/pricing',
                'chat_label' => $saved['popup_chat_label'] ?? 'Chat with our team',
                'show_chat' => ($saved['popup_show_chat'] ?? '1') === '1',
                'delay' => (int) ($saved['popup_delay'] ?? 3),
            ];
        });
    }

    /** Zone the admin types and reads maintenance end times in. */
    public const MAINTENANCE_TZ = 'Asia/Riyadh';

    /**
     * Maintenance mode as the app must see it: on only while the switch is on AND the planned end (if any) has not passed.
     * "until" is a unix timestamp (null = until an admin switches it off). A passed end time simply stops blocking users.
     */
    public static function maintenance(): array
    {
        $v = static::whereIn('key', ['maintenance_mode', 'maintenance_until', 'maintenance_message'])->pluck('value', 'key');
        $until = (int) ($v['maintenance_until'] ?? 0) ?: null;
        $switchedOn = ($v['maintenance_mode'] ?? 'false') === 'true';

        return [
            'switched_on' => $switchedOn,
            'active' => $switchedOn && ($until === null || $until > time()),
            'until' => $until,
            'message' => trim((string) ($v['maintenance_message'] ?? '')),
        ];
    }
}
